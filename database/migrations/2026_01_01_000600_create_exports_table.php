<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->string('user_id')->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('title');
            $table->string('format', 10);
            $table->string('file_name');
            $table->string('disk');
            $table->string('path')->nullable();
            $table->string('status', 20)->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->text('message')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
