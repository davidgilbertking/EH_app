<?php

namespace App\Domain;

final class AudioExclusions
{
    public static function contains(string $path): bool
    {
        $hashes = config('excluded_audio')[filesize($path)] ?? [];

        return $hashes && in_array(hash_file('sha256', $path), $hashes, true);
    }
}
