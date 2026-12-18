# Glopixcel CRM — Enterprise HRM Module Architecture

## 1. Existing CRM Integration Analysis

| CRM Component | Reuse / Integration Approach |
| :--- | :--- |
| **Users & Auth** | Reuses `users` table & Shield (`crm.auth`, `crm.perm`). `hr_employees.user_id` links 1-to-1 to `users.id` (no duplicate credentials). |
| **Companies, Branches & Departments** | Reuses `tm_companies`, `tm_branches`, and `tm_departments` (tenant-scoped via `tenant_id`). |
| **Task & Project Manager** | Onboarding, probation, document verification, and offboarding create tasks via `TaskService` into `tm_tasks`; Employee Profile aggregates `tm_projects` and `tm_tasks`. |
| **Notifications** | Reuses `notifications` table via `NotificationService` (in-app alerts + optional `.env` SMTP email). |
| **Finance Integration** | `hr_finance_postings`, `hr_salary_payments`, `hr_salary_advances`, and `hr_employee_loans` record idempotent payroll expense postings (`PAYRUN-YYYY-MM-{runId}`) without colliding with `sales_orders` or `invoices`. |
| **Biometric Attendance** | Exposes documented `BiometricAdapterInterface`; requires external hardware/API configuration and falls back transparently to Web Check-in, HR Manual Entry, and Excel/CSV Bulk Import. |

---

## 2. Database Entity-Relationship Overview

```mermaid
erDiagram
    users ||--o| hr_employees : links_account
    tm_companies ||--o{ hr_employees : scopes
    tm_branches ||--o{ hr_employees : locates
    tm_departments ||--o{ hr_employees : assigns
    hr_designations ||--o{ hr_employees : classifies
    hr_employment_types ||--o{ hr_employees : categorizes

    hr_employees ||--o{ hr_employee_documents : uploads
    hr_employees ||--o| hr_employee_bank_details : banks_with
    hr_employees ||--o{ hr_employee_history : audits
    hr_employees ||--o| hr_onboarding_records : onboarded_by
    hr_employees ||--o{ hr_probation_reviews : reviewed_in
    hr_employees ||--o{ hr_shift_assignments : scheduled_to
    hr_employees ||--o{ hr_attendance : logs_day
    hr_employees ||--o{ hr_leave_balances : accrues
    hr_employees ||--o{ hr_leave_requests : applies
    hr_employees ||--o{ hr_employee_salaries : paid_under
    hr_employees ||--o{ hr_payroll_items : computed_in
    hr_employees ||--o{ hr_payslips : receives
    hr_employees ||--o| hr_offboarding_records : exits_via

    hr_payroll_runs ||--o{ hr_payroll_items : contains
    hr_payroll_items ||--o{ hr_payroll_item_components : breaks_down
    hr_payroll_runs ||--o{ hr_payslips : generates
    hr_payroll_runs ||--o{ hr_finance_postings : posts_expense
```

---

## 3. Permission Matrix (HR Roles & Existing CRM Roles)

| Permission | Super Admin | Admin / HR Admin | HR Executive | Reporting Manager | Finance Manager | Employee / Sales |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| `hr.view` / `hr.ess` | Yes | Yes | Yes | Yes | Yes | ESS Only |
| `hr.view_all` | Yes | Yes | Yes | Subordinates | Yes | No |
| `hr.create` / `hr.edit` | Yes | Yes | Yes | Attendance/Team | No | Own ESS Req |
| `hr.archive` | Yes | Yes | No | No | No | No |
| `hr.approve` / `hr.reject` | Yes | Yes | Step 1 | Team Leave/Att | Payroll Fin | No |
| `hr.payroll_process` | Yes | Yes | Draft Prep | No | Yes | No |
| `hr.payroll_finalize` | Yes | Yes | No | No | Yes | No |
| `hr.salary_view` | Yes | Yes | Yes | No | Yes | Own Only |
| `hr.payslip_download` | Yes | Yes | Own | Own | All | Own Only |
| `hr.documents_confidential` | Yes | Yes | Yes | No | Tax Docs | Own Only |
| `hr.configure` / `hr.statutory_manage` | Yes | Yes | No | No | Statutory | No |
| `hr.import` / `hr.export` | Yes | Yes | Yes | Team Export | Finance Export | No |

