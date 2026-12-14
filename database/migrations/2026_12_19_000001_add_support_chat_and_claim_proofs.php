<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A conversation with no store is a user's chat with Peyton Ghalib.
        Schema::table('conversations', fn (Blueprint $t) => $t->unsignedBigInteger('seller_id')->nullable()->change());
        Schema::table('delivery_proofs', function (Blueprint $t) {
            $t->foreignId('seller_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dispute_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_proofs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('seller_id');
            $t->dropConstrainedForeignId('dispute_id');
        });
    }
};
