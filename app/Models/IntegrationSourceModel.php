<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationSourceModel extends Model
{
    protected $table         = 'integration_sources';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'integration_account_id', 'source_type', 'external_page_id',
        'external_page_name', 'external_form_id', 'spreadsheet_id', 'worksheet_name',
        'last_synced_row', 'source_name', 'status',
    ];
}
