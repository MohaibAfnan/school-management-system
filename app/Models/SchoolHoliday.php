<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolHoliday extends Model
{
    protected $appends = ['category', 'category_name'];

    protected $fillable = [
        'school_id', 'academic_year_id', 'holiday_category_id', 'title', 'start_date', 'end_date', 'recurrence', 'notes',
    ];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function holidayCategory(): BelongsTo
    {
        return $this->belongsTo(SchoolHolidayCategory::class, 'holiday_category_id');
    }

    protected function category(): Attribute
    {
        return Attribute::get(fn () => $this->holidayCategory?->slug);
    }

    protected function categoryName(): Attribute
    {
        return Attribute::get(fn () => $this->holidayCategory?->name);
    }
}
