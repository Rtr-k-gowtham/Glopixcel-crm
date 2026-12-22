<?php

declare(strict_types=1);

namespace App\Controllers\Meetings;

use App\Controllers\BaseController;

abstract class BaseMeetingsController extends BaseController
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
        $u = crm_current_user();
        return $u !== null && ($u->can('meetings.view_all') || $u->inGroup('superadmin') || $u->inGroup('admin') || $u->inGroup('company_admin'));
    }

    protected function canViewTeam(): bool
    {
        $u = crm_current_user();
        return $u !== null && ($this->canViewAll() || $u->can('meetings.view_team') || $u->inGroup('sales_manager'));
    }

    protected function wantsJson(): bool
    {
        $accept = strtolower($this->request->getHeaderLine('Accept'));
        return $this->request->isAJAX() || str_contains($accept, 'application/json') || $this->request->getGet('format') === 'json';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getPayload(): array
    {
        $contentType = strtolower($this->request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'application/json')) {
            try {
                $json = $this->request->getJSON(true);
                if (is_array($json)) {
                    return $json;
                }
            } catch (\Throwable) {
            }
        }
        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }
        $raw = $this->request->getRawInput();
        return is_array($raw) ? $raw : [];
    }
}
