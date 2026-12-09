<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DistrictModel;
use CodeIgniter\HTTP\ResponseInterface;

class Locations extends BaseController
{
    public function districts(int $stateId): ResponseInterface
    {
        if ($stateId <= 0) {
            return crm_json_success('No state selected', []);
        }

        $districts = model(DistrictModel::class)->getByState($stateId);

        return crm_json_success('Districts fetched', $districts);
    }
}
