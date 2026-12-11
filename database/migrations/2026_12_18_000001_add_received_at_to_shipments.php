<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->timestamp('received_at')->nullable()->after('delivered_at'));
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn('received_at'));
    }
};
