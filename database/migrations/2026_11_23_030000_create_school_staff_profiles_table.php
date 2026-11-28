<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employee_number', 24);
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('gender', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('staff_type', 30)->default('teacher');
            $table->string('designation', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->date('hire_date')->nullable();
            $table->text('qualifications')->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 40)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();
            $table->unique(['school_id', 'employee_number']);
            $table->index(['school_id', 'staff_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_staff_profiles');
    }
};
