<?php

declare(strict_types=1);

namespace App\Controllers\Meetings;

use App\Models\UserModel;
use App\Services\Meetings\MeetingService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class MeetingReportsController extends BaseMeetingsController
{
    public function __construct(
        private readonly MeetingService $meetings = new MeetingService()
    ) {
    }

    public function index(): string
    {
        $tid     = $this->tenantId();
        $filters = [
            'employee_id' => $this->request->getGet('employee_id'),
            'date_from'   => $this->request->getGet('date_from'),
            'date_to'     => $this->request->getGet('date_to'),
            'limit'       => 500,
        ];

        $rows = $this->meetings->listMeetings($tid, $this->userId(), $this->canViewAll(), $this->canViewTeam(), $filters);
        $db   = Database::connect();

        $summary = [
            'total'                 => count($rows),
            'completed'             => 0,
            'cancelled'             => 0,
            'no_show'               => 0,
            'converted'             => 0,
            'avg_scheduled_minutes' => 0,
            'avg_actual_minutes'    => 0,
        ];
        $schedSum   = 0;
        $actualSum  = 0;
        $actualCnt  = 0;
        $byEmp      = [];
        $bySource   = [];
        $byOutcome  = [];
        $byDate     = [];

        foreach ($rows as $r) {
            $st  = (string) $r['meeting_status'];
            $out = (string) ($r['meeting_outcome'] ?? '');
            if ($st === 'Completed') $summary['completed']++;
            if ($st === 'Cancelled') $summary['cancelled']++;
            if ($st === 'No Show') $summary['no_show']++;
            if ($out === 'Converted') $summary['converted']++;

            $schedSum += (int) $r['duration_minutes'];
            if (! empty($r['actual_duration_minutes'])) {
                $actualSum += (int) $r['actual_duration_minutes'];
                $actualCnt++;
            }

            $emp = $r['organizer_name'] ?: 'Unassigned';
            $byEmp[$emp] = $byEmp[$emp] ?? ['total' => 0, 'completed' => 0, 'cancelled' => 0, 'converted' => 0];
            $byEmp[$emp]['total']++;
            if ($st === 'Completed') $byEmp[$emp]['completed']++;
            if ($st === 'Cancelled') $byEmp[$emp]['cancelled']++;
            if ($out === 'Converted') $byEmp[$emp]['converted']++;

            $src = $r['lead_source'] ?: 'manual';
            $bySource[$src] = ($bySource[$src] ?? 0) + 1;
            if ($out !== '') $byOutcome[$out] = ($byOutcome[$out] ?? 0) + 1;
            $dKey = substr((string) $r['start_datetime'], 0, 10);
            $byDate[$dKey] = ($byDate[$dKey] ?? 0) + 1;
        }

        $summary['avg_scheduled_minutes'] = $summary['total'] > 0 ? round($schedSum / $summary['total'], 1) : 0;
        $summary['avg_actual_minutes']    = $actualCnt > 0 ? round($actualSum / $actualCnt, 1) : 0;

        $notifStats = $db->table('crm_meeting_notification_logs')
            ->select('channel, delivery_status, COUNT(*) AS cnt')
            ->where('tenant_id', $tid)
            ->groupBy(['channel', 'delivery_status'])
            ->get()
            ->getResultArray();

        $failedInvites = $db->table('crm_meeting_notification_logs l')
            ->select('l.*, m.meeting_number, m.meeting_title')
            ->join('crm_meetings m', 'm.id = l.meeting_id', 'left')
            ->where('l.tenant_id', $tid)
            ->where('l.delivery_status', 'failed')
            ->orderBy('l.id', 'DESC')
            ->limit(25)
            ->get()
            ->getResultArray();

        return view('meetings/reports', [
            'title'         => 'Meeting Reports & Analytics',
            'breadcrumbs'   => [['label' => 'Meetings', 'url' => '/meetings/dashboard'], ['label' => 'Reports']],
            'filters'       => $filters,
            'summary'       => $summary,
            'byEmp'         => $byEmp,
            'bySource'      => $bySource,
            'byOutcome'     => $byOutcome,
            'byDate'        => $byDate,
            'notifStats'    => $notifStats,
            'failedInvites' => $failedInvites,
            'users'         => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function exportCsv(): ResponseInterface
    {
        return (new MeetingsController())->exportCsv();
    }
}
