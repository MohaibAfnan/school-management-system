<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique('students_admission_number_unique');
            $table->unique(['school_id', 'admission_number'], 'students_school_roll_unique');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique('students_school_roll_unique');
            $table->unique('admission_number', 'students_admission_number_unique');
        });
    }
};
