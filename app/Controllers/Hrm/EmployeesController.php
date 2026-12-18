<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Models\Hrm\DesignationModel;
use App\Models\Hrm\EmploymentTypeModel;
use App\Services\Hrm\EmployeeService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class EmployeesController extends BaseHrController
{
    public function __construct(
        private readonly EmployeeService $employees = new EmployeeService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $filters = [
            'department_id'      => $this->request->getGet('department_id'),
            'branch_id'          => $this->request->getGet('branch_id'),
            'status'             => $this->request->getGet('status'),
            'employment_type_id' => $this->request->getGet('employment_type_id'),
            'search'             => $this->request->getGet('search'),
        ];

        $limit  = max(10, min(200, (int) ($this->request->getGet('length') ?: 50)));
        $offset = max(0, (int) ($this->request->getGet('start') ?: 0));

        $res = $this->employees->listEmployees($this->tenantId(), $filters, $this->userId(), $this->canViewAll(), $limit, $offset);

        if ($this->wantsJson()) {
            return crm_json_success('Employees loaded', ['total' => $res['total'], 'employees' => $res['rows']]);
        }

        return view('hrm/employees/index', array_merge($this->sharedLookups(), [
            'title'       => 'Employee Directory',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Employees']],
            'empList'     => $res['rows'],
            'totalEmp'    => $res['total'],
            'filters'     => $filters,
        ]));
    }

    public function createForm(): string
    {
        return view('hrm/employees/create', array_merge($this->sharedLookups(), [
            'title'       => 'Add Employee',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Employees', 'url' => '/hr/employees'], ['label' => 'Add Employee']],
        ]));
    }

    public function create(): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->employees->createEmployee($this->tenantId(), $payload, $this->userId());
        return $res['ok']
            ? crm_json_success('Employee created.', $res['employee'], 201)
            : crm_json_error($res['message'] ?? 'Validation failed.', [], 422);
    }

    public function show(int $id): string|ResponseInterface|RedirectResponse
    {
        $viewerEmp = $this->currentEmployee();
        $isOwn = $viewerEmp && (int) $viewerEmp['id'] === $id;
        $detail = $this->employees->getEmployeeDetail($this->tenantId(), $id, $this->canSalaryView() || $isOwn, $this->canConfidentialDocs() || $isOwn);
        if (! $detail) {
            if ($this->wantsJson()) return crm_json_error('Employee not found.', [], 404);
            return redirect()->to('/hr/employees')->with('error', 'Employee not found.');
        }

        if (! $this->canViewAll() && ! $isOwn && (int) ($detail['employee']['reporting_manager_id'] ?? 0) !== (int) ($viewerEmp['id'] ?? 0)) {
            if ($this->wantsJson()) return crm_json_error('Forbidden.', [], 403);
            return redirect()->to('/hr/ess')->with('error', 'Access denied.');
        }

        if ($this->wantsJson()) {
            return crm_json_success('Employee loaded', $detail);
        }

        return view('hrm/employees/show', array_merge($this->sharedLookups(), [
            'title'       => $detail['employee']['employee_code'] . ' — ' . $detail['employee']['full_name'],
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Employees', 'url' => '/hr/employees'], ['label' => $detail['employee']['employee_code']]],
            'detail'      => $detail,
            'canSalary'   => $this->canSalaryView() || $isOwn,
            'canDocs'     => $this->canConfidentialDocs() || $isOwn,
        ]));
    }

    public function update(int $id): ResponseInterface
    {
        $res = $this->employees->updateSection($this->tenantId(), $id, $this->getPayload(), $this->userId());
        return $res['ok'] ? crm_json_success('Employee updated.', $res['employee']) : crm_json_error($res['message'], [], 422);
    }

    public function archive(int $id): ResponseInterface
    {
        $res = $this->employees->archiveEmployee($this->tenantId(), $id, $this->userId());
        return $res['ok'] ? crm_json_success($res['message']) : crm_json_error($res['message'], [], 404);
    }

    public function documents(): string
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        $docs = $db->table('hr_employee_documents d')
            ->select('d.*, e.employee_code, e.full_name')
            ->join('hr_employees e', 'e.id = d.employee_id', 'inner')
            ->where('d.tenant_id', $tid)
            ->orderBy('d.created_at', 'DESC')
            ->get()
            ->getResultArray();

        return view('hrm/employees/documents', array_merge($this->sharedLookups(), [
            'title'       => 'Employee Documents',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Documents']],
            'docs'        => $docs,
        ]));
    }

    public function uploadDocument(int $employeeId): ResponseInterface
    {
        $file = $this->request->getFile('file');
        if (! $file || ! $file->isValid()) {
            return crm_json_error('Select a valid document file.', [], 422);
        }
        $ext = strtolower($file->getClientExtension());
        if (! in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'docx'], true)) {
            return crm_json_error('Unsupported file type.', [], 422);
        }
        $dir = WRITEPATH . 'uploads/hr/docs/' . $this->tenantId() . '/' . $employeeId;
        if (! is_dir($dir)) mkdir($dir, 0775, true);
        $stored = $file->getRandomName();
        $file->move($dir, $stored);

        $db = Database::connect();
        $db->table('hr_employee_documents')->insert([
            'tenant_id'       => $this->tenantId(),
            'employee_id'     => $employeeId,
            'document_type'   => $this->request->getPost('document_type') ?: 'Other Document',
            'document_title'  => $this->request->getPost('document_title') ?: $file->getClientName(),
            'file_name'       => $file->getClientName(),
            'stored_path'     => 'uploads/hr/docs/' . $this->tenantId() . '/' . $employeeId . '/' . $stored,
            'mime_type'       => $file->getClientMimeType(),
            'file_size'       => $file->getSize(),
            'is_confidential' => $this->request->getPost('is_confidential') !== '0' ? 1 : 0,
            'uploaded_by'     => $this->userId(),
            'created_at'      => date('Y-m-d H:i:s'),
            'updated_at'      => date('Y-m-d H:i:s'),
        ]);
        return crm_json_success('Document uploaded securely.', ['id' => (int) $db->insertID()], 201);
    }

    public function downloadDocument(int $docId): ResponseInterface
    {
        $doc = Database::connect()->table('hr_employee_documents')->where('id', $docId)->where('tenant_id', $this->tenantId())->get()->getRowArray();
        if (! $doc) return $this->response->setStatusCode(404)->setBody('Not found');

        $viewer = $this->currentEmployee();
        $isOwn = $viewer && (int) $viewer['id'] === (int) $doc['employee_id'];
        if ((int) $doc['is_confidential'] === 1 && ! $this->canConfidentialDocs() && ! $isOwn) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }
        $path = WRITEPATH . $doc['stored_path'];
        if (! is_file($path)) return $this->response->setStatusCode(404)->setBody('File missing');
        return $this->response->download($path, null)->setFileName($doc['file_name']);
    }

    public function verifyDocument(int $docId): ResponseInterface
    {
        $payload = $this->getPayload();
        $status = ($payload['status'] ?? 'Verified') === 'Rejected' ? 'Rejected' : 'Verified';
        Database::connect()->table('hr_employee_documents')->where('id', $docId)->where('tenant_id', $this->tenantId())->update([
            'verified_status' => $status,
            'verified_by'     => $this->userId(),
            'verified_at'     => date('Y-m-d H:i:s'),
        ]);
        return crm_json_success("Document marked {$status}.");
    }

    public function masters(): string
    {
        $type = $this->request->getGet('type') ?: 'designations';
        return view('hrm/employees/masters', array_merge($this->sharedLookups(), [
            'title'       => 'HR Masters (Departments, Designations & Employment Types)',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'HR Masters']],
            'activeTab'   => $type,
        ]));
    }

    public function saveMaster(): ResponseInterface
    {
        $payload = $this->getPayload();
        $kind = (string) ($payload['kind'] ?? 'designation');
        $tid  = $this->tenantId();
        if ($kind === 'designation') {
            (new DesignationModel())->insert([
                'tenant_id'     => $tid,
                'department_id' => ! empty($payload['department_id']) ? (int) $payload['department_id'] : null,
                'code'          => strtoupper(trim((string) $payload['code'])),
                'name'          => trim((string) $payload['name']),
                'level_grade'   => $payload['level_grade'] ?? null,
                'status'        => 'Active',
            ]);
        } elseif ($kind === 'employment_type') {
            (new EmploymentTypeModel())->insert([
                'tenant_id'   => $tid,
                'code'        => strtoupper(trim((string) $payload['code'])),
                'name'        => trim((string) $payload['name']),
                'description' => $payload['description'] ?? null,
                'status'      => 'Active',
            ]);
        }
        return crm_json_success('Saved.', [], 201);
    }

    public function exits(): string
    {
        $db = Database::connect();
        $records = $db->table('hr_offboarding_records ex')
            ->select('ex.*, e.employee_code, e.full_name, d.name as department_name')
            ->join('hr_employees e', 'e.id = ex.employee_id', 'inner')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->where('ex.tenant_id', $this->tenantId())
            ->orderBy('ex.id', 'DESC')
            ->get()
            ->getResultArray();

        return view('hrm/employees/exit', array_merge($this->sharedLookups(), [
            'title'       => 'Employee Exit & Offboarding',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Employee Exit']],
            'exitRecords' => $records,
        ]));
    }

    public function initiateExit(): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->employees->initiateExit($this->tenantId(), (int) ($payload['employee_id'] ?? 0), $payload, $this->userId());
        return $res['ok'] ? crm_json_success('Exit initiated.', $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function approveExit(int $exitId): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->employees->approveExit($this->tenantId(), $exitId, (string) ($payload['stage'] ?? 'hr'), $this->userId());
        return $res['ok'] ? crm_json_success('Offboarding updated.') : crm_json_error($res['message'], [], 404);
    }
}
