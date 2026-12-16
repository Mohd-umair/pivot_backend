<?php

declare(strict_types=1);

namespace App\Contracts\Security;

/**
 * Deterministic, keyed hash of a sensitive value (passport / Emirates ID /
 * visa numbers) so it can be searched and kept unique while the value itself
 * stays encrypted. The scope (e.g. the document type) is mixed in, so equal
 * numbers of different document types do not produce equal hashes.
 */
interface BlindIndexer
{
    /** @return string 64 lowercase hex chars */
    public function hash(string $scope, string $value): string;

    /** Canonical form used before hashing: upper case, no spaces, dashes, dots or slashes. */
    public function normalize(string $value): string;
}
