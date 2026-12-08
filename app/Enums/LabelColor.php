<?php

namespace App\Enums;

/**
 * The nine label colors of the design system. Projects may also use a custom
 * "#rrggbb" color; tags use the palette only.
 */
enum LabelColor: string
{
    case Gray = 'gray';
    case Red = 'red';
    case Orange = 'orange';
    case Yellow = 'yellow';
    case Green = 'green';
    case Teal = 'teal';
    case Blue = 'blue';
    case Violet = 'violet';
    case Pink = 'pink';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Validation rule for a palette color or a custom hex color.
     */
    public static function paletteOrHexPattern(): string
    {
        return '/^(#[0-9a-fA-F]{6}|'.implode('|', self::values()).')$/';
    }
}
