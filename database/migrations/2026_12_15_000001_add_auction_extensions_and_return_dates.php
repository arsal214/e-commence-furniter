<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->unsignedSmallInteger('auction_extensions')->default(0));
        Schema::table('disputes', fn (Blueprint $t) => $t->timestamp('returned_at')->nullable()); // when the buyer shipped the return
        // A registry can ship gifts to its owner's saved address, which the gift buyer never sees.
        Schema::table('shopping_lists', fn (Blueprint $t) => $t->foreignId('address_id')->nullable()->constrained('user_addresses')->nullOnDelete());
        Schema::table('orders', fn (Blueprint $t) => $t->unsignedBigInteger('registry_id')->nullable()); // shipped to this registry's owner
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('auction_extensions'));
        Schema::table('disputes', fn (Blueprint $t) => $t->dropColumn('returned_at'));
        Schema::table('shopping_lists', function (Blueprint $t) {
            $t->dropForeign(['address_id']);
            $t->dropColumn('address_id');
        });
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('registry_id'));
    }
};
