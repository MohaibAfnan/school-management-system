<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Guardian extends Model
{
    protected $fillable = ['school_id', 'name', 'phone', 'secondary_phone', 'email', 'occupation', 'address', 'city', 'district', 'cnic', 'cnic_lookup_hash'];

    protected $hidden = ['cnic', 'cnic_lookup_hash'];

    protected function casts(): array
    {
        return ['cnic' => 'encrypted'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardians')
            ->withPivot(['school_id', 'relationship', 'is_primary', 'is_emergency_contact', 'can_pick_up', 'receives_notifications'])
            ->withTimestamps();
    }
}
