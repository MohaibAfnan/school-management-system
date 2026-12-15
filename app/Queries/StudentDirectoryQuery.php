<?php

namespace App\Queries;

use App\Models\Student;
use App\Support\GuardianIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class StudentDirectoryQuery
{
    public function forSchool(int $schoolId, array $filters = []): Builder
    {
        $query = Student::query()->where('school_id', $schoolId)->with([
            'user:id,email', 'primaryGuardian:id,school_id,name,phone,email,occupation,address,city,district',
            'currentEnrollment.section.schoolClass:id,name,code', 'currentEnrollment.academicYear:id,name',
        ]);
        $term = trim((string) ($filters['search'] ?? ''));
        if ($term !== '') {
            $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $cnicHash = GuardianIdentity::lookupHash($term);
            // Independent indexed scans avoid one related-record search per student.
            $matches = null;
            foreach (['first_name', 'middle_name', 'last_name'] as $column) {
                $part = DB::table('students')->select('id')->where('school_id', $schoolId)->whereRaw("{$column} LIKE ? ESCAPE '!'", [$prefix]);
                $matches = $matches ? $matches->union($part) : $part;
            }
            $matches->union(DB::table('student_enrollments')->select('student_id')->where('school_id', $schoolId)->whereRaw("roll_number LIKE ? ESCAPE '!'", [$prefix]));
            $families = null;
            foreach (['name', 'phone', 'email'] as $column) {
                $part = DB::table('guardians')->select('id')->where('school_id', $schoolId)->whereRaw("{$column} LIKE ? ESCAPE '!'", [$prefix]);
                $families = $families ? $families->union($part) : $part;
            }
            if ($cnicHash) {
                $families->union(DB::table('guardians')->select('id')->where('school_id', $schoolId)->where('cnic_lookup_hash', $cnicHash));
            }
            $matches->union(DB::table('student_guardians')->select('student_id')->where('school_id', $schoolId)->whereIn('guardian_id', $families));
            $query->whereIn('students.id', $matches);
        }
        if (! empty($filters['class']) || ! empty($filters['section'])) {
            $placements = DB::table('student_enrollments as placement')->select('placement.student_id')->where('placement.school_id', $schoolId)->whereNotNull('placement.created_at');
            if (! empty($filters['section'])) {
                $placements->where('placement.school_class_section_id', $filters['section']);
            }
            if (! empty($filters['class'])) {
                $placements->whereIn('placement.school_class_section_id', DB::table('school_class_sections')->select('id')->where('school_id', $schoolId)->where('school_class_id', $filters['class']));
            }
            $placements->whereNotExists(function ($newer) {
                $newer->selectRaw('1')->from('student_enrollments as newer')->whereColumn('newer.school_id', 'placement.school_id')
                    ->whereColumn('newer.student_id', 'placement.student_id')->where(function ($q) {
                        $q->whereColumn('newer.created_at', '>', 'placement.created_at')
                            ->orWhere(fn ($tie) => $tie->whereColumn('newer.created_at', 'placement.created_at')->whereColumn('newer.id', '>', 'placement.id'));
                    });
            });
            $query->whereIn('students.id', $placements);
        }

        return $query->latest('id');
    }
}
