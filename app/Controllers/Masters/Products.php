<?php

declare(strict_types=1);

namespace App\Controllers\Masters;

use App\Controllers\BaseController;
use App\Models\ProductModel;
use App\Services\ActivityLogService;
use CodeIgniter\HTTP\ResponseInterface;

class Products extends BaseController
{
    public function index(): string
    {
        return view('masters/products', [
            'title'       => 'Product Master',
            'breadcrumbs' => [
                ['label' => 'Masters'],
                ['label' => 'Product Master'],
            ],
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $mdl    = model(ProductModel::class);
        $search = trim((string) ($this->request->getGet('search') ?? ''));
        $status = (string) ($this->request->getGet('status') ?? '');

        if ($search !== '') {
            $mdl->groupStart()
                ->like('product_code', $search)
                ->orLike('name', $search)
                ->orLike('description', $search)
                ->groupEnd();
        }
        if ($status !== '' && in_array($status, ['0', '1'], true)) {
            $mdl->where('is_active', (int) $status);
        }

        $rows = $mdl->orderBy('name', 'ASC')->findAll();
        foreach ($rows as &$r) {
            $r['in_use'] = $mdl->isReferenced((int) $r['id']);
        }

        return crm_json_success('Products loaded.', $rows);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = [
            'product_code' => 'required|min_length[2]|max_length[40]|is_unique[products.product_code]',
            'name'         => 'required|min_length[2]|max_length[120]|is_unique[products.name]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Validation failed.', $validation->getErrors(), 422);
        }

        $mdl = model(ProductModel::class);
        $id  = $mdl->insert([
            'product_code' => strtoupper(trim((string) $input['product_code'])),
            'name'         => trim((string) $input['name']),
            'description'  => trim((string) ($input['description'] ?? '')) ?: null,
            'is_active'    => isset($input['is_active']) ? (int) $input['is_active'] : 1,
        ], true);

        (new ActivityLogService())->log('masters', 'created_product', "Created Product '{$input['name']}'");

        return crm_json_success('Product created.', $mdl->find($id), 201);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $mdl      = model(ProductModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Product not found.', [], 404);
        }

        $input = $this->getPayload();
        $rules = [
            'product_code' => "required|min_length[2]|max_length[40]|is_unique[products.product_code,id,{$id}]",
            'name'         => "required|min_length[2]|max_length[120]|is_unique[products.name,id,{$id}]",
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Validation failed.', $validation->getErrors(), 422);
        }

        $mdl->update($id, [
            'product_code' => strtoupper(trim((string) $input['product_code'])),
            'name'         => trim((string) $input['name']),
            'description'  => trim((string) ($input['description'] ?? '')) ?: null,
            'is_active'    => isset($input['is_active']) ? (int) $input['is_active'] : (int) $existing['is_active'],
        ]);

        (new ActivityLogService())->log('masters', 'updated_product', "Updated Product #{$id}");

        return crm_json_success('Product updated.', $mdl->find($id));
    }

    public function toggleApi(int $id): ResponseInterface
    {
        $mdl      = model(ProductModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Product not found.', [], 404);
        }

        $newState = (int) $existing['is_active'] === 1 ? 0 : 1;
        $mdl->update($id, ['is_active' => $newState]);

        return crm_json_success($newState === 1 ? 'Product activated.' : 'Product deactivated.', $mdl->find($id));
    }

    public function deleteApi(int $id): ResponseInterface
    {
        $mdl      = model(ProductModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Product not found.', [], 404);
        }

        if ($mdl->isReferenced($id)) {
            return crm_json_error('Cannot delete Product because it is referenced by existing leads. Deactivate it instead.', [], 409);
        }

        $mdl->delete($id);

        return crm_json_success('Product deleted.');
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
