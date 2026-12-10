<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrainingActionFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'training_action_id',
        'name',
        'original_filename',
        'file_path',
        'mime_type',
        'size',
        'main_company_id',
    ];

    protected $casts = [
        'size' => 'integer',
        'training_action_id' => 'integer',
        'main_company_id' => 'integer',
    ];

    public function trainingAction()
    {
        return $this->belongsTo(TrainingAction::class, 'training_action_id');
    }

    public function scopeFilterMainCompany($query, $mainCompanyId)
    {
        return $query->where('training_action_files.main_company_id', $mainCompanyId);
    }
}
