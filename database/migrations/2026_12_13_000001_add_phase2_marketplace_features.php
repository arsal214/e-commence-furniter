<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 2: saved searches, watchlist alerts, store sections, seller offers to watchers, scheduled listings, partial refunds. */
return new class extends Migration
{
    public function up(): void
    {
        // A shopper's saved search; new matching listings are emailed daily.
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('path', 191);     // shop | search | deals | category/{slug}
            $table->json('params')->nullable(); // q, min, max, condition, spec, ...
            $table->boolean('email_alerts')->default(true);
            $table->unsignedBigInteger('last_seen_id')->default(0); // highest product id already sent
            $table->timestamps();
        });

        // What the shopper last heard about, so each drop / restock is told once.
        Schema::table('wishlists', function (Blueprint $table) {
            $table->decimal('alert_price', 10, 2)->nullable();
            $table->boolean('alert_out')->default(false);
        });

        // Sections a seller sorts their store into (eBay "store categories").
        Schema::create('store_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('store_section_id')->nullable()->constrained('store_sections')->nullOnDelete();
            $table->timestamp('starts_at')->nullable()->index(); // scheduled listing: hidden until then
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->boolean('from_seller')->default(false); // seller sent it to a watcher
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->decimal('refunded_amount', 10, 2)->default(0); // partial refunds so far
        });
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn('refunded_amount'));
        Schema::table('offers', fn (Blueprint $t) => $t->dropColumn('from_seller'));
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('store_section_id');
            $t->dropColumn('starts_at');
        });
        Schema::dropIfExists('store_sections');
        Schema::table('wishlists', fn (Blueprint $t) => $t->dropColumn(['alert_price', 'alert_out']));
        Schema::dropIfExists('saved_searches');
    }
};
