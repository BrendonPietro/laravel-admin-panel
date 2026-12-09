<?php

namespace BrendonPietro\AdminPanel\Tests\Audit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesInvoices
{
    protected function createInvoicesTable(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('weight')->default(0);
            $table->boolean('paid')->default(false);
            $table->date('due_on')->nullable();
            $table->string('internal_notes')->nullable();
            $table->string('access_token')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
