<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Hrm extends BaseConfig
{
    public string $employeePrefix = 'GLX-EMP';
    public string $payslipPrefix  = 'PS';
    public string $payrollPrefix  = 'PAY';

    /** @var list<string> */
    public array $employeeStatuses = [
        'Draft',
        'Onboarding',
        'Probation',
        'Active',
        'Suspended',
        'Inactive',
        'Resigned',
        'Terminated',
    ];

    /** @var list<string> */
    public array $workModes = ['Office', 'Remote', 'Hybrid'];

    /** @var list<string> */
    public array $attendanceCodes = ['P', 'A', 'HD', 'L', 'WO', 'H', 'OD', 'MP', 'WFH'];

    /** @var list<string> */
    public array $payrollStatuses = [
        'Draft',
        'Processing',
        'Validation Failed',
        'Pending Approval',
        'Approved',
        'Finalized',
        'Partially Paid',
        'Paid',
        'Reversed',
    ];

    /** @var list<string> */
    public array $documentTypes = [
        'Identity Proof',
        'Educational Certificate',
        'Experience Certificate',
        'Offer Letter',
        'Appointment Letter',
        'Relieving Letter',
        'Tax / Statutory Form',
        'Other Document',
    ];

    /**
     * Allowed variable names in restricted salary formula evaluator.
     *
     * @var list<string>
     */
    public array $allowedFormulaVars = ['BASIC', 'GROSS', 'CTC', 'HRA', 'DA', 'SPECIAL', 'PAYABLE_DAYS', 'MONTH_DAYS'];
}
