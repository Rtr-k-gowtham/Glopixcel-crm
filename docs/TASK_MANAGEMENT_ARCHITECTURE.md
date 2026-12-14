# Glopixcel CRM — Enterprise Task & Project Management Module Architecture

## 1. Existing CRM Integration Analysis

### Reused Entities & Services
| Existing CRM Component | Location | Integration Strategy |
| :--- | :--- | :--- |
| **Authentication & Sessions** | CodeIgniter Shield (`users`, `auth_groups_users`, `crm.auth` filter) | Reused verbatim. No custom user auth tables created. |
| **Role-Based Access Control** | `app/Config/AuthGroups.php`, `crm.perm` filter | Extended with `company_admin`, `project_manager`, `department_manager`, `team_leader`, `employee`, `client_user` groups and `tm.*` permissions. |
| **Users & Tenants** | `users` (`id`, `full_name`, `phone_number`, `tenant_id`, `active`) | Reused for all assignees, project managers, reviewers, watchers, and timesheet owners. `tenant_id` provides strict company isolation. |
| **Leads & Deals** | `leads`, `deals`, `activity_logs` | `tm_tasks` links via `crm_entity_type` (`lead`, `deal`) and `crm_entity_id`. Creating or completing CRM-linked tasks writes directly to `activity_logs` and surfaces in Related Tasks tabs on Lead/Deal detail pages. |
| **Notifications** | `notifications` (`NotificationModel`) | Task assignments, mentions, approvals, overdue warnings, and escalations emit rows into the existing `notifications` table plus optional SMTP emails. |
| **UI System & Layout** | `app/Views/layouts/app.php`, `components/sidebar.php`, `public/assets/css/variables.css`, `app.js` | Same `#9224CC` primary token, Inter font, 12–13px compact enterprise sizing, `Glopixcel.apiFetch`, DataTables, Select2, FullCalendar, Chart.js, Flatpickr, SweetAlert2, and SortableJS. |

### Identified Missing Organizational Dependencies & Compatible Resolution
The prompt calls for multi-company (`tenant_id`), branch, department, holiday, and employee leave/working-hours capacity awareness. Because the base CRM only stored `users.tenant_id` and free-text `company_name` on leads, the module introduces compatible normalized tables prefixed with `tm_` (`tm_companies`, `tm_branches`, `tm_departments`, `tm_employee_profiles`, `tm_holidays`, `tm_employee_leaves`) without duplicating or altering existing auth tables.

---

## 2. Entity-Relationship Diagram

```mermaid
erDiagram
    users ||--o| tm_employee_profiles : has_profile
    users ||--o{ tm_employee_leaves : requests
    tm_companies ||--o{ tm_branches : contains
    tm_companies ||--o{ tm_departments : contains
    tm_companies ||--o{ tm_holidays : observes
    tm_companies ||--o{ tm_projects : owns
    tm_companies ||--o{ tm_tasks : scopes

    tm_projects ||--o{ tm_project_members : has_members
    tm_projects ||--o{ tm_milestones : contains
    tm_projects ||--o{ tm_tasks : groups
    tm_milestones ||--o{ tm_tasks : organizes

    tm_tasks ||--o{ tm_tasks : subtasks
    tm_tasks ||--o{ tm_task_assignees : assigned_to
    tm_tasks ||--o{ tm_task_watchers : watched_by
    tm_tasks ||--o{ tm_task_dependencies : depends_on
    tm_tasks ||--o{ tm_task_checklists : checklist_items
    tm_tasks ||--o{ tm_task_comments : comments
    tm_tasks ||--o{ tm_task_attachments : files
    tm_tasks ||--o{ tm_task_status_history : status_audit
    tm_tasks ||--o{ tm_task_assignment_history : assignment_audit
    tm_tasks ||--o{ tm_task_activity_logs : activity_audit
    tm_tasks ||--o{ tm_task_schedules : scheduled_blocks
    tm_tasks ||--o{ tm_time_entries : time_logs
    tm_tasks ||--o{ tm_task_approvals : approval_requests
    tm_tasks ||--o{ tm_extension_requests : extension_requests

    tm_task_approvals ||--o{ tm_task_approval_steps : approval_steps
    tm_timesheets ||--o{ tm_time_entries : aggregates
    tm_timesheets ||--o{ tm_timesheet_approvals : reviewed_by
    tm_task_recurrence_rules ||--o{ tm_task_recurrence_instances : generates
    tm_task_templates ||--o{ tm_template_items : defines
    tm_automation_rules ||--o{ tm_automation_logs : executes
```

