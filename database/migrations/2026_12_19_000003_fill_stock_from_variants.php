<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Listings saved before this had a stock of 0 next to options that had stock. */
    public function up(): void
    {
        Product::has('variants')->chunkById(200, fn ($products) => $products->each->syncStockFromVariants());
    }

    public function down(): void {}
};
