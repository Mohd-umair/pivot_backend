<?php

declare(strict_types=1);

namespace App\Enums;

/** Where a request to move a worker to another site stands. */
enum SiteTransferStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    /** Closed by the app: the worker no longer punches there, or was moved another way. */
    case Withdrawn = 'withdrawn';
}
