<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.5: name of a document chosen from the nominative list of the
 * classification scheme, and transfer of closed folders to intermediate
 * (semi-active) storage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('classification_node_id')->nullable()->after('folder_id')->constrained()->nullOnDelete();
        });
        Schema::table('folders', function (Blueprint $table) {
            $table->date('semi_active_on')->nullable()->after('active_until');
            $table->string('semi_active_location')->nullable()->after('semi_active_on');
            $table->string('semi_active_reference', 60)->nullable()->after('semi_active_location');
            $table->foreignId('semi_active_by')->nullable()->after('semi_active_reference')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('semi_active_by');
            $table->dropColumn(['semi_active_on', 'semi_active_location', 'semi_active_reference']);
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classification_node_id');
        });
    }
};