---

## 3. Database Dictionary (Summary)

| Table | Purpose | Key Columns & Constraints |
| :--- | :--- | :--- |
| `tm_companies` | Tenant/company registry mapped to `users.tenant_id` | `id`, `tenant_id`, `code` (unique per tenant), `name`, `timezone`, `work_start`, `work_end`, `daily_capacity_hours`, `status` |
| `tm_branches` | Physical/regional offices per company | `id`, `tenant_id`, `company_id`, `code`, `name`, `city`, `timezone`, `status` |
| `tm_departments` | Organizational departments with manager | `id`, `tenant_id`, `company_id`, `branch_id`, `code`, `name`, `manager_id` |
| `tm_employee_profiles` | HR capacity metadata linked to `users.id` | `id`, `tenant_id`, `user_id` (unique), `company_id`, `branch_id`, `department_id`, `designation`, `daily_capacity_hours`, `skills_json`, `hourly_rate` |
| `tm_holidays` | Company/branch holiday calendar | `id`, `tenant_id`, `company_id`, `branch_id`, `holiday_date`, `name`, `is_optional` |
| `tm_employee_leaves` | Employee approved/pending leave spans | `id`, `tenant_id`, `user_id`, `start_date`, `end_date`, `leave_type`, `status`, `reason` |
| `tm_sequences` | Concurrency-safe auto-number sequences | `id`, `tenant_id`, `seq_key` (unique with tenant), `last_number` |
| `tm_projects` | Client & internal projects | `id`, `tenant_id`, `project_code` (unique), `name`, `project_type`, `lead_id`, `deal_id`, `customer_name`, `company_id`, `branch_id`, `department_id`, `manager_id`, `status`, `priority`, `progress_percent`, `start_date`, `expected_end_date`, `actual_end_date`, `estimated_hours`, `budget`, `billing_type`, `is_template`, `deleted_at` |
| `tm_project_members` | Project team roles & permissions | `id`, `tenant_id`, `project_id`, `user_id`, `role`, `is_external` |
| `tm_milestones` | Optional project milestones with weights & criteria | `id`, `tenant_id`, `milestone_code`, `project_id`, `name`, `owner_id`, `start_date`, `due_date`, `completion_date`, `estimated_hours`, `weight`, `progress_percent`, `status`, `completion_criteria`, `deleted_at` |
| `tm_tasks` | Unified tasks (project, milestone, independent, dept, personal, recurring, subtasks) | `id`, `tenant_id`, `task_code` (unique), `title`, `description`, `task_type`, `company_id`, `branch_id`, `department_id`, `project_id` (nullable), `milestone_id` (nullable), `parent_task_id` (nullable), `crm_entity_type`, `crm_entity_id`, `primary_assignee_id`, `owner_id`, `assigned_by`, `reviewer_id`, `priority`, `status`, `schedule_state`, `planned_start_date`, `planned_start_time`, `due_date`, `due_time`, `scheduled_publish_at`, `estimated_hours`, `actual_hours`, `progress_percent`, `approval_required`, `is_billable`, `visibility`, `is_template`, `recurrence_rule_id`, `deleted_at` |
| `tm_task_assignees` | Multi-assignee mapping + acknowledgement | `id`, `tenant_id`, `task_id`, `user_id`, `role`, `acknowledged_at`, `assigned_by` |
| `tm_task_watchers` | Task followers/watchers | `id`, `tenant_id`, `task_id`, `user_id` |
| `tm_task_dependencies` | Predecessor/successor links (`FS`, `SS`, `FF`, `SF`) + lag | `id`, `tenant_id`, `task_id`, `depends_on_task_id`, `dependency_type`, `lag_hours` |
| `tm_task_checklists` | Granular task checklists | `id`, `tenant_id`, `task_id`, `title`, `is_completed`, `completed_by`, `completed_at`, `responsible_user_id`, `sort_order` |
| `tm_task_comments` | Threaded task discussions with `@mentions` | `id`, `tenant_id`, `task_id`, `parent_comment_id`, `user_id`, `body`, `mentions_json`, `is_internal` |
| `tm_task_attachments` | Secure private file metadata (files stored in `writable/uploads/tm`) | `id`, `tenant_id`, `task_id`, `project_id`, `milestone_id`, `file_name`, `stored_path`, `mime_type`, `file_size`, `uploaded_by`, `attachment_type` |
| `tm_task_status_history` | Immutable workflow transition audit log | `id`, `tenant_id`, `task_id`, `from_status`, `to_status`, `changed_by`, `reason`, `comments`, `created_at` |
| `tm_task_assignment_history` | Assignment/reassignment audit log | `id`, `tenant_id`, `task_id`, `from_user_id`, `to_user_id`, `changed_by`, `action`, `reason`, `created_at` |
| `tm_task_activity_logs` | Granular entity event feed | `id`, `tenant_id`, `task_id`, `project_id`, `user_id`, `action`, `description`, `metadata_json`, `created_at` |
| `tm_task_schedules` | Scheduled time-blocks + conflict override audit | `id`, `tenant_id`, `task_id`, `user_id`, `start_datetime`, `end_datetime`, `is_all_day`, `has_conflict`, `override_reason`, `approved_by` |
| `tm_task_recurrence_rules` | Recurrence templates (`daily`, `weekly`, `monthly`, `yearly`, `custom`, `after_completion`) | `id`, `tenant_id`, `title`, `template_payload_json`, `frequency`, `interval_value`, `weekdays_json`, `working_day_rule`, `start_date`, `end_date`, `max_occurrences`, `due_offset_days`, `holiday_policy`, `missed_policy`, `status`, `occurrences_generated`, `next_run_date` |
| `tm_task_recurrence_instances` | Idempotent unique key `(rule_id, occurrence_date)` | `id`, `tenant_id`, `rule_id`, `task_id`, `occurrence_date`, `occurrence_number` |
| `tm_time_entries` | Running timer + manual logs (`source`: `timer`/`manual`) | `id`, `tenant_id`, `task_id`, `project_id`, `user_id`, `timesheet_id`, `work_date`, `started_at`, `paused_at`, `ended_at`, `accumulated_seconds`, `duration_minutes`, `is_running`, `is_billable`, `notes`, `edit_reason` |
| `tm_timesheets` | Weekly/daily aggregated employee timesheets | `id`, `tenant_id`, `user_id`, `period_start`, `period_end`, `total_minutes`, `billable_minutes`, `status`, `submitted_at`, `approved_by`, `approved_at`, `rejection_reason` |
| `tm_timesheet_approvals` | Timesheet approval history | `id`, `tenant_id`, `timesheet_id`, `reviewer_id`, `action`, `comments`, `created_at` |
| `tm_task_approvals` | Task submission & multi-level approval header | `id`, `tenant_id`, `task_id`, `submitted_by`, `current_level`, `status`, `completion_notes`, `actual_hours`, `submitted_at`, `decided_at` |
| `tm_task_approval_steps` | Sequential reviewer steps | `id`, `tenant_id`, `approval_id`, `step_order`, `reviewer_id`, `status`, `comments`, `decided_at` |
| `tm_task_templates` & `tm_template_items` | Reusable task & project blueprint templates | `id`, `tenant_id`, `name`, `category`, `scope`, `items` with relative day offsets & roles |
| `tm_tags` & `tm_task_tags` | Normalized tagging across tasks | `id`, `tenant_id`, `name`, `color` |
| `tm_custom_fields` & `tm_custom_field_values` | Tenant custom attributes | `id`, `tenant_id`, `entity_type`, `field_key`, `label`, `field_type`, `options_json` |
| `tm_saved_views` | Custom user/shared list & filter presets | `id`, `tenant_id`, `user_id`, `name`, `module`, `filters_json`, `is_shared` |
| `tm_automation_rules` & `tm_automation_logs` | Trigger-Condition-Action engine with loop guard | `id`, `tenant_id`, `name`, `trigger_event`, `conditions_json`, `actions_json`, `is_active`, `dedupe_key` |
| `tm_reminders` | Pre-deadline, overdue & escalation scheduler log | `id`, `tenant_id`, `task_id`, `user_id`, `reminder_type`, `escalation_level`, `scheduled_for`, `sent_at`, `dedupe_key` |
| `tm_extension_requests` | Employee deadline extension workflow | `id`, `tenant_id`, `task_id`, `requested_by`, `current_due_date`, `requested_due_date`, `reason`, `status`, `reviewed_by`, `review_notes` |
| `tm_settings` & `tm_cron_logs` | Tenant settings + locked idempotent job logs | `setting_key`, `setting_value`, `job_name`, `status`, `processed_count` |

