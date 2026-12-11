<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 3: per-listing shipping, gifts + personalization, returns with labels, lists/registries, seller staff, auctions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Shipping the seller charges: first unit, then each extra unit. Null = free.
            $table->decimal('shipping_cost', 10, 2)->nullable();
            $table->decimal('shipping_cost_each', 10, 2)->nullable();
            // Etsy-style personalization: the question asked, and whether an answer is required.
            $table->string('personalization_prompt', 120)->nullable();
            $table->boolean('personalization_required')->default(false);
            // Auctions. listing_type: fixed | auction
            $table->string('listing_type', 10)->default('fixed');
            $table->decimal('start_price', 10, 2)->nullable();
            $table->decimal('reserve_price', 10, 2)->nullable();
            $table->timestamp('auction_ends_at')->nullable()->index();
            $table->timestamp('auction_closed_at')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('shipping', 10, 2)->default(0); // seller shipping charged for this line
            $table->string('personalization', 256)->nullable();
            $table->unsignedBigInteger('shopping_list_id')->nullable()->index(); // bought from this registry
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_gift')->default(false);
            $table->string('gift_message', 300)->nullable();
        });

        // Returns: the seller accepts, the buyer ships it back (with a prepaid label when the seller sends one), the seller refunds on arrival.
        Schema::table('disputes', function (Blueprint $table) {
            $table->string('return_status', 16)->nullable(); // awaiting_return | shipped_back
            $table->string('return_label_url', 500)->nullable();
            $table->decimal('return_label_cost', 10, 2)->nullable();
            $table->string('return_tracking', 80)->nullable();
        });

        // Named lists and gift registries, shareable by link.
        Schema::create('shopping_lists', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 10)->default('list'); // list | registry
            $table->boolean('is_public')->default(false);
            $table->date('event_date')->nullable();
            $table->timestamps();
        });
        Schema::create('shopping_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shopping_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('qty_wanted')->default(1);
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['shopping_list_id', 'product_id']);
        });

        // People who help run a store. role: manager | listings | orders
        Schema::create('seller_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete(); // one store per staff account
            $table->string('role', 10);
            $table->timestamps();
        });

        // Bids carry the bidder's maximum; the visible price is worked out eBay-style (proxy bidding).
        Schema::create('bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('max_amount', 10, 2);
            $table->timestamps();
            $table->index(['product_id', 'max_amount']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bids');
        Schema::dropIfExists('seller_members');
        Schema::dropIfExists('shopping_list_items');
        Schema::dropIfExists('shopping_lists');
        Schema::table('disputes', fn (Blueprint $t) => $t->dropColumn(['return_status', 'return_label_url', 'return_label_cost', 'return_tracking']));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['is_gift', 'gift_message']));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['shipping', 'personalization', 'shopping_list_id']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['shipping_cost', 'shipping_cost_each', 'personalization_prompt', 'personalization_required',
            'listing_type', 'start_price', 'reserve_price', 'auction_ends_at', 'auction_closed_at']));
    }
};
