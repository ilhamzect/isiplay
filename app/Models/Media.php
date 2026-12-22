<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $fillable = [
        'disk', 'path', 'original_name', 'mime', 'size', 'width', 'height', 'alt', 'uploaded_by',
    ];

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }
}
