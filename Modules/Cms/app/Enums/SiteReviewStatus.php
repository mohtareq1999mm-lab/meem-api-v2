<?php

namespace Modules\Cms\Enums;

// Parity port of App\Enums\SiteReviewStatus (legacy app/Enums/SiteReviewStatus.php).
enum SiteReviewStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
