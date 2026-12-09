<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class SmartImport extends BaseConfig
{
    /**
     * Supported upload extensions.
     *
     * @var list<string>
     */
    public array $allowedExtensions = ['xlsx', 'xls', 'csv', 'xlsm', 'ods', 'tsv'];

    public int $maxFileSizeBytes      = 20 * 1024 * 1024; // 20 MB
    public int $maxDecompressedBytes  = 100 * 1024 * 1024; // 100 MB ZIP bomb guard
    public int $maxRowsPerImport      = 50000;
    public int $maxColumnsPerSheet    = 150;
    public int $maxWorksheets         = 20;
    public int $chunkSize             = 500;
    public int $retentionDays         = 30;
    public string $defaultPhoneRegion = 'IN';

    /**
     * Mapping scoring weights (must sum to 100 when all strategies apply).
     *
     * @var array<string, int>
     */
    public array $mappingWeights = [
        'header_similarity' => 30,
        'alias_similarity'  => 25,
        'data_type'         => 25,
        'master_match'      => 10,
        'mapping_history'   => 10,
    ];

    public int $thresholdStrong     = 95;
    public int $thresholdSuggested  = 80;
    public int $thresholdReview     = 60;

    /**
     * Optional AI provider adapter settings (disabled by default; strictly env-driven).
     */
    public bool $aiEnabled    = false;
    public string $aiProvider = 'none';
    public string $aiEndpoint = '';
    public string $aiModel    = '';
    public string $aiApiKey   = '';

    public function __construct()
    {
        parent::__construct();

        $this->aiEnabled  = filter_var((string) (env('SMART_IMPORT_AI_ENABLED') ?: 'false'), FILTER_VALIDATE_BOOLEAN);
        $this->aiProvider = (string) (env('SMART_IMPORT_AI_PROVIDER') ?: 'none');
        $this->aiEndpoint = (string) (env('SMART_IMPORT_AI_ENDPOINT') ?: '');
        $this->aiModel    = (string) (env('SMART_IMPORT_AI_MODEL') ?: '');
        $this->aiApiKey   = (string) (env('SMART_IMPORT_AI_API_KEY') ?: '');
    }

    /**
     * Whitelisted CRM destination field registry.
     * Uploaded headers can NEVER resolve directly to database table or column names.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFieldRegistry(): array
    {
        return [
            'company_name' => [
                'key'                => 'company_name',
                'label'              => 'Company Name',
                'entity'             => 'leads',
                'db_field'           => 'company_name',
                'data_type'          => 'company_name',
                'required'           => true,
                'aliases'            => ['company', 'company name', 'business', 'business name', 'organization', 'organisation', 'firm', 'firm name', 'enterprise name', 'client company', 'account name', 'customer company', 'establishment name', 'நிறுவனம்', 'நிறுவன பெயர்'],
                'validation'         => ['required', 'max_length[180]'],
                'master'             => null,
                'allowed_transforms' => ['trim', 'collapse_spaces', 'uppercase', 'lowercase', 'titlecase', 'remove_chars', 'find_replace', 'prefix', 'suffix', 'merge_columns', 'default_value', 'replace_empty'],
                'permission'         => 'crm.import',
            ],
            'phone_number' => [
                'key'                => 'phone_number',
                'label'              => 'Phone Number',
                'entity'             => 'leads',
                'db_field'           => 'phone_number',
                'data_type'          => 'phone',
                'required'           => true,
                'aliases'            => ['phone', 'phone no', 'phone number', 'mobile', 'mobile no', 'mobile number', 'contact number', 'telephone', 'cell', 'whatsapp number', 'primary phone', 'contact no', 'தொலைபேசி', 'கைபேசி'],
                'validation'         => ['required', 'phone'],
                'master'             => null,
                'allowed_transforms' => ['trim', 'remove_chars', 'find_replace', 'normalize_phone', 'split_delimiter', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'contact_person' => [
                'key'                => 'contact_person',
                'label'              => 'Contact Person',
                'entity'             => 'leads',
                'db_field'           => 'contact_person',
                'data_type'          => 'person_name',
                'required'           => false,
                'aliases'            => ['contact', 'contact name', 'contact person', 'customer name', 'client name', 'representative', 'owner name', 'person name', 'full name', 'point of contact', 'தொடர்பு நபர்', 'பெயர்'],
                'validation'         => ['max_length[120]'],
                'master'             => null,
                'allowed_transforms' => ['trim', 'collapse_spaces', 'titlecase', 'uppercase', 'lowercase', 'merge_columns', 'extract_substring', 'default_value', 'replace_empty'],
                'permission'         => 'crm.import',
            ],
            'email' => [
                'key'                => 'email',
                'label'              => 'Email ID',
                'entity'             => 'leads',
                'db_field'           => 'email',
                'data_type'          => 'email',
                'required'           => false,
                'aliases'            => ['email', 'email id', 'email address', 'mail', 'mail id', 'e-mail', 'contact email', 'business email', 'மின்னஞ்சல்'],
                'validation'         => ['valid_email', 'max_length[180]'],
                'master'             => null,
                'allowed_transforms' => ['trim', 'lowercase', 'normalize_email', 'split_delimiter', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'state_id' => [
                'key'                => 'state_id',
                'label'              => 'State',
                'entity'             => 'leads',
                'db_field'           => 'state_id',
                'data_type'          => 'state',
                'required'           => false,
                'aliases'            => ['state', 'province', 'region', 'state name', 'மாநிலம்'],
                'validation'         => ['master:states'],
                'master'             => 'states',
                'allowed_transforms' => ['trim', 'collapse_spaces', 'titlecase', 'lookup_master', 'conditional_map', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'district_id' => [
                'key'                => 'district_id',
                'label'              => 'District',
                'entity'             => 'leads',
                'db_field'           => 'district_id',
                'data_type'          => 'district',
                'required'           => false,
                'aliases'            => ['district', 'district name', 'city', 'area', 'location', 'territory', 'மாவட்டம்', 'நகரம்'],
                'ambiguous_aliases'  => ['city', 'area', 'location', 'territory'],
                'validation'         => ['master:districts'],
                'master'             => 'districts',
                'allowed_transforms' => ['trim', 'collapse_spaces', 'titlecase', 'split_delimiter', 'lookup_master', 'conditional_map', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'lead_type_id' => [
                'key'                => 'lead_type_id',
                'label'              => 'Lead Type',
                'entity'             => 'leads',
                'db_field'           => 'lead_type_id',
                'data_type'          => 'category',
                'required'           => true,
                'aliases'            => ['type', 'lead type', 'lead category', 'lead temperature', 'priority', 'interest level', 'lead rating', 'classification', 'வகை'],
                'validation'         => ['required', 'master:lead_types'],
                'master'             => 'lead_types',
                'allowed_transforms' => ['trim', 'titlecase', 'lookup_master', 'conditional_map', 'default_value', 'replace_empty'],
                'permission'         => 'crm.import',
            ],
            'meeting_type' => [
                'key'                => 'meeting_type',
                'label'              => 'Meeting Type',
                'entity'             => 'leads',
                'db_field'           => 'meeting_type',
                'data_type'          => 'category',
                'required'           => false,
                'aliases'            => ['meeting type', 'meeting mode', 'interaction type', 'communication mode', 'visit type', 'சந்திப்பு முறை'],
                'validation'         => ['in_list[Online,Offline]'],
                'master'             => 'meeting_type',
                'allowed_transforms' => ['trim', 'titlecase', 'lookup_master', 'conditional_map', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'volume_id' => [
                'key'                => 'volume_id',
                'label'              => 'Volume',
                'entity'             => 'leads',
                'db_field'           => 'volume_id',
                'data_type'          => 'category',
                'required'           => false,
                'aliases'            => ['volume', 'business size', 'company size', 'customer size', 'segment', 'enterprise size', 'business scale', 'அளவு'],
                'validation'         => ['master:volumes'],
                'master'             => 'volumes',
                'allowed_transforms' => ['trim', 'titlecase', 'lookup_master', 'conditional_map', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'product_id' => [
                'key'                => 'product_id',
                'label'              => 'Product',
                'entity'             => 'leads',
                'db_field'           => 'product_id',
                'data_type'          => 'category',
                'required'           => false,
                'aliases'            => ['product', 'product name', 'interested product', 'product interest', 'service', 'service name', 'requirement', 'interested in', 'பொருள்'],
                'validation'         => ['master:products'],
                'master'             => 'products',
                'allowed_transforms' => ['trim', 'collapse_spaces', 'lookup_master', 'conditional_map', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'assigned_user_id' => [
                'key'                => 'assigned_user_id',
                'label'              => 'Assigned User',
                'entity'             => 'leads',
                'db_field'           => 'assigned_user_id',
                'data_type'          => 'person_name',
                'required'           => false,
                'aliases'            => ['assigned user', 'assigned to', 'owner', 'lead owner', 'salesperson', 'executive', 'rep', 'sales rep'],
                'validation'         => ['master:users'],
                'master'             => 'users',
                'allowed_transforms' => ['trim', 'lookup_master', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'follow_up_date' => [
                'key'                => 'follow_up_date',
                'label'              => 'Follow-up Date',
                'entity'             => 'follow_ups',
                'db_field'           => 'follow_up_date',
                'data_type'          => 'date',
                'required'           => false,
                'aliases'            => ['follow up', 'follow-up', 'follow up date', 'follow-up date', 'next follow up', 'next follow-up', 'next contact date', 'reminder date', 'callback date', 'next action date'],
                'validation'         => ['valid_date[Y-m-d]'],
                'master'             => null,
                'allowed_transforms' => ['trim', 'convert_date', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'follow_up_time' => [
                'key'                => 'follow_up_time',
                'label'              => 'Follow-up Time',
                'entity'             => 'follow_ups',
                'db_field'           => 'follow_up_time',
                'data_type'          => 'time',
                'required'           => false,
                'aliases'            => ['follow up time', 'follow-up time', 'callback time', 'reminder time'],
                'validation'         => ['valid_time'],
                'master'             => null,
                'allowed_transforms' => ['trim', 'convert_time', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'follow_up_status' => [
                'key'                => 'follow_up_status',
                'label'              => 'Follow-up Status',
                'entity'             => 'follow_ups',
                'db_field'           => 'status',
                'data_type'          => 'category',
                'required'           => false,
                'aliases'            => ['follow up status', 'follow-up status', 'callback status', 'status'],
                'validation'         => ['in_list[Pending,Completed,Cancelled]'],
                'master'             => 'follow_up_status',
                'allowed_transforms' => ['trim', 'titlecase', 'conditional_map', 'default_value'],
                'permission'         => 'crm.import',
            ],
            'notes' => [
                'key'                => 'notes',
                'label'              => 'Notes',
                'entity'             => 'lead_notes',
                'db_field'           => 'note',
                'data_type'          => 'free_text',
                'required'           => false,
                'aliases'            => ['notes', 'note', 'remarks', 'comments', 'description', 'feedback', 'additional information', 'discussion', 'observation', 'குறிப்பு'],
                'validation'         => ['max_length[5000]'],
                'master'             => null,
                'allowed_transforms' => ['trim', 'collapse_spaces', 'merge_columns', 'prefix', 'suffix', 'default_value'],
                'permission'         => 'crm.import',
            ],
        ];
    }
}
