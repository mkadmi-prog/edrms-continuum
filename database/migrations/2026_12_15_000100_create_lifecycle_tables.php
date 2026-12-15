<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: open classification (any depth, named levels, common/specific
 * origin), retention schedule, legal holds and disposition.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Named levels of the classification scheme (e.g. the five NRAA levels).
        Schema::create('classification_levels', function (Blueprint $table) {
            $table->unsignedTinyInteger('depth')->primary();
            $table->string('name_en');
            $table->string('name_fr')->nullable();
            $table->string('name_ar')->nullable();
            $table->boolean('accepts_folders')->default(false);
            $table->timestamps();
        });

        Schema::table('classification_nodes', function (Blueprint $table) {
            $table->unsignedTinyInteger('depth')->default(1)->after('code');
            $table->string('origin', 10)->default('specific')->after('depth'); // common | specific
            $table->string('title_en')->nullable()->change();
        });
        DB::table('classification_nodes')->where('level', 'activity')->update(['depth' => 2]);
        DB::table('classification_nodes')->where('level', 'transaction')->update(['depth' => 3]);
        Schema::table('classification_nodes', function (Blueprint $table) {
            $table->dropColumn('level');
        });

        // Retention rules: one rule per heading; folders inherit the nearest rule.
        Schema::create('retention_rules', function (Blueprint $table) {
            $table->id();
            $table->string('rule_number', 20)->nullable()->unique();
            $table->foreignId('classification_node_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('origin', 10)->default('specific');
            $table->string('responsible_unit')->nullable();
            $table->foreignId('org_unit_id')->nullable()->constrained('org_units')->nullOnDelete();
            $table->boolean('primary_copy')->default(true);
            $table->boolean('secondary_copy')->default(false);
            $table->unsignedSmallInteger('active_years')->nullable();
            $table->string('active_trigger', 10)->default('closure'); // closure | event
            $table->string('active_event')->nullable();
            $table->unsignedSmallInteger('semi_active_years')->nullable();
            $table->string('semi_active_event')->nullable();
            $table->string('final_disposition', 12); // permanent | review | destroy
            $table->text('notes')->nullable();
            $table->string('legal_basis')->nullable();
            $table->string('source')->nullable();
            $table->timestamps();
        });

        Schema::table('folders', function (Blueprint $table) {
            $table->date('trigger_event_on')->nullable()->after('closed_by');
            $table->date('active_until')->nullable()->after('trigger_event_on');
            $table->date('disposition_due_on')->nullable()->after('active_until');
            $table->string('disposition_action', 12)->nullable()->after('disposition_due_on'); // permanent | review | destroy
            $table->string('disposition_status', 12)->nullable()->after('disposition_action'); // destroyed | transferred
            $table->timestamp('disposed_at')->nullable()->after('disposition_status');
            $table->unsignedBigInteger('disposition_batch_id')->nullable()->after('disposed_at');
            $table->index('disposition_due_on');
        });

        Schema::table('document_versions', function (Blueprint $table) {
            $table->timestamp('destroyed_at')->nullable();
        });

        Schema::create('legal_holds', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->string('title');
            $table->text('reason');
            $table->foreignId('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('placed_at');
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->string('release_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('folder_legal_hold', function (Blueprint $table) {
            $table->foreignId('folder_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_hold_id')->constrained()->cascadeOnDelete();
            $table->primary(['folder_id', 'legal_hold_id']);
        });

        Schema::create('disposition_batches', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->string('type', 12); // destruction | transfer
            $table->string('status', 12)->default('draft'); // draft | submitted | approved | executed | cancelled
            $table->text('justification')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('authority_reference')->nullable(); // NRAA authorisation number
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->string('package_path')->nullable();
            $table->char('package_sha256', 64)->nullable();
            $table->char('certificate_sha256', 64)->nullable();
            $table->timestamps();
        });
        Schema::create('disposition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disposition_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_id')->constrained()->restrictOnDelete();
            $table->json('snapshot')->nullable(); // metadata kept after destruction
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['disposition_batch_id', 'folder_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disposition_items');
        Schema::dropIfExists('disposition_batches');
        Schema::dropIfExists('folder_legal_hold');
        Schema::dropIfExists('legal_holds');
        Schema::table('document_versions', fn (Blueprint $t) => $t->dropColumn('destroyed_at'));
        Schema::table('folders', function (Blueprint $table) {
            $table->dropIndex(['disposition_due_on']);
            $table->dropColumn(['trigger_event_on', 'active_until', 'disposition_due_on', 'disposition_action', 'disposition_status', 'disposed_at', 'disposition_batch_id']);
        });
        Schema::dropIfExists('retention_rules');
        Schema::table('classification_nodes', fn (Blueprint $t) => $t->string('level', 20)->default('function'));
        Schema::table('classification_nodes', fn (Blueprint $t) => $t->dropColumn(['depth', 'origin']));
        Schema::dropIfExists('classification_levels');
    }
};
