<?php

namespace App\Services;

use App\Models\Category;
use Database\Seeders\MarketplaceCategorySeeder;

/**
 * First-pass screen against the Prohibited Items policy. It never blocks a seller: every
 * listing is reviewed by a person anyway. A hit only marks the listing "flagged" with the
 * matched word so the reviewer looks at it first. False positives cost a reviewer seconds.
 */
class ListingScreen
{
    protected const TERMS = [
        'firearm', 'firearms', 'gun', 'guns', 'rifle', 'pistol', 'ammunition', 'ammo', 'explosive', 'explosives', 'fireworks',
        'cbd', 'thc', 'cannabis', 'marijuana', 'hemp oil', 'vape', 'vapes', 'e-cigarette', 'tobacco', 'cigarette', 'cigarettes',
        'alcohol', 'whiskey', 'vodka', 'prescription', 'counterfeit', 'replica', 'knockoff', 'designer-style', 'gift card',
    ];

    /**
     * Title words that name a product clearly => [where it belongs, other departments that also sell it].
     * shortcut: keywords only, so an unlisted word is never caught; use an AI check if wrong categories keep getting through.
     */
    protected const CATEGORY_WORDS = [
        't-?shirts?|shirts?|hoodies?|jackets?|sweaters?|coats?|jeans|trousers|leggings' => ['Fashion', ['Baby', 'Sports & Outdoors', 'Party Supplies']],
        'dress|dresses|gowns?|skirts?' => ['Fashion > Dresses', ['Baby', 'Party Supplies', 'Toys & Games']],
        'shoes|sneakers|boots|sandals' => ['Fashion > Shoes', ['Baby', 'Sports & Outdoors']],
        'sofas?|couch(es)?|recliners?|loveseats?' => ['Furniture > Sofas & Couches', ['Pet Supplies', 'Toys & Games']],
        'mattress(es)?|headboards?|wardrobes?|nightstands?|bookshel(f|ves)' => ['Furniture', ['Home & Kitchen', 'Baby', 'Pet Supplies']],
        'laptops?|macbooks?|chromebooks?' => ['Computers & Tablets > Laptops', []],
        'smartphones?|iphones?' => ['Cell Phones & Accessories > Smartphones', []],
        'headphones?|earbuds|earphones' => ['Electronics > Headphones', ['Video Games & Consoles', 'Cell Phones & Accessories']],
        'refrigerators?|fridges?|microwave ovens?' => ['Appliances', ['Toys & Games']],
        'necklaces?|earrings?|bracelets?' => ['Jewelry', ['Handmade', 'Fashion', 'Arts, Crafts & Sewing', 'Baby']],
        'guitars?|violins?|ukuleles?' => ['Musical Instruments', ['Toys & Games', 'Collectibles & Art']],
        'novels?|paperbacks?|hardcovers?' => ['Books', ['Collectibles & Art']],
    ];

    /** Where the title says the product belongs, when the chosen category is a different department; otherwise null. */
    public function betterCategory(string $title, ?Category $chosen): ?string
    {
        $top = $chosen?->parent?->name ?? $chosen?->name;
        // Only the marketplace departments are judged; a category staff added themselves is left alone.
        if (! isset(MarketplaceCategorySeeder::TREE[$top])) {
            return null;
        }
        // "Case for iPhone" is a case: what follows for/with is not the product.
        $head = preg_split('/\b(for|with|compatible)\b/', mb_strtolower($title))[0];

        // In English the last noun is the thing sold ("laptop bag" is a bag), so only the final word counts.
        foreach (self::CATEGORY_WORDS as $words => [$home, $also]) {
            if (preg_match('/(?<![\p{L}\p{N}])(' . $words . ')[^\p{L}]*(\(.*\)|[-,|].*)?$/u', trim($head))) {
                return in_array($top, [explode(' > ', $home)[0], ...$also], true) ? null : $home;
            }
        }

        return null;
    }

    /** The first prohibited word found in the text, or null. */
    public function match(string ...$texts): ?string
    {
        $haystack = mb_strtolower(implode(' ', $texts));

        foreach (self::TERMS as $term) {
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($term, '/') . '(?![\p{L}\p{N}])/u', $haystack)) {
                return $term;
            }
        }

        return null;
    }
}
