<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolStaffDocument extends Model
{
    protected $hidden = ['storage_path'];

    protected $fillable = ['original_name', 'storage_path', 'mime_type', 'file_size'];

    public function staffProfile(): BelongsTo
    {
        return $this->belongsTo(SchoolStaffProfile::class, 'school_staff_profile_id');
    }
}
