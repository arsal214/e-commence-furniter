<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per sign-in: where and on what device, and how it ended. Works with any session driver.
        Schema::create('login_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_hash', 64)->unique(); // sha256 of the session id, never the id itself
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable(); // signed_out | remote
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_recovery_codes')->nullable(); // sha256 of each unused backup code
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_sessions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('two_factor_recovery_codes'));
    }
};
