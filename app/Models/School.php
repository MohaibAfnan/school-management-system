<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(function (School $school): void {
            foreach ([
                ['name' => 'Teacher', 'slug' => 'teacher', 'is_teaching' => true],
                ['name' => 'Office staff', 'slug' => 'office', 'is_teaching' => false],
                ['name' => 'Support staff', 'slug' => 'support', 'is_teaching' => false],
            ] as $category) {
                $school->staffCategories()->firstOrCreate(['slug' => $category['slug']], $category);
            }

            foreach ([
                ['name' => 'Public holiday', 'slug' => 'public'],
                ['name' => 'Religious holiday', 'slug' => 'religious'],
                ['name' => 'School holiday', 'slug' => 'school'],
                ['name' => 'Winter break', 'slug' => 'winter'],
                ['name' => 'Summer break', 'slug' => 'summer'],
                ['name' => 'Other', 'slug' => 'other'],
            ] as $category) {
                $school->holidayCategories()->firstOrCreate(['slug' => $category['slug']], ['name' => $category['name']]);
            }
        });
    }

    protected $fillable = [
        'name', 'slug', 'email', 'phone', 'address', 'city', 'province', 'education_zone', 'country', 'status', 'logo_path',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'updated_at' => 'datetime'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function staffProfiles(): HasMany
    {
        return $this->hasMany(SchoolStaffProfile::class);
    }

    public function staffCategories(): HasMany
    {
        return $this->hasMany(SchoolStaffCategory::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(SchoolSubscription::class);
    }

    public function academicYears(): HasMany
    {
        return $this->hasMany(AcademicYear::class);
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(SchoolHoliday::class);
    }

    public function holidayCategories(): HasMany
    {
        return $this->hasMany(SchoolHolidayCategory::class);
    }

    public function schoolClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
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

    public function classTeacherAssignments(): HasMany
    {
        return $this->hasMany(ClassTeacherAssignment::class);
    }
}