---

## 4. Permission Matrix

| Capability | Super Admin | Company Admin / Admin | Project Manager | Dept Manager | Team Leader | Sales Manager | Employee / Sales Exec | Client User |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| `tm.view` (Workspace & assigned tasks) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Portal Only |
| `tm.view_all` (Org-wide visibility) | Yes | Yes | No | Dept | No | No | No | No |
| `tm.create` / `tm.edit` | Yes | Yes | Yes | Yes | Yes | Yes | Personal/Own | Feedback |
| `tm.delete` / `tm.archive` | Yes | Yes | Own Projects | Dept | No | No | No | No |
| `tm.projects` / `tm.milestones` | Yes | Yes | Yes | Dept | No | View | View | Shared |
| `tm.assign` / `tm.schedule` | Yes | Yes | Yes | Dept | Team | Team | No | No |
| `tm.approve` / `tm.timesheets_approve` | Yes | Yes | Yes | Dept | Review | Team | No | Deliverable |
| `tm.timesheets` (Timer & logs) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | No |
| `tm.templates` / `tm.automation` | Yes | Yes | Templates | Templates | No | No | No | No |
| `tm.reports` / `tm.bulk` | Yes | Yes | Project | Dept | Team | Team | Own | No |
| `tm.settings` | Yes | Yes | No | No | No | No | No | No |

