<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiTemplate extends Model
{
    protected $fillable = [
        'name',
        'job_title',
        'department',
        'description',
        'items',
        'has_commission_tracker',
        'commission_targets',
        'instructions',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'items'                  => 'array',
        'has_commission_tracker' => 'boolean',
        'commission_targets'     => 'array',
        'instructions'           => 'array',
        'is_active'              => 'boolean',
    ];

    public function scorecards(): HasMany
    {
        return $this->hasMany(KpiScorecard::class, 'kpi_template_id');
    }
}
