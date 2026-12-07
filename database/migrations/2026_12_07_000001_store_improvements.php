<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path', 160)->nullable()->after('description');
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('cause', 60);
            $table->text('description')->nullable();
            $table->string('image_path', 160)->nullable();
            $table->string('asaas_wallet_id', 60)->nullable();
            $table->unsignedBigInteger('goal_cents')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('type', 20)->default('compra')->after('public_id');
            $table->foreignId('organization_id')->nullable()->after('type')->constrained('organizations');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('amount_cents')->nullable()->after('method');
            $table->string('provider_status', 40)->nullable()->after('status');
            $table->string('status_detail', 160)->nullable()->after('provider_status');
            $table->string('split_wallet_id', 60)->nullable()->after('pix_qr_image');
            $table->date('due_date')->nullable()->after('split_wallet_id');
            $table->timestamp('paid_at')->nullable()->after('processed_at');
        });

        Schema::table('payment_events', function (Blueprint $table) {
            $table->string('result', 30)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('payment_events', fn (Blueprint $table) => $table->dropColumn('result'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn([
            'amount_cents', 'provider_status', 'status_detail', 'split_wallet_id', 'due_date', 'paid_at',
        ]));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn('type');
        });
        Schema::dropIfExists('organizations');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('image_path'));
    }
};
