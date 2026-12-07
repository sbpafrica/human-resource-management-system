# Developer Onboarding & System Operations SOP
## Human Resource & Payroll Management System (HRS)

> **Handover Notice for Developers:**  
> Welcome to the SBP Africa HRS platform repository. This document is your operational guide to maintaining, debugging, extending, and deploying the Human Resource & Payroll Management System.

**Last Updated:** December 2026  

---

## Table of Contents
1. System Purpose & Domain Architecture
2. Tech Stack & Dependencies
3. Local Development Environment Setup
4. Codebase Architecture & Key Files
5. Client Multi-Tenancy & Data Scoping
6. Dynamic Payroll Columns & Schema Safety
7. Statutory Business Logic & Payslip Normalization
8. Automated Tasks & Background Jobs
9. CI/CD & cPanel Deployment Protocol
10. Developer Golden Rules & Troubleshooting

---

## 1. System Purpose & Domain Architecture

The **HRS Application** (`https://hrs.sbpafrica.group`) manages employee master data, contract lifecycles, monthly multi-client salary processing, statutory tax/pension reporting, payslip compilation, In-House KPIs, GRA PAYE exports, leave workflows, complaints, documents, IT assets, and field sales PINs for SBP Africa and its client companies (*Melcom, Twellium, Twellium Accra, Transsion, Tecno, Transsnet, Transsion BFA, Century, Avara, PZ Cussons, Jaykay, OFI, Bunge, Shefer, Gmoney, Honda, etc.*).

---

## 2. Tech Stack & Dependencies

- **PHP / Backend:** PHP 8.2+, Laravel 12 (`^12.0`)
- **Frontend / Client:** Inertia.js v2 (`^2.0`), React, TypeScript, Vite 6
- **Styling & UI:** Tailwind CSS, Shadcn UI, Lucide React Icons
- **PDF Generation:** `barryvdh/laravel-dompdf`, `mpdf/mpdf`, `tecnickcom/tcpdf`, `setasign/fpdi`
- **Spreadsheet Operations:** `phpoffice/phpspreadsheet` (`^5.3`)
- **Permissions:** `spatie/laravel-permission` (`^6.23`)
- **SMS Gateway:** mNotify API Integration (`config/services.php`)
- **Database:** MySQL / MariaDB

---

## 3. Local Development Environment Setup

### 1. Prerequisites
- PHP >= 8.2 with `pdo_mysql`, `mbstring`, `gd`, `bcmath`, `xml`, `zip`
- Node.js >= 20.x & NPM
- Composer >= 2.x
- MySQL / MariaDB

### 2. Clone & Install
```bash
git clone https://github.com/sbpafrica/human-resource-management-system.git
cd human-resource-management-system
composer install
npm install
```

### 3. Environment & Migrations
```bash
cp .env.example .env
php artisan key:generate
php artisan migrate
```

### 4. Run Locally
```bash
npm run dev
php artisan serve
```

---

## 4. Codebase Architecture & Key Files

| Path | Purpose |
| :--- | :--- |
| `routes/web.php` | Main HTTP & Inertia route definitions. |
| `routes/console.php` | Scheduled commands (`birthday:send`, `birthday:retry-failed`) & Artisan utilities. |
| `app/Http/Controllers/` | Module controllers (`*PayController.php`, `PayslipController.php`, `InhouseKpiController.php`, `PayePortalController.php`, `TwelliumPinController.php`, `BankDetailController.php`, `SsnitController.php`, `PetraController.php`, `Admin/*`). |
| `app/Models/PayrollColumn.php` | Custom column registry, header alias mapping (`buildHeaderIndexMap`, `extractValue`, `extractCustomColumnValues`), and template augmentation (`augmentTemplate`). |
| `app/Models/TwelliumOvertime.php` | Twellium Kumasi overtime storage & custom OT column overrides. |
| `app/Services/Paye/GraPayeService.php` | GRA monthly PAYE computation & `.xlsx`/`.xlsm` export service. |
| `resources/views/payslip/` | Client-specific & general Blade PDF payslip templates (`pdf.blade.php`, `general-bulk-pdf.blade.php`, `avara-pdf.blade.php`, `twellium-pdf.blade.php`, `inhouse-pdf.blade.php`, etc.). |
| `resources/views/kpi/` | `scorecard-pdf.blade.php` for In-House KPI PDF exports. |
| `resources/js/pages/` | Inertia React/TypeScript pages (`Twelliumpay/Index.tsx`, `InhouseKpi/Index.tsx`, `PayePortal/Index.tsx`, `Admin/PayrollColumns/Index.tsx`, etc.). |
| `resources/js/components/app-sidebar.tsx` | Role- and client-scoped sidebar navigation. |

