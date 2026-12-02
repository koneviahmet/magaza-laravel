<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 12 — gönderim kaydı (alıcı maskeli), stok alarmları, terk edilmiş sepet hatırlatması. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 48)->index();
            $table->string('channel', 16);
            $table->string('recipient_masked', 64)->nullable(); // düz adres SAKLANMAZ
            $table->nullableMorphs('related');
            $table->string('status', 16); // sent | failed | skipped
            $table->string('provider_message_id', 64)->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('stock_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->timestamp('confirmed_at')->nullable(); // misafirde onay bağlantısıyla
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['product_variant_id', 'email']);
            $table->index(['product_variant_id', 'notified_at']);
        });

        Schema::table('carts', function (Blueprint $table): void {
            $table->timestamp('reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('carts', fn (Blueprint $table) => $table->dropColumn('reminded_at'));
        Schema::dropIfExists('stock_alerts');
        Schema::dropIfExists('notification_logs');
    }
};
