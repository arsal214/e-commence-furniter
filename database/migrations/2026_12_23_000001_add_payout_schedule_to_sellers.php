<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', fn (Blueprint $t) => $t->string('payout_schedule', 10)->default('daily'));
    }

    public function down(): void
    {
        Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn('payout_schedule'));
    }
};
