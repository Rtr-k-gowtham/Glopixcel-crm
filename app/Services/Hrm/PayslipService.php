<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use Config\Database;
use Dompdf\Dompdf;

class PayslipService
{
    public function getPayslipData(int $tenantId, int $payslipId): ?array
    {
        $db = Database::connect();
        $ps = $db->table('hr_payslips p')
            ->select('p.*, pr.status as run_status, pi.month_days, pi.payable_days, pi.lop_days, pi.gross_earnings, pi.total_deductions, pi.employer_contrib, pi.net_salary, e.employee_code, e.full_name, e.date_of_joining, e.pan_masked, e.uan_masked, d.name as department_name, g.name as designation_name')
            ->join('hr_payroll_runs pr', 'pr.id = p.payroll_run_id', 'inner')
            ->join('hr_payroll_items pi', 'pi.id = p.payroll_item_id', 'inner')
            ->join('hr_employees e', 'e.id = p.employee_id', 'inner')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->join('hr_designations g', 'g.id = e.designation_id', 'left')
            ->where('p.id', $payslipId)
            ->where('p.tenant_id', $tenantId)
            ->get()
            ->getRowArray();

        if (! $ps || ! in_array($ps['run_status'], ['Approved', 'Finalized', 'Partially Paid', 'Paid'], true)) {
            return null;
        }

        $components = $db->table('hr_payroll_item_components')
            ->where('payroll_item_id', (int) $ps['payroll_item_id'])
            ->get()
            ->getResultArray();

        $bank = $db->table('hr_employee_bank_details')->where('employee_id', (int) $ps['employee_id'])->get()->getRowArray();
        $settingsRows = $db->table('hr_settings')->where('tenant_id', $tenantId)->get()->getResultArray();
        $settings = array_column($settingsRows, 'setting_value', 'setting_key');

        $earnings = array_values(array_filter($components, static fn ($c) => $c['category'] === 'Earning'));
        $deductions = array_values(array_filter($components, static fn ($c) => $c['category'] === 'Deduction'));

        return [
            'payslip'    => $ps,
            'earnings'   => $earnings,
            'deductions' => $deductions,
            'masked_bank'=> $bank ? ('XXXX-' . $bank['account_last4'] . ' (' . $bank['ifsc_code'] . ')') : '-',
            'company'    => [
                'name'    => $settings['payslip_company_name'] ?? 'Glopixcel Technologies Pvt Ltd',
                'address' => $settings['payslip_company_address'] ?? '',
            ],
            'net_words'  => $this->numberToWords((int) round((float) $ps['net_salary'])) . ' Rupees Only',
        ];
    }

