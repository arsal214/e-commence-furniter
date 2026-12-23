<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;

/** What a seller's listing must carry before it can go on sale, by category. Drafts may be incomplete. */
class ListingRequirements
{
    public const MIN_DESCRIPTION = 20;

    /** Required details for every subcategory of a top category, unless the subcategory has its own line below. */
    private const TOP = [
        'Electronics' => ['Brand', 'Model', 'Color'],
        'Computers & Tablets' => ['Brand', 'Model'],
        'Cell Phones & Accessories' => ['Brand', 'Compatible with'],
        'Video Games & Consoles' => ['Platform'],
        'Cameras & Photo' => ['Brand', 'Model'],
        'Fashion' => ['Brand', 'Color', 'Material', 'Department'],
        'Jewelry' => ['Metal'],
        'Furniture' => ['Material', 'Color', 'Dimensions (W x D x H)', 'Assembly required'],
        'Home & Kitchen' => ['Material', 'Color'],
        'Appliances' => ['Brand', 'Model', 'Power (watts)', 'Voltage'],
        'Home Improvement & Tools' => ['Brand'],
        'Beauty & Health' => ['Brand', 'Size'],
        'Health & Household' => ['Brand', 'Size'],
        'Grocery & Gourmet Food' => ['Brand', 'Weight', 'Best before'],
        'Baby' => ['Brand', 'Age range'],
        'Toys & Games' => ['Age range'],
        'Pet Supplies' => ['Pet type'],
        'Sports & Outdoors' => ['Sport'],
        'Automotive' => ['Brand'],
        'Books' => ['Author', 'Format', 'Language'],
        'Movies & Music' => ['Artist / Director', 'Format'],
        'Musical Instruments' => ['Brand'],
        'Luggage & Travel' => ['Size', 'Material', 'Color'],
        'Collectibles & Art' => ['Original or reproduction'],
    ];

    private const SUB = [
        'Computers & Tablets > Laptops' => ['Brand', 'Model', 'Processor', 'RAM', 'Storage'],
        'Computers & Tablets > Desktops' => ['Brand', 'Model', 'Processor', 'RAM', 'Storage'],
        'Computers & Tablets > Tablets & eReaders' => ['Brand', 'Model', 'Storage'],
        'Cell Phones & Accessories > Smartphones' => ['Brand', 'Model', 'Storage'],
        'Fashion > Bags' => ['Color', 'Material'],
        'Fashion > Accessories' => ['Color', 'Material'],
        'Fashion > Sunglasses' => ['Color'],
        'Fashion > Hats & Caps' => ['Color', 'Material'],
        'Fashion > Belts & Wallets' => ['Color', 'Material'],
        'Jewelry > Watches' => ['Brand'],
        'Automotive > Parts' => ['Brand', 'Fits make', 'Fits model', 'Fits year'],
        'Automotive > Tires & Wheels' => ['Brand', 'Fits make', 'Fits model'],
    ];

    /** Listings here are sold by size, so at least one size (with its stock) is needed. */
    private const SIZED = [
        'Fashion > Outerwear', 'Fashion > Shoes', 'Fashion > Tops', "Fashion > Women's Clothing", "Fashion > Men's Clothing", "Fashion > Kids' Clothing",
        'Fashion > Dresses', 'Fashion > Jeans & Pants', 'Fashion > Activewear', 'Fashion > Sleepwear', 'Fashion > Swimwear', 'Baby > Clothing', 'Jewelry > Rings',
    ];

    /** @return array{specifics: list<string>, sizes: bool} */
    public static function for(?Category $category): array
    {
        if (! $category) {
            return ['specifics' => [], 'sizes' => false];
        }
        $top = $category->parent?->name ?? $category->name;
        $path = $category->parent ? "{$top} > {$category->name}" : $top;

        return ['specifics' => self::SUB[$path] ?? self::TOP[$top] ?? [], 'sizes' => in_array($path, self::SIZED, true)];
    }

    /** The detail fields the form shows: the category's own, plus any required one it does not list. */
    public static function fields(Category $category): array
    {
        return array_values(array_unique([...$category->specificFields(), ...self::for($category)['specifics']]));
    }

    /**
     * What is still missing, as form field => message.
     * A Brand, Color or Size given in its own box or as an option counts, so nothing is asked twice.
     *
     * @param list<array{label: string, value: string}> $specs
     */
    public static function missing(?Category $category, array $specs, ?string $description, ?string $brand = null, bool $hasColors = false, bool $hasSizes = false, bool $auction = false): array
    {
        $need = self::for($category);
        $filled = collect($specs)->filter(fn ($s) => trim((string) ($s['value'] ?? '')) !== '')->pluck('label')->all();
        $filled = array_merge($filled, filled($brand) ? ['Brand'] : [], $hasColors ? ['Color'] : [], $hasSizes ? ['Size'] : []);
        $errors = [];

        if (mb_strlen(trim(strip_tags((string) $description))) < self::MIN_DESCRIPTION) {
            $errors['description'] = 'Add a description of at least ' . self::MIN_DESCRIPTION . ' characters.';
        }
        foreach (array_diff($need['specifics'], $filled) as $label) {
            $errors["specifics.{$label}"] = "{$label} is required for {$category->name}.";
        }
        // An auction is one item, so its size is a detail; otherwise each size carries its own stock.
        if ($need['sizes'] && ! $hasSizes && ! ($auction && in_array('Size', $filled, true))) {
            $errors[$auction ? 'specifics.Size' : 'sizes'] = $auction ? "Size is required for {$category->name}." : "Add at least one size, with its stock, for {$category->name}.";
        }

        return $errors;
    }

    /** The same check for a listing already saved. */
    public static function missingFor(Product $p): array
    {
        return self::missing($p->category, $p->specifications ?? [], $p->description, $p->brand,
            $p->variants->where('type', 'color')->isNotEmpty(), $p->variants->where('type', 'size')->isNotEmpty(), $p->isAuction());
    }
}
