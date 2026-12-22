<?php

declare(strict_types=1);

namespace App\Contracts\Erp;

/**
 * Where ERP employees are read from. The sync only knows this interface, so
 * another ERP (or an API, or a file drop) is one new class bound in
 * DomainServiceProvider; nothing else changes.
 *
 * Rows use the APP's field names (see config/erp.php `employees.columns`),
 * values as the ERP gives them (text, numbers, dates as text or DateTime).
 *
 * @phpstan-type ErpRow array<string, mixed>
 * @phpstan-type ErpTransfer array{to_project_code: string, date: string}
 */
interface EmployeeSource
{
    /** Quick read-only check; throws when the ERP cannot be reached. */
    public function ping(): void;

    /**
     * Every employee row, in chunks.
     *
     * @return iterable<int, list<ErpRow>>
     */
    public function chunks(int $size): iterable;

    /**
     * Employee numbers that appear on more than one ERP row (upper case).
     *
     * @return list<string>
     */
    public function duplicateEmployeeNumbers(): array;

    /**
     * The latest transfer of each employee who has one.
     *
     * @return array<string, ErpTransfer> upper-case employee number => transfer
     */
    public function latestTransfers(): array;
}
