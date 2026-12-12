<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Model;

final class Json
{
    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function decodeMap(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /** @return string[] */
    public static function decodeList(?string $json): array
    {
        return array_values(array_map('strval', self::decodeMap($json)));
    }
}
