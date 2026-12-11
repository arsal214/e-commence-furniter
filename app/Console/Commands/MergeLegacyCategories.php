<?php

namespace App\Console\Commands;

use App\Models\Category;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Folds the store's original flat categories into the marketplace tree. Safe to run again: a category already merged is gone,
 * and one already nested has its parent. Old merged URLs keep working through Category::MERGED (301 redirects).
 */
class MergeLegacyCategories extends Command
{
    protected $signature = 'categories:merge-legacy';

    protected $description = 'Merge the original categories into the marketplace category tree';

    /** Old categories with no match in the tree become subcategories of this parent; slug, image and SEO text stay. */
    public const NEST = [
        'cushions' => 'home-kitchen',
        'head-massagers' => 'beauty-health',
        'electric-scooters' => 'sports-outdoors',
        'digital-body-weight-scales' => 'health-household',
        'gifts' => 'party-supplies',
    ];

    public function handle(): int
    {
        (new MarketplaceCategorySeeder)->run(); // the tree must exist first

        DB::transaction(function () {
            foreach (Category::MERGED as $old => $new) {
                $from = Category::where('slug', $old)->first();
                $to = Category::where('slug', $new)->first();
                if (! $from || ! $to) {
                    $from && $this->warn("Skipped {$old}: {$new} is missing.");
                    continue;
                }
                $moved = $from->products()->update(['category_id' => $to->id]);
                // The new category inherits the photo and SEO text when it has none of its own.
                $to->update(collect(['image', 'description', 'meta_title', 'meta_description'])
                    ->filter(fn ($f) => ! $to->$f && $from->$f)->mapWithKeys(fn ($f) => [$f => $from->$f])->all());
                Category::where('parent_id', $from->id)->update(['parent_id' => $to->parent_id ?? $to->id]);
                DB::table('channel_connections')->where('default_category_id', $from->id)->update(['default_category_id' => $to->id]);
                $from->delete();
                $this->line("{$from->name} → {$to->name} ({$moved} products)");
            }

            foreach (self::NEST as $slug => $parentSlug) {
                $cat = Category::where('slug', $slug)->whereNull('parent_id')->first();
                $parent = Category::where('slug', $parentSlug)->first();
                if ($cat && $parent && ! $cat->children()->exists()) {
                    // A query update skips the model hook that would rename the slug, so the URL and its SEO copy stay.
                    Category::whereKey($cat->id)->update(['parent_id' => $parent->id]);
                    $this->line("{$cat->name} → under {$parent->name}");
                }
            }
        });

        Category::forgetNavigation();
        $this->info('Done.');

        return self::SUCCESS;
    }
}
