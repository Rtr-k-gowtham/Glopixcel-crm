<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DealStageModel;
use App\Models\DistrictModel;
use App\Models\LeadModel;
use App\Models\ProductModel;
use App\Models\StateModel;
use App\Models\UserModel;
use App\Models\VolumeModel;
use App\Services\DealService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class Deals extends BaseController
{
    private DealService $dealService;

    public function __construct()
    {
        $this->dealService = new DealService();
    }

    public function index(): string
    {
        $stages    = model(DealStageModel::class)->where('is_active', 1)->orderBy('sort_order', 'ASC')->findAll();
        $products  = model(ProductModel::class)->where('is_active', 1)->orderBy('name', 'ASC')->findAll();
        $volumes   = model(VolumeModel::class)->where('is_active', 1)->orderBy('sort_order', 'ASC')->findAll();
        $states    = model(StateModel::class)->where('is_active', 1)->orderBy('name', 'ASC')->findAll();
        $districts = model(DistrictModel::class)->where('is_active', 1)->orderBy('name', 'ASC')->findAll();
        $users     = model(UserModel::class)->getActiveAssignees();
        $clients   = db_connect()->table('clients')
            ->select('id, client_code, company_name, contact_person, phone_number, email, state_id, district_id, source_lead_id')
            ->where('tenant_id', crm_current_tenant_id())
            ->where('deleted_at', null)
            ->where('status', 'Active')
            ->orderBy('company_name', 'ASC')
            ->get()
            ->getResultArray();

        return view('deals/index', [
            'title'       => 'Deals & Pipeline',
            'breadcrumbs' => [['label' => 'Deals & Pipeline']],
            'stages'      => $stages,
            'products'    => $products,
            'volumes'     => $volumes,
            'states'      => $states,
            'districts'   => $districts,
            'users'       => $users,
            'clients'     => $clients,
        ]);
    }

    public function view(int $id): string|RedirectResponse
    {
        $detail = $this->dealService->getDealDetail($id);
        if ($detail === null) {
            return redirect()->to('/deals')->with('error', 'Deal not found.');
        }

        $stages    = model(DealStageModel::class)->where('is_active', 1)->orderBy('sort_order', 'ASC')->findAll();
        $products  = model(ProductModel::class)->where('is_active', 1)->orderBy('name', 'ASC')->findAll();
        $volumes   = model(VolumeModel::class)->where('is_active', 1)->orderBy('sort_order', 'ASC')->findAll();
        $states    = model(StateModel::class)->where('is_active', 1)->orderBy('name', 'ASC')->findAll();
        $users     = model(UserModel::class)->getActiveAssignees();

        return view('deals/view', [
            'title'       => $detail['deal']['deal_code'] . ' — ' . $detail['deal']['title'],
            'breadcrumbs' => [
                ['label' => 'Deals & Pipeline', 'url' => '/deals'],
                ['label' => $detail['deal']['deal_code']],
            ],
            'deal'        => $detail['deal'],
            'activities'  => $detail['activities'],
            'items'       => $detail['items'],
            'attachments' => $detail['attachments'],
            'salesOrder'  => $detail['sales_order'],
            'stages'      => $stages,
            'products'    => $products,
            'volumes'     => $volumes,
            'states'      => $states,
            'users'       => $users,
        ]);
    }

    public function convertLeadApi(int $leadId): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = [
            'title'               => 'permit_empty|max_length[200]',
            'deal_value'          => 'required|numeric|greater_than_equal_to[0]',
            'stage_id'            => 'permit_empty|is_natural_no_zero',
            'expected_close_date' => 'permit_empty|valid_date[Y-m-d]',
            'owner_id'            => 'permit_empty|is_natural_no_zero',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        try {
            $detail = $this->dealService->convertLeadToDeal($leadId, $input, (int) auth('session')->id());

            return crm_json_success('Lead converted to Deal ' . $detail['deal']['deal_code'] . '.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function listApi(): ResponseInterface
    {
        $filters = [
            'search'      => $this->request->getGet('search'),
            'owner_id'    => $this->request->getGet('owner_id'),
            'product_id'  => $this->request->getGet('product_id'),
            'district_id' => $this->request->getGet('district_id'),
            'volume_id'   => $this->request->getGet('volume_id'),
            'date_from'   => $this->request->getGet('date_from'),
            'date_to'     => $this->request->getGet('date_to'),
        ];

        $data = $this->dealService->getKanbanAndList($filters);

        return crm_json_success('Deals loaded.', $data);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = [
            'title'               => 'required|min_length[2]|max_length[200]',
            'company_name'        => 'required|min_length[2]|max_length[180]',
            'deal_value'          => 'required|numeric|greater_than_equal_to[0]',
            'stage_id'            => 'permit_empty|is_natural_no_zero',
            'expected_close_date' => 'permit_empty|valid_date[Y-m-d]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        try {
            $detail = $this->dealService->createDeal($input, (int) auth('session')->id());

            return crm_json_success('Deal ' . $detail['deal']['deal_code'] . ' created.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function showApi(int $id): ResponseInterface
    {
        $detail = $this->dealService->getDealDetail($id);
        if ($detail === null) {
            return crm_json_error('Deal not found.', [], 404);
        }

        return crm_json_success('Deal loaded.', $detail);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();

        try {
            $detail = $this->dealService->updateDeal($id, $input, (int) auth('session')->id());

            return crm_json_success('Deal updated.', $detail);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function stageApi(int $id): ResponseInterface
    {
        $input   = $this->getPayload();
        $stageId = (int) ($input['stage_id'] ?? 0);
        if ($stageId <= 0) {
            return crm_json_error('Stage is required.', ['stage_id' => 'Invalid stage'], 422);
        }

        try {
            $detail = $this->dealService->changeStage($id, $stageId, (int) auth('session')->id());

            return crm_json_success('Deal stage updated.', $detail);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function closeApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();

        try {
            $detail = $this->dealService->closeDeal($id, $input, (int) auth('session')->id());
            $msg    = ($input['outcome'] ?? '') === 'won'
                ? 'Deal Closed Won! Sales Order ' . ($detail['sales_order']['order_code'] ?? '') . ' created.'
                : 'Deal marked as Closed Lost.';

            return crm_json_success($msg, $detail);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function reopenApi(int $id): ResponseInterface
    {
        $user = crm_current_user();
        if ($user === null || (! $user->inGroup('superadmin') && ! $user->inGroup('admin'))) {
            return crm_json_error('Only Admins can reopen a closed deal.', [], 403);
        }

        try {
            $detail = $this->dealService->reopenDeal($id, (int) $user->id);

            return crm_json_success('Deal reopened and unlocked.', $detail);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function addActivityApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();
        if (empty($input['title']) && empty($input['description'])) {
            return crm_json_error('Please enter activity details.', [], 422);
        }

        try {
            $act = $this->dealService->addActivity($id, $input, (int) auth('session')->id());

            return crm_json_success('Activity logged.', $act, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function toggleActivityApi(int $id, int $actId): ResponseInterface
    {
        $this->dealService->toggleActivityComplete($id, $actId);

        return crm_json_success('Activity status updated.');
    }

    public function addItemApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();
        if (empty($input['item_name'])) {
            return crm_json_error('Item name is required.', ['item_name' => 'Required'], 422);
        }

        try {
            $detail = $this->dealService->addItem($id, $input, (int) auth('session')->id());

            return crm_json_success('Line item added.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function deleteItemApi(int $id, int $itemId): ResponseInterface
    {
        $sync = (bool) ($this->request->getGet('sync') ?? true);

        try {
            $detail = $this->dealService->deleteItem($id, $itemId, $sync, (int) auth('session')->id());

            return crm_json_success('Line item removed.', $detail);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function uploadAttachmentApi(int $id): ResponseInterface
    {
        $file = $this->request->getFile('file');
        if ($file === null) {
            return crm_json_error('Please select a file to upload.', [], 422);
        }

        try {
            $detail = $this->dealService->uploadAttachment($id, $file, (int) auth('session')->id());

            return crm_json_success('File uploaded.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        return $this->request->getPost();
    }
}
