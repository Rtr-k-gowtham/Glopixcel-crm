<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivityLogModel;
use App\Models\DistrictModel;
use App\Models\FollowUpModel;
use App\Models\LeadModel;
use App\Models\LeadNoteModel;
use App\Models\LeadTypeModel;
use App\Models\MeetingModel;
use App\Models\ProductModel;
use App\Models\StateModel;
use App\Models\UserModel;
use App\Models\VolumeModel;
use App\Services\ActivityLogService;
use App\Services\ExportService;
use App\Services\LeadService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class Leads extends BaseController
{
    private LeadService $leadService;

    public function __construct()
    {
        $this->leadService = new LeadService();
    }

    public function index(): string
    {
        $totalCount = model(LeadModel::class)->countAllResults();
        $tid        = (int) (crm_current_user()?->tenant_id ?? 1);

        return view('leads/index', [
            'title'           => 'Lead Management',
            'breadcrumbs'     => [['label' => 'Lead Management']],
            'totalCount'      => $totalCount,
            'states'          => model(StateModel::class)->getActiveList(),
            'leadTypes'       => model(LeadTypeModel::class)->getActiveList(),
            'volumes'         => model(VolumeModel::class)->getActiveList(),
            'products'        => model(ProductModel::class)->getActiveList(),
            'users'           => model(UserModel::class)->getActiveAssignees(),
            'drawerLeads'     => model(LeadModel::class)->select('id, lead_code, company_name, contact_person, phone_number, email, whatsapp_number, external_provider, assigned_user_id')->orderBy('id', 'DESC')->findAll(200),
            'googleAccounts'  => (new \App\Services\Meetings\GoogleOAuthService())->listTenantAccounts($tid),
            'meetingSettings' => (new \App\Services\Meetings\MeetingAvailabilityService())->getTenantSettings($tid),
        ]);
    }

    public function createForm(): string
    {
        return view('leads/form', [
            'title'       => 'New Lead Entry',
            'breadcrumbs' => [
                ['label' => 'Lead Management', 'url' => '/leads'],
                ['label' => 'New Lead'],
            ],
            'mode'      => 'create',
            'lead'      => null,
            'states'    => model(StateModel::class)->getActiveList(),
            'districts' => [],
            'leadTypes' => model(LeadTypeModel::class)->getActiveList(),
            'volumes'   => model(VolumeModel::class)->getActiveList(),
            'products'  => model(ProductModel::class)->getActiveList(),
            'users'     => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function editForm(int $id): string|RedirectResponse
    {
        $lead = model(LeadModel::class)->findWithRelations($id);
        if ($lead === null) {
            return redirect()->to('/leads')->with('error', 'Lead record not found.');
        }

        $districts = ! empty($lead['state_id'])
            ? model(DistrictModel::class)->getByState((int) $lead['state_id'])
            : [];

        // Include inactive referenced master if historical record uses one
        $leadTypes = model(LeadTypeModel::class)->where('is_active', 1)->orWhere('id', (int) $lead['lead_type_id'])->orderBy('sort_order', 'ASC')->findAll();
        $volumes   = model(VolumeModel::class)->where('is_active', 1)->orWhere('id', (int) ($lead['volume_id'] ?? 0))->orderBy('sort_order', 'ASC')->findAll();
        $products  = model(ProductModel::class)->where('is_active', 1)->orWhere('id', (int) ($lead['product_id'] ?? 0))->orderBy('name', 'ASC')->findAll();

        return view('leads/form', [
            'title'       => 'Edit Lead — ' . $lead['lead_code'],
            'breadcrumbs' => [
                ['label' => 'Lead Management', 'url' => '/leads'],
                ['label' => $lead['lead_code'], 'url' => '/leads/view/' . $id],
                ['label' => 'Edit'],
            ],
            'mode'      => 'edit',
            'lead'      => $lead,
            'states'    => model(StateModel::class)->getActiveList(),
            'districts' => $districts,
            'leadTypes' => $leadTypes,
            'volumes'   => $volumes,
            'products'  => $products,
            'users'     => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function view(int $id): string|RedirectResponse
    {
        $lead = model(LeadModel::class)->findWithRelations($id);
        if ($lead === null) {
            return redirect()->to('/leads')->with('error', 'Lead record not found.');
        }

        $db = db_connect();
        $followUps = $db->table('follow_ups f')
            ->select('f.*, u.full_name AS assigned_user_name')
            ->join('users u', 'u.id = f.assigned_user_id', 'left')
            ->where('f.lead_id', $id)
            ->orderBy('f.follow_up_date', 'DESC')
            ->orderBy('f.id', 'DESC')
            ->get()
            ->getResultArray();

        $meetings = $db->table('meetings m')
            ->select('m.*, u.full_name AS assigned_user_name')
            ->join('users u', 'u.id = m.assigned_user_id', 'left')
            ->where('m.lead_id', $id)
            ->orderBy('m.meeting_date', 'DESC')
            ->orderBy('m.id', 'DESC')
            ->get()
            ->getResultArray();

        $notes = $db->table('lead_notes n')
            ->select('n.*, u.full_name AS author_name')
            ->join('users u', 'u.id = n.created_by', 'left')
            ->where('n.lead_id', $id)
            ->orderBy('n.id', 'DESC')
            ->get()
            ->getResultArray();

        $activities = $db->table('activity_logs a')
            ->select('a.*, u.full_name AS user_name')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->where('a.lead_id', $id)
            ->orderBy('a.id', 'DESC')
            ->limit(50)
            ->get()
            ->getResultArray();

        $nextFollowUp = null;
        foreach ($followUps as $fu) {
            if ($fu['status'] === 'Pending') {
                $nextFollowUp = $fu;
                break;
            }
        }

        $tid            = (int) ($lead['tenant_id'] ?? crm_current_user()?->tenant_id ?? 1);
        $crmMeetings    = (new \App\Services\Meetings\MeetingService())->listMeetings($tid, (int) (crm_current_user()?->id ?? 0), true, true, ['lead_id' => $id]);
        $nextCrmMeeting = null;
        foreach ($crmMeetings as $cm) {
            if (in_array($cm['meeting_status'], ['Scheduled', 'Rescheduled', 'Pending Confirmation'], true) && strtotime((string) $cm['start_datetime']) >= time() - 3600) {
                if ($nextCrmMeeting === null || strtotime((string) $cm['start_datetime']) < strtotime((string) $nextCrmMeeting['start_datetime'])) {
                    $nextCrmMeeting = $cm;
                }
            }
        }

        return view('leads/view', [
            'title'           => $lead['company_name'] . ' (' . $lead['lead_code'] . ')',
            'breadcrumbs'     => [
                ['label' => 'Lead Management', 'url' => '/leads'],
                ['label' => $lead['lead_code']],
            ],
            'lead'            => $lead,
            'followUps'       => $followUps,
            'meetings'        => $meetings,
            'crmMeetings'     => $crmMeetings,
            'nextCrmMeeting'  => $nextCrmMeeting,
            'notes'           => $notes,
            'activities'      => $activities,
            'nextFollowUp'    => $nextFollowUp,
            'lastActivity'    => $activities[0] ?? null,
            'users'           => model(UserModel::class)->getActiveAssignees(),
            'googleAccounts'  => (new \App\Services\Meetings\GoogleOAuthService())->listTenantAccounts($tid),
            'meetingSettings' => (new \App\Services\Meetings\MeetingAvailabilityService())->getTenantSettings($tid),
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $params = $this->request->getGet();
        $result = $this->leadService->getDataTableResult($params);

        return $this->response->setJSON($result);
    }

    public function showApi(int $id): ResponseInterface
    {
        $lead = model(LeadModel::class)->findWithRelations($id);
        if ($lead === null) {
            return crm_json_error('Lead not found.', [], 404);
        }

        return crm_json_success('Lead loaded.', $lead);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getRequestPayload();

        $rules = [
            'company_name'   => 'required|min_length[2]|max_length[180]',
            'phone_number'   => 'required|regex_match[/^[0-9+\-\s()]{10,20}$/]',
            'contact_person' => 'permit_empty|max_length[120]',
            'email'          => 'permit_empty|valid_email|max_length[180]',
            'lead_type_id'   => 'required|integer|greater_than[0]',
            'meeting_type'   => 'permit_empty|in_list[Online,Offline]',
            'follow_up_date' => 'permit_empty|valid_date[Y-m-d]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        $relErrors = $this->leadService->validateRelations($input);
        if ($relErrors !== []) {
            return crm_json_error('Invalid selection in classification or location.', $relErrors, 422);
        }

        // Duplicate phone warning (unless confirmed by user via confirm_duplicate=1)
        $confirmDuplicate = ! empty($input['confirm_duplicate']);
        $duplicate        = model(LeadModel::class)->findDuplicatePhone((string) $input['phone_number']);
        if ($duplicate !== null && ! $confirmDuplicate) {
            return $this->response->setStatusCode(409)->setJSON([
                'success'           => false,
                'duplicate_warning' => true,
                'message'           => "A lead with this phone number already exists ({$duplicate['lead_code']} — {$duplicate['company_name']}). Save anyway?",
                'existing'          => $duplicate,
                'csrf'              => ['name' => csrf_token(), 'hash' => csrf_hash()],
            ]);
        }

        try {
            $lead = $this->leadService->createLead($input, (int) auth('session')->id());

            return crm_json_success("Lead {$lead['lead_code']} saved successfully.", $lead, 201);
        } catch (\Throwable $e) {
            return crm_json_error('Unable to create lead: ' . $e->getMessage(), [], 500);
        }
    }

    public function updateApi(int $id): ResponseInterface
    {
        $existing = model(LeadModel::class)->find($id);
        if ($existing === null) {
            return crm_json_error('Lead not found.', [], 404);
        }

        $input = $this->getRequestPayload();

        $rules = [
            'company_name'   => 'required|min_length[2]|max_length[180]',
            'phone_number'   => 'required|regex_match[/^[0-9+\-\s()]{10,20}$/]',
            'contact_person' => 'permit_empty|max_length[120]',
            'email'          => 'permit_empty|valid_email|max_length[180]',
            'lead_type_id'   => 'required|integer|greater_than[0]',
            'meeting_type'   => 'permit_empty|in_list[Online,Offline]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        $relErrors = $this->leadService->validateRelations($input, true, $existing);
        if ($relErrors !== []) {
            return crm_json_error('Invalid selection in classification or location.', $relErrors, 422);
        }

        $confirmDuplicate = ! empty($input['confirm_duplicate']);
        $duplicate        = model(LeadModel::class)->findDuplicatePhone((string) $input['phone_number'], $id);
        if ($duplicate !== null && ! $confirmDuplicate) {
            return $this->response->setStatusCode(409)->setJSON([
                'success'           => false,
                'duplicate_warning' => true,
                'message'           => "Another lead already uses this phone number ({$duplicate['lead_code']} — {$duplicate['company_name']}). Save anyway?",
                'existing'          => $duplicate,
                'csrf'              => ['name' => csrf_token(), 'hash' => csrf_hash()],
            ]);
        }

        try {
            $lead = $this->leadService->updateLead($id, $input, (int) auth('session')->id());

            return crm_json_success("Lead {$lead['lead_code']} updated successfully.", $lead);
        } catch (\Throwable $e) {
            return crm_json_error('Unable to update lead: ' . $e->getMessage(), [], 500);
        }
    }

    public function deleteApi(int $id): ResponseInterface
    {
        try {
            $this->leadService->deleteLead($id, (int) auth('session')->id());

            return crm_json_success('Lead moved to trash successfully.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 404);
        }
    }

    public function bulkApi(): ResponseInterface
    {
        $input  = $this->getRequestPayload();
        $action = (string) ($input['action'] ?? '');
        $ids    = (array) ($input['ids'] ?? []);
        $userId = ! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : null;

        if (! in_array($action, ['delete', 'assign'], true) || $ids === []) {
            return crm_json_error('Invalid bulk action or no rows selected.', [], 422);
        }

        $user = crm_current_user();
        if ($action === 'delete' && ($user === null || ! $user->can('crm.delete'))) {
            return crm_json_error('You do not have permission to delete leads.', [], 403);
        }
        if ($action === 'assign' && ($user === null || ! $user->can('crm.edit'))) {
            return crm_json_error('You do not have permission to assign leads.', [], 403);
        }

        $count = $this->leadService->bulkAction($action, $ids, $userId, (int) auth('session')->id());

        return crm_json_success("Bulk action completed on {$count} record(s).", ['affected' => $count]);
    }

    public function addNoteApi(int $id): ResponseInterface
    {
        $lead = model(LeadModel::class)->find($id);
        if ($lead === null) {
            return crm_json_error('Lead not found.', [], 404);
        }

        $input = $this->getRequestPayload();
        $note  = trim((string) ($input['note'] ?? ''));
        if ($note === '') {
            return crm_json_error('Note text is required.', ['note' => 'Please enter a note.'], 422);
        }

        $actorId = (int) auth('session')->id();
        $noteId  = model(LeadNoteModel::class)->insert([
            'lead_id'    => $id,
            'note'       => $note,
            'created_by' => $actorId,
        ], true);

        (new ActivityLogService())->log(
            'notes',
            'added',
            "Added note to {$lead['lead_code']}",
            $id,
            $actorId
        );

        return crm_json_success('Note added successfully.', [
            'id'         => $noteId,
            'note'       => $note,
            'author'     => crm_current_user()?->getDisplayName() ?? 'User',
            'created_at' => date('d M Y, h:i A'),
        ], 201);
    }

    public function export(): ResponseInterface
    {
        $format  = strtolower((string) ($this->request->getGet('format') ?? 'xlsx'));
        $filters = $this->request->getGet();
        $leads   = $this->leadService->getFilteredLeads($filters);

        $headers = [
            'Lead ID', 'Company Name', 'Phone Number', 'Contact Person',
            'Email ID', 'State', 'District', 'Lead Type', 'Meeting Type',
            'Volume', 'Product', 'Follow-ups', 'Assigned To', 'Created At',
        ];

        $rows = [];
        foreach ($leads as $l) {
            $rows[] = [
                $l['lead_code'],
                $l['company_name'],
                $l['phone_number'],
                $l['contact_person'] ?? '',
                $l['email'] ?? '',
                $l['state_name'] ?? '',
                $l['district_name'] ?? '',
                $l['lead_type_name'] ?? '',
                $l['meeting_type'] ?? '',
                $l['volume_name'] ?? '',
                $l['product_name'] ?? '',
                $l['follow_up_count'] ?? 0,
                $l['assigned_user_name'] ?? '',
                $l['created_at'] ?? '',
            ];
        }

        (new ActivityLogService())->log('leads', 'exported', 'Exported ' . count($rows) . ' leads (' . strtoupper($format) . ')');

        return (new ExportService())->streamSpreadsheet(
            'Glopixcel Leads Export',
            $headers,
            $rows,
            $format === 'csv' ? 'csv' : 'xlsx',
            'glopixcel_leads'
        );
    }

    private function getRequestPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        $raw = $this->request->getRawInput();
        if (is_array($raw) && $raw !== []) {
            return $raw;
        }

        $post = (array) $this->request->getPost();
        if ($post !== []) {
            return $post;
        }

        $body = (string) $this->request->getBody();
        if ($body !== '') {
            parse_str($body, $parsed);
            if (is_array($parsed) && $parsed !== []) {
                return $parsed;
            }
        }

        return [];
    }
}
