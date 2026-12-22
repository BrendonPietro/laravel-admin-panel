<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            // Importers that keep what exists: whether the person chose to update it.
            $table->boolean('update_existing')->default(false)->after('mode');
            // Rows left out on purpose (already there, examples), apart from errors.
            $table->unsignedInteger('skipped_rows')->default(0)->after('updated_rows');
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn(['update_existing', 'skipped_rows']);
        });
    }
};
