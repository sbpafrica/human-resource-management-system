# SBP Africa HRMS - Complete System User Manual & Operating SOP

**Document Title:** End-to-End User Manual & Standard Operating Procedure  
**Target Audience:** HR Managers, HR Officers, Payroll Officers, System Administrators, Supervisors/HODs, and Staff  
**System Version:** 2026.2  
**Last Updated:** December 2026  

---

## Executive Summary
This Standard Operating Procedure (SOP) provides step-by-step instructions on how to navigate, operate, and manage every module within the **SBP Africa HRMS** platform (`https://hrs.sbpafrica.group`). Whether you are onboarding new staff, configuring client Excel templates, running client payrolls, processing statutory filings (SSNIT, Petra Trust, GRA PAYE), managing In-House KPIs, issuing contract renewals, or approving leave requests, this manual serves as your complete operational reference guide.

---

## Table of Contents
1. Getting Started & System Access
2. Clients & Excel Template Columns Configuration
3. Employee Portal, Contacts, Ghana Card & PIN Management
4. SSNIT, Bank Details, Bank Codes & PETRA Management
5. Contract Management & Automated Renewals
6. Payroll Uploads, Custom Columns & Overtime (OT) Processing
7. Payslip Viewing, Bulk PDF Export & Email Dispatch
8. GRA PAYE Portal
9. Leave Management, Attendance, Documents & Complaints
10. Performance Tracker & In-House KPIs
11. HR Audits & Statutory Reports
12. IT Asset Management & Employee Archiving
13. System Administration (Users, Roles & Permissions)

---

## 1. Getting Started & System Access

### 1.1 Logging In
1. Open your web browser and navigate to `https://hrs.sbpafrica.group`.
2. Enter your authorized **Email Address** and **Password**.
3. Click **Log In** to open the main **Dashboard**.

### 1.2 Dashboard Overview
The Dashboard (`/dashboard`) displays high-level metrics and quick navigation:
- **Headcount & Active Staff** across managed client companies.
- **Active Contracts** and pending renewals.
- **Pending Leave Applications** awaiting review.
- **Left Sidebar Navigation** scoped to your assigned roles and client permissions.

---

## 2. Clients & Excel Template Columns Configuration

### 2.1 Managing Clients (`/clients`)
1. Navigate to **Clients** in the sidebar.
2. Add, edit, or activate client entities (e.g., *Transsion, Tecno, Transsnet, Transsion BFA, Melcom, Century, Avara, Twellium, PZ Cussons, Jaykay, OFI, Bunge, Shefer, Gmoney*).

### 2.2 Configuring Excel Template Columns
1. On the **Clients** page, click the **Template Columns** action on any client row to open the **Excel Template Columns** modal.
2. Switch between module tabs (**Salary Payment**, **SSNIT**, **PETRA**, **GRA PAYE**, **Bank Details**, **Contracts**).
3. Check/uncheck columns, drag-and-drop to reorder Excel column positions, add **Custom Columns**, or click **Clone from Client** to copy an existing configuration.
4. Click **Preview Excel** or **Save** to apply changes immediately to template downloads.

---

## 3. Employee Portal, Contacts, Ghana Card & PIN Management

Located under **Database** in the sidebar:
- **Employee Portal (`/employeeportal`)**: Add single employees, **Download Template**, **Bulk Upload** via `.xlsx`, edit records, or **Archive** exited staff to `/employeearchived`.
- **Employee Contact (`/employeecontact`)**: Maintain phone numbers and email addresses for SMS/payslip delivery.
- **Ghana Card (`/ghana-card`)**: Search, update, and verify staff Ghana Card numbers.
- **General Pin Code (`/employeepincode`) & Twillium Pin Code (`/twelliumpincode`)**: Generate and manage 4-digit PIN codes and dispatch PIN SMS notifications.
- **Twillium Accra 2 (`/twelliumaccra2`)**: Manage dedicated Twillium Accra 2 staff/payroll records.

---

## 4. SSNIT, Bank Details, Bank Codes & PETRA Management

### 4.1 Bank Codes & Bank Details (`/bankcodes`, `/bankdetails`)
1. Maintain official bank codes and branch codes under **BankCodes** (`/bankcodes`).
2. Under **SSNIT & BANK -> Bank Details** (`/bankdetails`), download the template, bulk upload employee bank accounts, or export verified bank schedules.

### 4.2 SSNIT Details (`/ssnitdetails`)
1. Search by Full Name, partial name, Staff ID, SSNIT Number, or Ghana Card.
2. Click **Bulk Upload** to import SSNIT numbers (the engine auto-detects headers and splits full names when needed).
3. Click **Export Excel** to download statutory SSNIT schedules.

### 4.3 PETRA (Tier 2/3) Details & Payments (`/petradetails`, `/petra-payment/*`)
1. View or update Petra IDs and Tier 2/3 details under **SSNIT & BANK -> Tier2/PETRA Details**.
2. Use **PETRA Payment** in the sidebar for client-specific 5% PETRA schedules and Excel exports.

---

## 5. Contract Management & Automated Renewals

Under **CONTRACT** in the sidebar:
1. Select **Melcom** (`/contracts`, `/contract_renewals`) or a client-specific contract section (`/{client}/contracts`, `/{client}/contract-renewals`).
2. Click **Create Renewal** or **Bulk Upload** to enter contract terms, start/end dates, HR issuer email, and employee email.
3. Saving automatically generates an **Unsigned PDF Addendum** and emails it to the employee (CC HR).
4. Once signed, click **Activate / Sign** to mark the renewal active and automatically email the **Signed PDF Addendum** to HR/Issuer.

