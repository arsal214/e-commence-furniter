<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Category extends Model
{
    /** Cache key for the nav/footer category list. */
    private const NAV_CACHE_KEY = 'categories.navigation';

    /** Original categories merged into the marketplace tree (categories:merge-legacy); their old URLs 301 to the new one. */
    public const MERGED = [
        'toys' => 'toys-games', 'water-bottles' => 'sports-outdoors-hydration', 'door-bells' => 'electronics-smart-home',
        'caps-and-hats' => 'fashion-hats-caps', 'beauty-products' => 'beauty-health', 'glasses' => 'fashion-sunglasses',
        'lamps' => 'home-kitchen-lighting', 'belts' => 'fashion-belts-wallets', 'mobile-accessories' => 'electronics',
        'car-accessories' => 'automotive', 'kitchen-accessories' => 'home-kitchen', 'chairs' => 'furniture-chairs',
        'sports' => 'sports-outdoors', 'bags' => 'fashion-bags', 'home-essentials' => 'home-kitchen', 'garden' => 'garden-outdoor',
        'floor-care' => 'appliances-vacuums', 'storage-organization' => 'home-kitchen-storage', 'halloween' => 'seasonal-holiday-halloween',
    ];
    protected $fillable = ['parent_id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'image', 'is_active', 'specifics'];

    protected $casts = [
        'is_active' => 'boolean',
        'specifics' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($category) {
            if (empty($category->slug)) {
                $category->slug = $category->makeSlug();
            }
        });
        static::updating(function ($category) {
            if ($category->isDirty('name', 'parent_id') && !$category->isDirty('slug')) {
                $category->slug = $category->makeSlug();
            }
        });

        // Any write invalidates the nav list, so an admin edit shows up on the
        // storefront immediately rather than after the TTL expires.
        static::saved(fn () => static::forgetNavigation());
        static::deleted(fn () => static::forgetNavigation());
    }

    /**
     * The active category list rendered in the navbar and the footer.
     *
     * Both includes previously ran this identical query independently, so every
     * page on the site paid for it twice. It is memoised per request (one query
     * at most) and cached across requests, since categories change only when an
     * admin edits them — and those writes bust the cache above.
     */
    public static function navigation(): Collection
    {
        static $memo = null;

        if ($memo !== null) {
            return $memo;
        }

        return $memo = Cache::remember(
            self::NAV_CACHE_KEY,
            now()->addHours(6),
            fn () => static::where('is_active', true)->whereNull('parent_id')->orderBy('name')->get()
        );
    }

    public static function forgetNavigation(): void
    {
        Cache::forget(self::NAV_CACHE_KEY);
    }

    /** Item-specific field names for listings here: the subcategory's own, else its parent's, else a general set. */
    public function specificFields(): array
    {
        return $this->specifics ?: ($this->parent?->specifics ?: ['Brand', 'Color', 'Material']);
    }

    /** Subcategory slugs carry the parent's name, so "Toys" can live under two parents. */
    public function makeSlug(): string
    {
        $parent = $this->parent_id ? static::find($this->parent_id) : null;

        return Str::slug(($parent ? $parent->name . ' ' : '') . $this->name);
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    // Storefront counts should ignore products the admin has deactivated.
    public function activeProducts()
    {
        return $this->hasMany(Product::class)->where('is_active', true);
    }
}
