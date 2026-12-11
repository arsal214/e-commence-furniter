<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 4: furniture delivery services, warranty text, listing views, seller saved replies / email choices / blocked buyers, banned users, admin audit log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->decimal('white_glove_fee', 10, 2)->nullable()->after('shipping_cost_each'); // per unit; null = not offered
            $t->decimal('assembly_fee', 10, 2)->nullable()->after('white_glove_fee');
            $t->boolean('local_pickup')->default(false)->after('assembly_fee');
            $t->string('warranty', 160)->nullable()->after('local_pickup');
            $t->unsignedInteger('views_count')->default(0)->after('warranty');
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->string('service', 120)->nullable()->after('shipping'); // e.g. "White-glove delivery + assembly"
        });
        Schema::table('sellers', function (Blueprint $t) {
            $t->json('saved_replies')->nullable();
            $t->json('email_prefs')->nullable(); // null = every email on
            $t->string('pickup_city', 120)->nullable();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('banned_at')->nullable();
            $t->string('ban_reason', 300)->nullable();
            $t->string('google_id', 64)->nullable()->unique();
        });
        Schema::create('seller_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 200)->nullable();
            $t->timestamps();
            $t->unique(['seller_id', 'user_id']);
        });
        Schema::create('admin_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 60);
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('summary', 300);
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_actions');
        Schema::dropIfExists('seller_blocks');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['banned_at', 'ban_reason', 'google_id']));
        Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn(['saved_replies', 'email_prefs', 'pickup_city']));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('service'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['white_glove_fee', 'assembly_fee', 'local_pickup', 'warranty', 'views_count']));
    }
};
