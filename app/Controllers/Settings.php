<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ActivityLogService;
use CodeIgniter\HTTP\ResponseInterface;

class Settings extends BaseController
{
    public function index(): string
    {
        $emailCfg = config('Email');

        return view('settings/index', [
            'title'       => 'CRM Settings',
            'breadcrumbs' => [['label' => 'Settings']],
            'settings'    => [
                'companyName'       => (string) (setting('Crm.companyName') ?: 'Glopixcel Technologies Pvt Ltd'),
                'leadPrefix'        => (string) (setting('Crm.leadPrefix') ?: 'GLX-LD-'),
                'timezone'          => (string) (setting('Crm.timezone') ?: 'Asia/Kolkata'),
                'dateFormat'        => (string) (setting('Crm.dateFormat') ?: 'd M Y'),
                'defaultRowsPerPage'=> (int) (setting('Crm.defaultRowsPerPage') ?: 25),
            ],
            'mailConfigured' => $emailCfg->protocol === 'smtp' && $emailCfg->SMTPHost !== '' && $emailCfg->SMTPUser !== '',
            'mailHost'       => $emailCfg->SMTPHost ?: '(Not configured in .env)',
        ]);
    }

    public function saveApi(): ResponseInterface
    {
        $json  = $this->request->getJSON(true);
        $input = is_array($json) && $json !== [] ? $json : (array) $this->request->getPost();

        $rules = [
            'companyName'        => 'required|min_length[2]|max_length[120]',
            'leadPrefix'         => 'required|min_length[2]|max_length[15]|regex_match[/^[A-Z0-9\-]+$/]',
            'timezone'           => 'required|timezone',
            'dateFormat'         => 'required|in_list[d M Y,Y-m-d,d/m/Y,m/d/Y]',
            'defaultRowsPerPage' => 'required|in_list[10,25,50,100]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted settings.', $validation->getErrors(), 422);
        }

        $svc = service('settings');
        $svc->set('Crm.companyName', trim((string) $input['companyName']));
        $svc->set('Crm.leadPrefix', strtoupper(trim((string) $input['leadPrefix'])));
        $svc->set('Crm.timezone', trim((string) $input['timezone']));
        $svc->set('Crm.dateFormat', trim((string) $input['dateFormat']));
        $svc->set('Crm.defaultRowsPerPage', (int) $input['defaultRowsPerPage']);

        (new ActivityLogService())->log('settings', 'updated', 'Updated global CRM configuration');

        return crm_json_success('Settings saved successfully.');
    }
}
