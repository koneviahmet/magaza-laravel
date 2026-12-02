<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 6: müşteriler (K-012, Faz 9 genişletir), iller, sepet, checkout, kargo ve sipariş snapshot tabloları.
 * Para kolonları kuruş; sipariş satırları sipariş anındaki bilgiyi kopyalar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('email')->unique();
            $table->string('phone', 20)->nullable();
            $table->string('password')->nullable(); // Faz 9: kayıt/giriş
            $table->rememberToken();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('provinces', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary(); // plaka kodu
            $table->string('name', 64);
            $table->string('region', 32);
        });

        Schema::create('shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('carrier', 32)->nullable();
            $table->string('calculator', 32);
            $table->json('config');
            $table->unsignedBigInteger('free_over_amount')->nullable();
            $table->unsignedTinyInteger('vat_rate')->default(20);
            $table->json('allowed_province_ids')->nullable();
            $table->unsignedBigInteger('min_order_amount')->nullable();
            $table->unsignedBigInteger('max_order_amount')->nullable();
            $table->boolean('supports_cod')->default(true);
            $table->unsignedTinyInteger('estimated_days_min')->nullable();
            $table->unsignedTinyInteger('estimated_days_max')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->ulid('checkout_session_id')->unique();
            $table->char('access_token_hash', 64);
            $table->string('status', 24);
            $table->string('payment_status', 24)->index();
            $table->string('payment_method', 32)->nullable();
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('discount_total')->default(0);
            $table->unsignedBigInteger('shipping_total');
            $table->unsignedBigInteger('payment_fee_total')->default(0);
            $table->unsignedBigInteger('gift_wrap_total')->default(0);
            $table->unsignedBigInteger('vat_total');
            $table->unsignedBigInteger('grand_total');
            $table->json('vat_breakdown');
            $table->boolean('prices_include_vat');
            $table->string('email');
            $table->string('phone', 20);
            $table->string('customer_name', 160);
            $table->string('customer_note', 500)->nullable();
            $table->boolean('gift_wrap')->default(false);
            $table->string('gift_message', 300)->nullable();
            $table->foreignId('shipping_method_id')->nullable()->constrained()->nullOnDelete();
            $table->json('shipping_method_snapshot');
            $table->string('locale', 8);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('reserved_until')->nullable()->index();
            $table->timestamp('placed_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['customer_id', 'created_at']);
            $table->index('email');
        });

        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('active');
            $table->char('currency', 3);
            $table->string('email')->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->string('coupon_code', 64)->nullable();
            $table->timestamp('last_activity_at');
            $table->timestamp('abandoned_at')->nullable();
            $table->foreignId('converted_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'last_activity_at']);
            $table->index(['customer_id', 'status']);
        });

        Schema::create('cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('unit_price_seen'); // yalnızca "fiyat değişti" uyarısı; hesapta kullanılmaz
            $table->timestamps();
            $table->unique(['cart_id', 'product_variant_id']);
        });

        Schema::create('checkout_sessions', function (Blueprint $table): void {
            $table->ulid('id')->primary(); // idempotency anahtarı
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->text('shipping_address')->nullable(); // şifreli (encrypted:array)
            $table->text('billing_address')->nullable(); // şifreli
            $table->foreignId('shipping_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payment_method', 32)->nullable();
            $table->boolean('gift_wrap')->default(false);
            $table->string('gift_message', 300)->nullable();
            $table->string('customer_note', 500)->nullable();
            $table->char('quote_hash', 64)->nullable();
            $table->string('step', 16)->default('address');
            $table->foreignId('order_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 64);
            $table->string('name');
            $table->string('variant_label')->nullable();
            $table->json('options')->nullable();
            $table->string('image_url')->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_list_price')->nullable();
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('line_total');
            $table->unsignedTinyInteger('vat_rate');
            $table->unsignedBigInteger('vat_amount');
            $table->unsignedInteger('weight_grams')->nullable();
            $table->unsignedSmallInteger('refunded_quantity')->default(0);
            $table->timestamps();
        });

        Schema::create('order_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 20);
            $table->unsignedTinyInteger('province_id')->nullable(); // FK yok: snapshot
            $table->string('province_name', 64);
            $table->string('district_name', 64);
            $table->string('neighbourhood_name', 128)->nullable();
            $table->string('address_line', 500);
            $table->string('postal_code', 5)->nullable();
            $table->string('billing_type', 16)->nullable();
            $table->text('identity_number')->nullable(); // şifreli
            $table->string('company_name', 200)->nullable();
            $table->string('tax_number', 11)->nullable();
            $table->string('tax_office', 100)->nullable();
            $table->boolean('is_e_invoice_payer')->default(false);
            $table->timestamps();
            $table->unique(['order_id', 'type']);
        });

        Schema::create('legal_document_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 32);
            $table->string('locale', 8);
            $table->unsignedInteger('version');
            $table->string('title');
            $table->longText('body_template');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['type', 'locale', 'version']);
        });

        Schema::create('order_agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->foreignId('legal_document_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->longText('content_html');
            $table->char('content_hash', 64);
            $table->timestamp('accepted_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'type']);
        });

        Schema::create('order_number_sequences', function (Blueprint $table): void {
            $table->string('prefix', 16);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_value')->default(0);
            $table->primary(['prefix', 'year']);
        });

        Schema::create('order_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'created_at']);
        });

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->string('status', 16)->default('active');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['order_id', 'product_variant_id']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        foreach (['stock_reservations', 'order_status_histories', 'order_number_sequences', 'order_agreements', 'legal_document_versions',
            'order_addresses', 'order_items', 'checkout_sessions', 'cart_items', 'carts', 'orders', 'shipping_methods', 'provinces', 'customers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
