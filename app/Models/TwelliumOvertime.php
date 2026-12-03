<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TwelliumOvertime extends Model
{
    protected $fillable = [
        'month',
        'staff_id',
        'staff_name',
        'clock_id',
        'basic_salary',
        'rate',
        'designation',
        'workday_ot_hours',
        'workday_ot_amount',
        'offday_holiday_ot_hours',
        'offday_holiday_ot_amount',
        'special_day_ot_hours',
        'special_day_ot_amount',
        'total_ot_hours',
        'total_ot_amount',
        'uploaded_by',
    ];

    protected $casts = [
        'basic_salary'             => 'float',
        'rate'                     => 'float',
        'workday_ot_hours'         => 'float',
        'workday_ot_amount'        => 'float',
        'offday_holiday_ot_hours'  => 'float',
        'offday_holiday_ot_amount' => 'float',
        'special_day_ot_hours'     => 'float',
        'special_day_ot_amount'    => 'float',
        'total_ot_hours'           => 'float',
        'total_ot_amount'          => 'float',
    ];

    public static function getOtColumnDefinitions(): array
    {
        return [
            'staff_id' => [
                'display_label'   => 'STAFF ID',
                'header_aliases'  => 'staff id, staffid, employ',
                'data_type'       => 'varchar(64)',
                'payslip_section' => 'info',
                'show_in_payslip' => false,
                'description'     => 'Core employee identifier linking OT upload to Twellium payroll & payslips.',
                'locked'          => true,
            ],
            'staff_name' => [
                'display_label'   => 'STAFF',
                'header_aliases'  => 'staff, staff name, name',
                'data_type'       => 'varchar(150)',
                'payslip_section' => 'info',
                'show_in_payslip' => false,
                'description'     => 'Employee full name on the OT sheet.',
            ],
            'clock_id' => [
                'display_label'   => 'ID',
                'header_aliases'  => 'id, clock id',
                'data_type'       => 'varchar(64)',
                'payslip_section' => 'info',
                'show_in_payslip' => false,
                'description'     => 'Biometric / clock ID.',
            ],
            'basic_salary' => [
                'display_label'   => 'BAS. SAL.',
                'header_aliases'  => 'bas. sal., basic, basic salary',
                'data_type'       => 'decimal(12,2)',
                'payslip_section' => 'info',
                'show_in_payslip' => false,
                'description'     => 'Basic salary used for OT rate calculation.',
            ],
            'rate' => [
                'display_label'   => 'RATE',
                'header_aliases'  => 'rate, hourly rate',
                'data_type'       => 'decimal(12,4)',
                'payslip_section' => 'info',
                'show_in_payslip' => false,
                'description'     => 'Hourly OT base rate.',
            ],
            'designation' => [
                'display_label'   => 'DESIG.',
                'header_aliases'  => 'desig., designation, position',
                'data_type'       => 'varchar(150)',
                'payslip_section' => 'info',
                'show_in_payslip' => false,
                'description'     => 'Employee job designation.',
            ],
            'workday_ot_hours' => [
                'display_label'   => 'TOT. WORKDAY OT (1.50)',
                'header_aliases'  => 'tot. workday ot (1.50), workday ot hours',
                'data_type'       => 'decimal(10,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => true,
                'description'     => 'Workday overtime hours (1.5x). Shown in Description/Hours on payslip.',
            ],
            'workday_ot_amount' => [
                'display_label'   => 'Weekday Overtime',
                'header_aliases'  => 'workday ot amnt., workday ot amt, weekday overtime',
                'data_type'       => 'decimal(12,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => true,
                'description'     => 'Workday overtime amount (GHS). Shown on Twellium payslip.',
            ],
            'offday_holiday_ot_hours' => [
                'display_label'   => 'TOT. OFFDAY & HOLIDAY OT (2.00)',
                'header_aliases'  => 'tot. offday & holiday ot (2.00), offday ot hours',
                'data_type'       => 'decimal(10,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => true,
                'description'     => 'Offday & holiday overtime hours (2.0x). Shown in Description/Hours on payslip.',
            ],
            'offday_holiday_ot_amount' => [
                'display_label'   => 'Offday/Holiday Overtime',
                'header_aliases'  => 'offday & holiday ot amnt., offday ot amt, offday/holiday overtime',
                'data_type'       => 'decimal(12,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => true,
                'description'     => 'Offday & holiday overtime amount (GHS). Shown on Twellium payslip.',
            ],
            'special_day_ot_hours' => [
                'display_label'   => 'TOTAL SPECIAL DAY OT',
                'header_aliases'  => 'total special day ot, special day ot hours',
                'data_type'       => 'decimal(10,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => true,
                'description'     => 'Special day overtime hours. Shown in Description/Hours on payslip.',
            ],
            'special_day_ot_amount' => [
                'display_label'   => 'Special Day Overtime',
                'header_aliases'  => 'special day ot amnt., special day ot amt, special day overtime',
                'data_type'       => 'decimal(12,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => true,
                'description'     => 'Special day overtime amount (GHS). Shown on Twellium payslip.',
            ],
            'total_ot_hours' => [
                'display_label'   => 'TOT. OT',
                'header_aliases'  => 'tot. ot, total ot, total ot hours',
                'data_type'       => 'decimal(10,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => false,
                'description'     => 'Combined total overtime hours.',
            ],
            'total_ot_amount' => [
                'display_label'   => 'TOT. OT AMT.',
                'header_aliases'  => 'tot. ot amt., tot. ot amnt., total ot amt',
                'data_type'       => 'decimal(12,2)',
                'payslip_section' => 'earnings',
                'show_in_payslip' => true,
                'description'     => 'Combined total overtime amount (GHS).',
            ],
        ];
    }

    public static function getOtColumnsWithOverrides(): array
    {
        $defs = self::getOtColumnDefinitions();
        $overrides = [];

        if (Schema::hasTable('payroll_columns')) {
            $overrides = PayrollColumn::where('client_dbname', 'twellium_ot')
                ->where('is_custom', false)
                ->get()
                ->keyBy('column_name');
        }

        $result = [];
        foreach ($defs as $colName => $def) {
            $ov = $overrides[$colName] ?? null;
            $result[] = [
                'id'              => $ov?->id,
                'client_dbname'   => 'twellium_ot',
                'is_custom'       => false,
                'column_name'     => $colName,
                'display_label'   => $ov ? $ov->display_label : $def['display_label'],
                'default_label'   => $def['display_label'],
                'header_aliases'  => $ov ? $ov->header_aliases : $def['header_aliases'],
                'default_aliases' => $def['header_aliases'],
                'data_type'       => $def['data_type'],
                'show_in_payslip' => $ov ? (bool) $ov->show_in_payslip : $def['show_in_payslip'],
                'payslip_section' => $ov ? $ov->payslip_section : $def['payslip_section'],
                'description'     => $def['description'],
                'has_override'    => (bool) $ov,
                'locked'          => (bool) ($def['locked'] ?? false),
                'is_active'       => $ov ? (bool) $ov->is_active : true,
                'is_deleted'      => $ov ? !$ov->is_active : false,
            ];
        }

        // Also append custom OT columns added via Manage Payroll Columns
        foreach (self::getCustomOtColumns() as $custom) {
            $result[] = [
                'id'              => $custom->id,
                'client_dbname'   => 'twellium_ot',
                'is_custom'       => true,
                'column_name'     => $custom->column_name,
                'display_label'   => $custom->display_label,
                'default_label'   => $custom->display_label,
                'header_aliases'  => $custom->header_aliases,
                'default_aliases' => $custom->header_aliases ?? $custom->display_label,
                'data_type'       => $custom->data_type,
                'show_in_payslip' => (bool) $custom->show_in_payslip,
                'payslip_section' => $custom->payslip_section,
                'description'     => 'Custom OT column',
                'has_override'    => false,
                'locked'          => false,
                'is_active'       => (bool) $custom->is_active,
                'is_deleted'      => false,
            ];
        }

        return $result;
    }

    public static function getCustomOtColumns()
    {
        if (!Schema::hasTable('payroll_columns')) {
            return collect();
        }

        return PayrollColumn::where('client_dbname', 'twellium_ot')
            ->where('is_custom', true)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    public static function addColumnToOvertimeTable(PayrollColumn $column): int
    {
        if (!Schema::hasTable('twellium_overtimes')) {
            return 0;
        }
        $colName = $column->column_name;
        if (Schema::hasColumn('twellium_overtimes', $colName)) {
            return 0;
        }
        $sqlType = match ($column->data_type) {
            'decimal(10,2)', 'decimal(12,2)' => 'DECIMAL(12,2) NULL DEFAULT 0.00',
            'integer'                        => 'INT NULL DEFAULT 0',
            'varchar(255)', 'varchar(100)'   => 'VARCHAR(255) NULL',
            'text'                           => 'TEXT NULL',
            'date'                           => 'DATE NULL',
            default                          => 'DECIMAL(12,2) NULL DEFAULT 0.00',
        };
        DB::statement("ALTER TABLE `twellium_overtimes` ADD COLUMN `{$colName}` {$sqlType}");
        return 1;
    }
}
