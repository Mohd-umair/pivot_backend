<?php

declare(strict_types=1);

namespace App\Enums;

/** How a timekeeper settles an attendance problem. */
enum CorrectionKind: string
{
    case Times = 'times'; // the in and out are entered by hand
    case Absent = 'absent'; // chosen by a foreman, but was not here
    case NoTeam = 'no_team'; // was here, and needs no foreman
}
