<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolStaffProfile extends Model
{
    protected $appends = ['staff_type', 'email'];

    protected $fillable = [
        'school_id', 'user_id', 'staff_category_id', 'employee_number', 'first_name', 'middle_name', 'last_name', 'contact_email', 'phone', 'gender',
        'date_of_birth', 'designation', 'department', 'hire_date', 'qualifications', 'address',
        'emergency_contact_name', 'emergency_contact_phone', 'photo_path', 'status',
    ];

    protected function casts(): array { return ['date_of_birth' => 'date', 'hire_date' => 'date']; }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function category(): BelongsTo { return $this->belongsTo(SchoolStaffCategory::class, 'staff_category_id'); }
    public function documents(): HasMany { return $this->hasMany(SchoolStaffDocument::class); }
    public function teachingAssignments(): HasMany { return $this->hasMany(TeachingAssignment::class, 'teacher_profile_id'); }
    public function classTeacherAssignments(): HasMany { return $this->hasMany(ClassTeacherAssignment::class, 'teacher_profile_id'); }

    protected function staffType(): Attribute
    {
        return Attribute::get(fn () => $this->category?->name);
    }

    protected function email(): Attribute
    {
        return Attribute::get(function (): ?string {
            $email = $this->user?->email;

            return $email && ! str_ends_with(strtolower($email), '@staff.eduminio.local')
                ? $email
                : $this->contact_email;
        });
    }
}
