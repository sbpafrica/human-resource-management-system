<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TranssionBfaContract extends Model
{
    protected $table = 'transsion_bfa_contracts';

    public const CONTRACT_TYPES = [
        'fixed_term' => 'Fixed-Term Employment Contract',
        'permanent'  => 'Permanent Employment Contract (CDI)',
    ];

    protected $fillable = [
        'contract_type',
        'language',
        'staff_id',
        'employee_name',
        'gender_prefix',
        'nationality',
        'residence',
        'client_bu',
        'position',
        'work_place',
        'start_date',
        'end_date',
        'probation_period',
        'working_hours',
        'basic_salary',
        'kpi_bonus',
        'work_allowance',
        'transport_allowance',
        'housing_allowance',
        'communication_allowance',
        'done_at',
        'issue_date',
        'signatory_name',
        'signatory_title',
        'email',
        'activate',
        'signature',
        'signed_at',
    ];
}
