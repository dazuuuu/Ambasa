<?php
namespace App\Services;

final class ParcelPrice
{
    public const MINIMUM = 200;

    public static function parse(mixed $input): ?float
    {
        if (!is_string($input) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $input)) return null;
        return (float)$input >= self::MINIMUM ? (float)$input : null;
    }
}
