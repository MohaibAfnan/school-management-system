<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_COLUMNS = [
        'guardian_name', 'guardian_phone', 'guardian_relationship', 'guardian_email',
        'secondary_contact', 'guardian_occupation', 'address', 'city', 'district',
    ];

    public function up(): void
    {
        $columns = array_values(array_filter(self::LEGACY_COLUMNS, fn (string $column): bool => Schema::hasColumn('students', $column)));
        if (! $columns) return;

        $orphanedStudentData = DB::table('students')->where(function ($query) use ($columns): void {
            foreach ($columns as $column) $query->orWhereNotNull($column);
        })->whereNotExists(function ($query): void {
            $query->selectRaw('1')->from('student_guardians as sg')
                ->whereColumn('sg.school_id', 'students.school_id')
                ->whereColumn('sg.student_id', 'students.id')->where('sg.is_primary', true);
        })->exists();

        if ($orphanedStudentData) {
            throw new RuntimeException('Cannot remove legacy guardian fields: some students have family details without a primary guardian record.');
        }

        // When the primary guardian is already marked as the emergency contact, resolve it through the link instead of storing a second copy.
        DB::table('students')->whereExists(function ($query): void {
            $query->selectRaw('1')->from('student_guardians as sg')
                ->whereColumn('sg.school_id', 'students.school_id')
                ->whereColumn('sg.student_id', 'students.id')
                ->where('sg.is_primary', true)->where('sg.is_emergency_contact', true);
        })->update([
            'emergency_contact_name' => null,
            'emergency_contact_phone' => null,
            'emergency_contact_relationship' => null,
        ]);

        Schema::table('students', function (Blueprint $table) use ($columns): void {
            $table->dropColumn($columns);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone')->nullable();
            $table->string('guardian_relationship')->nullable();
            $table->string('guardian_email')->nullable();
            $table->string('secondary_contact')->nullable();
            $table->string('guardian_occupation')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('district')->nullable();
        });
    }
};
