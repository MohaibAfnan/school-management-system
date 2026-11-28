<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SNAPSHOT_COLUMNS = [
        'from_academic_year_name',
        'to_academic_year_name',
        'from_class_name',
        'from_section_name',
        'to_class_name',
        'to_section_name',
    ];

    public function up(): void
    {
        Schema::table('student_movements', function (Blueprint $table): void {
            $table->string('from_academic_year_name', 80)->nullable();
            $table->string('to_academic_year_name', 80)->nullable();
            $table->string('from_class_name', 120)->nullable();
            $table->string('from_section_name', 80)->nullable();
            $table->string('to_class_name', 120)->nullable();
            $table->string('to_section_name', 80)->nullable();
        });

        DB::table('student_movements')->orderBy('id')->chunkById(200, function ($movements): void {
            foreach ($movements as $movement) {
                $snapshots = [
                    'from_academic_year_name' => $this->relatedName('academic_years', $movement->from_academic_year_id),
                    'to_academic_year_name' => $this->relatedName('academic_years', $movement->to_academic_year_id),
                    'from_class_name' => $this->relatedName('school_classes', $movement->from_school_class_id),
                    'from_section_name' => $this->relatedName('school_class_sections', $movement->from_school_class_section_id),
                    'to_class_name' => $this->relatedName('school_classes', $movement->to_school_class_id),
                    'to_section_name' => $this->relatedName('school_class_sections', $movement->to_school_class_section_id),
                ];

                DB::table('student_movements')->where('id', $movement->id)->update($snapshots);
            }
        });
    }

    public function down(): void
    {
        Schema::table('student_movements', function (Blueprint $table): void {
            $table->dropColumn(self::SNAPSHOT_COLUMNS);
        });
    }

    private function relatedName(string $table, ?int $id): ?string
    {
        return $id ? DB::table($table)->where('id', $id)->value('name') : null;
    }
};
