<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->text('pix_payload')->nullable()->after('checkout_url');
            $table->mediumText('pix_qr_image')->nullable()->after('pix_payload');
            $table->timestamp('synced_at', 3)->nullable()->after('processed_at');
            $table->unique('order_id', 'payments_one_per_order');
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('event_id', 120);
            $table->string('external_reference', 120)->nullable();
            $table->string('type', 60);
            $table->text('sanitized_payload');
            $table->timestamp('received_at')->useCurrent();
            $table->unique(['provider', 'event_id']);
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('source', 30);
            $table->timestamp('created_at', 3)->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('payment_events');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_one_per_order');
            $table->dropColumn(['pix_payload', 'pix_qr_image', 'synced_at']);
        });
    }
};
