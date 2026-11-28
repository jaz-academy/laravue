<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class FormalReport extends Model
{
    use HasFactory;

    protected $table = 'formal_reports';

    protected $fillable = [
        'admin_student_id',
        'unit',
        'academic_year',
        'semester_label',
        'order_number',
        'title',
        'file_path',
        'file_name',
        'file_size',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'admin_student_id' => 'integer',
        'order_number' => 'integer',
        'file_size' => 'integer',
        'created_by' => 'integer',
    ];

    protected $appends = [
        'file_url',
    ];

    public function getFileUrlAttribute()
    {
        if ($this->file_path && Storage::disk('public')->exists($this->file_path)) {
            return asset('storage/' . $this->file_path);
        }
        return null;
    }

    public function adminStudent()
    {
        return $this->belongsTo(AdminStudent::class, 'admin_student_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
