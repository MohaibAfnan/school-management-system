<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->string('category', 24)->default('school');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('recurrence', 16)->default('once');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'academic_year_id', 'start_date']);
            $table->index(['school_id', 'recurrence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_holidays');
    }
};
