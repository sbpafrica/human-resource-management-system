<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('kpi_templates')) {
            Schema::create('kpi_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('job_title', 150)->nullable()->index();
                $table->string('department', 120)->nullable();
                $table->text('description')->nullable();
                $table->json('items');
                $table->boolean('has_commission_tracker')->default(false);
                $table->json('commission_targets')->nullable();
                $table->json('instructions')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('kpi_scorecards')) {
            Schema::create('kpi_scorecards', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kpi_template_id')->nullable()->index();
                $table->string('staff_id', 64)->index();
                $table->string('employee_name', 150);
                $table->string('job_title', 150)->nullable();
                $table->string('department', 120)->nullable();
                $table->string('supervisor', 150)->nullable();
                $table->string('review_month', 20)->index();
                $table->string('review_date_range', 120)->nullable();
                $table->enum('status', ['draft', 'published', 'approved'])->default('draft')->index();
                $table->json('items');
                $table->decimal('total_weight', 8, 4)->default(0);
                $table->decimal('total_score', 8, 4)->default(0);
                $table->string('rating', 40)->default('Unsatisfactory');
                $table->boolean('has_commission_tracker')->default(false);
                $table->json('commission_targets')->nullable();
                $table->json('agreement_register')->nullable();
                $table->decimal('total_commission_due', 15, 2)->default(0);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $kpiPermissions = [
            'view kpi',
            'draft kpi',
            'approve kpi',
            'manage kpi permissions',
        ];
        foreach ($kpiPermissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $superAdmin = Role::where('name', 'Super Admin')->first();
        if ($superAdmin) {
            $superAdmin->givePermissionTo($kpiPermissions);
        }

        if (DB::table('kpi_templates')->count() === 0) {
            DB::table('kpi_templates')->insert([
                'name'                   => 'Monthly Recruitment Lead – KPI Scorecard',
                'job_title'              => 'Recruitment Solutions Officer',
                'department'             => 'Human Resources',
                'description'            => 'Standard monthly KPI scorecard for Recruitment Lead / Recruitment Solutions Officer, including the optional Paid Services Acquisition & New-Client Commission Tracker.',
                'has_commission_tracker' => true,
                'commission_targets'     => json_encode([
                    ['service_type' => 'Recruitment services', 'monthly_target' => 10, 'commission_rate' => 0.25],
                    ['service_type' => 'Outsourcing services', 'monthly_target' => 2, 'commission_rate' => 0.25],
                ]),
                'items'                  => json_encode([
                    ['kpi' => '95% of requested roles filled within 48–72 hours', 'weight' => 0.15, 'target' => 0.95, 'target_type' => 'percent', 'comments' => 'Roles filled within 48–72 hours ÷ total eligible requested roles filled during the month.'],
                    ['kpi' => 'Acquire paid-service agreements: 2 Outsourcing and 10 Recruitment', 'weight' => 0.15, 'target' => 1.00, 'target_type' => 'percent', 'comments' => 'Composite attainment against the two monthly agreement targets (10 Recruitment + 2 Outsourcing = 12 total).'],
                    ['kpi' => 'Maintain an up-to-date candidate database', 'weight' => 0.05, 'target' => 1.00, 'target_type' => 'percent', 'comments' => 'Monthly database review/update completion against the agreed checklist. Target: 100%.'],
                    ['kpi' => 'Candidates / Hiring Managers feedback and satisfaction rate', 'weight' => 0.15, 'target' => 0.90, 'target_type' => 'percent', 'comments' => 'Positive feedback responses ÷ total valid candidate and hiring-manager feedback responses.'],
                    ['kpi' => 'Quality of Hire', 'weight' => 0.15, 'target' => 0.90, 'target_type' => 'percent', 'comments' => 'Percentage of placed candidates meeting agreed quality-of-hire criteria at the review point.'],
                    ['kpi' => 'Grow organic hiring needs and requests', 'weight' => 0.15, 'target' => 1.00, 'target_type' => 'percent', 'comments' => 'Track new organic hiring requests generated from existing relationships / inbound demand.'],
                    ['kpi' => 'Build and maintain relationships with companies and job seekers', 'weight' => 0.05, 'target' => 1.00, 'target_type' => 'percent', 'comments' => 'Completed planned relationship touchpoints ÷ total planned touchpoints for the month.'],
                    ['kpi' => 'Handle job-posting inquiries and promote paid services', 'weight' => 0.10, 'target' => 1.00, 'target_type' => 'percent', 'comments' => 'Inquiries responded to within agreed response time and promoted relevant paid services ÷ total eligible inquiries.'],
                    ['kpi' => 'Detailed weekly and monthly reporting', 'weight' => 0.05, 'target' => 2.00, 'target_type' => 'number', 'comments' => 'Weekly and monthly reports submitted accurately, completely and by deadline ÷ total reports due.'],
                ]),
                'instructions'           => json_encode([
                    'Achievement = Actual ÷ Monthly Target, capped at 100%. Weighted Score = Achievement × KPI Weight.',
                    'Performance rating: 90–100% Excellent | 80–89.99% Very Good | 70–79.99% Good | 60–69.99% Needs Improvement | Below 60% Unsatisfactory.',
                    'Commission rule: 25% of management fee for each new-client agreement, payable only when Agreement Signed = Yes, Invoiced = Yes, and Payment Received = Yes.',
                ]),
                'is_active'              => true,
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_scorecards');
        Schema::dropIfExists('kpi_templates');
    }
};
