<?php

namespace Modules\Cms\Enums;

use BenSampo\Enum\Enum;

// Parity port of Marvel\Enums\StaticPageIdentifier (legacy packages/marvel/src/Enums/StaticPageIdentifier.php).
final class StaticPageIdentifier extends Enum
{
    public const ABOUT_US = 'about-us';

    public const TERMS_AND_CONDITIONS = 'terms-and-conditions';

    public const PRIVACY_POLICY = 'privacy-policy';
}
