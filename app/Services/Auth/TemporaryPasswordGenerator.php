<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * One-time passwords an admin reads out or pastes to a new user.
 * CSPRNG only, always meets the password policy (upper, lower, digit,
 * symbol), and leaves out look-alike characters (0/O, 1/l/I) and
 * characters that break when pasted into chat or email.
 */
final class TemporaryPasswordGenerator
{
    private const string UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const string LOWER = 'abcdefghijkmnpqrstuvwxyz';

    private const string DIGITS = '23456789';

    private const string SYMBOLS = '-_!@#%+=';

    public function generate(int $length = 16): string
    {
        $sets = [self::UPPER, self::LOWER, self::DIGITS, self::SYMBOLS];
        $all = implode('', $sets);

        $chars = array_map($this->pick(...), $sets);
        while (count($chars) < max($length, count($sets))) {
            $chars[] = $this->pick($all);
        }

        // Fisher-Yates shuffle with random_int (str_shuffle is not cryptographically secure).
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    private function pick(string $set): string
    {
        return $set[random_int(0, strlen($set) - 1)];
    }
}
