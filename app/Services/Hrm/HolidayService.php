<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use App\Models\Hrm\HolidayModel;
use Config\Database;

class HolidayService
{
    public function __construct(
        private readonly HolidayModel $holidays = new HolidayModel()
    ) {
    }

    public function listHolidays(int $tenantId, ?int $year = null, ?int $branchId = null, ?int $groupId = null): array
    {
        $y = $year ?: (int) date('Y');
        $db = Database::connect();
        $builder = $db->table('hr_holidays h')
            ->select('h.*, g.name as group_name, b.name as branch_name')
            ->join('hr_holiday_groups g', 'g.id = h.holiday_group_id', 'left')
            ->join('tm_branches b', 'b.id = h.branch_id', 'left')
            ->where('h.tenant_id', $tenantId)
            ->where('h.holiday_date >=', "{$y}-01-01")
            ->where('h.holiday_date <=', "{$y}-12-31");

        if ($branchId !== null && $branchId > 0) {
            $builder->groupStart()->where('h.branch_id', $branchId)->orWhere('h.branch_id', null)->groupEnd();
        }
        if ($groupId !== null && $groupId > 0) {
            $builder->groupStart()->where('h.holiday_group_id', $groupId)->orWhere('h.holiday_group_id', null)->groupEnd();
        }

        return $builder->orderBy('h.holiday_date', 'ASC')->get()->getResultArray();
    }

    public function createHoliday(int $tenantId, array $data, int $userId): array
    {
        $date = trim((string) ($data['holiday_date'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        if ($date === '' || $name === '') {
            return ['ok' => false, 'message' => 'Holiday date and name are required.'];
        }

        $groupId = ! empty($data['holiday_group_id']) ? (int) $data['holiday_group_id'] : null;
        $dup = $this->holidays->where('tenant_id', $tenantId)->where('holiday_date', $date);
        if ($groupId !== null) {
            $dup->where('holiday_group_id', $groupId);
        }
        if ($dup->countAllResults() > 0) {
            return ['ok' => false, 'message' => "A holiday already exists on {$date}."];
        }

        $this->holidays->insert([
            'tenant_id'        => $tenantId,
            'company_id'       => ! empty($data['company_id']) ? (int) $data['company_id'] : null,
            'branch_id'        => ! empty($data['branch_id']) ? (int) $data['branch_id'] : null,
            'holiday_group_id' => $groupId,
            'name'             => $name,
            'holiday_date'     => $date,
            'holiday_type'     => $data['holiday_type'] ?? 'Company',
            'description'      => $data['description'] ?? null,
            'is_optional'      => ! empty($data['is_optional']) ? 1 : 0,
            'status'           => 'Active',
            'created_by'       => $userId,
        ]);

        return ['ok' => true, 'id' => (int) $this->holidays->getInsertID()];
    }

    public function copyYearHolidays(int $tenantId, int $fromYear, int $toYear, int $userId): int
    {
        $src = $this->listHolidays($tenantId, $fromYear);
        $copied = 0;
        foreach ($src as $h) {
            $newDate = $toYear . substr((string) $h['holiday_date'], 4);
            $res = $this->createHoliday($tenantId, [
                'holiday_date'     => $newDate,
                'name'             => $h['name'],
                'holiday_type'     => $h['holiday_type'],
                'holiday_group_id' => $h['holiday_group_id'],
                'branch_id'        => $h['branch_id'],
                'is_optional'      => $h['is_optional'],
                'description'      => $h['description'],
            ], $userId);
            if ($res['ok']) {
                $copied++;
            }
        }
        return $copied;
    }

    public function getHolidayDatesMap(int $tenantId, string $startDate, string $endDate, ?int $groupId = null, ?int $branchId = null): array
    {
        $db = Database::connect();
        $b = $db->table('hr_holidays')
            ->where('tenant_id', $tenantId)
            ->where('status', 'Active')
            ->where('holiday_date >=', $startDate)
            ->where('holiday_date <=', $endDate)
            ->where('is_optional', 0);

        if ($groupId !== null && $groupId > 0) {
            $b->groupStart()->where('holiday_group_id', $groupId)->orWhere('holiday_group_id', null)->groupEnd();
        }
        if ($branchId !== null && $branchId > 0) {
            $b->groupStart()->where('branch_id', $branchId)->orWhere('branch_id', null)->groupEnd();
        }

        $rows = $b->get()->getResultArray();
        return array_column($rows, 'name', 'holiday_date');
    }

    public function getWeeklyOffDays(int $tenantId, ?int $policyId = null): array
    {
        $db = Database::connect();
        $b = $db->table('hr_weekly_off_policies')->where('tenant_id', $tenantId)->where('status', 'Active');
        if ($policyId !== null && $policyId > 0) {
            $b->where('id', $policyId);
        }
        $row = $b->get()->getRowArray();
        if (! $row) {
            return [0]; // Default Sunday
        }
        $days = json_decode((string) ($row['off_days_json'] ?? '[0]'), true);
        return is_array($days) ? array_map('intval', $days) : [0];
    }
}
