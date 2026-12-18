<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Models\LeadModel;
use App\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class CrmFeatureTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;
    protected $seed        = \App\Database\Seeds\DatabaseSeeder::class;

    public function testUnauthenticatedUserRedirectsToLogin(): void
    {
        $result = $this->get('/dashboard');
        $result->assertRedirectTo('/login');
    }

    public function testAuthenticatedDashboardAndStatistics(): void
    {
        $user = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $this->assertNotNull($user);

        $dash = $this->actingAs($user)->get('/dashboard');
        $dash->assertOK();
        $dash->assertSee('Total Leads');

        $stats = $this->actingAs($user)->get('/api/dashboard/statistics');
        $stats->assertOK();
        $stats->assertJSONFragment(['success' => true]);
    }

    public function testLocationsEndpointReturnsDistrictsForState(): void
    {
        $user  = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $state = db_connect()->table('states')->where('name', 'Tamil Nadu')->get()->getRowArray();
        $this->assertNotNull($state);

        $res = $this->actingAs($user)->get('/locations/districts/' . $state['id']);
        $res->assertOK();
        $res->assertJSONFragment(['success' => true]);
        $json = json_decode($res->getJSON(), true);
        $this->assertGreaterThan(10, count($json['data']));
    }

    public function testLeadCrudFollowUpMeetingAndSoftDelete(): void
    {
        $user     = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $leadType = db_connect()->table('lead_types')->where('name', 'Hot')->get()->getRowArray();
        $state    = db_connect()->table('states')->where('name', 'Maharashtra')->get()->getRowArray();
        $district = db_connect()->table('districts')->where('state_id', $state['id'])->get()->getRowArray();

        $create = $this->actingAs($user)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/leads', [
                'company_name'   => 'Zenith Robotics Pvt Ltd',
                'phone_number'   => '9898989811',
                'contact_person' => 'Meera Joshi',
                'email'          => 'meera@zenith.example',
                'state_id'       => $state['id'],
                'district_id'    => $district['id'],
                'lead_type_id'   => $leadType['id'],
                'meeting_type'   => 'Online',
            ]);

        $create->assertStatus(201);
        $payload = json_decode($create->getJSON(), true);
        $this->assertTrue($payload['success']);
        $this->assertStringStartsWith('GLX-LD-', $payload['data']['lead_code']);
        $leadId = (int) $payload['data']['id'];

        // Follow-up create & complete
        $fuCreate = $this->actingAs($user)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/follow-ups', [
                'lead_id'        => $leadId,
                'follow_up_date' => date('Y-m-d'),
                'follow_up_time' => '14:30',
                'notes'          => 'Demo call follow-up',
            ]);
        $fuCreate->assertStatus(201);
        $fuId = (int) json_decode($fuCreate->getJSON(), true)['data']['id'];

        $fuComplete = $this->actingAs($user)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->put('/api/follow-ups/' . $fuId, ['status' => 'Completed']);
        $fuComplete->assertOK();

        // Meeting validation (Online requires meeting_link)
        $mtBad = $this->actingAs($user)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/meetings', [
                'lead_id'      => $leadId,
                'meeting_type' => 'Online',
                'meeting_date' => date('Y-m-d'),
            ]);
        $mtBad->assertStatus(422);

        $mtGood = $this->actingAs($user)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/meetings', [
                'lead_id'      => $leadId,
                'meeting_type' => 'Online',
                'meeting_date' => date('Y-m-d'),
                'meeting_link' => 'https://meet.glopixcel.example/zenith',
            ]);
        $mtGood->assertStatus(201);

        // Update Lead
        $update = $this->actingAs($user)
            ->withBodyFormat('json')
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->put('/api/leads/' . $leadId, [
                'company_name'      => 'Zenith Robotics India',
                'phone_number'      => '9898989811',
                'lead_type_id'      => $leadType['id'],
                'confirm_duplicate' => 1,
            ]);
        $update->assertOK();

        // Soft delete Lead
        $del = $this->actingAs($user)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->delete('/api/leads/' . $leadId);
        $del->assertOK();
        $this->assertNull(model(LeadModel::class)->find($leadId));
    }

    public function testPermissionEnforcementBlocksSalesExecutiveFromRestrictedEndpoints(): void
    {
        /** @var User $exec */
        $exec = model(UserModel::class)->findByCredentials(['email' => 'executive@glopixcel.local']);
        $this->assertNotNull($exec);

        $usersPage = $this->actingAs($exec)->get('/users');
        $usersPage->assertRedirectTo('/dashboard');

        $delApi = $this->actingAs($exec)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash(), 'X-Requested-With' => 'XMLHttpRequest'])
            ->delete('/api/leads/1');
        $delApi->assertStatus(403);
    }

    public function testExportsAndReportsWorkWithFormulaNeutralization(): void
    {
        helper('crm');
        $this->assertSame("'=cmd|' /C calc'!A0", crm_safe_cell("=cmd|' /C calc'!A0"));
        $this->assertSame("'+SUM(A1:A2)", crm_safe_cell('+SUM(A1:A2)'));
        $this->assertSame('Acme Corp', crm_safe_cell('Acme Corp'));

        $user = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);

        $xlsx = $this->actingAs($user)->get('/leads/export?format=xlsx');
        $xlsx->assertOK();

        $pdf = $this->actingAs($user)->get('/reports/export/pdf?report_type=lead_summary');
        $pdf->assertOK();
        $this->assertStringStartsWith('%PDF', $pdf->response()->getBody());
    }

    public function testClientCrudJsonEndpoints(): void
    {
        $user = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);

        $create = $this->actingAs($user)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
                'Content-Type'     => 'application/json',
            ])
            ->withBodyFormat('json')
            ->post('/api/clients', [
                'company_name'   => 'Apex Infra Solutions',
                'contact_person' => 'Karthik',
                'phone_number'   => '9876501234',
                'email'          => 'karthik@apexinfra.example',
                'status'         => 'Active',
            ]);
        $create->assertStatus(201);
        $createdJson = json_decode($create->getJSON(), true);
        $this->assertTrue($createdJson['success']);
        $clientId = (int) ($createdJson['data']['id'] ?? 0);
        $this->assertGreaterThan(0, $clientId);

        $update = $this->actingAs($user)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
                'Content-Type'     => 'application/json',
            ])
            ->withBodyFormat('json')
            ->put('/api/clients/' . $clientId, [
                'company_name' => 'Apex Infra Pvt Ltd',
                'status'       => 'Active',
            ]);
        $update->assertOK();
        $this->assertTrue(json_decode($update->getJSON(), true)['success']);

        $del = $this->actingAs($user)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
            ])
            ->delete('/api/clients/' . $clientId);
        $del->assertOK();
        $this->assertTrue(json_decode($del->getJSON(), true)['success']);
    }
}
