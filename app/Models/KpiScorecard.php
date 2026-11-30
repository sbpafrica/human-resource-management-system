<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiScorecard extends Model
{
    protected $fillable = [
        'kpi_template_id',
        'staff_id',
        'employee_name',
        'job_title',
        'department',
        'supervisor',
        'review_month',
        'review_date_range',
        'status',
        'items',
        'total_weight',
        'total_score',
        'rating',
        'has_commission_tracker',
        'commission_targets',
        'agreement_register',
        'total_commission_due',
        'notes',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'items'                  => 'array',
        'has_commission_tracker' => 'boolean',
        'commission_targets'     => 'array',
        'agreement_register'     => 'array',
        'total_weight'           => 'float',
        'total_score'            => 'float',
        'total_commission_due'   => 'float',
        'approved_at'            => 'datetime',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(KpiTemplate::class, 'kpi_template_id');
    }

    public static function ratingForScore(float $score): string
    {
        $pct = $score * 100;
        if ($pct >= 90) return 'Excellent';
        if ($pct >= 80) return 'Very Good';
        if ($pct >= 70) return 'Good';
        if ($pct >= 60) return 'Needs Improvement';
        return 'Unsatisfactory';
    }
}
