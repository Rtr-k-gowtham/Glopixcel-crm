<?php

declare(strict_types=1);

namespace App\Controllers\TaskManagement;

use App\Controllers\BaseController;
use Config\Database;

abstract class BaseTmController extends BaseController
{
    protected function tenantId(): int
    {
        return crm_current_tenant_id();
    }

    protected function userId(): int
    {
        return (int) (auth()->id() ?? 0);
    }

    protected function canViewAll(): bool
    {
        $user = crm_current_user();
        return $user !== null && ($user->can('tm.view_all') || $user->inGroup('superadmin') || $user->inGroup('admin') || $user->inGroup('company_admin'));
    }

    protected function canApprove(): bool
    {
        $user = crm_current_user();
        return $user !== null && ($user->can('tm.approve') || $user->inGroup('superadmin') || $user->inGroup('admin') || $user->inGroup('company_admin') || $user->inGroup('project_manager') || $user->inGroup('department_manager'));
    }

    protected function wantsJson(): bool
    {
        $accept = strtolower($this->request->getHeaderLine('Accept'));
        return $this->request->isAJAX()
            || str_contains($accept, 'application/json')
            || $this->request->getGet('format') === 'json';
    }

    protected function getPayload(): array
    {
        $json = null;
        $contentType = $this->request->getHeaderLine('Content-Type');
        if (str_contains(strtolower($contentType), 'application/json')) {
            try {
                $json = $this->request->getJSON(true);
            } catch (\Throwable) {
                $json = null;
            }
        }

        if (is_array($json)) {
            return $json;
        }

        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }

        $raw = $this->request->getRawInput();
        return is_array($raw) ? $raw : [];
    }

    protected function sharedLookups(): array
    {
        $db = Database::connect();
        $tenantId = $this->tenantId();

        return [
            'companies' => $db->table('tm_companies')->where('tenant_id', $tenantId)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'branches'  => $db->table('tm_branches')->where('tenant_id', $tenantId)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'departments' => $db->table('tm_departments')->where('tenant_id', $tenantId)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'employees' => $db->table('users u')
                ->select('u.id, u.full_name, u.username, ep.department_id, ep.designation')
                ->join('tm_employee_profiles ep', 'ep.user_id = u.id', 'left')
                ->where('u.tenant_id', $tenantId)
                ->where('u.active', 1)
                ->orderBy('u.full_name', 'ASC')
                ->get()
                ->getResultArray(),
            'projects'  => $db->table('tm_projects')->select('id, project_code, name, status')->where('tenant_id', $tenantId)->where('deleted_at', null)->where('status !=', 'Archived')->orderBy('name', 'ASC')->get()->getResultArray(),
            'milestones'=> $db->table('tm_milestones')->select('id, project_id, milestone_code, name, status')->where('tenant_id', $tenantId)->where('deleted_at', null)->orderBy('sort_order', 'ASC')->get()->getResultArray(),
            'tags'      => $db->table('tm_tags')->where('tenant_id', $tenantId)->orderBy('name', 'ASC')->get()->getResultArray(),
            'leads'     => $db->table('leads')->select('id, lead_code, company_name')->where('tenant_id', $tenantId)->where('deleted_at', null)->orderBy('id', 'DESC')->limit(50)->get()->getResultArray(),
            'deals'     => $db->table('deals')->select('id, deal_code, title, company_name')->where('deleted_at', null)->orderBy('id', 'DESC')->limit(50)->get()->getResultArray(),
            'clients'   => $db->table('clients')->select('id, client_code, company_name')->where('tenant_id', $tenantId)->where('deleted_at', null)->where('status', 'Active')->orderBy('company_name', 'ASC')->get()->getResultArray(),
        ];
    }
}
