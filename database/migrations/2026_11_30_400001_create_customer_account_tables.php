<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 9 — müşteri hesabı: durum alanları, şifre sıfırlama, adres defteri, favoriler, silme talepleri. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->string('status', 24)->default('active')->index()->after('email_verified_at');
            $table->timestamp('marketing_opt_in_at')->nullable()->after('status');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamp('anonymized_at')->nullable();
        });

        Schema::create('customer_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('customer_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40)->nullable();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 20);
            $table->unsignedTinyInteger('province_id');
            $table->foreign('province_id')->references('id')->on('provinces');
            $table->string('district', 64);
            $table->string('neighbourhood', 128)->nullable();
            $table->string('address_line', 500);
            $table->string('postal_code', 5)->nullable();
            $table->string('billing_type', 16)->default('individual');
            $table->text('identity_number')->nullable(); // şifreli
            $table->string('company_name', 200)->nullable();
            $table->string('tax_office', 100)->nullable();
            $table->string('tax_number', 11)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['customer_id', 'is_default']);
        });

        Schema::create('wishlist_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['customer_id', 'product_id']);
        });

        Schema::create('customer_deletion_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('customer_ref')->index(); // anonimleştirmeden sonra da denetim için kalır
            $table->timestamp('requested_at');
            $table->timestamp('scheduled_for');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
        });

        Schema::table('product_reviews', function (Blueprint $table): void {
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_reviews', fn (Blueprint $table) => $table->dropForeign(['customer_id']));
        Schema::dropIfExists('customer_deletion_requests');
        Schema::dropIfExists('wishlist_items');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['uuid', 'status', 'marketing_opt_in_at', 'last_login_at', 'deletion_requested_at', 'anonymized_at']);
        });
    }
};
