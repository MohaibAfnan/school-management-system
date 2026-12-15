<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $prefixColumns = [
        'students' => ['first_name', 'middle_name', 'last_name'],
        'guardians' => ['name', 'phone', 'email'],
        'student_enrollments' => ['roll_number'],
    ];

    public function up(): void
    {
        Schema::table('student_enrollments', fn (Blueprint $table) => $table->index(['school_id', 'student_id', 'created_at', 'id'], 'enrollment_latest_lookup'));
        // SQLite LIKE uses NOCASE; ordinary binary indexes cannot serve its prefix range.
        if (DB::connection()->getDriverName() === 'sqlite') {
            foreach ($this->prefixColumns as $table => $columns) {
                foreach ($columns as $column) {
                    DB::statement("CREATE INDEX {$table}_{$column}_prefix ON {$table} (school_id, {$column} COLLATE NOCASE)");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            foreach ($this->prefixColumns as $table => $columns) {
                foreach ($columns as $column) {
                    DB::statement("DROP INDEX IF EXISTS {$table}_{$column}_prefix");
                }
            }
        }
        Schema::table('student_enrollments', fn (Blueprint $table) => $table->dropIndex('enrollment_latest_lookup'));
    }
};
