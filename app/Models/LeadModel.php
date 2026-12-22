<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class LeadModel extends Model
{
    protected $table          = 'leads';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'lead_code',
        'company_name',
        'phone_number',
        'contact_person',
        'email',
        'state_id',
        'district_id',
        'lead_type_id',
        'meeting_type',
        'volume_id',
        'product_id',
        'assigned_user_id',
        'created_by',
        'lead_status',
        'converted_deal_id',
        'converted_client_id',
        'converted_at',
        'whatsapp_number',
        'whatsapp_opt_in',
        'preferred_meeting_date',
        'preferred_meeting_time',
    ];

    /**
     * Find full lead record with joined master/location/user names.
     *
     * @return array<string, mixed>|null
     */
    public function findWithRelations(int $id): ?array
    {
        $row = $this->db->table('leads l')
            ->select('l.*, s.name AS state_name, d.name AS district_name, lt.name AS lead_type_name, lt.color AS lead_type_color, v.name AS volume_name, p.name AS product_name, p.product_code, u.full_name AS assigned_user_name, u.username AS assigned_username, cu.full_name AS created_by_name')
            ->join('states s', 's.id = l.state_id', 'left')
            ->join('districts d', 'd.id = l.district_id', 'left')
            ->join('lead_types lt', 'lt.id = l.lead_type_id', 'left')
            ->join('volumes v', 'v.id = l.volume_id', 'left')
            ->join('products p', 'p.id = l.product_id', 'left')
            ->join('users u', 'u.id = l.assigned_user_id', 'left')
            ->join('users cu', 'cu.id = l.created_by', 'left')
            ->where('l.id', $id)
            ->where('l.deleted_at', null)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Check if phone number exists (excluding optional lead ID).
     */
    public function findDuplicatePhone(string $phone, ?int $excludeId = null): ?array
    {
        $normalized = preg_replace('/\D+/', '', $phone) ?? $phone;
        $builder    = $this->db->table('leads')
            ->select('id, lead_code, company_name, phone_number')
            ->where('deleted_at', null);

        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }

        $builder->groupStart()
            ->where('phone_number', $phone)
            ->orLike('phone_number', substr($normalized, -10))
            ->groupEnd();

        return $builder->get()->getRowArray() ?: null;
    }
}
