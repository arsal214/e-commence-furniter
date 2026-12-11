<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 1 buyer/seller features: Q&A, seller feedback, review photos + helpful votes, volume pricing, low-stock alerts. */
return new class extends Migration
{
    public function up(): void
    {
        // Public questions on a listing, answered by its seller.
        Schema::create('product_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('question', 500);
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->boolean('is_hidden')->default(false); // seller or staff hid it
            $table->timestamps();
            $table->index(['product_id', 'answered_at']);
        });

        // A buyer's rating of the seller for one order (eBay-style feedback), separate from product reviews.
        Schema::create('seller_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating'); // 1-5
            $table->string('comment', 500)->nullable();
            $table->string('seller_reply', 500)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'seller_id']);
        });

        Schema::table('product_reviews', function (Blueprint $table) {
            $table->json('photos')->nullable();
            $table->unsignedInteger('helpful_count')->default(0);
        });

        Schema::create('review_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained('product_reviews')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['review_id', 'user_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->json('volume_tiers')->nullable(); // [{"qty":2,"percent":5}, ...]
        });

        Schema::table('sellers', function (Blueprint $table) {
            $table->unsignedSmallInteger('low_stock_at')->default(3);
            $table->timestamp('low_stock_mailed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn(['low_stock_at', 'low_stock_mailed_at']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('volume_tiers'));
        Schema::dropIfExists('review_votes');
        Schema::table('product_reviews', fn (Blueprint $t) => $t->dropColumn(['photos', 'helpful_count']));
        Schema::dropIfExists('seller_feedback');
        Schema::dropIfExists('product_questions');
    }
};
