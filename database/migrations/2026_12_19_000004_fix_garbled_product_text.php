<?php

use App\Models\Product;
use App\Support\Mojibake;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $cols = array_values(array_filter(['name', 'description', 'brand', 'meta_title', 'meta_description', 'shipping_info', 'review_content'], fn ($c) => Schema::hasColumn('products', $c)));

        Product::withoutGlobalScopes()->chunkById(200, function ($products) use ($cols) {
            foreach ($products as $p) {
                $fixed = [];
                foreach ($cols as $c) {
                    $new = Mojibake::fix($p->getRawOriginal($c));
                    if ($new !== $p->getRawOriginal($c)) {
                        $fixed[$c] = $new;
                    }
                }
                if ($fixed) {
                    Product::withoutGlobalScopes()->whereKey($p->id)->toBase()->update($fixed);
                }
            }
        });
    }

    public function down(): void
    {
        // The garbled text is not worth restoring.
    }
};
