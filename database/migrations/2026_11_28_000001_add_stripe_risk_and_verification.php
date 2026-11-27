<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What Stripe tells us about a payment's risk: chargebacks, early fraud warnings, Radar reviews.
        Schema::create('risk_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                              // chargeback | fraud_warning | review
            $table->string('stripe_id')->unique();
            $table->string('status', 10)->default('open')->index();  // open (holds payout) | won | lost | cleared
            $table->string('reason', 60)->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamp('due_by')->nullable();
            $table->timestamp('evidence_submitted_at')->nullable();
            $table->text('note')->nullable();
            $table->boolean('livemode')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::table('seller_documents', function (Blueprint $table) {
            $table->string('stripe_file_id')->nullable();
        });

        Schema::table('sellers', function (Blueprint $table) {
            $table->boolean('stripe_payouts_enabled')->default(false);
            $table->text('stripe_requirements')->nullable();
            $table->string('identity_session_id')->nullable()->index();
            $table->string('identity_status', 20)->nullable();   // requires_input | processing | verified | canceled
            $table->string('identity_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropIndex(['identity_session_id']);
            $table->dropColumn(['stripe_payouts_enabled', 'stripe_requirements', 'identity_session_id', 'identity_status', 'identity_error']);
        });
        Schema::table('seller_documents', function (Blueprint $table) {
            $table->dropColumn('stripe_file_id');
        });
        Schema::dropIfExists('risk_cases');
    }
};
