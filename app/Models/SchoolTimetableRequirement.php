<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolTimetableRequirement extends Model
{
    protected $fillable = ['school_id', 'academic_year_id', 'teaching_assignment_id', 'periods_per_week'];

    protected function casts(): array
    {
        return ['periods_per_week' => 'integer'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function teachingAssignment(): BelongsTo { return $this->belongsTo(TeachingAssignment::class); }
}
