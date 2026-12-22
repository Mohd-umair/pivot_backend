<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Models\Department;
use App\Models\Nationality;
use App\Models\Position;
use App\Models\Project;

/**
 * In-memory index of the lookups an import row refers to by TEXT (project
 * name or code, position title...). Loaded once per run: 12k rows must not
 * cost 12k lookup queries. Creating missing projects / positions / departments
 * happens only through create*() and only after the user confirmed the preview.
 */
final class LookupIndex
{
    /**
     * Country codes used in the HR list (from the ERP) => ISO 3166-1 alpha-2.
     * Codes that could be two countries (BAH, BUR, CAM, MAL) are left out on
     * purpose: those rows go to the error report instead of getting a guess.
     */
    private const array NATIONALITY_CODES = [
        'ALG' => 'DZ', 'BAN' => 'BD', 'BEN' => 'BJ', 'CAN' => 'CA', 'EGY' => 'EG',
        'GHA' => 'GH', 'IND' => 'IN', 'IRQ' => 'IQ', 'JOR' => 'JO', 'LEB' => 'LB',
        'MOR' => 'MA', 'NEP' => 'NP', 'NGA' => 'NG', 'OMA' => 'OM', 'PAK' => 'PK',
        'PAL' => 'PS', 'PHI' => 'PH', 'SLE' => 'SL', 'SRI' => 'LK', 'SUD' => 'SD',
        'SYR' => 'SY', 'TUN' => 'TN', 'UAE' => 'AE', 'YEM' => 'YE',
    ];

    /** @var array<string, int> */
    private array $projects = [];

    /** @var array<string, int> */
    private array $positions = [];

    /** @var array<string, int> */
    private array $departments = [];

    /** @var array<string, int> */
    private array $nationalities = [];

    public function __construct(private readonly int $companyId)
    {
        foreach (Project::query()->where('company_id', $companyId)->get(['id', 'code', 'name']) as $p) {
            $this->projects[self::key($p->code)] = $p->id;
            $this->projects[self::key($p->name)] ??= $p->id;
        }
        foreach (Position::query()->get(['id', 'title']) as $p) {
            $this->positions[self::key($p->title)] = $p->id;
        }
        foreach (Department::query()->get(['id', 'name']) as $d) {
            $this->departments[self::key($d->name)] = $d->id;
        }
        foreach (Nationality::query()->get(['id', 'iso2', 'name']) as $n) {
            $this->nationalities[self::key($n->iso2)] = $n->id;
            $this->nationalities[self::key($n->name)] = $n->id;
        }
    }

    public static function key(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    }

    public function project(string $text): ?int
    {
        $proposal = self::proposeProject($text);

        return $this->projects[self::key($text)]
            ?? $this->projects[self::key($proposal['code'])]
            ?? null;
    }

    public function position(string $title): ?int
    {
        return $this->positions[self::key($title)] ?? null;
    }

    public function department(string $name): ?int
    {
        return $this->departments[self::key($name)] ?? null;
    }

    public function nationality(string $text): ?int
    {
        $code = self::NATIONALITY_CODES[strtoupper(trim($text))] ?? null;

        return $this->nationalities[self::key($text)]
            ?? ($code === null ? null : $this->nationalities[self::key($code)] ?? null);
    }

    public function createProject(string $text): int
    {
        $proposal = self::proposeProject($text);
        $code = $this->uniqueCode($proposal['code']);

        $project = Project::query()->create([
            'company_id' => $this->companyId,
            'code' => $code,
            'name' => $proposal['name'],
        ]);
        $this->projects[self::key($text)] = $project->id;
        $this->projects[self::key($code)] = $project->id;

        return $project->id;
    }

    public function createPosition(string $title): int
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        // A deleted position with the same title still holds the unique title:
        // bring it back rather than fail on the unique index.
        $position = Position::withTrashed()->where('title', $title)->first();
        if ($position === null) {
            $position = Position::query()->create(['title' => $title]);
        } elseif ($position->trashed()) {
            $position->restore();
        }
        $this->positions[self::key($title)] = $position->id;

        return $position->id;
    }

    public function createDepartment(string $name): int
    {
        // Same as positions: a deleted department still holds the unique name.
        $department = Department::withTrashed()->where('name', $name)->first();
        if ($department === null) {
            $department = Department::query()->create(['name' => $name]);
        } elseif ($department->trashed()) {
            $department->restore();
        }
        $this->departments[self::key($name)] = $department->id;

        return $department->id;
    }

    /**
     * "P172C - Saadiyat Villas" => code P172C, name "Saadiyat Villas".
     * Anything else keeps its text as the name and gets a code made from it.
     *
     * @return array{code: string, name: string}
     */
    public static function proposeProject(string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if (preg_match('/^(P\d{2,4}[A-Z]?)\b[\s\-:–]*(.*)$/iu', $text, $m) === 1) {
            return ['code' => strtoupper($m[1]), 'name' => $m[2] !== '' ? $m[2] : strtoupper($m[1])];
        }

        $code = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text) ?? '', '-'));

        return ['code' => substr($code !== '' ? $code : 'PROJECT', 0, 30), 'name' => $text];
    }

    private function uniqueCode(string $code): string
    {
        $candidate = $code;
        for ($i = 2; Project::withTrashed()->where('code', $candidate)->exists(); $i++) {
            $suffix = "-{$i}";
            $candidate = substr($code, 0, 30 - strlen($suffix)).$suffix;
        }

        return $candidate;
    }
}
