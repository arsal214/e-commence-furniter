<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A seller's eBay / Amazon account linked to their store, and which of our listings mirror which of theirs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10); // ebay | amazon
            $table->text('access_token')->nullable();  // encrypted
            $table->text('refresh_token');             // encrypted
            $table->timestamp('token_expires_at')->nullable();
            $table->string('account_ref', 64)->nullable(); // Amazon selling partner id
            $table->foreignId('default_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->boolean('sync_stock')->default(true);
            $table->string('pending_report', 64)->nullable(); // Amazon import report being prepared
            $table->timestamp('imported_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->unique(['seller_id', 'channel']);
        });

        Schema::create('channel_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 64); // eBay ItemID / Amazon seller SKU
            $table->integer('last_qty')->nullable(); // the quantity the channel had after our last sync
            $table->boolean('exported')->default(false); // we created it on the channel (vs imported from it): only these are ended for the seller
            $table->timestamps();
            $table->unique(['channel_connection_id', 'external_id']);
            $table->unique(['channel_connection_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_listings');
        Schema::dropIfExists('channel_connections');
    }
};