---

## 5. REST API Endpoints

All endpoints enforce `crm.auth`, `crm_current_tenant_id()`, CSRF (for mutations), and object-level RBAC. Both canonical `/tasks`, `/projects`, `/calendar`, `/workload`, `/reports`, `/dashboard` endpoints (when `Accept: application/json` or AJAX) and `/api/tm/*` JSON endpoints are supported:

- **Dashboard**: `GET /api/tm/dashboard` (and `GET /tm/dashboard?format=json`)
- **Projects**: `GET /projects` / `GET /api/tm/projects`, `POST /projects`, `GET /projects/{id}`, `PATCH /projects/{id}`, `DELETE /projects/{id}`, `POST /projects/{id}/duplicate`, `POST /projects/{id}/restore`, `GET /projects/{id}/milestones`, `POST /projects/{id}/milestones`
- **Tasks**: `GET /tasks`, `POST /tasks`, `GET /tasks/{id}`, `PATCH /tasks/{id}`, `DELETE /tasks/{id}`, `POST /tasks/{id}/assign`, `POST /tasks/{id}/reassign`, `POST /tasks/{id}/acknowledge`, `POST /tasks/{id}/status`, `POST /tasks/{id}/schedule`, `POST /tasks/{id}/comments`, `POST /tasks/{id}/attachments`, `POST /tasks/{id}/checklists`, `PATCH /tasks/{id}/checklists/{itemId}`, `POST /tasks/{id}/dependencies`, `DELETE /tasks/{id}/dependencies/{depId}`, `POST /tasks/{id}/submit`, `POST /tasks/{id}/approve`, `POST /tasks/{id}/reject`, `POST /tasks/{id}/request-changes`, `POST /tasks/{id}/extension-request`, `POST /tasks/{id}/timer/start`, `POST /tasks/{id}/timer/pause`, `POST /tasks/{id}/timer/resume`, `POST /tasks/{id}/timer/stop`, `POST /tasks/bulk`
- **Planning, Time, Approvals, Reports**: `GET /calendar`, `GET /workload`, `POST /workload/redistribute`, `GET /tm/timesheets/data`, `POST /tm/timesheets/submit`, `POST /tm/timesheets/{id}/decide`, `GET /tm/approvals/data`, `GET /tm/reports/data`, `GET /tm/reports/export`

