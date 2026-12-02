<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 8: sipariş zaman damgaları, notlar, kargo gönderileri, iade/değişim talepleri. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('confirmed_at')->nullable()->after('placed_at');
            $table->timestamp('shipped_at')->nullable()->after('paid_at');
            $table->timestamp('delivered_at')->nullable()->after('shipped_at');
            $table->string('cancel_reason', 32)->nullable()->after('cancelled_at');
            $table->timestamp('return_window_ends_at')->nullable()->after('delivered_at');
            $table->index(['status', 'payment_status']);
            $table->index('placed_at');
        });

        Schema::create('order_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->boolean('is_customer_visible')->default(false);
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });

        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('carrier', 32);
            $table->string('carrier_name', 100)->nullable();
            $table->string('tracking_number', 64)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->string('status', 16)->default('shipped');
            $table->unsignedInteger('weight_grams')->nullable();
            $table->unsignedBigInteger('shipping_cost')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['carrier', 'tracking_number']);
        });

        Schema::create('shipment_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unique(['shipment_id', 'order_item_id']);
        });

        Schema::create('return_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16)->default('refund');
            $table->string('status', 16)->default('requested');
            $table->string('reason', 32);
            $table->string('customer_note', 1000)->nullable();
            $table->string('admin_note', 1000)->nullable();
            $table->string('return_code', 64)->nullable();
            $table->unsignedBigInteger('refund_amount')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('return_request_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('return_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->string('condition', 16)->nullable();
            $table->boolean('restock')->default(false);
            $table->unique(['return_request_id', 'order_item_id']);
        });
    }

    public function down(): void
    {
        foreach (['return_request_items', 'return_requests', 'shipment_items', 'shipments', 'order_notes'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['status', 'payment_status']);
            $table->dropIndex(['placed_at']);
            $table->dropColumn(['confirmed_at', 'shipped_at', 'delivered_at', 'cancel_reason', 'return_window_ends_at']);
        });
    }
};
