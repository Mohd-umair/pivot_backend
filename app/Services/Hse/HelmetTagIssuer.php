<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Enums\HelmetTagStatus;
use App\Models\Employee;
use App\Models\HelmetTag;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issues, reissues and revokes helmet QR tags. The code is random (CSPRNG),
 * 20 URL-safe characters from an alphabet without look-alikes, and carries no
 * personal data: the QR only holds <qr_base_url>/<tag_code>.
 *
 * One active tag per employee: every change locks the employee row first, so
 * two clicks at the same moment cannot leave two active tags.
 */
final class HelmetTagIssuer
{
    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const int LENGTH = 20;

    /** Gives the employee an active tag unless they already have one. */
    public function ensureActiveTag(Employee $employee): HelmetTag
    {
        return DB::transaction(function () use ($employee): HelmetTag {
            $this->lock($employee);

            return $this->active($employee) ?? $this->create($employee);
        });
    }

    /**
     * A new code for the employee. The current tag (if any) stops working:
     * marked lost (helmet lost) or revoked (any other reason).
     */
    public function reissue(Employee $employee, HelmetTagStatus $oldTagBecomes = HelmetTagStatus::Lost): HelmetTag
    {
        return DB::transaction(function () use ($employee, $oldTagBecomes): HelmetTag {
            $this->lock($employee);
            $this->retire($this->active($employee), $oldTagBecomes);

            return $this->create($employee);
        });
    }

    /** Stops the active tag without a replacement. Returns the revoked tag, or null if there was none. */
    public function revoke(Employee $employee): ?HelmetTag
    {
        return DB::transaction(function () use ($employee): ?HelmetTag {
            $this->lock($employee);
            $tag = $this->active($employee);
            $this->retire($tag, HelmetTagStatus::Revoked);

            return $tag;
        });
    }

    public function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    private function lock(Employee $employee): void
    {
        Employee::query()->withoutGlobalScopes()->whereKey($employee->id)->lockForUpdate()->value('id');
    }

    private function active(Employee $employee): ?HelmetTag
    {
        return HelmetTag::query()->where('employee_id', $employee->id)->active()->first();
    }

    private function retire(?HelmetTag $tag, HelmetTagStatus $status): void
    {
        $tag?->update(['status' => $status, 'revoked_at' => CarbonImmutable::now()]);
    }

    private function create(Employee $employee): HelmetTag
    {
        $tag = HelmetTag::query()->create([
            'employee_id' => $employee->id,
            'tag_code' => $this->uniqueCode(),
            'status' => HelmetTagStatus::Active,
            'issued_at' => CarbonImmutable::now(),
        ]);
        $employee->unsetRelation('activeHelmetTag');

        return $tag;
    }

    private function uniqueCode(): string
    {
        // 31^20 ≈ 6e29 codes: a collision is practically impossible, but checking is cheap.
        do {
            $code = $this->generate();
        } while (HelmetTag::query()->withTrashed()->where('tag_code', $code)->exists());

        return $code;
    }
}
