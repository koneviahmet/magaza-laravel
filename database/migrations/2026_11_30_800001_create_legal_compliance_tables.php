<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 13 — sürümlü yasal metinler (genişletme), rıza kayıtları, KVKK başvuruları. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_document_versions', function (Blueprint $table): void {
            $table->char('content_hash', 64)->nullable()->after('body_template');
            $table->string('summary_of_changes', 255)->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Yalnızca ekleme yapılır (ispat kaydı) — güncelleme/silme yok.
        Schema::create('consent_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->char('subject_hash', 64)->nullable()->index(); // e-posta veya çerez kimliği özeti
            $table->string('purpose', 40);   // privacy_notice | commercial_email | cookies_analytics | cookies_marketing | ...
            $table->string('action', 12);    // granted | withdrawn | acknowledged
            $table->foreignId('legal_document_version_id')->nullable()->constrained()->nullOnDelete(); // gösterilen metin sürümü
            $table->string('source', 24);    // registration | newsletter | account | cookie_banner | contact | checkout | admin
            $table->char('ip_hash', 64)->nullable();
            $table->string('iys_status', 12)->default('n/a'); // pending | synced | n/a — İYS entegrasyonu için
            $table->timestamp('occurred_at');
            $table->index(['customer_id', 'purpose']);
            $table->index(['purpose', 'occurred_at']);
        });

        Schema::create('data_subject_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('applicant_name', 120);
            $table->string('applicant_email');
            $table->string('applicant_phone', 20)->nullable();
            $table->string('request_type', 24); // info | access | correction | deletion | objection | other
            $table->text('details');
            $table->string('status', 20)->default('received'); // received | in_progress | answered | rejected
            $table->timestamp('due_at');                       // başvurudan itibaren yasal süre (30 gün — teyit)
            $table->timestamp('answered_at')->nullable();
            $table->text('response_summary')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_subject_requests');
        Schema::dropIfExists('consent_records');
        Schema::table('legal_document_versions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn(['content_hash', 'summary_of_changes']);
        });
    }
};
