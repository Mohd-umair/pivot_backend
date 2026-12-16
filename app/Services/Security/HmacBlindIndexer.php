<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Contracts\Security\BlindIndexer;
use InvalidArgumentException;

/**
 * HMAC-SHA256 blind index. A plain SHA-256 of an ID number could be reversed
 * by hashing every possible number; the secret key prevents that.
 */
final readonly class HmacBlindIndexer implements BlindIndexer
{
    public function __construct(private string $key)
    {
        if (strlen($key) < 32) {
            throw new InvalidArgumentException('The blind index key must be at least 32 bytes.');
        }
    }

    public function hash(string $scope, string $value): string
    {
        return hash_hmac('sha256', $scope.'|'.$this->normalize($value), $this->key);
    }

    public function normalize(string $value): string
    {
        return mb_strtoupper((string) preg_replace('/[\s\-.\/]+/u', '', $value));
    }
}
