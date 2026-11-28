<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_staff_profiles', function (Blueprint $table) {
            $table->string('staff_type', 80)->default('teacher')->change();
        });

        Schema::create('school_staff_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_staff_profile_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('storage_path');
            $table->string('mime_type', 120);
            $table->unsignedInteger('file_size');
            $table->timestamps();
            $table->index(['school_staff_profile_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_staff_documents');

        Schema::table('school_staff_profiles', function (Blueprint $table) {
            $table->string('staff_type', 30)->default('teacher')->change();
        });
    }
};