---

## 5. Client Multi-Tenancy & Data Scoping

- **Super Admin (`$user->is_super_admin === true`)**: Full access across all clients and settings.
- **Scoped Client Admins**: Filtered via `$user->clients()` and `HandleInertiaRequests` shared props.
- **Supervisor / HOD (`$user->is_supervisor_or_hod`)**: Grants review access in In-House KPIs.

---

## 6. Dynamic Payroll Columns & Schema Safety

1. **Always use `toArray(null, true, false, false)`** when reading Excel files with PhpSpreadsheet so formulas return raw floats without currency/comma formatting artifacts.
2. **Schema-safe inserts on upload**: Monthly tables vary across clients and historical periods. Always filter insert payloads against `Schema::getColumnListing($tableName)` (`array_intersect_key`) before `DB::table($tableName)->insert(...)` so extra spreadsheet columns never trigger `SQLSTATE[42S22]` errors.
3. **Bound string lengths**: Truncate string fields (e.g., `staff_id`, `staff_name`, `designation`) to match database column limits before inserting.
4. **Helper signatures in `PayrollColumn`**:
   - `PayrollColumn::buildHeaderIndexMap(array $headerRow, array $fieldAliases, array $defaultIndexes = []): array`
   - `PayrollColumn::extractValue(array $row, ?int $idx, string $type = 'str', $default = null)`
   - `PayrollColumn::extractCustomColumnValues(array $row, array $headerRow, string $clientDb): array`

---

## 7. Statutory Business Logic & Payslip Normalization

1. **SSNIT & Petra**:
   - **SSNIT Tier 1/EE**: `PayslipController::normalizePayslip()` must check contribution columns (e.g., `ssnit_ee`, `ssnit_ee_0_5_percent`, `ssnit_ee_5_5_percent`) **before** `ssnit` (and only use `ssnit` when `is_numeric`), because clients like Avara store the alphanumeric SSNIT ID in column `SSNIT`.
   - **Petra 5%**: Applied on basic earnings (`=ROUND(IF(basic <= 587.79, 29.39, basic * 0.05), 2)`).
2. **GRA PAYE**: Progressive monthly Ghana Revenue Authority tax brackets implemented in `GraPayeService`.
3. **Client Payslip Rules**:
   - **Avara (`avara-pdf.blade.php`)**: Displays `WEEKEND_OVERTIME_HRS` directly and `SSNIT_EE_0_5_PERCENT`.
   - **Century (`pdf.blade.php` & `general-bulk-pdf.blade.php`)**: Mirrors `BACKPAY PAID` (excluding `BASIC BACKPAY`) in both Earnings and Deductions, and displays `Salary Advance` and `Overtime Tax` in Deductions.

---

## 8. Automated Tasks & Background Jobs

Configured in `routes/console.php`:
- `birthday:send` — Daily at `08:00`
- `birthday:retry-failed` — Every 4 hours

Server cron entry:
```bash
* * * * * cd /path/to/hrs && php artisan schedule:run >> /dev/null 2>&1
```

---

## 9. CI/CD & cPanel Deployment Protocol

1. **GitHub Actions (`.github/workflows/deploy.yml`)**: Builds assets and deploys on push to `main`.
2. **Manual cPanel ZIP Packaging**:
   - Always run `npm run build` after any `resources/js/` change.
   - Include `public/build/`, modified PHP/Blade/route files, and any new `database/migrations/` files.
   - **Never** include `.env` or `.htaccess` in deployment ZIPs.
   - Verify archive integrity with `zip -T <archive>.zip`.
   - After extracting on cPanel, run `php artisan migrate --force` when new migrations exist.

---

## 10. Developer Golden Rules & Troubleshooting

- **RULE 1:** Never commit `.env` or include `.env`/`.htaccess` in cPanel ZIPs.
- **RULE 2:** Always run `php -l` on modified PHP files and `npm run build` after frontend edits.
- **RULE 3:** Always clone query builders before calling `->count()` (`(clone $query)->count()`).
- **Logs & Cache Reset:**
  ```bash
  tail -f storage/logs/laravel.log
  php artisan config:clear && php artisan route:clear && php artisan cache:clear && php artisan view:clear
  ```