---

## 4. Payroll Calculation Formula Specification

1. **Exact Decimal Arithmetic**: Monetary values use `DECIMAL(15,2)` in DB and `bcadd`/`bcsub`/`bcmul`/`bcdiv` (scale 6 intermediate, rounded to configurable nearest rupee / paise at line & net level).
2. **Payable Days**:
   - $\text{Base Days} = \text{Calendar Days in Month}$ (or configured working days basis).
   - $\text{Effective Employment Window}$: Clamped by `joining_date` (mid-month joiner prorating) and `last_working_date` (mid-month exit prorating).
   - $\text{LOP Days} = \text{Unpaid Leave} + \text{Unapproved Absence}$.
   - $\text{Payable Days} = \max(0, \text{Eligible Window Days} - \text{LOP Days})$.
3. **Prorated Earnings** (no double deduction of LOP):
   - $\text{Prorated Factor} = \frac{\text{Payable Days}}{\text{Month Days}}$.
   - Fixed/percentage earnings are multiplied by $\text{Prorated Factor}$, plus `Overtime`, `Bonus`, `Incentive`, `Arrears`, and `Reimbursements`.
4. **Deductions & Contributions**:
   - Employee Deductions = Configured effective-dated `PF`, `ESI`, `PT`, `TDS`, plus active `Loan EMI` & `Advance Recovery` (statutory components evaluated strictly from DB-configured percentages/caps/wage ceilings—never hardcoded).
   - Employer Contributions (`Employer PF`, `Employer ESI`) are stored separately in `CTC` breakdown and NOT subtracted from `Net Salary`.
   - $\text{Net Salary} = \max(0, \text{Gross Earnings} - \text{Total Employee Deductions})$.

---

## 5. Cron Automation

Single orchestrator command:
```bash
* * * * * cd /path/to/glopixcel-crm && php spark hr:cron >> writable/logs/hr-cron.log 2>&1
```
Supports idempotent locked execution (`writable/cache/hr_cron.lock` + `hr_cron_logs`):
- Monthly/annual leave accrual & expiry checks.
- Probation end & onboarding overdue notifications.
- Birthday, work anniversary & upcoming holiday notifications.
- Missing attendance / missing punch reminders.
- Scheduled employee status activations & effective-date exit deactivations (never deactivating user login before `last_working_date` unless explicitly requested).

---

## 6. Deployment & Rollback

1. `php spark migrate --all`
2. `php spark db:seed HrmSeeder`
3. Ensure `writable/uploads/hr` and `writable/cache` are writable (documents & payslips remain private outside `public/`).
4. Rollback migrations if needed cleanly via `php spark migrate:rollback -b <batch>`.

---

## 7. Automated Test Verification & Known Limitations

- **Feature & Integration Test Suite**: Executed `php -d extension=gd vendor/bin/phpunit tests/feature/HrmFeatureTest.php tests/feature/TaskManagementTest.php tests/feature/CrmFeatureTest.php` — **13 tests, 303 assertions passed** (0 failures, 0 errors; 1 PHPUnit warning for missing xdebug/pcov code coverage driver).
- **Verified Flows**: 8-step employee onboarding & CRM user link, duplicate prevention, Task Management task sync, probation confirmation, cross-midnight overnight attendance check-in/out, regularization audit snapshot, idempotent monthly leave accrual (`hr:cron`), overlapping leave blocking & ledger deductions, `bcmath` decimal payroll prorating, restricted formula validator blocking code injection, duplicate payroll lock, Dompdf company-branded Payslip PDF, idempotent `hr_finance_postings` (`PAYRUN-...`), CSV bulk import, RBAC & cross-tenant isolation, all 22 HR reports, and all 26 HR HTML screens.
- **Known Limitations**:
  - Biometric hardware polling is abstracted behind a configurable adapter (`biometric_adapter` setting); external hardware/vendor API endpoints must be configured in production.
  - Base CRM currently tracks Accounts Receivable (`sales_orders` / `invoices`) without an Accounts Payable ledger, so finalized payroll expenses post idempotently to `hr_finance_postings` for reconciliation and export.
  - Local workstation uses SQLite3 dev database while targeting MySQL 8 (`InnoDB`, `utf8mb4`); run staging verification on MySQL 8 before production cutover.
