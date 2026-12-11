<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/** "Did you mean": fixes misspelled search words against the words our listings and categories actually use. */
class SpellFix
{
    /** Every word (3+ letters) in live product names and category names, refreshed every 6 hours. */
    public static function words(): array
    {
        return Cache::remember('search_vocabulary', now()->addHours(6), function () {
            $text = Product::visible()->pluck('products.name')->merge(Category::where('is_active', true)->pluck('name'))->implode(' ');
            preg_match_all('/\p{L}{3,}/u', mb_strtolower($text), $m);

            return array_values(array_unique($m[0]));
        });
    }

    /** The query with each unknown word swapped for the closest known one, or null when nothing changes. */
    public static function correct(string $q, ?array $vocab = null): ?string
    {
        $vocab ??= self::words();
        $known = array_flip($vocab);
        $changed = false;
        $out = preg_replace_callback('/\p{L}{3,}/u', function ($m) use ($vocab, $known, &$changed) {
            $w = mb_strtolower($m[0]);
            if (isset($known[$w]) || mb_strlen($w) > 30) {
                return $m[0];
            }
            $limit = mb_strlen($w) <= 4 ? 1 : 2; // short words tolerate one slip, longer ones two
            $best = null;
            $bestD = $limit + 1;
            foreach ($vocab as $v) {
                if (abs(strlen($v) - strlen($w)) > $limit) {
                    continue;
                }
                $d = levenshtein($w, $v);
                if ($d < $bestD) {
                    [$best, $bestD] = [$v, $d];
                }
            }
            if ($best === null) {
                return $m[0];
            }
            $changed = true;

            return $best;
        }, $q);

        return $changed ? $out : null;
    }
}
