<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->string('category', 60)->change();
        });

        Schema::create('school_holiday_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_holiday_categories');

        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->string('category', 24)->change();
        });
    }
};
