<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The paid seller plan is gone, so applicants waiting on that step move to the next one. Promoted
// listings changed from a per-click bill to extra commission, so every seller has to switch it on again.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sellers')->where('onboarding_step', 'plan')->update(['onboarding_step' => 'business']);
        DB::table('sellers')->update(['ads_active' => false]);
    }

    public function down(): void {}
};
