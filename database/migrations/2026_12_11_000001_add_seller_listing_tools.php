<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** eBay-style seller tools: condition, item specifics, Best Offer, business policies, vacation mode, shipping labels. */
return new class extends Migration
{
    public function up(): void
    {
        // Named shipping / return policies a seller builds once and attaches to many listings.
        Schema::create('seller_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // shipping | return
            $table->string('name', 80);
            $table->unsignedTinyInteger('handling_days')->nullable();      // shipping
            $table->string('services', 120)->nullable();                   // shipping: "USPS Priority, UPS Ground"
            $table->boolean('accepts_returns')->default(true);             // return
            $table->unsignedSmallInteger('return_window_days')->nullable(); // return
            $table->string('return_shipping_payer', 10)->nullable();       // return: buyer | seller
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['seller_id', 'type']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('condition', 20)->default('new')->after('brand');
            $table->boolean('accepts_offers')->default(false)->after('sale_price');
            $table->decimal('auto_decline_below', 10, 2)->nullable()->after('accepts_offers');
            $table->foreignId('shipping_policy_id')->nullable()->constrained('seller_policies')->nullOnDelete();
            $table->foreignId('return_policy_id')->nullable()->constrained('seller_policies')->nullOnDelete();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->json('specifics')->nullable()->after('description'); // item-specific field names, e.g. ["Brand","Material"]
        });

        Schema::table('sellers', function (Blueprint $table) {
            $table->boolean('vacation_mode')->default(false);
            $table->string('vacation_message', 300)->nullable();
            $table->date('vacation_until')->nullable();
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->unsignedInteger('qty')->default(1);
            $table->string('message', 500)->nullable();
            // pending | accepted | declined | countered | withdrawn | purchased
            $table->string('status', 12)->default('pending')->index();
            $table->decimal('counter_amount', 10, 2)->nullable();
            $table->string('seller_note', 500)->nullable();
            $table->timestamp('expires_at')->nullable(); // pending/countered: reply by; accepted: buy by
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['product_id', 'buyer_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->string('label_url', 500)->nullable();
            $table->decimal('label_cost', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn(['label_url', 'label_cost']));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('offer_id'));
        Schema::dropIfExists('offers');
        Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn(['vacation_mode', 'vacation_message', 'vacation_until']));
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn('specifics'));
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('shipping_policy_id');
            $t->dropConstrainedForeignId('return_policy_id');
            $t->dropColumn(['condition', 'accepts_offers', 'auto_decline_below']);
        });
        Schema::dropIfExists('seller_policies');
    }
};
