<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.6: classification assistant. One row = one suggestion of the machine and
 * the human decision that followed, kept together as evidence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_decisions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('user_roles')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 12);
            // Input
            $table->string('title');
            $table->longText('input_text');
            $table->char('input_sha256', 64);
            // Agent
            $table->string('engine', 60);
            $table->string('engine_version', 30);
            $table->json('parameters')->nullable();
            $table->char('scheme_sha256', 64);
            $table->unsignedInteger('examples_used')->default(0);
            // Suggestion
            $table->json('suggestions');
            $table->dateTime('suggested_at');
            // Human decision
            $table->string('decision', 12)->nullable();
            $table->unsignedTinyInteger('chosen_rank')->nullable();
            $table->string('final_code', 40)->nullable();
            $table->string('final_title')->nullable();
            $table->text('rationale')->nullable();
            $table->boolean('is_example')->default(false);
            $table->dateTime('decided_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->char('audit_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['is_example', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_decisions');
    }
};
