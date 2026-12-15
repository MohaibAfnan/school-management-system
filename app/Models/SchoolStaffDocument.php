<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolStaffDocument extends Model
{
    protected $hidden = ['storage_path'];

    protected $fillable = ['original_name', 'storage_path', 'mime_type', 'file_size'];

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            $document->school_id = $document->staffProfile()->value('school_id');
        });
    }

    public function staffProfile(): BelongsTo
    {
        return $this->belongsTo(SchoolStaffProfile::class, 'school_staff_profile_id');
    }
}
