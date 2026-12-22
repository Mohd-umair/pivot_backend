<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Enums\BloodGroup;
use App\Enums\ContractType;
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
     * purpose: the user picks the country instead of us guessing.
     */
    private const array NATIONALITY_CODES = [
        'ALG' => 'DZ', 'BAN' => 'BD', 'BEN' => 'BJ', 'CAN' => 'CA', 'EGY' => 'EG',
        'GHA' => 'GH', 'IND' => 'IN', 'IRQ' => 'IQ', 'JOR' => 'JO', 'LEB' => 'LB',
        'MOR' => 'MA', 'NEP' => 'NP', 'NGA' => 'NG', 'OMA' => 'OM', 'PAK' => 'PK',
        'PAL' => 'PS', 'PHI' => 'PH', 'SLE' => 'SL', 'SRI' => 'LK', 'SUD' => 'SD',
        'SYR' => 'SY', 'TUN' => 'TN', 'UAE' => 'AE', 'YEM' => 'YE',
    ];

    /**
     * Nationality words (the ERP gives "INDIAN", not "India") and other
     * spellings of country names ("KINGDOM OF SAUDI ARABIA", "PALESTINE") =>
     * ISO 3166-1 alpha-2. Matched in any case; unknown words are reported,
     * not guessed.
     */
    private const array DEMONYMS = [
        'AFGHAN' => 'AF', 'ALGERIAN' => 'DZ', 'AMERICAN' => 'US', 'BAHRAINI' => 'BH', 'BANGLADESHI' => 'BD',
        'BENINESE' => 'BJ', 'BENINOISE' => 'BJ',
        'BRITISH' => 'GB', 'BURMESE' => 'MM', 'CAMEROONIAN' => 'CM', 'CANADIAN' => 'CA', 'CHINESE' => 'CN',
        'EGYPTIAN' => 'EG', 'EMIRATI' => 'AE', 'ETHIOPIAN' => 'ET', 'FILIPINO' => 'PH', 'FILIPINA' => 'PH',
        'FRENCH' => 'FR', 'GERMAN' => 'DE', 'GHANAIAN' => 'GH', 'INDIAN' => 'IN', 'INDONESIAN' => 'ID',
        'IRANIAN' => 'IR', 'IRAQI' => 'IQ', 'ITALIAN' => 'IT', 'JORDANIAN' => 'JO', 'KENYAN' => 'KE',
        'KUWAITI' => 'KW', 'LEBANESE' => 'LB', 'MALAYSIAN' => 'MY', 'MOROCCAN' => 'MA', 'NEPALESE' => 'NP',
        'NEPALI' => 'NP', 'NIGERIAN' => 'NG', 'OMANI' => 'OM', 'PAKISTANI' => 'PK', 'PALESTINIAN' => 'PS',
        'QATARI' => 'QA', 'SAUDI' => 'SA', 'SENEGALESE' => 'SN', 'SIERRA LEONEAN' => 'SL', 'SOMALI' => 'SO',
        'SOUTH AFRICAN' => 'ZA', 'SRI LANKAN' => 'LK', 'SRILANKAN' => 'LK', 'SUDANESE' => 'SD', 'SYRIAN' => 'SY',
        'TANZANIAN' => 'TZ', 'THAI' => 'TH', 'TUNISIAN' => 'TN', 'TURKISH' => 'TR', 'UGANDAN' => 'UG',
        'UZBEK' => 'UZ', 'VIETNAMESE' => 'VN', 'YEMENI' => 'YE', 'ZIMBABWEAN' => 'ZW',
        // Country names the ERP writes differently from the app's list.
        'PALESTINE' => 'PS', 'STATE OF PALESTINE' => 'PS', 'KINGDOM OF SAUDI ARABIA' => 'SA', 'KSA' => 'SA',
        'SAUDI ARABIA' => 'SA', 'UAE' => 'AE', 'U.A.E' => 'AE', 'U.A.E.' => 'AE', 'UNITED ARAB EMIRATES' => 'AE',
        'USA' => 'US', 'U.S.A' => 'US', 'UNITED STATES' => 'US', 'UNITED STATES OF AMERICA' => 'US',
        'UK' => 'GB', 'U.K' => 'GB', 'UNITED KINGDOM' => 'GB', 'GREAT BRITAIN' => 'GB', 'ENGLAND' => 'GB',
        'RUSSIA' => 'RU', 'SOUTH KOREA' => 'KR', 'IVORY COAST' => 'CI', "COTE D'IVOIRE" => 'CI',
        'VIETNAM' => 'VN', 'VIET NAM' => 'VN', 'IRAN' => 'IR', 'SYRIA' => 'SY', 'TANZANIA' => 'TZ',
        'BURMA' => 'MM', 'MYANMAR' => 'MM', 'TURKEY' => 'TR', 'TURKIYE' => 'TR',
    ];

    /** @var array<string, int> */
    private array $projects = [];

    /** @var array<string, int> */
    private array $positions = [];

    /** @var array<string, int> */
    private array $departments = [];

    /** @var array<string, int> */
    private array $nationalities = [];

    /** @var array<string, array<string, int|ContractType|BloodGroup|null>> field => text => what the user chose (null = leave empty) */
    private array $chosen = [];

    /** @param array<string, array<string, string|null>> $choices field => text => public id / code, null = leave empty */
    public function __construct(private readonly int $companyId, array $choices = [])
    {
        $projects = Project::query()->where('company_id', $companyId)->get(['id', 'public_id', 'code', 'name']);
        foreach ($projects as $p) {
            $this->projects[self::key($p->code)] = $p->id;
            $this->projects[self::key($p->name)] ??= $p->id;
        }
        foreach (($positions = Position::query()->get(['id', 'public_id', 'title'])) as $p) {
            $this->positions[self::key($p->title)] = $p->id;
        }
        foreach (($departments = Department::query()->get(['id', 'public_id', 'name'])) as $d) {
            $this->departments[self::key($d->name)] = $d->id;
        }
        foreach (Nationality::query()->get(['id', 'iso2', 'name']) as $n) {
            $this->nationalities[self::key($n->iso2)] = $n->id;
            $this->nationalities[self::key($n->name)] = $n->id;
        }

        $ids = [
            ImportField::Project->value => $projects->pluck('id', 'public_id')->all(),
            ImportField::Position->value => $positions->pluck('id', 'public_id')->all(),
            ImportField::Department->value => $departments->pluck('id', 'public_id')->all(),
        ];
        foreach ($choices as $field => $texts) {
            foreach ($texts as $text => $value) {
                $target = $value === null ? null : match (ImportField::tryFrom($field)) {
                    ImportField::Nationality => $this->nationalities[self::key($value)] ?? null,
                    ImportField::ContractType => ContractType::tryFrom($value),
                    ImportField::BloodGroup => BloodGroup::tryFrom($value),
                    default => $ids[$field][$value] ?? null,
                };
                // A choice whose record is gone no longer counts.
                if ($value === null || $target !== null) {
                    $this->chosen[$field][self::key((string) $text)] = $target;
                }
            }
        }
    }

    /** The user decided what this text means (possibly: leave it empty). */
    public function isChosen(ImportField $field, string $text): bool
    {
        return array_key_exists(self::key($text), $this->chosen[$field->value] ?? []);
    }

    /** What the text of a matchable field stands for; null when unknown or left empty on purpose. */
    public function resolve(ImportField $field, string $text): int|ContractType|BloodGroup|null
    {
        return $this->isChosen($field, $text) ? $this->chosen[$field->value][self::key($text)] : $this->match($field, $text);
    }

    /** The app's own match, without the user's choices. */
    public function match(ImportField $field, string $text): int|ContractType|BloodGroup|null
    {
        return match ($field) {
            ImportField::Project => $this->project($text),
            ImportField::Position => $this->position($text),
            ImportField::Department => $this->department($text),
            ImportField::Nationality => $this->nationality($text),
            ImportField::ContractType => match (strtoupper($text)) {
                'LABOUR', 'LABOR', 'LABOURER', 'WORKER' => ContractType::Labour,
                'STAFF' => ContractType::Staff,
                default => null,
            },
            ImportField::BloodGroup => self::bloodGroup($text),
            default => null,
        };
    }

    private static function bloodGroup(string $value): ?BloodGroup
    {
        $v = strtoupper(str_replace(' ', '', $value));
        $v = str_replace(['POSITIVE', 'POS', '+VE', 'VE+'], '+', $v);
        $v = str_replace(['NEGATIVE', 'NEG', '-VE', 'VE-'], '-', $v);

        return BloodGroup::tryFrom($v);
    }

    public static function key(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    }

    private function project(string $text): ?int
    {
        $proposal = self::proposeProject($text);

        return $this->projects[self::key($text)]
            ?? $this->projects[self::key($proposal['code'])]
            ?? null;
    }

    private function position(string $title): ?int
    {
        return $this->positions[self::key($title)] ?? null;
    }

    private function department(string $name): ?int
    {
        return $this->departments[self::key($name)] ?? null;
    }

    private function nationality(string $text): ?int
    {
        $upper = strtoupper(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
        $code = self::NATIONALITY_CODES[$upper] ?? self::DEMONYMS[$upper] ?? null;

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

    /**
     * A project whose code and name are known separately (ERP: LocationID and
     * WorkLocationName). A taken code gets a "-2" suffix, like createProject().
     */
    public function createProjectWithCode(string $code, ?string $name): int
    {
        $code = strtoupper(substr(trim(preg_replace('/\s+/u', ' ', $code) ?? ''), 0, 30));
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
        $unique = $this->uniqueCode($code !== '' ? $code : 'PROJECT');

        $project = Project::query()->create([
            'company_id' => $this->companyId,
            'code' => $unique,
            'name' => $name !== '' ? $name : $code,
        ]);
        $this->projects[self::key($code)] = $project->id;
        $this->projects[self::key($unique)] = $project->id;
        if ($name !== '') {
            $this->projects[self::key($name)] ??= $project->id;
        }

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
