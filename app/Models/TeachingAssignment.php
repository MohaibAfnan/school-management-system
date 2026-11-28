<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeachingAssignment extends Model
{
    protected $fillable = ['school_id', 'academic_year_id', 'school_class_section_id', 'subject_id', 'teacher_profile_id'];

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function section(): BelongsTo { return $this->belongsTo(SchoolClassSection::class, 'school_class_section_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(SchoolStaffProfile::class, 'teacher_profile_id'); }
    public function timetableRequirements(): HasMany { return $this->hasMany(SchoolTimetableRequirement::class); }
    public function timetableEntries(): HasMany { return $this->hasMany(SchoolTimetableEntry::class); }
}
