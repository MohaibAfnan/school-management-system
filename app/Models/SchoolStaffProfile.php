<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolStaffProfile extends Model
{
    protected $fillable = [
        'school_id', 'user_id', 'employee_number', 'first_name', 'middle_name', 'last_name', 'email', 'phone', 'gender',
        'date_of_birth', 'staff_type', 'designation', 'department', 'hire_date', 'qualifications', 'address',
        'emergency_contact_name', 'emergency_contact_phone', 'photo_path', 'status',
    ];

    protected function casts(): array { return ['date_of_birth' => 'date', 'hire_date' => 'date']; }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function documents(): HasMany { return $this->hasMany(SchoolStaffDocument::class); }
    public function teachingAssignments(): HasMany { return $this->hasMany(TeachingAssignment::class, 'teacher_profile_id'); }
    public function classTeacherAssignments(): HasMany { return $this->hasMany(ClassTeacherAssignment::class, 'teacher_profile_id'); }
}
