<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Models\FollowUpModel;
use App\Models\ImportSessionModel;
use App\Models\ImportStagingRowModel;
use App\Models\LeadModel;
use App\Models\UserModel;
use App\Services\SmartImport\DateNormalizationService;
use App\Services\SmartImport\HeaderDetectionService;
use App\Services\SmartImport\ImportExecutionService;
use App\Services\SmartImport\ImportFileService;
use App\Services\SmartImport\ImportRollbackService;
use App\Services\SmartImport\ImportValidationService;
use App\Services\SmartImport\LocationMatchingService;
use App\Services\SmartImport\PhoneNormalizationService;
use App\Services\SmartImport\SpreadsheetAnalyzerService;
use App\Services\SmartImport\TransformationService;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class SmartImportTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;
    protected $seed        = \App\Database\Seeds\DatabaseSeeder::class;

    public function testHeaderDetectionStartingAtRowFiveAndTrailingSummary(): void
    {
        $rows = [
            ['Customer Database Report', '', '', ''],
            ['Generated Date: 2026-12-09', '', '', ''],
            ['', '', '', ''],
            ['', '', '', ''],
            ['Business Name', 'Mobile No', 'Email ID', 'Mobile No'], // Row 5 with duplicate header
            ['Orbital Dynamics Pvt Ltd', '9840112299', 'info@orbital.example', '9840112200'],
            ['Total Records: 1', '', '', ''],
        ];

        $det = (new HeaderDetectionService())->detectStructure($rows, 7);
        $this->assertSame(5, $det['header_row']);
        $this->assertSame(6, $det['data_start_row']);
        $this->assertContains('Mobile No', $det['duplicate_headers']);
        $this->assertContains(7, $det['trailing_summary_rows']);
    }

    public function testSemicolonCsvTamilUnicodeAndUnfamiliarColumnAutoMapping(): void
    {
        $csvPath = tempnam(sys_get_temp_dir(), 'glx_scsv_') . '.csv';
        $csvContent = "\xEF\xBB\xBF" .
            "நிறுவனம்;தொலைபேசி;Point of Contact;Region;Territory;Interest Level;Requirement;Callback Date\n" .
            "காவேரி டெக்;9840998877;அருண்;TN;Kovai;High Interest;GLX-CRM;09/12/2026\n";
        file_put_contents($csvPath, $csvContent);

        $analyzer = new SpreadsheetAnalyzerService();
        $analysis = $analyzer->analyze($csvPath, 'csv');

        $this->assertSame('UTF-8', $analysis['encoding']);
        $this->assertTrue($analysis['has_bom']);
        $this->assertSame('semicolon', $analysis['delimiter']);
        $this->assertSame(1, $analysis['worksheets'][0]['estimated_rows']);

        $admin   = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $session = $this->createSessionFromLocalFile($csvPath, 'tamil_semicolon.csv', 'csv', (int) $admin->id);

        $analyzeRes = $this->actingAs($admin)
            ->withBodyFormat('json')
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/analyze', []);
        $analyzeRes->assertOK();

        $cols = json_decode(
            $this->actingAs($admin)->get('/api/import/' . $session['id'] . '/columns')->getJSON(),
            true
        )['data'];

        $mappedByHeader = array_column($cols, 'destination_field', 'source_header');
        $this->assertSame('company_name', $mappedByHeader['நிறுவனம்']);
        $this->assertSame('phone_number', $mappedByHeader['தொலைபேசி']);
        $this->assertSame('contact_person', $mappedByHeader['Point of Contact']);
        $this->assertSame('state_id', $mappedByHeader['Region']);
        $this->assertSame('district_id', $mappedByHeader['Territory']);
        $this->assertSame('lead_type_id', $mappedByHeader['Interest Level']);
        $this->assertSame('product_id', $mappedByHeader['Requirement']);

        // Validate with confirmed DD/MM/YYYY format
        $valRes = $this->actingAs($admin)
            ->withBodyFormat('json')
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/validate', [
                'date_format_hint' => 'DD/MM/YYYY',
            ]);
        $valRes->assertOK();
        $counts = json_decode($valRes->getJSON(), true)['data']['counts'];
        $this->assertSame(1, $counts['valid']);
        $this->assertSame(0, $counts['invalid']);

        @unlink($csvPath);
    }

    public function testPhoneInternationalScientificNotationAndAmbiguousDates(): void
    {
        $phoneSvc = new PhoneNormalizationService();

        $in = $phoneSvc->normalize('98765-43210');
        $this->assertTrue($in['valid']);
        $this->assertSame('+919876543210', $in['canonical']);

        $us = $phoneSvc->normalize('+1 415-555-2671');
        $this->assertTrue($us['valid']);
        $this->assertSame('+14155552671', $us['canonical']);

        $sci = $phoneSvc->normalize('9.87654E+09');
        $this->assertFalse($sci['valid']);

        $bad = $phoneSvc->normalize('12345');
        $this->assertFalse($bad['valid']);

        $dateSvc = new DateNormalizationService();
        $amb     = $dateSvc->normalizeDate('05/06/2026', null);
        $this->assertTrue($amb['ambiguous']);
        $this->assertNull($amb['normalized']);

        $confirmed = $dateSvc->normalizeDate('05/06/2026', 'DD/MM/YYYY');
        $this->assertFalse($confirmed['ambiguous']);
        $this->assertSame('2026-06-05', $confirmed['normalized']);
    }

    public function testLocationMismatchRejectionAndSafeTransformation(): void
    {
        $loc = new LocationMatchingService();
        $bad = $loc->resolve('Tamil Nadu', 'Pune');
        $this->assertNotEmpty($bad['errors']);
        $this->assertNull($bad['district_id']);

        $good = $loc->resolve('Tamilnadu', 'Kovai');
        $this->assertEmpty($good['errors']);
        $this->assertSame('Tamil Nadu', $good['state_name']);
        $this->assertSame('Coimbatore', $good['district_name']);

        $tx = new TransformationService();
        $res = $tx->applySequence('  HIGH  ', [
            ['op' => 'trim', 'params' => []],
            ['op' => 'conditional_map', 'params' => ['map' => [['when' => 'HIGH', 'then' => 'Hot']]]],
        ]);
        $this->assertSame('Hot', $res);
    }

    public function testMultiSheetExcelExecutionRetryIdempotencyAndSafeRollback(): void
    {
        $xlsxPath = tempnam(sys_get_temp_dir(), 'glx_multi_') . '.xlsx';
        $ss       = new Spreadsheet();
        $s1       = $ss->getActiveSheet();
        $s1->setTitle('NorthLeads');
        $s1->fromArray([
            ['Title Report Banner'],
            [''],
            ['Firm Name', 'Phone', 'Email', 'State', 'District', 'Priority', 'Interested Product'],
            ['Nimbus Aerospace Pvt Ltd', '9811002233', 'contact@nimbus.example', 'Delhi', 'New Delhi', 'Hot', 'GLX-ERP'],
            ['Bad Row Missing Phone', '', 'bad@nimbus.example', 'Delhi', 'New Delhi', 'Warm', 'GLX-CRM'],
        ]);
        $s1->setCellValueExplicit('A6', '=cmd|" /C calc"!A0', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $s1->fromArray(['9811002244', 'formula@nimbus.example', 'Delhi', 'New Delhi', 'Cold', 'GLX-CRM'], null, 'B6');
        $s2 = $ss->createSheet();
        $s2->setTitle('SouthLeads');
        $s2->fromArray([
            ['Firm Name', 'Phone', 'Email', 'State', 'District', 'Priority', 'Interested Product'],
            ['Deccan Cloud Works', '9840009988', 'hello@deccancloud.example', 'Karnataka', 'Bengaluru (Bangalore) Urban', 'Warm', 'GLX-CLD'],
        ]);
        (new Xlsx($ss))->save($xlsxPath);

        $admin   = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $session = $this->createSessionFromLocalFile($xlsxPath, 'multi_sheet.xlsx', 'xlsx', (int) $admin->id);

        // Analyze & select both sheets
        $this->actingAs($admin)
            ->withBodyFormat('json')
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/analyze', [])
            ->assertOK();

        $this->actingAs($admin)
            ->withBodyFormat('json')
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/worksheet-selection', [
                'selected_sheets' => ['NorthLeads', 'SouthLeads'],
            ])
            ->assertOK();

        $this->actingAs($admin)
            ->withBodyFormat('json')
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/validate', [
                'import_mode' => 'insert_only',
            ])
            ->assertOK();

        // Execute import
        $execRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/confirm');
        $execRes->assertOK();
        $execSession = json_decode($execRes->getJSON(), true)['data']['session'];
        $this->assertSame(3, (int) $execSession['inserted_rows'], json_encode([
            'cols' => model(\App\Models\ImportColumnModel::class)->select('worksheet_name, source_header, destination_field, matching_score')->where('import_session_id', $session['id'])->findAll(),
            'rows' => model(ImportStagingRowModel::class)->select('worksheet_name, source_row_number, raw_data, mapped_data, validation_status, validation_errors')->where('import_session_id', $session['id'])->findAll(),
        ]));
        $this->assertSame(1, (int) $execSession['failed_rows']);

        // Retry idempotency check: retrying must NOT insert duplicates
        $retryRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/retry');
        $retryRes->assertOK();
        $afterRetry = model(ImportSessionModel::class)->find($session['id']);
        $this->assertSame(3, (int) $afterRetry['inserted_rows']);

        // Add follow-up to one imported lead to test conflict preservation on rollback
        $importedLead = model(LeadModel::class)->where('company_name', 'Nimbus Aerospace Pvt Ltd')->first();
        $this->assertNotNull($importedLead);
        model(FollowUpModel::class)->insert([
            'lead_id'        => $importedLead['id'],
            'follow_up_date' => date('Y-m-d'),
            'status'         => 'Pending',
            'created_by'     => $admin->id,
            'created_at'     => date('Y-m-d H:i:s', time() + 10),
        ]);

        // Execute safe rollback
        $rbPreview = json_decode(
            $this->actingAs($admin)->get('/api/import/' . $session['id'] . '/rollback-preview')->getJSON(),
            true
        )['data'];
        $this->assertSame(2, $rbPreview['eligible_inserts']);
        $this->assertCount(1, $rbPreview['conflicts']);

        $rbRes = $this->actingAs($admin)
            ->withHeaders(['X-CSRF-TOKEN' => csrf_hash()])
            ->post('/api/import/' . $session['id'] . '/rollback');
        $rbRes->assertOK();

        // Conflicted lead must remain; unmodified 2 leads must be rolled back
        $this->assertNotNull(model(LeadModel::class)->find($importedLead['id']));
        $this->assertNull(model(LeadModel::class)->where('company_name', 'Deccan Cloud Works')->first());

        @unlink($xlsxPath);
    }

    public function testSecurityUnauthorizedAccessAndCorruptedFileRejection(): void
    {
        /** @var User $exec */
        $exec = model(UserModel::class)->findByCredentials(['email' => 'executive@glopixcel.local']);
        $this->actingAs($exec)->get('/bulk-upload')->assertRedirectTo('/dashboard');

        $admin = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $badPath = tempnam(sys_get_temp_dir(), 'glx_bad_') . '.xlsx';
        file_put_contents($badPath, 'NOT_A_REAL_ZIP_OR_EXCEL_FILE');

        $this->expectException(\RuntimeException::class);
        try {
            (new ImportFileService())->validateFileSignatureAndSafety($badPath, 'xlsx');
        } finally {
            @unlink($badPath);
        }
    }

    private function createSessionFromLocalFile(string $srcPath, string $origName, string $ext, int $userId): array
    {
        $dir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'smart_import';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $stored = bin2hex(random_bytes(8)) . '.' . $ext;
        copy($srcPath, $dir . DIRECTORY_SEPARATOR . $stored);

        $mdl = model(ImportSessionModel::class);
        $id  = (int) $mdl->insert([
            'import_code'        => 'GLX-IMP-TEST-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)),
            'user_id'            => $userId,
            'original_file_name' => $origName,
            'stored_file_path'   => $stored,
            'file_type'          => $ext,
            'file_size'          => filesize($srcPath),
            'file_checksum'      => hash_file('sha256', $srcPath),
            'import_mode'        => 'insert_only',
            'matching_key'       => 'phone_number',
            'duplicate_strategy' => 'skip',
            'status'             => 'uploaded',
        ], true);

        return $mdl->find($id) ?? [];
    }
}
