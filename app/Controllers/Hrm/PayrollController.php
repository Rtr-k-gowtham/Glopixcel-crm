<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Models\Hrm\SalaryComponentModel;
use App\Services\Hrm\PayrollService;
use App\Services\Hrm\PayslipService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class PayrollController extends BaseHrController
{
    public function __construct(
        private readonly PayrollService $payroll = new PayrollService(),
        private readonly PayslipService $payslips = new PayslipService()
    ) {
    }

    public function index(): string
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        $runs = $db->table('hr_payroll_runs')->where('tenant_id', $tid)->orderBy('payroll_year', 'DESC')->orderBy('payroll_month', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray();
        $postings = $db->table('hr_finance_postings fp')->select('fp.*, d.name as department_name')->join('tm_departments d', 'd.id = fp.department_id', 'left')->where('fp.tenant_id', $tid)->orderBy('fp.id', 'DESC')->limit(20)->get()->getResultArray();

        return view('hrm/payroll/index', array_merge($this->sharedLookups(), [
            'title'       => 'Payroll Dashboard & History',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Payroll']],
            'runs'        => $runs,
            'postings'    => $postings,
        ]));
    }

    public function components(): string
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        $components = $db->table('hr_salary_components')->where('tenant_id', $tid)->orderBy('sort_order', 'ASC')->get()->getResultArray();
        $templates  = $db->table('hr_salary_templates')->where('tenant_id', $tid)->get()->getResultArray();
        $salaries   = $db->table('hr_employee_salaries es')
            ->select('es.*, e.employee_code, e.full_name, t.name as template_name')
            ->join('hr_employees e', 'e.id = es.employee_id', 'inner')
            ->join('hr_salary_templates t', 't.id = es.template_id', 'left')
            ->where('es.tenant_id', $tid)->where('es.is_current', 1)
            ->orderBy('e.full_name', 'ASC')->get()->getResultArray();

        return view('hrm/payroll/components', array_merge($this->sharedLookups(), [
            'title'       => 'Salary Components, Templates & Assignments',
            'breadcrumbs' => [['label' => 'Payroll', 'url' => '/hr/payroll'], ['label' => 'Salary Setup']],
            'components'  => $components,
            'templates'   => $templates,
            'salaries'    => $salaries,
        ]));
    }

    public function saveComponent(): ResponseInterface
    {
        $payload = $this->getPayload();
        if (! empty($payload['formula_expr'])) {
            try {
                $this->payroll->evaluateSafeFormula((string) $payload['formula_expr'], ['BASIC' => 10000, 'GROSS' => 20000, 'CTC' => 25000]);
            } catch (\Throwable $e) {
                return crm_json_error('Invalid formula: ' . $e->getMessage(), [], 422);
            }
        }
        (new SalaryComponentModel())->insert([
            'tenant_id'     => $this->tenantId(),
            'code'          => strtoupper(trim((string) $payload['code'])),
            'name'          => trim((string) $payload['name']),
            'category'      => $payload['category'] ?? 'Earning',
            'calc_type'     => $payload['calc_type'] ?? 'Fixed',
            'default_value' => (float) ($payload['default_value'] ?? 0),
            'formula_expr'  => $payload['formula_expr'] ?: null,
            'is_statutory'  => ! empty($payload['is_statutory']) ? 1 : 0,
            'status'        => 'Active',
        ]);
        return crm_json_success('Salary component saved.', [], 201);
    }

    public function assignSalary(): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->payroll->assignTemplateToEmployee(
            $this->tenantId(),
            (int) ($payload['employee_id'] ?? 0),
            (int) ($payload['template_id'] ?? 0),
            $payload['effective_from'] ?: date('Y-m-d'),
            $payload['revision_reason'] ?: 'Salary revision',
            $this->userId()
        );
        return $res['ok'] ? crm_json_success('Salary assigned.', $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function process(): ResponseInterface
    {
        $payload = $this->getPayload();
        $month = (int) ($payload['month'] ?? date('n'));
        $year  = (int) ($payload['year'] ?? date('Y'));
        $res   = $this->payroll->processMonthlyPayroll($this->tenantId(), $month, $year, $payload, $this->userId());
        return $res['ok']
            ? crm_json_success('Payroll calculated and awaiting approval.', $res, 201)
            : crm_json_error($res['message'] ?? 'Validation failed.', ['warnings' => $res['warnings'] ?? []], 422);
    }

    public function showRun(int $runId): string|RedirectResponse
    {
        $db = Database::connect();
        $run = $db->table('hr_payroll_runs')->where('id', $runId)->where('tenant_id', $this->tenantId())->get()->getRowArray();
        if (! $run) return redirect()->to('/hr/payroll')->with('error', 'Payroll run not found.');

        $items = $db->table('hr_payroll_items pi')
            ->select('pi.*, e.employee_code, e.full_name, d.name as department_name, ps.id as payslip_id, ps.payslip_number')
            ->join('hr_employees e', 'e.id = pi.employee_id', 'inner')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->join('hr_payslips ps', 'ps.payroll_item_id = pi.id', 'left')
            ->where('pi.payroll_run_id', $runId)
            ->get()
            ->getResultArray();

        return view('hrm/payroll/run', [
            'title'       => $run['run_code'] . ' — Payroll Review',
            'breadcrumbs' => [['label' => 'Payroll', 'url' => '/hr/payroll'], ['label' => $run['run_code']]],
            'run'         => $run,
            'items'       => $items,
        ]);
    }

    public function adjustItem(int $itemId): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->payroll->adjustPayrollItem($this->tenantId(), $itemId, (string) ($payload['adjustment_amount'] ?? '0'), (string) ($payload['reason'] ?? ''), $this->userId());
        return $res['ok'] ? crm_json_success('Adjusted.') : crm_json_error($res['message'], [], 422);
    }

    public function approveRun(int $runId): ResponseInterface
    {
        $res = $this->payroll->approveRun($this->tenantId(), $runId, $this->userId());
        return $res['ok'] ? crm_json_success('Payroll approved.') : crm_json_error($res['message'], [], 422);
    }

    public function finalizeRun(int $runId): ResponseInterface
    {
        $res = $this->payroll->finalizeRun($this->tenantId(), $runId, $this->userId());
        return $res['ok'] ? crm_json_success('Payroll finalized & payslips generated.', $res['run']) : crm_json_error($res['message'], [], 422);
    }

    public function payRun(int $runId): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->payroll->recordPayment($this->tenantId(), $runId, $this->userId(), (string) ($payload['payment_mode'] ?? 'Bank Transfer'), $payload['reference_no'] ?? null);
        return $res['ok'] ? crm_json_success('Payments recorded.') : crm_json_error($res['message'], [], 422);
    }

    public function payslips(): string
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        $q = $db->table('hr_payslips p')
            ->select('p.*, e.employee_code, e.full_name, pi.gross_earnings, pi.total_deductions, pi.net_salary')
            ->join('hr_employees e', 'e.id = p.employee_id', 'inner')
            ->join('hr_payroll_items pi', 'pi.id = p.payroll_item_id', 'inner')
            ->where('p.tenant_id', $tid);

        if (! $this->canSalaryView()) {
            $emp = $this->currentEmployee();
            $q->where('p.employee_id', $emp ? (int) $emp['id'] : 0);
        }

        return view('hrm/payroll/payslips', [
            'title'       => 'Payslips',
            'breadcrumbs' => [['label' => 'Payroll', 'url' => '/hr/payroll'], ['label' => 'Payslips']],
            'payslips'    => $q->orderBy('p.payroll_year', 'DESC')->orderBy('p.payroll_month', 'DESC')->get()->getResultArray(),
        ]);
    }

    public function downloadPayslip(int $payslipId): ResponseInterface
    {
        $data = $this->payslips->getPayslipData($this->tenantId(), $payslipId);
        if (! $data) return $this->response->setStatusCode(404)->setBody('Payslip unavailable.');

        $emp = $this->currentEmployee();
        $isOwn = $emp && (int) $emp['id'] === (int) $data['payslip']['employee_id'];
        if (! $this->canSalaryView() && ! $isOwn) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $pdf = $this->payslips->renderPdf($data);
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $data['payslip']['payslip_number'] . '.pdf"')
            ->setBody($pdf);
    }

    public function loans(): string
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        $loans = $db->table('hr_employee_loans l')->select('l.*, e.employee_code, e.full_name')->join('hr_employees e', 'e.id = l.employee_id')->where('l.tenant_id', $tid)->get()->getResultArray();
        $advances = $db->table('hr_salary_advances a')->select('a.*, e.employee_code, e.full_name')->join('hr_employees e', 'e.id = a.employee_id')->where('a.tenant_id', $tid)->get()->getResultArray();

        return view('hrm/payroll/loans', array_merge($this->sharedLookups(), [
            'title'       => 'Loans & Salary Advances',
            'breadcrumbs' => [['label' => 'Payroll', 'url' => '/hr/payroll'], ['label' => 'Loans & Advances']],
            'loans'       => $loans,
            'advances'    => $advances,
        ]));
    }

    public function saveLoan(): ResponseInterface
    {
        $payload = $this->getPayload();
        $db = Database::connect();
        if (($payload['kind'] ?? 'loan') === 'advance') {
            $db->table('hr_salary_advances')->insert([
                'tenant_id' => $this->tenantId(), 'employee_id' => (int) $payload['employee_id'],
                'amount' => (float) $payload['amount'], 'advance_date' => $payload['advance_date'] ?: date('Y-m-d'),
                'reason' => $payload['reason'] ?? null, 'status' => 'Active', 'approved_by' => $this->userId(), 'created_at' => date('Y-m-d H:i:s'),
            ]);
        } else {
            $principal = (float) $payload['principal_amount'];
            $db->table('hr_employee_loans')->insert([
                'tenant_id' => $this->tenantId(), 'employee_id' => (int) $payload['employee_id'],
                'loan_title' => $payload['loan_title'], 'principal_amount' => $principal,
                'monthly_emi' => (float) $payload['monthly_emi'], 'outstanding_amount' => $principal,
                'start_date' => $payload['start_date'] ?: date('Y-m-d'), 'status' => 'Active', 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        return crm_json_success('Saved.', [], 201);
    }
}
