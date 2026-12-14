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

        return view('masters/lists', [
            'title'       => 'List Master',
            'breadcrumbs' => [
                ['label' => 'All Settings'],
                ['label' => 'List Master'],
            ],
            'states'    => $states,
            'districts' => $districts,
        ]);
    }
}
