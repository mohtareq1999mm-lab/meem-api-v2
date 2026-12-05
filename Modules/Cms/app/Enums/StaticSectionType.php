<?php

namespace Modules\Cms\Enums;

use BenSampo\Enum\Enum;

// Parity port of Marvel\Enums\StaticSectionType (legacy packages/marvel/src/Enums/StaticSectionType.php).
final class StaticSectionType extends Enum
{
    public const TEXT = 'text';

    public const IMAGE = 'image';

    public const VIDEO = 'video';

    public const SCREENSHOT = 'screenshot';

    /**
     * @return array<int, string>
     */
    public static function imageTypes(): array
    {
        return [self::IMAGE, self::SCREENSHOT];
    }

    public static function isImageType(?string $type): bool
    {
        return in_array($type, self::imageTypes(), true);
    }

    public static function isVideoType(?string $type): bool
    {
        return $type === self::VIDEO;
    }

    public static function isMediaType(?string $type): bool
    {
        return self::isImageType($type) || self::isVideoType($type);
    }
}
