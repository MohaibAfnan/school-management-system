<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use Illuminate\Support\Facades\DB;

class StudentRollNumber
{
    public static function nextFor(School $school, SchoolClass $class, AcademicYear $year): string
    {
        return str_pad((string) (self::lastSequenceFor($school, $class, $year) + 1), 2, '0', STR_PAD_LEFT)
            .self::suffixFor($school, $class, $year);
    }

    public static function lastSequenceFor(School $school, SchoolClass $class, AcademicYear $year): int
    {
        $suffix = self::suffixFor($school, $class, $year);
        $suffixLength = strlen($suffix);

        return (int) (DB::table('student_enrollments as enrollments')
            ->join('school_class_sections as sections', function ($join): void {
                $join->on('sections.id', '=', 'enrollments.school_class_section_id')
                    ->on('sections.school_id', '=', 'enrollments.school_id');
            })
            ->where('enrollments.school_id', $school->id)
            ->where('enrollments.academic_year_id', $year->id)
            ->where('sections.school_class_id', $class->id)
            ->whereRaw('SUBSTR(enrollments.roll_number, LENGTH(enrollments.roll_number) - ? + 1) = ?', [$suffixLength, $suffix])
            ->selectRaw('MAX(CAST(SUBSTR(enrollments.roll_number, 1, LENGTH(enrollments.roll_number) - ?) AS INTEGER)) AS max_sequence', [$suffixLength])
            ->value('max_sequence') ?? 0);
    }

    public static function suffixFor(School $school, SchoolClass $class, AcademicYear $year): string
    {
        $schoolCode = self::schoolCode($school->name);
        $yearCode = substr((string) $year->start_date->format('Y'), -2);

        return $schoolCode.mb_strtoupper($class->code).$yearCode;
    }

    private static function schoolCode(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $initials = count($words) === 1
            ? mb_substr($words[0], 0, 5)
            : collect($words)->map(fn (string $word) => mb_substr($word, 0, 1))->implode('');

        return mb_strtoupper(mb_substr($initials ?: mb_substr($name, 0, 3), 0, 5));
    }
}
