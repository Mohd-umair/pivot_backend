<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

/**
 * A record whose project decides who may do what with it. With this, any
 * catalog permission can be checked on the record itself:
 *   Gate::authorize('employees.contacts.add', $employee)
 */
interface OwnedByProject
{
    /** null = on no project: only a company-wide permission reaches it. */
    public function permissionProjectId(): ?int;
}
