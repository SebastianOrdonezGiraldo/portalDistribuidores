<?php

namespace App\Modules\Shared\Support;

use InvalidArgumentException;

/**
 * Icons of the portal: one file per concept in resources/icons (see its README).
 */
final class Icon
{
    /** @var array<string, string> */
    private static array $loaded = [];

    /** Inner markup of the icon, drawn on a 256x256 box. */
    public static function paths(string $name): string
    {
        return self::$loaded[$name] ??= self::load($name);
    }

    public static function exists(string $name): bool
    {
        return preg_match('/^[a-z-]+$/', $name) === 1 && is_file(self::path($name));
    }

    private static function load(string $name): string
    {
        if (! self::exists($name)) {
            throw new InvalidArgumentException("Icon [{$name}] is not in resources/icons.");
        }

        return (string) preg_replace('/^<svg[^>]*>|<\/svg>\s*$/', '', trim((string) file_get_contents(self::path($name))));
    }

    private static function path(string $name): string
    {
        return resource_path("icons/{$name}.svg");
    }
}
