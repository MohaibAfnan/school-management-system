<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolTimetableEntry extends Model
{
    protected $fillable = [
        'school_id', 'academic_year_id', 'school_class_section_id',
        'school_timetable_period_id', 'teaching_assignment_id', 'weekday', 'is_locked',
    ];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'is_locked' => 'boolean'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function section(): BelongsTo { return $this->belongsTo(SchoolClassSection::class, 'school_class_section_id'); }
    public function period(): BelongsTo { return $this->belongsTo(SchoolTimetablePeriod::class, 'school_timetable_period_id'); }
    public function teachingAssignment(): BelongsTo { return $this->belongsTo(TeachingAssignment::class); }
}
