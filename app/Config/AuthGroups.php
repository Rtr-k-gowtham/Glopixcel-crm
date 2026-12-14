<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Shield\Config\AuthGroups as ShieldAuthGroups;

class AuthGroups extends ShieldAuthGroups
{
    public string $defaultGroup = 'sales_executive';

    /**
     * @var array<string, array<string, string>>
     */
    public array $groups = [
        'superadmin' => [
            'title'       => 'Super Admin',
            'description' => 'Full platform governance, security, users, masters, CRM, and Task Management operations.',
        ],
        'admin' => [
            'title'       => 'Admin',
            'description' => 'Administrative control over CRM records, masters, reports, users, and company-wide Task Management.',
        ],
        'company_admin' => [
            'title'       => 'Company Admin',
            'description' => 'Manage company projects, milestones, schedules, workload, approvals, departments, and reports.',
        ],
        'project_manager' => [
            'title'       => 'Project Manager',
            'description' => 'Manage assigned projects, milestones, project tasks, schedules, approvals, and project reports.',
        ],
        'department_manager' => [
            'title'       => 'Department Manager',
            'description' => 'Manage department tasks, workload distribution, schedules, and departmental approvals.',
        ],
        'team_leader' => [
            'title'       => 'Team Leader',
            'description' => 'Assign tasks to team members, review submissions, and track subtasks and progress.',
        ],
        'sales_manager' => [
            'title'       => 'Sales Manager',
            'description' => 'Manage team leads, follow-ups, meetings, imports, exports, reports, and sales tasks.',
        ],
        'sales_executive' => [
            'title'       => 'Sales Executive',
            'description' => 'Create and manage assigned leads, follow-ups, meetings, and assigned tasks.',
        ],
        'employee' => [
            'title'       => 'Employee',
            'description' => 'Execute assigned tasks, log timesheets, collaborate via comments/files, and submit deliverables.',
        ],
        'client_user' => [
            'title'       => 'Client User',
            'description' => 'External portal access to explicitly shared client projects, feedback, and deliverable approvals.',
        ],
    ];

    /**
     * @var array<string, string>
     */
    public array $permissions = [
        // Existing CRM permissions
        'crm.view'             => 'View leads, follow-ups, meetings, dashboard, and reports',
        'crm.create'           => 'Create leads, follow-ups, and meetings',
        'crm.edit'             => 'Edit leads, follow-ups, and meetings',
        'crm.delete'           => 'Soft delete leads and cancel/delete records',
        'crm.import'           => 'Bulk upload leads via Smart Import',
        'crm.import_rollback'  => 'Rollback completed Smart Import batches',
        'crm.import_aliases'   => 'Approve and manage organization-wide import aliases',
        'crm.export'           => 'Export Excel, CSV, and PDF reports',
        'users.manage'         => 'Create, edit, activate, and deactivate CRM users',
        'masters.manage'       => 'Manage Lead Types, Volumes, Products, and CRM Settings',

        // Enterprise Task & Project Management permissions
        'tm.view'              => 'Access Task Management workspace and assigned tasks/projects',
        'tm.view_all'          => 'View organization-wide tasks, projects, schedules, and workloads',
        'tm.create'            => 'Create tasks, subtasks, checklists, and personal items',
        'tm.edit'              => 'Edit task details, progress, and statuses',
        'tm.delete'            => 'Soft delete tasks and subtasks',
        'tm.projects'          => 'Create, edit, duplicate, and manage projects',
        'tm.milestones'        => 'Create and manage project milestones',
        'tm.assign'            => 'Assign, reassign, and delegate tasks to employees',
        'tm.schedule'          => 'Schedule tasks, reschedule via calendar/scheduler, and override conflicts',
        'tm.approve'           => 'Approve, reject, or request changes on submitted tasks',
        'tm.timesheets'        => 'Start/stop timers and submit personal timesheets',
        'tm.timesheets_approve'=> 'Review and approve team timesheets',
        'tm.templates'         => 'Create and manage task and project templates',
        'tm.automation'        => 'Configure task workflow automation rules',
        'tm.reports'           => 'View and export Task Management analytics reports',
        'tm.settings'          => 'Configure companies, branches, departments, holidays, and TM settings',
        'tm.archive'           => 'Archive and restore completed or cancelled projects and tasks',
        'tm.bulk'              => 'Perform bulk task actions and CSV/Excel task imports',
        'tm.client_portal'     => 'View shared client projects and approve deliverables',
    ];

    /**
     * @var array<string, list<string>>
     */
    public array $matrix = [
        'superadmin' => [
            'crm.*',
            'users.*',
            'masters.*',
            'tm.*',
        ],
        'admin' => [
            'crm.view',
            'crm.create',
            'crm.edit',
            'crm.delete',
            'crm.import',
            'crm.import_rollback',
            'crm.import_aliases',
            'crm.export',
            'users.manage',
            'masters.manage',
            'tm.view',
            'tm.view_all',
            'tm.create',
            'tm.edit',
            'tm.delete',
            'tm.projects',
            'tm.milestones',
            'tm.assign',
            'tm.schedule',
            'tm.approve',
            'tm.timesheets',
            'tm.timesheets_approve',
            'tm.templates',
            'tm.automation',
            'tm.reports',
            'tm.settings',
            'tm.archive',
            'tm.bulk',
        ],
        'company_admin' => [
            'crm.view',
            'crm.create',
            'crm.edit',
            'crm.export',
            'users.manage',
            'tm.view',
            'tm.view_all',
            'tm.create',
            'tm.edit',
            'tm.delete',
            'tm.projects',
            'tm.milestones',
            'tm.assign',
            'tm.schedule',
            'tm.approve',
            'tm.timesheets',
            'tm.timesheets_approve',
            'tm.templates',
            'tm.automation',
            'tm.reports',
            'tm.settings',
            'tm.archive',
            'tm.bulk',
        ],
        'project_manager' => [
            'crm.view',
            'tm.view',
            'tm.create',
            'tm.edit',
            'tm.delete',
            'tm.projects',
            'tm.milestones',
            'tm.assign',
            'tm.schedule',
            'tm.approve',
            'tm.timesheets',
            'tm.timesheets_approve',
            'tm.templates',
            'tm.reports',
            'tm.archive',
            'tm.bulk',
        ],
        'department_manager' => [
            'crm.view',
            'tm.view',
            'tm.create',
            'tm.edit',
            'tm.assign',
            'tm.schedule',
            'tm.approve',
            'tm.timesheets',
            'tm.timesheets_approve',
            'tm.templates',
            'tm.reports',
            'tm.bulk',
        ],
        'team_leader' => [
            'crm.view',
            'tm.view',
            'tm.create',
            'tm.edit',
            'tm.assign',
            'tm.schedule',
            'tm.approve',
            'tm.timesheets',
            'tm.reports',
        ],
        'sales_manager' => [
            'crm.view',
            'crm.create',
            'crm.edit',
            'crm.delete',
            'crm.import',
            'crm.export',
            'tm.view',
            'tm.create',
            'tm.edit',
            'tm.assign',
            'tm.schedule',
            'tm.approve',
            'tm.timesheets',
            'tm.reports',
        ],
        'sales_executive' => [
            'crm.view',
            'crm.create',
            'crm.edit',
            'tm.view',
            'tm.create',
            'tm.edit',
            'tm.timesheets',
        ],
        'employee' => [
            'tm.view',
            'tm.create',
            'tm.edit',
            'tm.timesheets',
        ],
        'client_user' => [
            'tm.view',
            'tm.client_portal',
        ],
    ];
}
