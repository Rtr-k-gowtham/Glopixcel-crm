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
            'description' => 'Full platform governance, security, users, masters, and CRM operations.',
        ],
        'admin' => [
            'title'       => 'Admin',
            'description' => 'Administrative control over CRM records, masters, reports, and users.',
        ],
        'sales_manager' => [
            'title'       => 'Sales Manager',
            'description' => 'Manage team leads, follow-ups, meetings, imports, exports, and reports.',
        ],
        'sales_executive' => [
            'title'       => 'Sales Executive',
            'description' => 'Create and manage assigned leads, follow-ups, and meetings.',
        ],
    ];

    /**
     * @var array<string, string>
     */
    public array $permissions = [
        'crm.view'       => 'View leads, follow-ups, meetings, dashboard, and reports',
        'crm.create'     => 'Create leads, follow-ups, and meetings',
        'crm.edit'       => 'Edit leads, follow-ups, and meetings',
        'crm.delete'     => 'Soft delete leads and cancel/delete records',
        'crm.import'          => 'Bulk upload leads via Smart Import',
        'crm.import_rollback' => 'Rollback completed Smart Import batches',
        'crm.import_aliases'  => 'Approve and manage organization-wide import aliases',
        'crm.export'          => 'Export Excel, CSV, and PDF reports',
        'users.manage'   => 'Create, edit, activate, and deactivate CRM users',
        'masters.manage' => 'Manage Lead Types, Volumes, Products, and CRM Settings',
    ];

    /**
     * @var array<string, list<string>>
     */
    public array $matrix = [
        'superadmin' => [
            'crm.*',
            'users.*',
            'masters.*',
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
        ],
        'sales_manager' => [
            'crm.view',
            'crm.create',
            'crm.edit',
            'crm.delete',
            'crm.import',
            'crm.export',
        ],
        'sales_executive' => [
            'crm.view',
            'crm.create',
            'crm.edit',
        ],
    ];
}
