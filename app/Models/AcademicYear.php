<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicYear extends Model
{
    protected $fillable = [
        'school_id', 'name', 'start_date', 'end_date', 'summer_break_start', 'summer_break_end',
        'winter_break_start', 'winter_break_end', 'is_current',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'summer_break_start' => 'date',
            'summer_break_end' => 'date',
            'winter_break_start' => 'date',
            'winter_break_end' => 'date',
            'is_current' => 'boolean',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(SchoolHoliday::class);
    }

    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    public function classTeacherAssignments(): HasMany
    {
        return $this->hasMany(ClassTeacherAssignment::class);
    }

    public function timetableSettings(): HasMany
    {
        return $this->hasMany(SchoolTimetableSetting::class);
    }

    public function timetablePeriods(): HasMany
    {
        return $this->hasMany(SchoolTimetablePeriod::class);
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(SchoolTimetableEntry::class);
    }
}
