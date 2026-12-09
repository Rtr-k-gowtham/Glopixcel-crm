<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\NotificationModel;
use App\Services\DashboardService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class Dashboard extends BaseController
{
    public function root(): RedirectResponse
    {
        return auth('session')->loggedIn()
            ? redirect()->to('/dashboard')
            : redirect()->to('/login');
    }

    public function index(): string
    {
        $dateFrom = (string) ($this->request->getGet('date_from') ?? '');
        $dateTo   = (string) ($this->request->getGet('date_to') ?? '');

        $stats = (new DashboardService())->getStatistics(
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null
        );

        return view('dashboard/index', [
            'title'       => 'Dashboard',
            'breadcrumbs' => [['label' => 'Dashboard']],
            'stats'       => $stats,
            'dateFrom'    => $dateFrom,
            'dateTo'      => $dateTo,
        ]);
    }

    public function statistics(): ResponseInterface
    {
        $dateFrom = (string) ($this->request->getGet('date_from') ?? '');
        $dateTo   = (string) ($this->request->getGet('date_to') ?? '');

        $stats = (new DashboardService())->getStatistics(
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null
        );

        return crm_json_success('Dashboard statistics loaded.', $stats);
    }

    public function globalSearch(): ResponseInterface
    {
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        if (strlen($q) < 2) {
            return crm_json_success('Enter at least 2 characters.', []);
        }

        $db    = db_connect();
        $leads = $db->table('leads l')
            ->select('l.id, l.lead_code, l.company_name, l.contact_person, l.phone_number, lt.name AS lead_type_name, lt.color AS lead_type_color')
            ->join('lead_types lt', 'lt.id = l.lead_type_id', 'left')
            ->where('l.deleted_at', null)
            ->groupStart()
            ->like('l.lead_code', $q)
            ->orLike('l.company_name', $q)
            ->orLike('l.contact_person', $q)
            ->orLike('l.phone_number', $q)
            ->orLike('l.email', $q)
            ->groupEnd()
            ->orderBy('l.id', 'DESC')
            ->limit(8)
            ->get()
            ->getResultArray();

        return crm_json_success('Search results', $leads);
    }

    public function notifications(): ResponseInterface
    {
        $userId = (int) auth('session')->id();
        $mdl    = model(NotificationModel::class);

        $items = $mdl->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->limit(15)
            ->findAll();

        $unread = $mdl->where('user_id', $userId)->where('is_read', 0)->countAllResults();

        return crm_json_success('Notifications loaded', [
            'unread' => $unread,
            'items'  => $items,
        ]);
    }

    public function markNotificationsRead(): ResponseInterface
    {
        $userId = (int) auth('session')->id();
        db_connect()->table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

        return crm_json_success('Notifications marked as read.');
    }
}