---

## 6. Background Jobs & Cron Setup

Single orchestrator command (or individual flags):

```bash
* * * * * cd /path/to/glopixcel-crm && php spark tm:cron >> writable/logs/tm-cron.log 2>&1
```

Handles atomically with database lock file `writable/cache/tm_cron.lock` and `tm_cron_logs`:
1. Activating scheduled tasks (`scheduled_publish_at <= now` -> `Scheduled` becomes active `Assigned` + notification).
2. Generating recurring task instances (`tm_task_recurrence_rules` -> `tm_task_recurrence_instances` idempotently).
3. Generating upcoming deadline reminders, dynamic overdue notifications, and multi-level manager escalations (`tm_reminders` dedupe keys prevent flooding).
4. Evaluating pending time-based automation rules (`tm_automation_rules`).

---

## 7. Installation, Deployment Checklist & Verification

### Installation Steps
1. Run migrations: `php spark migrate --all` (creates `tm_companies`, `tm_branches`, `tm_departments`, `tm_employee_profiles`, `tm_holidays`, `tm_employee_leaves`, `tm_sequences`, `tm_settings`, `tm_cron_logs`, and all 32 core `tm_*` tables).
2. Seed baseline development/reference records: `php spark db:seed TaskManagementSeeder`.
3. Ensure `writable/uploads/tm` and `writable/cache` are writable by the PHP/Apache worker user (attachments are never stored inside `public/`).
4. Configure system cron (`php spark tm:cron` every minute or every 5 minutes).
5. Ensure PHP `gd` extension is enabled for Dompdf/PhpSpreadsheet exports (`extension=gd` in `php.ini`).

### Production Deployment Checklist
- Configure MySQL 8 database credentials in `.env` (`database.default.*`) with `utf8mb4_unicode_ci`.
- Set `CI_ENVIRONMENT = production` and `app.forceGlobalSecureRequests = true` over HTTPS.
- Configure SMTP env vars (`email.SMTPHost`, `email.SMTPUser`, `email.SMTPPass`, `email.SMTPPort`, `email.SMTPCrypto`) for optional email notifications alongside in-app notifications.
- Assign users appropriate Shield groups (`company_admin`, `project_manager`, `department_manager`, `team_leader`, `employee`, `client_user`, or `superadmin`).

### Automated Verification Summary
- `tests/feature/TaskManagementTest.php` + `tests/feature/CrmFeatureTest.php`: **10 tests, 165 assertions passed** (verified independent/project/milestone tasks, milestone mismatch checks, progress rollups, future scheduled activation via `tm:cron`, conflict & leave/holiday detection with override reason audit, recurrence idempotency, circular dependency & transition blocking, persistent timers & manual logs, approval submission & rejection feedback, tenant & object-level RBAC isolation, per-record bulk authorization, CRM Lead activity timeline sync, all 15 TM reports, and all 21 TM/CRM HTML views).

### Known Limitations
- Local environment on this workstation uses SQLite (`writable/glopixcel_crm.sqlite`) while migrations and Query Builder code support both MySQL 8 (`InnoDB`, `utf8mb4`) and SQLite3. MySQL 8 triggers/locking should be smoke-tested in staging MySQL before cutover.
- Upstream `tests/feature/SmartImportTest.php:219` (from merged commit `ee3d922`, outside Task Management) still expects `3` inserted rows instead of `4` because `ee3d922` made `phone_number` optional in `ImportValidationService`.
