<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 7: ödeme denemeleri, sağlayıcı etkileşim kaydı, gelen bildirim kutusu (idempotency),
 * iadeler, banka hesapları ve havale bildirimleri. Kart verisi saklanmaz (yalnızca son 4 hane).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 32);
            $table->string('method', 32);
            $table->string('status', 24)->default('created');
            $table->string('reference', 64)->unique();
            $table->string('provider_payment_id', 128)->nullable();
            $table->text('provider_token')->nullable(); // şifreli
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('paid_amount')->nullable();
            $table->unsignedBigInteger('installment_fee')->default(0);
            $table->unsignedBigInteger('refunded_amount')->default(0);
            $table->char('currency', 3);
            $table->unsignedTinyInteger('installment_count')->default(1);
            $table->string('card_association', 32)->nullable();
            $table->string('card_family', 64)->nullable();
            $table->char('card_last_four', 4)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->unsignedBigInteger('succeeded_order_id')->nullable()->unique(); // bir siparişte tek başarılı ödeme
            $table->boolean('is_test')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['gateway', 'provider_payment_id']);
        });

        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24);
            $table->string('status', 16);
            $table->unsignedBigInteger('amount')->nullable();
            $table->json('request_payload')->nullable();  // maskelenmiş
            $table->json('response_payload')->nullable(); // maskelenmiş
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_message', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payment_callbacks', function (Blueprint $table): void {
            $table->id();
            $table->string('gateway', 32);
            $table->char('idempotency_key', 64);
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 24);
            $table->text('payload')->nullable(); // şifreli, maskelenmiş
            $table->boolean('signature_valid')->default(false);
            $table->string('processing_status', 16)->default('received');
            $table->string('result_note', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'idempotency_key']);
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('type', 16);
            $table->string('status', 16)->default('pending');
            $table->string('reason', 500);
            $table->json('items')->nullable();
            $table->string('provider_refund_id', 128)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('bank_name', 100);
            $table->string('account_holder', 200);
            $table->string('iban', 34);
            $table->string('branch', 100)->nullable();
            $table->char('currency', 3)->default('TRY');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('bank_transfer_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_name', 200);
            $table->unsignedBigInteger('amount');
            $table->date('transferred_at');
            $table->string('note', 500)->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['bank_transfer_notices', 'bank_accounts', 'refunds', 'payment_callbacks', 'payment_transactions', 'payments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
