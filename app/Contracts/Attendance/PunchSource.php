<?php

declare(strict_types=1);

namespace App\Contracts\Attendance;

/**
 * Where punches are read from. Only this interface knows BioTime, so another
 * attendance system is one new class bound in DomainServiceProvider.
 *
 * Days and times are the source's own local time ("Y-m-d", "Y-m-d H:i:s").
 * Punches dated in the future (a device with a wrong clock) are left out.
 *
 * @phpstan-type Device array{serial: string, name: string|null, area: string|null, last_punch_at: string|null, clock_wrong: bool}
 * @phpstan-type PunchDay array{employee_no: string, serial: string, punches: int, last_punch_at: string}
 * @phpstan-type Punch array{employee_no: string, serial: string, at: string}
 */
interface PunchSource
{
    /** Today at the source; throws when it cannot be reached. */
    public function today(): string;

    /**
     * Devices that sent punches since the given day.
     *
     * @return list<Device>
     */
    public function devices(string $since): array;

    /**
     * One row per employee number and device for one day.
     *
     * @return list<PunchDay>
     */
    public function day(string $day): array;

    /**
     * Every punch of one day.
     *
     * @return list<Punch>
     */
    public function punches(string $day): array;
}
