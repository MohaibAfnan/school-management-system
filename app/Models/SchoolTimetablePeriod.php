<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolTimetablePeriod extends Model
{
    protected $fillable = ['school_id', 'academic_year_id', 'label', 'kind', 'start_time', 'end_time', 'position'];

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function entries(): HasMany { return $this->hasMany(SchoolTimetableEntry::class, 'school_timetable_period_id'); }
}
