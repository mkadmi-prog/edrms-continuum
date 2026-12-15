<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: incoming and outgoing mail register (M5) and approval workflows (M6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_items', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 3); // in | out
            $table->string('number', 30)->nullable()->unique(); // IN-2026-00001, given at registration
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedInteger('serial')->nullable();
            $table->string('status', 12); // in: registered, assigned, in_progress, answered, closed | out: pending, sent, cancelled
            $table->dateTime('registered_at')->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 12)->default('post'); // post, email, hand, fax, portal, internal
            $table->string('correspondent');
            $table->string('correspondent_reference', 80)->nullable();
            $table->date('letter_date')->nullable();
            $table->date('received_on')->nullable();
            $table->date('sent_on')->nullable();
            $table->string('subject');
            $table->text('summary')->nullable();
            $table->unsignedTinyInteger('confidentiality')->default(1);
            $table->string('priority', 12)->default('normal'); // normal, urgent, very_urgent
            $table->date('due_on')->nullable();
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('classification_node_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('folder_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reply_to_id')->nullable()->constrained('mail_items')->nullOnDelete();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('attachment_mime', 120)->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
            $table->char('attachment_sha256', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->string('closing_note')->nullable();
            $table->timestamps();
            $table->index(['direction', 'status']);
            $table->index('due_on');
        });

        Schema::create('mail_routings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('instruction', 12); // action, reply, information, opinion
            $table->string('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_en');
            $table->string('name_fr')->nullable();
            $table->string('name_ar')->nullable();
            $table->text('description')->nullable();
            $table->json('steps');
            $table->boolean('declare_on_completion')->default(false);
            $table->boolean('outgoing_on_completion')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('workflow_instances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_template_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mail_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('running'); // running, approved, rejected, cancelled
            $table->unsignedTinyInteger('current_step')->default(0);
            $table->string('comment')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_instance_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step');
            $table->string('name');
            $table->string('action', 12)->default('approve'); // review, approve, sign
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignee_role', 30)->nullable();
            $table->foreignId('assignee_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->string('status', 12)->default('pending'); // pending, approved, rejected, cancelled
            $table->string('comment')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamps();
            $table->index(['status', 'assignee_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_tasks');
        Schema::dropIfExists('workflow_instances');
        Schema::dropIfExists('workflow_templates');
        Schema::dropIfExists('mail_routings');
        Schema::dropIfExists('mail_items');
    }
};
