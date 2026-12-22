<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Models\UserModel;
use App\Services\Integrations\WhatsAppCloudService;
use App\Services\Meetings\MeetingAutomationService;
use App\Services\Meetings\MeetingReminderService;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class GoogleMeetAutomationTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;
    protected $seed        = \App\Database\Seeds\DatabaseSeeder::class;

    protected function tearDown(): void
    {
        parent::tearDown();
        auth()->logout();
    }

    private function createTestLead(int $userId, array $overrides = []): int
    {
        $db       = db_connect();
        $leadType = $db->table('lead_types')->get()->getRowArray();
        $data     = array_merge([
            'tenant_id'        => 1,
            'lead_code'        => 'GLX-LD-' . random_int(10000, 99999),
            'company_name'     => 'Acme Enterprise Pvt Ltd',
            'phone_number'     => '+919876543210',
            'whatsapp_number'  => '+919876543210',
            'whatsapp_opt_in'  => 1,
            'contact_person'   => 'Rajesh Kumar',
            'email'            => 'rajesh@acme.example.com',
            'lead_type_id'     => (int) ($leadType['id'] ?? 1),
            'meeting_type'     => 'Online',
            'lead_status'      => 'Demo Confirmed',
            'external_provider'=> 'meta_lead_ads',
            'assigned_user_id' => $userId,
            'created_by'       => $userId,
            'created_at'       => date('Y-m-d H:i:s'),
            'updated_at'       => date('Y-m-d H:i:s'),
        ], $overrides);

        $db->table('leads')->insert($data);
        return (int) $db->insertID();
    }

    private function createSalesExecutive(): User
    {
        $users = auth()->getProvider();
        $u     = new User([
            'username'  => 'exec_meet_test',
            'email'     => 'exec_meet@glopixcel.local',
            'full_name' => 'Sales Exec',
            'password'  => 'Pass#123456',
            'active'    => 1,
        ]);
        $users->save($u);
        $saved = $users->findById($users->getInsertID());
        $saved->addGroup('sales_executive');
        return $saved;
    }

    public function testEnterpriseMeetingViewsRenderAndRbacEnforced(): void
    {
        $admin = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $this->assertNotNull($admin);
        $leadId = $this->createTestLead((int) $admin->id);

        foreach ([
            '/meetings/dashboard',
            '/meetings/list',
            '/meetings/calendar',
            '/meetings/reports',
            '/integrations/google-meet',
            '/automation/meetings',
            '/leads',
            '/leads/view/' . $leadId,
        ] as $url) {
            $res = $this->actingAs($admin)->get($url);
            $res->assertOK();
        }

        // Sales executive cannot access Google Meet settings or Meeting Automation
        $exec = $this->createSalesExecutive();
        $denySettings = $this->actingAs($exec)->get('/integrations/google-meet');
        $this->assertNotSame(200, $denySettings->response()->getStatusCode());

        $denyAuto = $this->actingAs($exec)->get('/automation/meetings');
        $this->assertNotSame(200, $denyAuto->response()->getStatusCode());
    }

    public function testGoogleMeetModeWithoutConnectionDoesNotCreateFakeLinks(): void
    {
        $admin  = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $leadId = $this->createTestLead((int) $admin->id);

        $tomorrow = date('Y-m-d', strtotime('+2 days'));
        // Pick Monday-Friday next week if tomorrow is Sunday (non-working day)
        while ((int) date('N', strtotime($tomorrow)) === 7) {
            $tomorrow = date('Y-m-d', strtotime($tomorrow . ' +1 day'));
        }

        $res = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings', [
                'lead_id'          => $leadId,
                'meeting_title'    => 'Product Demo - Acme',
                'meeting_type'     => 'Product Demo',
                'meeting_mode'     => 'Google Meet',
                'meeting_date'     => $tomorrow,
                'start_time'       => '10:30',
                'duration_minutes' => 30,
                'timezone'         => 'Asia/Kolkata',
                'organizer_id'     => (int) $admin->id,
            ]);

        $this->assertSame(422, $res->response()->getStatusCode());
        $json = json_decode($res->getJSON(), true);
        $this->assertFalse((bool) ($json['success'] ?? true));
        $this->assertStringContainsString('Google', (string) ($json['message'] ?? ''));

        // Standalone service account without organizer impersonation is rejected
        $saRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/integrations/google/service-account', [
                'impersonated_email'   => '',
                'service_account_json' => '{"type":"service_account"}',
            ]);
        $this->assertSame(422, $saRes->response()->getStatusCode());
    }

    public function testAvailabilityConflictSchedulingRescheduleOutcomeAndCancel(): void
    {
        $admin  = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $leadId = $this->createTestLead((int) $admin->id);

        $workDay = '2027-01-05'; // Guaranteed working Tuesday away from Dec 25 / Jan 1 seeded holidays

        // Past date rejected
        $pastRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings', [
                'lead_id'          => $leadId,
                'meeting_title'    => 'Past Meeting',
                'meeting_mode'     => 'Offline',
                'meeting_date'     => '2020-01-10',
                'start_time'       => '11:00',
                'duration_minutes' => 30,
                'organizer_id'     => (int) $admin->id,
            ]);
        $this->assertSame(422, $pastRes->response()->getStatusCode());

        // Schedule valid Offline meeting with idempotency key
        $idempKey = 'idemp-test-001';
        $payload  = [
            'idempotency_key'  => $idempKey,
            'lead_id'          => $leadId,
            'meeting_title'    => 'Requirement Discussion - Acme',
            'meeting_type'     => 'Requirement Discussion',
            'meeting_mode'     => 'Offline',
            'meeting_location' => 'Coimbatore HQ',
            'meeting_date'     => $workDay,
            'start_time'       => '11:00',
            'duration_minutes' => 30,
            'timezone'         => 'Asia/Kolkata',
            'organizer_id'     => (int) $admin->id,
            'internal_notes'   => 'PRIVATE BUDGET 5L',
            'enable_reminders' => 1,
        ];

        $createRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings', $payload);
        $this->assertSame(201, $createRes->response()->getStatusCode(), $createRes->getJSON());
        $created = json_decode($createRes->getJSON(), true)['data'];
        $meetingId = (int) $created['id'];
        $this->assertStringStartsWith('MTG-', $created['meeting_number']);

        // Idempotent replay returns exact same meeting ID
        $replayRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings', $payload);
        $this->assertSame(201, $replayRes->response()->getStatusCode());
        $replayed = json_decode($replayRes->getJSON(), true)['data'];
        $this->assertSame($meetingId, (int) $replayed['id']);

        // Availability endpoint detects overlap at 11:00 and returns suggested slots
        $availRes = $this->actingAs($admin)->get('/api/meetings/availability?organizer_id=' . $admin->id . '&date=' . $workDay . '&time=11:00&duration=30');
        $availRes->assertOK();
        $availJson = json_decode($availRes->getJSON(), true)['data'];
        $this->assertFalse((bool) $availJson['available']);
        $this->assertNotEmpty($availJson['suggested_slots']);

        // Reschedule meeting to 15:00
        $resched = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings/' . $meetingId . '/reschedule', [
                'meeting_date'     => $workDay,
                'start_time'       => '15:00',
                'duration_minutes' => 45,
                'reason'           => 'Client asked afternoon slot',
            ]);
        $resched->assertOK();
        $reschedData = json_decode($resched->getJSON(), true)['data'];
        $this->assertSame('Rescheduled', $reschedData['meeting_status']);
        $this->assertGreaterThanOrEqual(1, (int) db_connect()->table('crm_meeting_reminders')->where('meeting_id', $meetingId)->where('status', 'Pending')->countAllResults());

        // View single meeting detail page
        $detailPage = $this->actingAs($admin)->get('/meetings/' . $meetingId);
        $detailPage->assertOK();
        $detailPage->assertSee($created['meeting_number']);

        // Cancel requires reason
        $badCancel = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings/' . $meetingId . '/cancel', ['reason' => '']);
        $this->assertSame(422, $badCancel->response()->getStatusCode());

        // Valid cancel clears pending reminders
        $goodCancel = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings/' . $meetingId . '/cancel', ['reason' => 'Client postponed project']);
        $goodCancel->assertOK();
        $this->assertSame(0, (int) db_connect()->table('crm_meeting_reminders')->where('meeting_id', $meetingId)->where('status', 'Pending')->countAllResults());

        // Schedule a second meeting & complete with outcome + next follow-up
        $m2Res = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings', [
                'lead_id'          => $leadId,
                'meeting_title'    => 'Closing Review',
                'meeting_mode'     => 'Offline',
                'meeting_date'     => $workDay,
                'start_time'       => '16:30',
                'duration_minutes' => 30,
                'organizer_id'     => (int) $admin->id,
            ]);
        $this->assertSame(201, $m2Res->response()->getStatusCode());
        $m2Id = (int) json_decode($m2Res->getJSON(), true)['data']['id'];

        $compRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meetings/' . $m2Id . '/complete', [
                'meeting_status'          => 'Completed',
                'meeting_outcome'         => 'Converted',
                'actual_duration_minutes' => 28,
                'next_followup_date'      => date('Y-m-d', strtotime('+7 days')),
                'next_action'             => 'Signed PO next week.',
            ]);
        $compRes->assertOK();
        $this->assertGreaterThanOrEqual(1, (int) db_connect()->table('follow_ups')->where('lead_id', $leadId)->countAllResults());
    }

    public function testAutomationRuleEngineDeduplicationAndReminderAndWhatsAppWebhook(): void
    {
        $admin  = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $leadId = $this->createTestLead((int) $admin->id, [
            'whatsapp_opt_in'        => 0,
            'preferred_meeting_date' => null,
            'preferred_meeting_time' => null,
        ]);

        // Create automation rule
        $ruleRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->withBodyFormat('json')
            ->post('/api/meeting-automation', [
                'rule_name'    => 'Meta Demo Rule',
                'trigger_type' => 'meta_lead_received',
                'conditions'   => ['lead_source' => 'meta_lead_ads', 'lead_status' => 'Demo Confirmed'],
                'actions'      => ['create_google_meet' => '1', 'create_pending_task_if_missing_time' => '1'],
            ]);
        $this->assertSame(201, $ruleRes->response()->getStatusCode());
        $ruleId = (int) json_decode($ruleRes->getJSON(), true)['data']['id'];

        // Dry-run test endpoint
        $testRes = $this->actingAs($admin)->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])->post('/api/meeting-automation/' . $ruleId . '/test');
        $testRes->assertOK();

        // Trigger missing preferred date/time creates notification instead of arbitrary booking
        db_connect()->table('crm_meeting_settings')->where('tenant_id', 1)->update(['auto_create_enabled' => 1]);
        $leadRow = db_connect()->table('leads')->where('id', $leadId)->get()->getRowArray();
        $auto    = new MeetingAutomationService();
        $exec1   = $auto->evaluateLeadTrigger(1, 'meta_lead_received', $leadRow, [], (int) $admin->id);
        $this->assertSame(1, (int) ($exec1['matched'] ?? 0));
        $this->assertSame('pending_time', $exec1['results'][0]['status'] ?? '');

        // Second evaluation with same trigger deduplicates cleanly
        $exec2 = $auto->evaluateLeadTrigger(1, 'meta_lead_received', $leadRow, [], (int) $admin->id);
        $this->assertSame('skipped_duplicate', $exec2['results'][0]['status'] ?? '');

        // Opt-out WhatsApp lead skips notification gracefully & webhook updates log status
        db_connect()->table('crm_meetings')->insert([
            'tenant_id'       => 1,
            'meeting_number'  => 'MTG-2027-9999',
            'lead_id'         => $leadId,
            'organizer_id'    => (int) $admin->id,
            'assigned_user_id'=> (int) $admin->id,
            'meeting_title'   => 'Webhook Test Meeting',
            'meeting_type'    => 'Product Demo',
            'meeting_mode'    => 'Offline',
            'start_datetime'  => '2027-01-06 05:00:00',
            'end_datetime'    => '2027-01-06 05:30:00',
            'timezone'        => 'Asia/Kolkata',
            'duration_minutes'=> 30,
            'meeting_status'  => 'Scheduled',
            'created_at'      => date('Y-m-d H:i:s'),
        ]);
        $testMtgId = (int) db_connect()->insertID();

        db_connect()->table('crm_meeting_notification_logs')->insert([
            'tenant_id'           => 1,
            'meeting_id'          => $testMtgId,
            'channel'             => 'whatsapp',
            'recipient'           => '+919876543210',
            'external_message_id' => 'wamid.test123',
            'delivery_status'     => 'sent',
            'created_at'          => date('Y-m-d H:i:s'),
        ]);

        $wa = new WhatsAppCloudService();
        $optOutRes = $wa->sendMeetingTemplate(1, $testMtgId, 'confirmation', '+919876543210', [
            'client_name' => 'Rajesh', 'meeting_title' => 'T', 'meeting_date' => date('d M Y'),
            'meeting_time' => '10:30 AM', 'meeting_duration' => '30 Minutes', 'meeting_link' => 'https://meet.google.com/abc-defg-hij',
        ], false);
        $this->assertFalse($optOutRes['ok']);
        $this->assertStringContainsString('opted in', strtolower($optOutRes['message']));

        // Webhook status update
        $whRes = $this->withBodyFormat('json')
            ->post('/api/webhooks/whatsapp', [
                'entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.test123', 'status' => 'delivered']]]]]]],
            ]);
        $whRes->assertOK();
        $logRow = db_connect()->table('crm_meeting_notification_logs')->where('external_message_id', 'wamid.test123')->get()->getRowArray();
        $this->assertSame('delivered', $logRow['delivery_status']);

        // Reminder processor runs cleanly
        $remStats = (new MeetingReminderService())->processDueReminders(10);
        $this->assertArrayHasKey('processed', $remStats);
    }
}
