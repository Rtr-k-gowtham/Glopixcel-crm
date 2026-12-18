<?php

declare(strict_types=1);

namespace App\Controllers\Masters;

use App\Controllers\BaseController;

class Lists extends BaseController
{
    public function index(): string
    {
        $db        = db_connect();
        $states    = $db->table('states')->orderBy('name', 'ASC')->get()->getResultArray();
        $districts = $db->table('districts d')
            ->select('d.id, d.name, d.state_id, s.name AS state_name')
            ->join('states s', 's.id = d.state_id', 'inner')
            ->orderBy('s.name', 'ASC')
            ->orderBy('d.name', 'ASC')
            ->get()
            ->getResultArray();
        $clients   = $db->table('clients c')
            ->select('c.id, c.client_code, c.company_name, c.contact_person, c.phone_number, c.email, c.gstin, c.industry, c.status, s.name AS state_name, d.name AS district_name')
            ->join('states s', 's.id = c.state_id', 'left')
            ->join('districts d', 'd.id = c.district_id', 'left')
            ->where('c.tenant_id', crm_current_tenant_id())
            ->where('c.deleted_at', null)
            ->orderBy('c.id', 'DESC')
            ->get()
            ->getResultArray();

        return view('masters/lists', [
            'title'       => 'List Master',
            'breadcrumbs' => [
                ['label' => 'All Settings'],
                ['label' => 'List Master'],
            ],
            'states'    => $states,
            'districts' => $districts,
            'clients'   => $clients,
        ]);
    }
}
