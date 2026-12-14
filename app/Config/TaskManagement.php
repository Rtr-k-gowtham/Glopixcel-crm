<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class TaskManagement extends BaseConfig
{
    public string $projectPrefix   = 'PRJ';
    public string $milestonePrefix = 'MLS';
    public string $taskPrefix      = 'TSK';

    public string $defaultWorkStart = '09:30';
    public string $defaultWorkEnd   = '18:30';
    public float  $defaultDailyHours = 8.0;

    /** @var list<string> */
    public array $statuses = [
        'Draft',
        'Scheduled',
        'Assigned',
        'Acknowledged',
        'In Progress',
        'Submitted for Review',
        'Approved',
        'Completed',
        'On Hold',
        'Blocked',
        'Rejected',
        'Reopened',
        'Cancelled',
    ];

    /** @var list<string> */
    public array $terminalStatuses = ['Completed', 'Cancelled'];

    /** @var list<string> */
    public array $reasonRequiredStatuses = ['Rejected', 'Cancelled', 'Reopened'];

    /**
     * Allowed workflow transitions when dependency/approval guards pass.
     *
     * @var array<string, list<string>>
     */
    public array $allowedTransitions = [
        'Draft'                => ['Scheduled', 'Assigned', 'In Progress', 'Completed', 'Cancelled'],
        'Scheduled'            => ['Assigned', 'Acknowledged', 'In Progress', 'On Hold', 'Blocked', 'Cancelled'],
        'Assigned'             => ['Acknowledged', 'In Progress', 'On Hold', 'Blocked', 'Submitted for Review', 'Completed', 'Cancelled'],
        'Acknowledged'         => ['In Progress', 'On Hold', 'Blocked', 'Submitted for Review', 'Completed', 'Cancelled'],
        'In Progress'          => ['Submitted for Review', 'On Hold', 'Blocked', 'Completed', 'Cancelled'],
        'Submitted for Review' => ['Approved', 'Rejected', 'In Progress', 'Cancelled'],
        'Approved'             => ['Completed', 'Reopened'],
        'Rejected'             => ['In Progress', 'Assigned', 'Cancelled'],
        'On Hold'              => ['Assigned', 'In Progress', 'Cancelled'],
        'Blocked'              => ['Assigned', 'In Progress', 'On Hold', 'Cancelled'],
        'Completed'            => ['Reopened'],
        'Reopened'             => ['Assigned', 'In Progress', 'Submitted for Review', 'Completed', 'Cancelled'],
        'Cancelled'            => ['Reopened'],
    ];

    /** @var list<string> */
    public array $priorities = ['Low', 'Medium', 'High', 'Critical'];

    /** @var list<string> */
    public array $taskTypes = [
        'Project Task',
        'Milestone Task',
        'Independent Task',
        'Internal Operations',
        'Department Task',
        'Personal Task',
        'Customer Task',
        'CRM Lead Task',
        'Recurring Task',
    ];

    /** @var list<string> */
    public array $projectStatuses = ['Draft', 'Planned', 'Active', 'On Hold', 'Completed', 'Cancelled', 'Archived'];

    /** @var list<string> */
    public array $milestoneStatuses = ['Not Started', 'In Progress', 'At Risk', 'Delayed', 'Completed', 'On Hold'];
}
