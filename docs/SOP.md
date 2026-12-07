# Standard Operating Procedure (SOP)
## Human Resource & Payroll Management System (HRS)

**Organization:** SBP Africa  
**Repository:** [https://github.com/sbpafrica/human-resource-management-system.git](https://github.com/sbpafrica/human-resource-management-system.git)  
**Production URL:** `https://hrs.sbpafrica.group`  
**Last Updated:** December 2026  

---

## 1. System Overview & Technology Stack

The **Human Resource & Payroll Management System (HRS)** is a full-stack enterprise HR and multi-client payroll web application designed to manage employee profiles, contracts, statutory deductions (SSNIT, Petra Trust, GRA PAYE), leave requests, in-house KPIs, documents, complaints, IT assets, and client-specific payrolls.

- **Backend Framework:** Laravel 12 (PHP 8.2+)
- **Frontend Engine:** Inertia.js v2 + React + TypeScript
- **UI Components & Styling:** Tailwind CSS + Shadcn UI + Lucide Icons
- **PDF & Spreadsheet Engines:** DomPDF / mPDF / TCPDF + PhpSpreadsheet
- **Access Control:** Spatie Laravel Permission (`is_super_admin`, role & client-scoped permissions, `is_supervisor_or_hod`)
- **Database Engine:** MySQL / MariaDB
- **Automation & Scheduler:** Laravel Task Scheduler (`routes/console.php` — Daily Birthday SMS & Retry Engine) + Background Queue Workers

---

## 2. Core System Modules

1. **Dashboard & Clients (`/dashboard`, `/clients`)**
   - Multi-client registry with **Excel Template Columns** (`ClientTemplateConfigModal`) to configure active columns, custom columns, and column order per client.
2. **Operations & Compliance**
   - **BankCodes** (`/bankcodes`), **Receipts** (`/receipts`), **Attendance** (`/attendance`), **Documents** (`/documents`), **Complaints** (`/complaints`).
3. **Database & Master Records**
   - **Employee Portal** (`/employeeportal`), **Employee Contact** (`/employeecontact`), **Ghana Card** (`/ghana-card`), **General Pin Code** (`/employeepincode`), **Twillium Pin Code** (`/twelliumpincode`), **Twillium Accra 2** (`/twelliumaccra2`), **Archive** (`/employeearchived`).
4. **SSNIT & Bank**
   - **Bank Details** (`/bankdetails`), **Tier1/SSNIT Details** (`/ssnitdetails`), **Tier2/PETRA Details** (`/petradetails`), **Ghana Card** (`/ghana-card`).
5. **HR Audit**
   - Bank Audit, SSNIT Audit, PETRA Audit, Contacts Audit, Ghana Card Audit, New Joiners, Exited Staff, and Melcom Basic.
6. **Performance, KPIs, Leave & Assets**
   - **Performance Tracker** (`/performance`), **In-House KPIs** (scorecards, templates, supervisor/HOD reviews, PDF export), **Leave System** (`/leave-applications`, `/employee-leaves`), **IT Assets** (`/it-assets`, `/it-assets/archived`).
7. **Contracts & Renewals**
   - Per-client contracts and automated contract renewals with unsigned/signed PDF addendum generation and email dispatch.
8. **Payroll, Statutory & Payslips**
   - **Manage Payroll Columns** (custom earnings, deductions, tax references, and Twellium OT columns), **Headcount (Monthly & Yearly)**.
   - **Salary Payment** (client-specific monthly payroll uploads, exports, and Twellium Kumasi Overtime OT upload/export/delete).
   - **SSNIT Payment**, **PETRA Payment**, **GRA PAYE Portal** (`/paye-portal`), and **Payslips** (single PDF, 3-per-page bulk PDF/ZIP, email dispatch, and client-specific layouts such as Avara, Century, In-House, Jaykay, Melcom, Twellium, Transsion BFA, etc.).

---

## 3. GitHub CI/CD Deployment Workflow

The repository includes an automated GitHub Actions deployment workflow at `.github/workflows/deploy.yml`.

### Workflow Actions:
1. **Build Stage:**
   - Checks out the latest codebase from `main` branch.
   - Installs PHP 8.2 dependencies via `composer install --no-dev --optimize-autoloader`.
   - Installs Node dependencies and compiles frontend production assets via `npm run build`.
   - Packages compiled application files into a clean archive (excluding `.env`, `.git`, and development dependencies).
2. **Deploy Stage:**
   - Connects securely to the production server via SCP/SSH using GitHub Secrets.
   - Extracts the deployment package into the target web root folder.
   - Sets required file permissions (`chmod -R 775 storage bootstrap/cache`).
   - Executes production optimizations (`php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`).

---

## 4. Configuring GitHub Secrets & Variables

Before enabling automated deployment, ensure the required **Repository Secrets** are configured in GitHub:

1. Go to: `https://github.com/sbpafrica/human-resource-management-system`
2. Click **Settings** -> **Secrets and variables** -> **Actions**.
3. Verify the 5 repository secrets:

| Secret Name | Description |
| :--- | :--- |
| `SSH_HOST` | Production domain or server IP address |
| `SSH_USERNAME` | SSH account username |
| `SSH_PASSWORD` | SSH password (stored only in GitHub Secrets) |
| `SSH_PORT` | SSH port (default `22`) |
| `TARGET_DIR` | Absolute path to project directory on server |

> **IMPORTANT:** Never commit `.env`, `.htaccess`, or SSH credentials to git or include them in deployment ZIPs.

---

## 5. Operational & Deployment Procedures

### Method A: Automated Continuous Deployment
Push changes to `main`:
```bash
git add .
git commit -m "feat: updated payroll feature"
git push origin main
```

### Method B: Manual Trigger via GitHub Actions
1. Navigate to the **Actions** tab on GitHub.
2. Select **Deploy HRS to Production** from the left sidebar.
3. Click **Run workflow** -> Select branch (`main`) -> Click **Run workflow**.

### Method C: cPanel Zip Upload
When deploying manually to cPanel:
1. Run `npm run build` locally so `public/build/` is up to date.
2. Package updated files + `public/build/` (and any new `database/migrations/` files) into `cpanel_update_with_build.zip`, **excluding `.env` and `.htaccess`**.
3. Upload and extract `cpanel_update_with_build.zip` in cPanel File Manager over the application root.
4. If new migrations were included, run:
```bash
php artisan migrate --force
```

---

## 6. Server Cron Job & Scheduler Setup

Ensure the Laravel Task Scheduler cron job is active on cPanel:

```bash
* * * * * cd /path/to/hrs && php artisan schedule:run >> /dev/null 2>&1
```

### Active Automated Scheduled Tasks (`routes/console.php`):
- **`birthday:send`**: Runs daily at **08:00 AM** to send birthday greetings via SMS.
- **`birthday:retry-failed`**: Runs every **4 hours** to retry failed birthday SMS dispatches.

---

## 7. Post-Deployment Verification Checklist

After deploying updates:
- [ ] Visit `https://hrs.sbpafrica.group/login` to confirm web server response.
- [ ] Verify updated frontend routes and `public/build/manifest.json` assets load cleanly.
- [ ] Confirm any new migrations applied cleanly (`php artisan migrate --force`).
- [ ] Test affected payroll upload, export, or payslip PDF generation.
- [ ] Inspect logs if issues occur: `tail -f storage/logs/laravel.log`.
