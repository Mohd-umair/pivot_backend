<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Models\OrgChartMember;
use App\Models\ProjectPackage;

/**
 * Which posts of a project the staff requirement counts: all of them (the
 * whole project), those of one package, or those that are in no package.
 */
final readonly class RequirementScope
{
    private function __construct(public bool $whole, public ?ProjectPackage $package) {}

    public static function whole(): self
    {
        return new self(true, null);
    }

    /** null: the posts that are in no package. */
    public static function package(?ProjectPackage $package): self
    {
        return new self(false, $package);
    }

    public function packageId(): ?int
    {
        return $this->package?->id;
    }

    public function holds(OrgChartMember $post): bool
    {
        return $this->whole || $post->package_id === $this->packageId();
    }
}
