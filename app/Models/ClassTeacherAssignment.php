<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassTeacherAssignment extends Model
{
    protected $fillable = ['school_id', 'academic_year_id', 'school_class_section_id', 'teacher_profile_id'];

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function section(): BelongsTo { return $this->belongsTo(SchoolClassSection::class, 'school_class_section_id'); }
    public function teacher(): BelongsTo { return $this->belongsTo(SchoolStaffProfile::class, 'teacher_profile_id'); }
}
