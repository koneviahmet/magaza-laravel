<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 10 — kampanyalar, kuponlar, kullanım kayıtları ve siparişteki indirim kopyaları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);                // panel adı
            $table->string('label', 120);               // sepette görünen ad
            $table->text('description')->nullable();    // kampanya koşulları metni (müşteriye)
            $table->string('type', 16)->index();        // automatic | coupon
            $table->string('action_type', 32);
            $table->json('action_config');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_exclusive')->default(false);
            $table->json('product_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->json('brand_ids')->nullable();
            $table->boolean('exclude_sale_items')->default(false);
            $table->unsignedBigInteger('min_subtotal')->nullable();
            $table->unsignedInteger('min_quantity')->nullable();
            $table->boolean('first_order_only')->default(false);
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_limit_per_customer')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'type', 'starts_at', 'ends_at']);
        });

        Schema::create('coupons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('batch', 40)->nullable()->index();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // kişiye özel
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('promotion_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->char('email_hash', 64)->index();  // misafir başına limit için
            $table->unsignedBigInteger('amount');
            $table->string('status', 16)->default('active'); // active | released
            $table->timestamps();
            $table->unique(['order_id', 'promotion_id']);
            $table->index(['promotion_id', 'status']);
        });

        Schema::create('order_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 32)->nullable();
            $table->string('label', 120);
            $table->string('target', 16); // line | shipping
            $table->unsignedBigInteger('amount');
            $table->timestamp('created_at')->nullable();
        });

        // carts.coupon_code Faz 6'da eklendi.
    }

    public function down(): void
    {
        Schema::dropIfExists('order_adjustments');
        Schema::dropIfExists('promotion_redemptions');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('promotions');
    }
};
