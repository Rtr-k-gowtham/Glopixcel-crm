<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use Config\Database;
use PhpOffice\PhpSpreadsheet\IOFactory;

class HrmImportService
{
    public const TARGET_SCHEMAS = [
        'employees'      => ['employee_code', 'first_name', 'last_name', 'phone_number', 'official_email', 'date_of_joining', 'department', 'designation', 'status'],
        'attendance'     => ['employee_code', 'attendance_date', 'check_in_at', 'check_out_at', 'status_code', 'work_mode'],
        'leave_balances' => ['employee_code', 'leave_code', 'leave_year', 'allocated', 'balance'],
        'holidays'       => ['holiday_date', 'name', 'holiday_type', 'is_optional'],
        'salaries'       => ['employee_code', 'template_name', 'effective_from'],
    ];

    public function parsePreview(string $filePath, string $importType, ?int $sheetIdx = 0): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheetNames  = $spreadsheet->getSheetNames();
        $sheet       = $spreadsheet->getSheet(min(max(0, (int) $sheetIdx), count($sheetNames) - 1));
        $rows        = $sheet->toArray(null, true, true, false);

        // Trim blank leading rows & auto-detect header row
        $headerIdx = 0;
        foreach ($rows as $idx => $r) {
            $nonEmpty = array_filter($r, static fn ($v) => trim((string) $v) !== '');
            if (count($nonEmpty) >= 2) {
                $headerIdx = $idx;
                break;
            }
        }

        if (! isset($rows[$headerIdx])) {
            return ['ok' => false, 'message' => 'Spreadsheet has no readable header row.'];
        }

        $headers  = array_map(static fn ($h): string => trim((string) $h), $rows[$headerIdx]);
        $dataRows = array_values(array_filter(array_slice($rows, $headerIdx + 1), static fn ($r) => implode('', array_map('strval', $r)) !== ''));
        $targets  = self::TARGET_SCHEMAS[$importType] ?? self::TARGET_SCHEMAS['employees'];

        $suggestedMap = [];
        foreach ($headers as $i => $h) {
            $norm = strtolower(preg_replace('/[^a-z0-9]+/', '', $h) ?: '');
            $best = '';
            foreach ($targets as $t) {
                $tn = str_replace('_', '', $t);
                if ($norm === $tn || str_contains($norm, $tn) || str_contains($tn, $norm)) {
                    $best = $t;
                    break;
                }
            }
            if ($best === '' && str_contains($norm, 'email')) {
                $best = 'official_email';
            } elseif ($best === '' && (str_contains($norm, 'mobile') || str_contains($norm, 'phone'))) {
                $best = 'phone_number';
            } elseif ($best === '' && str_contains($norm, 'join')) {
                $best = 'date_of_joining';
            } elseif ($best === '' && str_contains($norm, 'name') && in_array('first_name', $targets, true)) {
                $best = 'first_name';
            }
            $suggestedMap[$i] = $best;
        }

