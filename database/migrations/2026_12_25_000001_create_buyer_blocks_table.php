<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A shopper blocking a store: no messages either way, and the store's items leave their feed.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('buyer_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'seller_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_blocks');
    }
};
