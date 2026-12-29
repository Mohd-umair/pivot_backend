<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Employee;
use App\Models\User;
use App\Queries\EmployeeListQuery;
use Illuminate\Database\Eloquent\Builder;

/**
 * Workers on the QR & Stickers page: only those on projects where the user
 * may view tags, each with their active helmet tag. Gives the page its
 * rows, the counts per tag state and "select all that match" for printing.
 *
 * @phpstan-type Filters array{search?: string|null, project?: list<string>, status?: list<string>, tag?: string|null, sort?: string|null, direction?: string|null}
 */
final readonly class HelmetTagRoster
{
    private const string VIEW = 'qr.tags.view';

    private const string PRINT = 'qr.tags.print';

    /** Tag states the page filters on (an active tag, printed or not; or no active tag). */
    public const array STATES = ['none', 'unprinted', 'printed'];

    public function __construct(
        private EmployeeListQuery $list,
        private PermissionResolver $permissions,
    ) {}

    /**
     * @param  Filters  $filters
     * @return Builder<Employee>
     */
    public function query(User $user, array $filters, string $permission = self::VIEW): Builder
    {
        $query = $this->list->build([...$filters, 'with_tag' => true]);
        $projectIds = $this->permissions->for($user)->projectIdsWith($permission);

        return $projectIds === null ? $query : $query->whereIn('employees.current_project_id', $projectIds);
    }

    /**
     * How many workers match the filters, and how many of them are in each
     * tag state. The tag filter itself is ignored, so the counts stay put
     * while the user switches between states.
     *
     * @param  Filters  $filters
     * @return array{total: int, none: int, unprinted: int, printed: int}
     */
    public function summary(User $user, array $filters): array
    {
        unset($filters['tag'], $filters['sort'], $filters['direction']);
        $count = fn (?string $tag): int => $this->query($user, [...$filters, 'tag' => $tag])->reorder()->count();

        return [
            'total' => $count(null),
            'none' => $count('none'),
            'unprinted' => $count('unprinted'),
            'printed' => $count('printed'),
        ];
    }

    /**
     * Ids of the first $limit workers that match and whose sticker the user may
     * print, in list order, plus how many there are in all (so the page can say "first 180 of 412").
     *
     * @param  Filters  $filters
     * @return array{ids: list<string>, total: int}
     */
    public function selectable(User $user, array $filters, int $limit): array
    {
        $query = $this->query($user, $filters, self::PRINT);
        $total = (clone $query)->reorder()->count();

        /** @var list<string> $ids */
        $ids = $query->limit($limit)->pluck('employees.public_id')->all();

        return ['ids' => $ids, 'total' => $total];
    }
}
