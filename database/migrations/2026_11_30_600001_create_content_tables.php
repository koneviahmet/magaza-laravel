<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 11 — içerik (sayfa, blog, menü), yönlendirmeler, bülten ve iletişim mesajları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->json('title');
            $table->string('slug', 120)->unique();       // yalnızca Türkçe (K-018)
            $table->json('body')->nullable();            // temizlenmiş HTML
            $table->string('template', 24)->default('default'); // default | contact
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('is_system')->default(false); // silinemez (yasal sayfalar — Faz 13)
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('post_categories', function (Blueprint $table): void {
            $table->id();
            $table->json('name');
            $table->string('slug', 120)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('title');
            $table->string('slug', 160)->unique();
            $table->json('excerpt')->nullable();
            $table->json('body')->nullable();
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            $table->unsignedSmallInteger('reading_minutes')->default(1);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable()->index(); // null = taslak; gelecek tarih = zamanlanmış
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('menus', function (Blueprint $table): void {
            $table->id();
            $table->string('location', 24)->unique(); // header | footer
            $table->string('name', 80);
            $table->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->json('label');
            $table->string('link_type', 16); // url | page | category | post | route
            $table->unsignedBigInteger('linkable_id')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('route_name', 64)->nullable();
            $table->boolean('open_in_new_tab')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('source_path', 500)->unique();
            $table->string('target', 500)->nullable(); // 410'da boş
            $table->unsignedSmallInteger('status_code')->default(301); // 301 | 302 | 410
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_automatic')->default(false); // slug değişikliğinden
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 24)->default('footer');
            $table->string('status', 16)->default('pending'); // pending | confirmed | unsubscribed
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('contact_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->string('subject', 160);
            $table->text('message');
            $table->string('order_number', 32)->nullable();
            $table->string('status', 16)->default('new')->index(); // new | read | replied | spam
            $table->char('ip_hash', 64)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['contact_messages', 'newsletter_subscribers', 'redirects', 'menu_items', 'menus', 'posts', 'post_categories', 'pages'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
