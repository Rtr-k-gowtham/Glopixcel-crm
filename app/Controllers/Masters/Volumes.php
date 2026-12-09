<?php

declare(strict_types=1);

namespace App\Controllers\Masters;

use App\Controllers\BaseController;
use App\Models\VolumeModel;
use App\Services\ActivityLogService;
use CodeIgniter\HTTP\ResponseInterface;

class Volumes extends BaseController
{
    public function index(): string
    {
        return view('masters/volumes', [
            'title'       => 'Volume Master',
            'breadcrumbs' => [
                ['label' => 'Masters'],
                ['label' => 'Volume Master'],
            ],
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $mdl    = model(VolumeModel::class);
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

        return crm_json_success('Volumes loaded.', $rows);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = ['name' => 'required|min_length[2]|max_length[80]|is_unique[volumes.name]'];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Validation failed.', $validation->getErrors(), 422);
        }

        $mdl = model(VolumeModel::class);
        $id  = $mdl->insert([
            'name'        => trim((string) $input['name']),
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'sort_order'  => (int) ($input['sort_order'] ?? 0),
            'is_active'   => isset($input['is_active']) ? (int) $input['is_active'] : 1,
        ], true);

        (new ActivityLogService())->log('masters', 'created_volume', "Created Volume '{$input['name']}'");

        return crm_json_success('Volume created.', $mdl->find($id), 201);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $mdl      = model(VolumeModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Volume not found.', [], 404);
        }

        $input = $this->getPayload();
        $rules = ['name' => "required|min_length[2]|max_length[80]|is_unique[volumes.name,id,{$id}]"];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Validation failed.', $validation->getErrors(), 422);
        }

        $mdl->update($id, [
            'name'        => trim((string) $input['name']),
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'sort_order'  => (int) ($input['sort_order'] ?? $existing['sort_order']),
            'is_active'   => isset($input['is_active']) ? (int) $input['is_active'] : (int) $existing['is_active'],
        ]);

        (new ActivityLogService())->log('masters', 'updated_volume', "Updated Volume #{$id}");

        return crm_json_success('Volume updated.', $mdl->find($id));
    }

    public function toggleApi(int $id): ResponseInterface
    {
        $mdl      = model(VolumeModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Volume not found.', [], 404);
        }

        $newState = (int) $existing['is_active'] === 1 ? 0 : 1;
        $mdl->update($id, ['is_active' => $newState]);

        return crm_json_success($newState === 1 ? 'Volume activated.' : 'Volume deactivated.', $mdl->find($id));
    }

    public function deleteApi(int $id): ResponseInterface
    {
        $mdl      = model(VolumeModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Volume not found.', [], 404);
        }

        if ($mdl->isReferenced($id)) {
            return crm_json_error('Cannot delete Volume because it is referenced by existing leads. Deactivate it instead.', [], 409);
        }

        $mdl->delete($id);

        return crm_json_success('Volume deleted.');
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