        return [
            'ok'            => true,
            'sheet_names'   => $sheetNames,
            'header_row'    => $headerIdx + 1,
            'headers'       => $headers,
            'targets'       => $targets,
            'suggested_map' => $suggestedMap,
            'preview_rows'  => array_slice($dataRows, 0, 20),
            'total_rows'    => count($dataRows),
        ];
    }

    public function executeImport(int $tenantId, string $filePath, string $importType, array $columnMap, string $mode, int $actorUserId, string $originalName = 'import.xlsx'): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet       = $spreadsheet->getActiveSheet();
        $rows        = $sheet->toArray(null, true, true, false);

        $headerIdx = 0;
        foreach ($rows as $idx => $r) {
            if (count(array_filter($r, static fn ($v) => trim((string) $v) !== '')) >= 2) {
                $headerIdx = $idx;
                break;
            }
        }
        $dataRows = array_slice($rows, $headerIdx + 1);
        $db       = Database::connect();

        $inserted = 0;
        $updated  = 0;
        $failed   = 0;
        $errors   = [];

        $empSvc     = new EmployeeService();
        $attSvc     = new AttendanceService();
        $holidaySvc = new HolidayService();
        $payrollSvc = new PayrollService();

        foreach ($dataRows as $rIdx => $row) {
            $mapped = [];
            foreach ($columnMap as $colIdx => $target) {
                if ($target === '' || ! array_key_exists((int) $colIdx, $row)) {
                    continue;
                }
                $mapped[$target] = trim((string) ($row[(int) $colIdx] ?? ''));
            }
            if ($mapped === [] || implode('', $mapped) === '') {
                continue;
            }
            $rowNum = $headerIdx + $rIdx + 2;

            try {
                if ($importType === 'employees') {
                    if (empty($mapped['first_name'])) {
                        throw new \RuntimeException('First name is required');
                    }
                    $existing = ! empty($mapped['employee_code'])
                        ? $db->table('hr_employees')->where('tenant_id', $tenantId)->where('employee_code', $mapped['employee_code'])->get()->getRowArray()
                        : null;

                    if ($existing) {
                        if ($mode !== 'update') {
                            throw new \RuntimeException('Duplicate employee code ' . $mapped['employee_code']);
                        }
                        $empSvc->updateSection($tenantId, (int) $existing['id'], $mapped, $actorUserId);
                        $updated++;
                    } else {
                        $doj = ! empty($mapped['date_of_joining']) ? date('Y-m-d', strtotime($mapped['date_of_joining'])) : date('Y-m-d');
                        $deptId = null;
                        if (! empty($mapped['department'])) {
                            $dRow = $db->table('tm_departments')->where('tenant_id', $tenantId)->where('name', $mapped['department'])->get()->getRowArray();
                            $deptId = $dRow ? (int) $dRow['id'] : null;
                        }
                        $res = $empSvc->createEmployee($tenantId, [
                            'employee_code'   => $mapped['employee_code'] ?? null,
                            'first_name'      => $mapped['first_name'],
                            'last_name'       => $mapped['last_name'] ?? '',
                            'phone_number'    => $mapped['phone_number'] ?? '',
                            'official_email'  => $mapped['official_email'] ?? '',
                            'date_of_joining' => $doj,
                            'department_id'   => $deptId,
                            'status'          => $mapped['status'] ?: 'Active',
                        ], $actorUserId);
                        if (! $res['ok']) {
                            throw new \RuntimeException($res['message'] ?? 'Validation failed');
                        }
                        $inserted++;
                    }
                } elseif ($importType === 'attendance') {
                    $emp = $db->table('hr_employees')->where('tenant_id', $tenantId)->where('employee_code', $mapped['employee_code'] ?? '')->get()->getRowArray();
                    if (! $emp || empty($mapped['attendance_date'])) {
                        throw new \RuntimeException('Valid employee_code and attendance_date required');
                    }
                    $date = date('Y-m-d', strtotime($mapped['attendance_date']));
                    $payload = [
                        'status_code' => $mapped['status_code'] ?: 'P',
                        'work_mode'   => $mapped['work_mode'] ?: 'Office',
                    ];
                    if (! empty($mapped['check_in_at'])) {
                        $payload['check_in_at'] = str_contains($mapped['check_in_at'], '-') ? $mapped['check_in_at'] : ($date . ' ' . $mapped['check_in_at']);
                    }
                    if (! empty($mapped['check_out_at'])) {
                        $payload['check_out_at'] = str_contains($mapped['check_out_at'], '-') ? $mapped['check_out_at'] : ($date . ' ' . $mapped['check_out_at']);
                    }
                    $attSvc->upsertManualAttendance($tenantId, (int) $emp['id'], $date, $payload, $actorUserId);
                    $inserted++;
                } elseif ($importType === 'holidays') {
                    $res = $holidaySvc->createHoliday($tenantId, [
                        'holiday_date' => date('Y-m-d', strtotime((string) ($mapped['holiday_date'] ?? ''))),
                        'name'         => $mapped['name'] ?? '',
                        'holiday_type' => $mapped['holiday_type'] ?? 'Company',
                        'is_optional'  => ! empty($mapped['is_optional']) ? 1 : 0,
                    ], $actorUserId);
                    if (! $res['ok']) {
                        throw new \RuntimeException($res['message'] ?? 'Duplicate holiday');
                    }
                    $inserted++;
                } elseif ($importType === 'leave_balances') {
                    $emp = $db->table('hr_employees')->where('tenant_id', $tenantId)->where('employee_code', $mapped['employee_code'] ?? '')->get()->getRowArray();
                    $lt  = $db->table('hr_leave_types')->where('tenant_id', $tenantId)->where('code', strtoupper($mapped['leave_code'] ?? ''))->get()->getRowArray();
                    if (! $emp || ! $lt) {
                        throw new \RuntimeException('Employee or Leave Type code not found');
                    }
                    $year = (int) ($mapped['leave_year'] ?: date('Y'));
                    $balVal = (float) ($mapped['balance'] ?? 0);
                    $exists = $db->table('hr_leave_balances')->where('employee_id', (int) $emp['id'])->where('leave_type_id', (int) $lt['id'])->where('leave_year', $year)->get()->getRowArray();
                    if ($exists) {
                        $db->table('hr_leave_balances')->where('id', (int) $exists['id'])->update(['allocated' => (float) ($mapped['allocated'] ?? $balVal), 'balance' => $balVal, 'updated_at' => date('Y-m-d H:i:s')]);
                        $updated++;
                    } else {
                        $db->table('hr_leave_balances')->insert(['tenant_id' => $tenantId, 'employee_id' => (int) $emp['id'], 'leave_type_id' => (int) $lt['id'], 'leave_year' => $year, 'allocated' => (float) ($mapped['allocated'] ?? $balVal), 'balance' => $balVal, 'updated_at' => date('Y-m-d H:i:s')]);
                        $inserted++;
                    }
                } elseif ($importType === 'salaries') {
                    $emp = $db->table('hr_employees')->where('tenant_id', $tenantId)->where('employee_code', $mapped['employee_code'] ?? '')->get()->getRowArray();
                    $tpl = $db->table('hr_salary_templates')->where('tenant_id', $tenantId)->where('name', $mapped['template_name'] ?? '')->get()->getRowArray();
                    if (! $emp || ! $tpl) {
                        throw new \RuntimeException('Employee code or salary template name not found');
                    }
                    $payrollSvc->assignTemplateToEmployee($tenantId, (int) $emp['id'], (int) $tpl['id'], ! empty($mapped['effective_from']) ? date('Y-m-d', strtotime($mapped['effective_from'])) : date('Y-m-d'), 'Bulk import assignment', $actorUserId);
                    $inserted++;
                }
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = "Row {$rowNum}: " . $e->getMessage();
            }
        }

        $db->table('hr_import_batches')->insert([
            'tenant_id'     => $tenantId,
            'import_type'   => $importType,
            'file_name'     => $originalName,
            'total_rows'    => $inserted + $updated + $failed,
            'inserted_rows' => $inserted,
            'updated_rows'  => $updated,
            'failed_rows'   => $failed,
            'errors_json'   => json_encode($errors),
            'imported_by'   => $actorUserId,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'batch_id' => (int) $db->insertID(), 'inserted' => $inserted, 'updated' => $updated, 'failed' => $failed, 'errors' => $errors];
    }
}
