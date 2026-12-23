<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable();      // ticked "I agree to the Terms and Privacy Policy" when signing up
            $table->string('signup_intent', 10)->nullable();         // 'buyer', or 'seller' if they also want to open a store
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['terms_accepted_at', 'signup_intent']);
        });
    }
};