    public function renderPdf(array $data): string
    {
        $ps = $data['payslip'];
        $monthName = date('F', mktime(0, 0, 0, (int) $ps['payroll_month'], 1));
        $logoFile = FCPATH . 'assets/images/glopixcel-logo-wordmark.png';
        $logoData = is_file($logoFile) ? ('data:image/png;base64,' . base64_encode((string) file_get_contents($logoFile))) : '';

        $html = '<html><head><style>
            body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#25252D;margin:18px;}
            .hdr{border-bottom:2px solid #9224CC;padding-bottom:8px;margin-bottom:12px;display:table;width:100%;}
            .hdr-l{display:table-cell;vertical-align:middle;}
            .hdr-r{display:table-cell;text-align:right;vertical-align:middle;}
            table{width:100%;border-collapse:collapse;margin-bottom:10px;}
            th,td{border:1px solid #E2E8F0;padding:5px 7px;text-align:left;}
            th{background:#F8F9FC;font-weight:bold;font-size:10px;}
            .num{text-align:right;}
            .netbox{background:#F5EDFC;border:1px solid #9224CC;padding:8px 10px;font-weight:bold;font-size:12px;}
        </style></head><body>';
        $html .= '<div class="hdr"><div class="hdr-l">';
        if ($logoData !== '') {
            $html .= '<img src="' . $logoData . '" style="height:26px;margin-bottom:4px;"><br>';
        }
        $html .= '<strong>' . esc($data['company']['name']) . '</strong><br><span style="font-size:9px;color:#64748B;">' . esc($data['company']['address']) . '</span>';
        $html .= '</div><div class="hdr-r"><strong style="color:#9224CC;font-size:14px;">PAYSLIP</strong><br>' . esc($monthName . ' ' . $ps['payroll_year']) . '<br><span style="font-size:9px;">' . esc($ps['payslip_number']) . '</span></div></div>';

        $html .= '<table>
            <tr><th>Employee Name</th><td>' . esc($ps['full_name']) . '</td><th>Employee ID</th><td>' . esc($ps['employee_code']) . '</td></tr>
            <tr><th>Department</th><td>' . esc($ps['department_name'] ?? '-') . '</td><th>Designation</th><td>' . esc($ps['designation_name'] ?? '-') . '</td></tr>
            <tr><th>Joining Date</th><td>' . esc($ps['date_of_joining']) . '</td><th>Bank Account</th><td>' . esc($data['masked_bank']) . '</td></tr>
            <tr><th>PAN / UAN</th><td>' . esc(($ps['pan_masked'] ?? '-') . ' / ' . ($ps['uan_masked'] ?? '-')) . '</td><th>Payable / LOP Days</th><td>' . esc($ps['payable_days'] . ' / ' . $ps['lop_days'] . ' (of ' . $ps['month_days'] . ')') . '</td></tr>
        </table>';

        $max = max(count($data['earnings']), count($data['deductions']));
        $html .= '<table><thead><tr><th>Earnings</th><th class="num">Amount (INR)</th><th>Deductions</th><th class="num">Amount (INR)</th></tr></thead><tbody>';
        for ($i = 0; $i < $max; $i++) {
            $e = $data['earnings'][$i] ?? null;
            $d = $data['deductions'][$i] ?? null;
            $html .= '<tr>
                <td>' . ($e ? esc($e['component_name']) : '') . '</td><td class="num">' . ($e ? number_format((float) $e['amount'], 2) : '') . '</td>
                <td>' . ($d ? esc($d['component_name']) : '') . '</td><td class="num">' . ($d ? number_format((float) $d['amount'], 2) : '') . '</td>
            </tr>';
        }
        $html .= '<tr><th>Gross Earnings</th><th class="num">' . number_format((float) $ps['gross_earnings'], 2) . '</th><th>Total Deductions</th><th class="num">' . number_format((float) $ps['total_deductions'], 2) . '</th></tr></tbody></table>';

        $html .= '<div class="netbox">Net Salary Payable: INR ' . number_format((float) $ps['net_salary'], 2) . '<br><span style="font-size:10px;font-weight:normal;">In Words: ' . esc($data['net_words']) . '</span></div>';
        $html .= '<p style="font-size:9px;color:#64748B;margin-top:20px;">This is a system-generated confidential payslip.</p></body></html>';

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }

    private function numberToWords(int $num): string
    {
        if ($num <= 0) {
            return 'Zero';
        }
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $convert2 = static function (int $n) use ($ones, $tens): string {
            if ($n < 20) return $ones[$n];
            return trim($tens[(int) floor($n / 10)] . ' ' . $ones[$n % 10]);
        };
        $res = [];
        $crore = (int) floor($num / 10000000); $num %= 10000000;
        $lakh  = (int) floor($num / 100000);   $num %= 100000;
        $thou  = (int) floor($num / 1000);     $num %= 1000;
        $hund  = (int) floor($num / 100);      $rem  = $num % 100;
        if ($crore) $res[] = $convert2($crore) . ' Crore';
        if ($lakh)  $res[] = $convert2($lakh) . ' Lakh';
        if ($thou)  $res[] = $convert2($thou) . ' Thousand';
        if ($hund)  $res[] = $ones[$hund] . ' Hundred';
        if ($rem)   $res[] = $convert2($rem);
        return implode(' ', $res);
    }
}
