<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Kalnoy\Nestedset\NestedSet;

/**
 * Katalog şeması (Faz 4). Para kolonları kuruş (unsigned big int).
 * Çevrilebilir metinler JSON; slug yalnızca varsayılan dilde ve benzersiz (K-018).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            NestedSet::columns($table);
            $table->json('name');
            $table->string('slug', 160)->unique();
            $table->json('description')->nullable();
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('show_in_menu')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('brands', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->json('description')->nullable();
            $table->string('website')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('position')->default(0);
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attributes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->json('name');
            $table->string('type', 20);
            $table->string('unit', 16)->nullable();
            $table->boolean('is_filterable')->default(false)->index();
            $table->boolean('is_variant_option')->default(false);
            $table->boolean('is_visible_on_product')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attribute_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attribute_id')->constrained()->cascadeOnDelete();
            $table->json('value');
            $table->string('slug', 100);
            $table->string('swatch', 7)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['attribute_id', 'slug']);
        });

        Schema::create('category_attribute', function (Blueprint $table): void {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['category_id', 'attribute_id']);
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->json('name');
            $table->string('slug', 191)->unique();
            $table->json('short_description')->nullable();
            $table->json('description')->nullable();
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('primary_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->boolean('has_variants')->default(false);
            $table->unsignedTinyInteger('vat_rate');
            $table->boolean('is_featured')->default(false)->index();
            $table->string('video_url')->nullable();
            // Türetilmiş alanlar: yalnızca RefreshProductAggregatesAction yazar.
            $table->unsignedBigInteger('min_price')->nullable()->index();
            $table->unsignedBigInteger('max_price')->nullable();
            $table->boolean('in_stock')->default(false)->index();
            $table->unsignedSmallInteger('rating_average')->nullable(); // ×100
            $table->unsignedInteger('reviews_count')->default(0);
            $table->text('search_text')->nullable();
            $table->integer('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE products ADD FULLTEXT products_search_text_fulltext (search_text)');
        }

        Schema::create('category_product', function (Blueprint $table): void {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('position')->default(0);
            $table->primary(['category_id', 'product_id']);
            $table->index('product_id');
        });

        Schema::create('product_attribute_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_value_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('value_number', 12, 3)->nullable();
            $table->json('value_text')->nullable();
            $table->boolean('value_boolean')->nullable();
            $table->unique(['product_id', 'attribute_id', 'attribute_value_id'], 'pav_unique');
            $table->index(['attribute_id', 'attribute_value_id'], 'pav_filter');
            $table->index(['attribute_id', 'value_number'], 'pav_number');
        });

        Schema::create('product_option_attributes', function (Blueprint $table): void {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['product_id', 'attribute_id']);
        });

        Schema::create('product_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('barcode', 64)->nullable()->index();
            $table->string('option_signature', 191);
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('sale_price')->nullable();
            $table->timestamp('sale_starts_at')->nullable();
            $table->timestamp('sale_ends_at')->nullable();
            $table->unsignedBigInteger('cost_price')->nullable();
            $table->boolean('track_stock')->default(true);
            $table->integer('stock_quantity')->default(0)->index(); // yalnızca RecordStockMovementAction yazar
            $table->boolean('allow_backorder')->default(false);
            $table->date('backorder_available_at')->nullable();
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->unsignedInteger('weight_grams')->nullable();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['product_id', 'option_signature']);
        });

        Schema::create('product_variant_attribute_value', function (Blueprint $table): void {
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $table->foreignId('attribute_value_id')->constrained()->restrictOnDelete();
            $table->primary(['product_variant_id', 'attribute_id']);
            $table->index('attribute_value_id');
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->index();
            $table->integer('quantity');
            $table->integer('quantity_after');
            $table->string('reason')->nullable();
            $table->nullableMorphs('reference');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_variant_id', 'created_at']);
        });

        Schema::create('variant_price_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('sale_price')->nullable();
            $table->unsignedBigInteger('effective_price');
            $table->timestamp('effective_from');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['product_variant_id', 'effective_from']);
        });

        Schema::create('product_relations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_product_id')->constrained('products')->cascadeOnDelete();
            $table->string('type', 16);
            $table->unsignedInteger('position')->default(0);
            $table->unique(['product_id', 'related_product_id', 'type']);
        });

        Schema::create('badges', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->json('name');
            $table->string('color', 7)->default('#7a4b2a');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('badge_product', function (Blueprint $table): void {
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->primary(['badge_id', 'product_id']);
        });

        Schema::create('product_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable()->index(); // FK Faz 9'da (customers)
            $table->string('author_name', 80);
            $table->string('author_email')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body');
            $table->string('locale', 5)->default('tr');
            $table->string('status', 16)->default('pending')->index();
            $table->boolean('is_verified_purchase')->default(false);
            $table->text('reply')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach ([
            'product_reviews', 'badge_product', 'badges', 'product_relations', 'variant_price_history',
            'stock_movements', 'product_variant_attribute_value', 'product_variants', 'product_option_attributes',
            'product_attribute_values', 'category_product', 'products', 'category_attribute', 'attribute_values',
            'attributes', 'brands', 'categories',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
