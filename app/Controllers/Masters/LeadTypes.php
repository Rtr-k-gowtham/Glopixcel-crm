<?php

declare(strict_types=1);

namespace App\Controllers\Masters;

use App\Controllers\BaseController;
use App\Models\LeadTypeModel;
use App\Services\ActivityLogService;
use CodeIgniter\HTTP\ResponseInterface;

class LeadTypes extends BaseController
{
    public function index(): string
    {
        return view('masters/lead_types', [
            'title'       => 'Lead Type Master',
            'breadcrumbs' => [
                ['label' => 'Masters'],
                ['label' => 'Lead Type Master'],
            ],
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $mdl    = model(LeadTypeModel::class);
        $search = trim((string) ($this->request->getGet('search') ?? ''));
        $status = (string) ($this->request->getGet('status') ?? '');

        if ($search !== '') {
            $mdl->groupStart()->like('name', $search)->orLike('description', $search)->groupEnd();
        }
        if ($status !== '' && in_array($status, ['0', '1'], true)) {
            $mdl->where('is_active', (int) $status);
        }

        $rows = $mdl->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
        foreach ($rows as &$r) {
            $r['in_use'] = $mdl->isReferenced((int) $r['id']);
        }

        return crm_json_success('Lead types loaded.', $rows);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = [
            'name'  => 'required|min_length[2]|max_length[80]|is_unique[lead_types.name]',
            'color' => 'required|regex_match[/^#[0-9A-Fa-f]{6}$/]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Validation failed.', $validation->getErrors(), 422);
        }

        $mdl = model(LeadTypeModel::class);
        $id  = $mdl->insert([
            'name'        => trim((string) $input['name']),
            'color'       => strtoupper(trim((string) $input['color'])),
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'sort_order'  => (int) ($input['sort_order'] ?? 0),
            'is_active'   => isset($input['is_active']) ? (int) $input['is_active'] : 1,
        ], true);

        (new ActivityLogService())->log('masters', 'created_lead_type', "Created Lead Type '{$input['name']}'");

        return crm_json_success('Lead Type created.', $mdl->find($id), 201);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $mdl      = model(LeadTypeModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Lead Type not found.', [], 404);
        }

        $input = $this->getPayload();
        $rules = [
            'name'  => "required|min_length[2]|max_length[80]|is_unique[lead_types.name,id,{$id}]",
            'color' => 'required|regex_match[/^#[0-9A-Fa-f]{6}$/]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Validation failed.', $validation->getErrors(), 422);
        }

        $mdl->update($id, [
            'name'        => trim((string) $input['name']),
            'color'       => strtoupper(trim((string) $input['color'])),
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'sort_order'  => (int) ($input['sort_order'] ?? $existing['sort_order']),
            'is_active'   => isset($input['is_active']) ? (int) $input['is_active'] : (int) $existing['is_active'],
        ]);

        (new ActivityLogService())->log('masters', 'updated_lead_type', "Updated Lead Type #{$id}");

        return crm_json_success('Lead Type updated.', $mdl->find($id));
    }

    public function toggleApi(int $id): ResponseInterface
    {
        $mdl      = model(LeadTypeModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Lead Type not found.', [], 404);
        }

        $newState = (int) $existing['is_active'] === 1 ? 0 : 1;
        $mdl->update($id, ['is_active' => $newState]);

        return crm_json_success($newState === 1 ? 'Lead Type activated.' : 'Lead Type deactivated.', $mdl->find($id));
    }

    public function deleteApi(int $id): ResponseInterface
    {
        $mdl      = model(LeadTypeModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Lead Type not found.', [], 404);
        }

        if ($mdl->isReferenced($id)) {
            return crm_json_error('Cannot delete Lead Type because it is referenced by existing leads. Deactivate it instead.', [], 409);
        }

        $mdl->delete($id);

        return crm_json_success('Lead Type deleted.');
    }

    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }
        $raw = $this->request->getRawInput();

        return is_array($raw) && $raw !== [] ? $raw : (array) $this->request->getPost();
    }
}