---

## 6. Payroll Uploads, Custom Columns & Overtime (OT) Processing

### 6.1 Manage Payroll Columns (`/admin/payroll-columns`)
1. Administrators can add custom columns per client (or globally) and assign each column to a payslip section (`earnings`, `deductions`, `tax_reference`, `info`, or Twellium OT columns), plus configure `header_aliases` for automatic Excel matching.

### 6.2 Monthly Payroll Upload (`Salary Payment`)
1. Select the client under **Salary Payment** in the sidebar and choose the target **Month**.
2. Click **Template** to download the current `.xlsx` template (automatically augmented with any custom columns).
3. Click **Upload Payroll** and select the completed Excel/CSV file.
   - The system reads raw calculated values, maps headers dynamically (including aliases such as `Bank Transfer` for Net Pay), and filters fields safely against the monthly table schema.
4. Use **Export** to download the salary summary Excel (Staff ID, Name, Shop/Dept, Bank, Account, Branch Code, Branch, Net Pay) or **Delete** to clear and re-upload a month.

### 6.3 Twellium Kumasi Overtime (OT) Upload
1. On the **Twellium** payroll page, use the **Overtime (OT)** toolbar to **Download OT Template**, **Upload OT**, **Export OT**, or **Delete OT** for the selected month.
2. Uploaded OT hours and amounts (Workday, Offday/Holiday, Special Day, Total OT, plus any custom OT columns) automatically populate Twellium payslips.

### 6.4 Headcount (Monthly & Yearly)
- Open **Salary Payment -> Headcount (Monthly & Yearly)** to review monthly and annual headcount trends across clients.

---

## 7. Payslip Viewing, Bulk PDF Export & Email Dispatch

Navigate to **Payslips** in the sidebar and select the client and month:
1. **Web Preview & Single PDF**: Click **View** or **Download PDF** on any employee row.
2. **Bulk PDF Export**: Select employees (or **All**) and click **Bulk Download PDFs** to generate 3-per-page bulk PDFs (or a packaged `.zip` for large batches > 90 staff).
3. **Email Payslips**: Dispatch individual or bulk PDF payslips directly to employees with valid email addresses.
4. **Client-Specific Layouts**: Dedicated templates automatically apply for **Avara** (exact `WEEKEND_OVERTIME_HRS` and `SSNIT EE 0.5%`), **Century** (including `BACKPAY PAID` in Earnings & Deductions, `Salary Advance`, and `Overtime Tax`), **In-House**, **Jaykay**, **Melcom**, **Twellium**, **Transsion BFA**, **OFI BWH**, **Bunge**, **Shefer**, **Honda**, **Drivers**, and **PZ**.

---

## 8. GRA PAYE Portal

1. Navigate to **GRA -> GRA PAYE Portal** (`/paye-portal`).
2. Select client and payroll month to compute and export GRA-compliant monthly PAYE schedules.

---

## 9. Leave Management, Attendance, Documents & Complaints

- **Leave System (`/leave-applications`, `/employee-leaves`)**: Staff or HR submit leave requests with manager email; managers approve/reject via a secure email link (no login required), updating leave balances automatically.
- **Attendance (`/attendance`)**: Upload biometric logs/employees and export monthly attendance summaries.
- **Documents (`/documents`) & Receipts (`/receipts`)**: Store and manage employee documents and payment receipts.
- **Complaints (`/complaints`)**: Log, track, and resolve employee complaints and status updates.

---

## 10. Performance Tracker & In-House KPIs

- **Performance Tracker (`/performance`)**: Track client/staff performance metrics.
- **In-House KPIs**: Manage KPI templates, employee scorecards, supervisor/HOD reviews (`is_supervisor_or_hod`), and export formatted **KPI Scorecard PDFs**.

---

## 11. HR Audits & Statutory Reports

Under **HR Audit** in the sidebar:
- **Bank Audit** (`/hr-audit/bank`)
- **SSNIT Audit** (`/hr-audit/ssnit`)
- **PETRA Audit** (`/hr-audit/petra`)
- **Contacts Audit** (`/hr-audit/contacts`)
- **Ghana Card Audit** (`/ghana-card`)
- **New Joiners** (`/hr-audit/new-joiners`) & **Exited Staff** (`/hr-audit/exited-staff`)
- **Melcom Basic** (`/hr-audit/melcom-basic`)

Click **Export Excel** on any audit view to download compliance reports.

---

## 12. IT Asset Management & Employee Archiving

- **IT Assets (`/it-assets`, `/it-assets/archived`)**: Register laptops, phones, SIM cards, and accessories, track assignments, and archive returned/retired assets.
- **Employee Archive (`/employeearchived`)**: Retain historical records for exited staff without cluttering active lists.

---

## 13. System Administration (Users, Roles & Permissions)

System Administrators manage access under **Admin Management**:
1. **Users (`/admin/users`)**: Create/edit user accounts, assign roles, scope client access, and set `Super Admin` or `Supervisor / HOD` flags.
2. **Roles (`/admin/roles`)**: Configure granular module and client permissions via Spatie Laravel Permission.
