<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SchoolClassSection extends Model
{
    protected $fillable = ['school_class_id', 'name', 'capacity', 'is_active'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $section): void {
            if (! $section->school_class_id) {
                return;
            }

            $class = SchoolClass::query()->findOrFail($section->school_class_id);
            if ($section->school_id && (int) $section->school_id !== (int) $class->school_id) {
                throw new LogicException('A class section must belong to the same school as its class.');
            }

            $section->school_id = $class->school_id;
        });
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'school_class_section_id');
    }

    public function classTeacherAssignments(): HasMany
    {
        return $this->hasMany(ClassTeacherAssignment::class, 'school_class_section_id');
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(SchoolTimetableEntry::class, 'school_class_section_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'school_class_section_id');
    }

    public function schoolId(): ?int
    {
        return $this->school_id ? (int) $this->school_id : null;
    }
}
