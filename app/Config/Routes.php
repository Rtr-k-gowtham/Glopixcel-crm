<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->setAutoRoute(false);

// Root redirect
$routes->get('/', 'Dashboard::root');

// Public Auth Routes
$routes->get('login', 'AuthController::loginView');
$routes->post('login', 'AuthController::attemptLogin', ['filter' => 'crm.rate']);
$routes->get('forgot-password', 'AuthController::forgotPasswordView');
$routes->post('forgot-password', 'AuthController::sendResetLink', ['filter' => 'crm.rate']);
$routes->get('reset-password', 'AuthController::resetPasswordView');
$routes->post('reset-password', 'AuthController::performPasswordReset', ['filter' => 'crm.rate']);

// Public Webhook Endpoints (signature-verified, CSRF-exempt)
$routes->get('api/webhooks/meta', 'Integrations::metaWebhookVerify');
$routes->post('api/webhooks/meta', 'Integrations::metaWebhookReceive');

// Protected CRM Routes
$routes->group('', ['filter' => 'crm.auth'], static function (RouteCollection $routes): void {
    $routes->get('logout', 'AuthController::logout');
    $routes->post('logout', 'AuthController::logout');

    // Profile
    $routes->get('profile', 'AuthController::profileView');
    $routes->post('profile', 'AuthController::updateProfile');
    $routes->post('profile/password', 'AuthController::changePassword');

    // Dashboard
    $routes->get('dashboard', 'Dashboard::index', ['filter' => 'crm.perm:crm.view']);

    // Leads Pages
    $routes->get('leads', 'Leads::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('leads/new', 'Leads::createForm', ['filter' => 'crm.perm:crm.create']);
    $routes->get('leads/view/(:num)', 'Leads::view/$1', ['filter' => 'crm.perm:crm.view']);
    $routes->get('leads/edit/(:num)', 'Leads::editForm/$1', ['filter' => 'crm.perm:crm.edit']);
    $routes->get('leads/export', 'Leads::export', ['filter' => 'crm.perm:crm.export']);

    // Deals & Pipeline Pages
    $routes->get('deals', 'Deals::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('deals/view/(:num)', 'Deals::view/$1', ['filter' => 'crm.perm:crm.view']);

    // Follow-ups & Meetings Pages
    $routes->get('follow-ups', 'FollowUps::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('meetings', 'Meetings::index', ['filter' => 'crm.perm:crm.view']);

    // Locations AJAX
    $routes->get('locations/districts/(:num)', 'Locations::districts/$1');

    // Masters Pages
    $routes->get('masters/lead-types', 'Masters\LeadTypes::index', ['filter' => 'crm.perm:masters.manage']);
    $routes->get('masters/volumes', 'Masters\Volumes::index', ['filter' => 'crm.perm:masters.manage']);
    $routes->get('masters/products', 'Masters\Products::index', ['filter' => 'crm.perm:masters.manage']);

    // Smart Import (formerly Bulk Upload)
    $routes->get('bulk-upload', 'SmartImport::index', ['filter' => 'crm.perm:crm.import']);
    $routes->get('smart-import', 'SmartImport::index', ['filter' => 'crm.perm:crm.import']);
    $routes->get('bulk-upload/template/(:alpha)', 'BulkUpload::downloadTemplate/$1', ['filter' => 'crm.perm:crm.import']);
    $routes->get('bulk-upload/errors/(:alphanum)', 'BulkUpload::downloadErrorReport/$1', ['filter' => 'crm.perm:crm.import']);

    // Reports
    $routes->get('reports', 'Reports::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('reports/export/(:alpha)', 'Reports::export/$1', ['filter' => 'crm.perm:crm.export']);

    // Users & Settings
    $routes->get('users', 'Users::index', ['filter' => 'crm.perm:users.manage']);
    $routes->get('settings', 'Settings::index', ['filter' => 'crm.perm:masters.manage']);
    $routes->get('integrations', 'Integrations::index', ['filter' => 'crm.perm:masters.manage']);

    // AJAX API Endpoints
    $routes->group('api', static function (RouteCollection $routes): void {
        // Dashboard, Search, Notifications
        $routes->get('dashboard/statistics', 'Dashboard::statistics', ['filter' => 'crm.perm:crm.view']);
        $routes->get('search/global', 'Dashboard::globalSearch', ['filter' => 'crm.perm:crm.view']);
        $routes->get('notifications', 'Dashboard::notifications');
        $routes->post('notifications/read', 'Dashboard::markNotificationsRead');

        // Leads API
        $routes->get('leads', 'Leads::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('leads', 'Leads::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->post('leads/bulk', 'Leads::bulkApi', ['filter' => 'crm.perm:crm.edit']);
        $routes->get('leads/(:num)', 'Leads::showApi/$1', ['filter' => 'crm.perm:crm.view']);
        $routes->put('leads/(:num)', 'Leads::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->delete('leads/(:num)', 'Leads::deleteApi/$1', ['filter' => 'crm.perm:crm.delete']);
        $routes->post('leads/(:num)/notes', 'Leads::addNoteApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('leads/(:num)/convert', 'Deals::convertLeadApi/$1', ['filter' => 'crm.perm:crm.create']);

        // Deals API
        $routes->get('deals', 'Deals::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('deals', 'Deals::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->get('deals/(:num)', 'Deals::showApi/$1', ['filter' => 'crm.perm:crm.view']);
        $routes->patch('deals/(:num)', 'Deals::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->put('deals/(:num)', 'Deals::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->patch('deals/(:num)/stage', 'Deals::stageApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/stage', 'Deals::stageApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/close', 'Deals::closeApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/reopen', 'Deals::reopenApi/$1', ['filter' => 'crm.perm:users.manage']);
        $routes->post('deals/(:num)/activities', 'Deals::addActivityApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/activities/(:num)/toggle', 'Deals::toggleActivityApi/$1/$2', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/items', 'Deals::addItemApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->delete('deals/(:num)/items/(:num)', 'Deals::deleteItemApi/$1/$2', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/attachments', 'Deals::uploadAttachmentApi/$1', ['filter' => 'crm.perm:crm.edit']);

        // Follow-ups API
        $routes->get('follow-ups', 'FollowUps::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('follow-ups', 'FollowUps::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->put('follow-ups/(:num)', 'FollowUps::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);

        // Meetings API
        $routes->get('meetings', 'Meetings::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('meetings', 'Meetings::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->put('meetings/(:num)', 'Meetings::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);

        // Masters API
        $routes->get('masters/lead-types', 'Masters\LeadTypes::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('masters/lead-types', 'Masters\LeadTypes::createApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->put('masters/lead-types/(:num)', 'Masters\LeadTypes::updateApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('masters/lead-types/(:num)/toggle', 'Masters\LeadTypes::toggleApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->delete('masters/lead-types/(:num)', 'Masters\LeadTypes::deleteApi/$1', ['filter' => 'crm.perm:masters.manage']);

        $routes->get('masters/volumes', 'Masters\Volumes::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('masters/volumes', 'Masters\Volumes::createApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->put('masters/volumes/(:num)', 'Masters\Volumes::updateApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('masters/volumes/(:num)/toggle', 'Masters\Volumes::toggleApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->delete('masters/volumes/(:num)', 'Masters\Volumes::deleteApi/$1', ['filter' => 'crm.perm:masters.manage']);

        $routes->get('masters/products', 'Masters\Products::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('masters/products', 'Masters\Products::createApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->put('masters/products/(:num)', 'Masters\Products::updateApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('masters/products/(:num)/toggle', 'Masters\Products::toggleApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->delete('masters/products/(:num)', 'Masters\Products::deleteApi/$1', ['filter' => 'crm.perm:masters.manage']);

        // Smart Import API
        $routes->post('import/upload', 'SmartImport::uploadApi', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/analyze', 'SmartImport::analyzeApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/worksheets', 'SmartImport::worksheetsApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/worksheet-selection', 'SmartImport::selectWorksheetsApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/columns', 'SmartImport::columnsApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/auto-map', 'SmartImport::autoMapApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/mapping', 'SmartImport::saveMappingApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/transform', 'SmartImport::transformApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/master-conflicts', 'SmartImport::masterConflictsApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/resolve-masters', 'SmartImport::resolveMastersApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/validate', 'SmartImport::validateApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/records', 'SmartImport::recordsApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/duplicates', 'SmartImport::duplicatesApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/resolve-duplicates', 'SmartImport::resolveDuplicatesApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->patch('import/(:num)/records/(:num)', 'SmartImport::updateRecordApi/$1/$2', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/bulk-correction', 'SmartImport::bulkCorrectionApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/preview', 'SmartImport::previewApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/confirm', 'SmartImport::confirmApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/progress', 'SmartImport::progressApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/cancel', 'SmartImport::cancelApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/retry', 'SmartImport::retryApi/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/rollback-preview', 'SmartImport::rollbackPreviewApi/$1', ['filter' => 'crm.perm:crm.import_rollback']);
        $routes->post('import/(:num)/rollback', 'SmartImport::rollbackApi/$1', ['filter' => 'crm.perm:crm.import_rollback']);
        $routes->get('import/(:num)/report', 'SmartImport::reportDownload/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/(:num)/error-report', 'SmartImport::errorReportDownload/$1', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/(:num)/apply-profile/(:num)', 'SmartImport::applyProfileApi/$1/$2', ['filter' => 'crm.perm:crm.import']);

        $routes->get('import/history', 'SmartImport::historyApi', ['filter' => 'crm.perm:crm.import']);
        $routes->get('import/profiles', 'SmartImport::profilesListApi', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/profiles', 'SmartImport::createProfileApi', ['filter' => 'crm.perm:crm.import']);
        $routes->put('import/profiles/(:num)', 'SmartImport::updateProfileApi/$1', ['filter' => 'crm.perm:crm.import']);

        $routes->get('import/aliases', 'SmartImport::aliasesListApi', ['filter' => 'crm.perm:crm.import_aliases']);
        $routes->post('import/aliases', 'SmartImport::saveAliasApi', ['filter' => 'crm.perm:crm.import_aliases']);
        $routes->delete('import/aliases/(:num)', 'SmartImport::deleteAliasApi/$1', ['filter' => 'crm.perm:crm.import_aliases']);

        // Legacy Bulk Import API (preserved)
        $routes->post('import/validate', 'BulkUpload::validateApi', ['filter' => 'crm.perm:crm.import']);
        $routes->post('import/confirm', 'BulkUpload::confirmApi', ['filter' => 'crm.perm:crm.import']);

        // Reports API
        $routes->get('reports/data', 'Reports::dataApi', ['filter' => 'crm.perm:crm.view']);

        // Users API
        $routes->get('users', 'Users::listApi', ['filter' => 'crm.perm:users.manage']);
        $routes->post('users', 'Users::createApi', ['filter' => 'crm.perm:users.manage']);
        $routes->put('users/(:num)', 'Users::updateApi/$1', ['filter' => 'crm.perm:users.manage']);
        $routes->post('users/(:num)/toggle', 'Users::toggleApi/$1', ['filter' => 'crm.perm:users.manage']);

        // Integrations API
        $routes->get('integrations', 'Integrations::dashboardApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/accounts', 'Integrations::accountsApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/accounts/(:num)/rename', 'Integrations::renameAccountApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/accounts/(:num)/toggle', 'Integrations::toggleAccountApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/accounts/(:num)/disconnect', 'Integrations::disconnectAccountApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/accounts/(:num)/settings', 'Integrations::saveAccountSettingsApi/$1', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/sources/(:num)/toggle', 'Integrations::toggleSourceApi/$1', ['filter' => 'crm.perm:masters.manage']);

        $routes->post('integrations/meta/connect', 'Integrations::metaConnectApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/meta/callback', 'Integrations::metaCallback', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/meta/pages', 'Integrations::metaPagesApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/meta/forms', 'Integrations::metaFormsApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/meta/configure', 'Integrations::metaConfigureApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/meta/sync', 'Integrations::metaSyncApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/meta/test', 'Integrations::metaTestApi', ['filter' => 'crm.perm:masters.manage']);

        $routes->post('integrations/google/connect', 'Integrations::googleConnectApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/google/callback', 'Integrations::googleCallback', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/google/spreadsheets', 'Integrations::googleSpreadsheetsApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/google/worksheets', 'Integrations::googleWorksheetsApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/google/configure', 'Integrations::googleConfigureApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/google/sync', 'Integrations::googleSyncApi', ['filter' => 'crm.perm:masters.manage']);

        $routes->get('integrations/field-mappings', 'Integrations::getMappingsApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/field-mappings', 'Integrations::saveMappingsApi', ['filter' => 'crm.perm:masters.manage']);

        $routes->get('integrations/sync-logs', 'Integrations::syncLogsApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->get('integrations/sync-logs/export', 'Integrations::exportLogsApi', ['filter' => 'crm.perm:masters.manage']);
        $routes->post('integrations/sync-logs/(:num)/retry', 'Integrations::retryLogApi/$1', ['filter' => 'crm.perm:masters.manage']);

        // Settings API
        $routes->post('settings', 'Settings::saveApi', ['filter' => 'crm.perm:masters.manage']);
    });
});
