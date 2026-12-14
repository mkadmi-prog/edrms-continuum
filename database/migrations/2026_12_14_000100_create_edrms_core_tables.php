<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EDRMS-Continuum, Phase 1 core tables.
 *
 * Files themselves are stored on disk (storage/app/records); the database
 * keeps only metadata, rules and the audit trail, to stay well below the
 * 100 MB database quota of the hosting plan.
 */
return new class extends Migration
{
    public function up(): void
    {
        // M1 Organisation: organisational units (services / entities).
        Schema::create('org_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_en');
            $table->string('name_fr')->nullable();
            $table->string('name_ar')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('org_units')->restrictOnDelete();
            $table->foreignId('head_user_id')->nullable();
            $table->text('description')->nullable();
            $table->date('dissolved_on')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('job_title')->nullable()->after('name');
            $table->foreignId('org_unit_id')->nullable()->after('job_title')->constrained('org_units')->nullOnDelete();
            $table->unsignedTinyInteger('clearance')->default(1)->after('org_unit_id');
            $table->boolean('is_active')->default(true)->after('clearance');
            $table->string('locale', 5)->default('en')->after('is_active');
            $table->unsignedSmallInteger('failed_logins')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_login_at')->nullable();
        });

        // MoReq2010 model roles.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'user_id']);
        });

        // M2 Classification scheme: function > activity > transaction.
        Schema::create('classification_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('classification_nodes')->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->string('level', 20); // function | activity | transaction
            $table->string('title_en');
            $table->string('title_fr')->nullable();
            $table->string('title_ar')->nullable();
            $table->text('description')->nullable();
            $table->text('scope_note')->nullable();
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->unsignedTinyInteger('confidentiality')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_reason')->nullable();
            $table->timestamps();
        });

        // M12 Document types with their metadata model.
        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_en');
            $table->string('name_fr')->nullable();
            $table->string('name_ar')->nullable();
            $table->text('description')->nullable();
            $table->json('fields')->nullable(); // [{key,label,type,required}]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Aggregations (folders / files).
        Schema::create('folders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('classification_node_id')->constrained()->restrictOnDelete();
            $table->foreignId('org_unit_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('confidentiality')->default(1);
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('opened_on');
            $table->date('closed_on')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // M4 Documents and records.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('identifier', 40)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('folder_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('org_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author')->nullable();
            $table->date('document_date')->nullable();
            $table->string('language', 10)->nullable();
            $table->string('keywords')->nullable();
            $table->unsignedTinyInteger('confidentiality')->default(1);
            $table->json('metadata')->nullable();
            $table->string('status', 20)->default('draft'); // draft | record
            $table->timestamp('declared_at')->nullable();
            $table->foreignId('declared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'org_unit_id']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('original_name');
            $table->string('stored_path');
            $table->string('mime_type')->nullable();
            $table->string('extension', 20)->nullable();
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->boolean('preservation_format')->default(false);
            $table->string('comment')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fixity_checked_at')->nullable();
            $table->boolean('fixity_ok')->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'version']);
        });

        // M9 Audit trail, append-only and hash-chained.
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->dateTime('occurred_at', 6);
            $table->foreignId('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('action', 60);
            $table->string('object_type', 60)->nullable();
            $table->unsignedBigInteger('object_id')->nullable();
            $table->string('object_label')->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->char('previous_hash', 64);
            $table->char('hash', 64)->unique();
            $table->index(['object_type', 'object_id']);
            $table->index('action');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('folders');
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('classification_nodes');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('org_unit_id');
            $table->dropColumn(['job_title', 'clearance', 'is_active', 'locale', 'failed_logins', 'locked_until', 'last_login_at']);
        });
        Schema::dropIfExists('org_units');
    }
};
