<?php

namespace Modules\Catalog\Support;

use Illuminate\Support\Str;

// Parity port of the legacy helper `globalSlugify`
// (legacy packages/marvel/src/Helpers/helpers.php lines 37-63), kept as a class so
// the catalog repositories (brands, then categories and attributes) share one copy.
// The behaviour is the legacy behaviour, including the random suffix on a duplicate
// and on a numeric slug.
final class Slug
{
    public static function make(string $slugText, string $model, string $key = '', string $divider = '-', ?int $update = null): string
    {
        $query = $update ? $model::where('id', '!=', $update) : $model::query();

        $cleanString = (string) preg_replace("/[~`{}.'\"\!\@\#\$\%\^\&\*\(\)\_\=\+\/\?\>\<\,\[\]\:\;\|\\\\]+/", '', $slugText);
        $cleanString = (string) preg_replace("/[\/_|+ -]+/", '-', $cleanString);
        $slug = strtolower($cleanString);

        $slugCount = $key
            ? $query->where($key, $slug)->count()
            : $query->where('slug', $slug)->count();

        $randomString = Str::random(3);

        if (empty($slugCount)) {
            return is_numeric($slug) ? "{$slug}{$divider}{$randomString}" : $slug;
        }

        return "{$slug}{$divider}{$randomString}";
    }
}
