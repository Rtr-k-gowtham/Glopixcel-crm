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
$routes->post('api/webhooks/google-calendar', 'Meetings\GoogleAuthController::watchWebhook');
$routes->get('api/webhooks/whatsapp', 'Meetings\GoogleMeetSettingsController::whatsappWebhookVerify');
$routes->post('api/webhooks/whatsapp', 'Meetings\GoogleMeetSettingsController::whatsappWebhookReceive');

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

    // Sales Orders & Invoices Pages
    $routes->get('sales', 'Sales::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('sales/view/(:num)', 'Sales::viewOrder/$1', ['filter' => 'crm.perm:crm.view']);
    $routes->get('invoices', 'Sales::invoicesIndex', ['filter' => 'crm.perm:crm.view']);
    $routes->get('invoices/view/(:num)', 'Sales::viewInvoice/$1', ['filter' => 'crm.perm:crm.view']);
    $routes->get('invoices/pdf/(:num)', 'Sales::downloadInvoicePdf/$1', ['filter' => 'crm.perm:crm.view']);

    // Client Master Pages
    $routes->get('clients', 'Clients::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('clients/view/(:num)', 'Clients::view/$1', ['filter' => 'crm.perm:crm.view']);

    // Quotations Pages
    $routes->get('quotations', 'Quotations::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('quotations/view/(:num)', 'Quotations::view/$1', ['filter' => 'crm.perm:crm.view']);
    $routes->get('quotations/pdf/(:num)', 'Quotations::downloadPdf/$1', ['filter' => 'crm.perm:crm.view']);

    // Follow-ups & Enterprise Google Meet / Meetings Pages
    $routes->get('follow-ups', 'FollowUps::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('meetings', 'Meetings\MeetingsController::index', ['filter' => 'crm.perm:crm.view']);
    $routes->get('meetings/dashboard', 'Meetings\MeetingsController::dashboard', ['filter' => 'crm.perm:meetings.view']);
    $routes->get('meetings/list', 'Meetings\MeetingsController::index', ['filter' => 'crm.perm:meetings.view']);
    $routes->get('meetings/calendar', 'Meetings\MeetingCalendarController::index', ['filter' => 'crm.perm:meetings.view']);
    $routes->get('meetings/reports', 'Meetings\MeetingReportsController::index', ['filter' => 'crm.perm:meetings.reports']);
    $routes->get('meetings/export', 'Meetings\MeetingsController::exportCsv', ['filter' => 'crm.perm:meetings.export']);
    $routes->get('meetings/settings', 'Meetings\GoogleMeetSettingsController::index', ['filter' => 'crm.perm:meetings.settings']);
    $routes->get('meetings/(:num)', 'Meetings\MeetingsController::show/$1', ['filter' => 'crm.perm:meetings.view']);

    // Locations AJAX
    $routes->get('locations/districts/(:num)', 'Locations::districts/$1');

    // Masters Pages
    $routes->get('masters/lists', 'Masters\Lists::index', ['filter' => 'crm.perm:masters.manage']);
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

    // Users & Settings & Google Meet / WhatsApp Integration Pages
    $routes->get('users', 'Users::index', ['filter' => 'crm.perm:users.manage']);
    $routes->get('settings', 'Settings::index', ['filter' => 'crm.perm:masters.manage']);
    $routes->get('integrations', 'Integrations::index', ['filter' => 'crm.perm:masters.manage']);
    $routes->get('integrations/google-meet', 'Meetings\GoogleMeetSettingsController::index', ['filter' => 'crm.perm:meetings.settings']);
    $routes->get('integrations/google/connect', 'Meetings\GoogleAuthController::connect', ['filter' => 'crm.perm:meetings.settings']);
    $routes->get('integrations/google/callback', 'Meetings\GoogleAuthController::callback', ['filter' => 'crm.perm:meetings.settings']);
    $routes->post('integrations/google/service-account', 'Meetings\GoogleAuthController::saveServiceAccount', ['filter' => 'crm.perm:meetings.settings']);
    $routes->post('integrations/google/disconnect', 'Meetings\GoogleAuthController::disconnect', ['filter' => 'crm.perm:meetings.settings']);
    $routes->post('integrations/google/test', 'Meetings\GoogleAuthController::test', ['filter' => 'crm.perm:meetings.settings']);
    $routes->post('integrations/google/sync', 'Meetings\GoogleAuthController::triggerSync', ['filter' => 'crm.perm:meetings.settings']);
    $routes->post('integrations/whatsapp/save', 'Meetings\GoogleMeetSettingsController::saveWhatsAppApi', ['filter' => 'crm.perm:meetings.settings']);
    $routes->get('automation/meetings', 'Meetings\MeetingAutomationController::index', ['filter' => 'crm.perm:meetings.settings']);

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
        $routes->get('leads/(:num)/meetings', 'Meetings\MeetingsController::leadMeetingsApi/$1', ['filter' => 'crm.perm:meetings.view']);
        $routes->post('leads/(:num)/convert', 'Deals::convertLeadApi/$1', ['filter' => 'crm.perm:crm.create']);
        $routes->post('leads/(:num)/convert-client', 'Clients::convertLeadApi/$1', ['filter' => 'crm.perm:crm.create']);

        // Deals API
        $routes->get('deals', 'Deals::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('deals', 'Deals::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->get('deals/(:num)', 'Deals::showApi/$1', ['filter' => 'crm.perm:crm.view']);
        $routes->patch('deals/(:num)', 'Deals::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->put('deals/(:num)', 'Deals::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->patch('deals/(:num)/stage', 'Deals::stageApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/stage', 'Deals::stageApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/close', 'Deals::closeApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/convert-client', 'Clients::convertDealApi/$1', ['filter' => 'crm.perm:crm.create']);
        $routes->post('deals/(:num)/reopen', 'Deals::reopenApi/$1', ['filter' => 'crm.perm:users.manage']);
        $routes->post('deals/(:num)/activities', 'Deals::addActivityApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/activities/(:num)/toggle', 'Deals::toggleActivityApi/$1/$2', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/items', 'Deals::addItemApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->delete('deals/(:num)/items/(:num)', 'Deals::deleteItemApi/$1/$2', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('deals/(:num)/attachments', 'Deals::uploadAttachmentApi/$1', ['filter' => 'crm.perm:crm.edit']);

        // Clients API
        $routes->get('clients', 'Clients::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('clients', 'Clients::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->put('clients/(:num)', 'Clients::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->delete('clients/(:num)', 'Clients::deleteApi/$1', ['filter' => 'crm.perm:crm.delete']);

        // Sales & Invoices API
        $routes->post('quotations', 'Quotations::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->put('quotations/(:num)', 'Quotations::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('quotations/(:num)/status', 'Quotations::updateStatusApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('quotations/(:num)/convert-order', 'Quotations::convertToOrderApi/$1', ['filter' => 'crm.perm:crm.create']);
        $routes->post('quotations/(:num)/convert-invoice', 'Quotations::convertToInvoiceApi/$1', ['filter' => 'crm.perm:crm.create']);
        $routes->post('sales', 'Sales::createOrderApi', ['filter' => 'crm.perm:crm.create']);
        $routes->delete('sales/(:num)', 'Sales::deleteOrderApi/$1', ['filter' => 'crm.perm:crm.delete']);
        $routes->post('sales/(:num)/payments', 'Sales::recordPaymentApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('sales/(:num)/status', 'Sales::updateOrderStatusApi/$1', ['filter' => 'crm.perm:crm.edit']);
        $routes->post('sales/(:num)/invoice', 'Sales::createInvoiceFromOrderApi/$1', ['filter' => 'crm.perm:crm.create']);
        $routes->post('invoices', 'Sales::createInvoiceApi', ['filter' => 'crm.perm:crm.create']);
        $routes->delete('invoices/(:num)', 'Sales::deleteInvoiceApi/$1', ['filter' => 'crm.perm:crm.delete']);

        // Follow-ups API
        $routes->get('follow-ups', 'FollowUps::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('follow-ups', 'FollowUps::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->put('follow-ups/(:num)', 'FollowUps::updateApi/$1', ['filter' => 'crm.perm:crm.edit']);

        // Meetings & Google Meet Automation API
        $routes->get('meetings/availability', 'Meetings\MeetingsController::availabilityApi', ['filter' => 'crm.perm:meetings.view']);
        $routes->get('meetings/calendar', 'Meetings\MeetingCalendarController::eventsApi', ['filter' => 'crm.perm:meetings.view']);
        $routes->get('meetings/dashboard', 'Meetings\MeetingsController::dashboardApi', ['filter' => 'crm.perm:meetings.view']);
        $routes->get('meetings', 'Meetings\MeetingsController::listApi', ['filter' => 'crm.perm:crm.view']);
        $routes->post('meetings', 'Meetings\MeetingsController::createApi', ['filter' => 'crm.perm:crm.create']);
        $routes->get('meetings/(:num)', 'Meetings\MeetingsController::showApi/$1', ['filter' => 'crm.perm:meetings.view']);
        $routes->put('meetings/(:num)', 'Meetings\MeetingsController::updateApi/$1', ['filter' => 'crm.perm:meetings.edit']);
        $routes->patch('meetings/(:num)', 'Meetings\MeetingsController::updateApi/$1', ['filter' => 'crm.perm:meetings.edit']);
        $routes->post('meetings/(:num)/reschedule', 'Meetings\MeetingsController::rescheduleApi/$1', ['filter' => 'crm.perm:meetings.reschedule']);
        $routes->post('meetings/(:num)/cancel', 'Meetings\MeetingsController::cancelApi/$1', ['filter' => 'crm.perm:meetings.cancel']);
        $routes->post('meetings/(:num)/complete', 'Meetings\MeetingsController::completeApi/$1', ['filter' => 'crm.perm:meetings.edit']);
        $routes->post('meetings/(:num)/send-whatsapp', 'Meetings\MeetingsController::sendWhatsAppApi/$1', ['filter' => 'crm.perm:meetings.send_invitation']);
        $routes->post('meetings/(:num)/send-email', 'Meetings\MeetingsController::sendEmailApi/$1', ['filter' => 'crm.perm:meetings.send_invitation']);
        $routes->post('meetings/(:num)/follow-up', 'Meetings\MeetingsController::createFollowUpApi/$1', ['filter' => 'crm.perm:meetings.edit']);
        $routes->post('meetings/notifications/(:num)/retry', 'Meetings\MeetingsController::retryNotificationApi/$1', ['filter' => 'crm.perm:meetings.send_invitation']);

        // Google Meet Settings & Automation API
        $routes->get('meeting-settings', 'Meetings\GoogleMeetSettingsController::getSettingsApi', ['filter' => 'crm.perm:meetings.settings']);
        $routes->put('meeting-settings', 'Meetings\GoogleMeetSettingsController::saveSettingsApi', ['filter' => 'crm.perm:meetings.settings']);
        $routes->post('meeting-settings', 'Meetings\GoogleMeetSettingsController::saveSettingsApi', ['filter' => 'crm.perm:meetings.settings']);
        $routes->get('meeting-automation', 'Meetings\MeetingAutomationController::listApi', ['filter' => 'crm.perm:meetings.settings']);
        $routes->post('meeting-automation', 'Meetings\MeetingAutomationController::saveApi', ['filter' => 'crm.perm:meetings.settings']);
        $routes->put('meeting-automation/(:num)', 'Meetings\MeetingAutomationController::updateApi/$1', ['filter' => 'crm.perm:meetings.settings']);
        $routes->post('meeting-automation/(:num)/toggle', 'Meetings\MeetingAutomationController::toggleApi/$1', ['filter' => 'crm.perm:meetings.settings']);
        $routes->post('meeting-automation/(:num)/test', 'Meetings\MeetingAutomationController::testRuleApi/$1', ['filter' => 'crm.perm:meetings.settings']);
        $routes->delete('meeting-automation/(:num)', 'Meetings\MeetingAutomationController::deleteApi/$1', ['filter' => 'crm.perm:meetings.settings']);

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

        // Task Management Search & Dashboard API aliases
        $routes->get('tm/dashboard', 'TaskManagement\DashboardController::index', ['filter' => 'crm.perm:tm.view']);
        $routes->get('tm/search', 'TaskManagement\DashboardController::globalSearch', ['filter' => 'crm.perm:tm.view']);
    });

    // =========================================================================
    // Enterprise Task & Project Management Module (UI + RESTful API endpoints)
    // =========================================================================
    $routes->get('tm/dashboard', 'TaskManagement\DashboardController::index', ['filter' => 'crm.perm:tm.view']);
    $routes->get('tm/workspace', 'TaskManagement\DashboardController::workspace', ['filter' => 'crm.perm:tm.view']);

    // Projects & Milestones
    $routes->get('projects', 'TaskManagement\ProjectsController::index', ['filter' => 'crm.perm:tm.view']);
    $routes->post('projects', 'TaskManagement\ProjectsController::create', ['filter' => 'crm.perm:tm.projects']);
    $routes->get('projects/(:num)', 'TaskManagement\ProjectsController::show/$1', ['filter' => 'crm.perm:tm.view']);
    $routes->patch('projects/(:num)', 'TaskManagement\ProjectsController::update/$1', ['filter' => 'crm.perm:tm.projects']);
    $routes->post('projects/(:num)/duplicate', 'TaskManagement\ProjectsController::duplicate/$1', ['filter' => 'crm.perm:tm.projects']);
    $routes->post('projects/(:num)/archive', 'TaskManagement\ProjectsController::archive/$1', ['filter' => 'crm.perm:tm.archive']);
    $routes->post('projects/(:num)/restore', 'TaskManagement\ProjectsController::restore/$1', ['filter' => 'crm.perm:tm.archive']);
    $routes->get('projects/(:num)/milestones', 'TaskManagement\ProjectsController::milestones/$1', ['filter' => 'crm.perm:tm.view']);
    $routes->post('projects/(:num)/milestones', 'TaskManagement\ProjectsController::createMilestone/$1', ['filter' => 'crm.perm:tm.milestones']);
    $routes->patch('milestones/(:num)', 'TaskManagement\ProjectsController::updateMilestone/$1', ['filter' => 'crm.perm:tm.milestones']);
    $routes->get('milestones', 'TaskManagement\ProjectsController::allMilestones', ['filter' => 'crm.perm:tm.view']);

    // Tasks Core & Workflow
    $routes->get('tasks', 'TaskManagement\TasksController::index', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tasks', 'TaskManagement\TasksController::create', ['filter' => 'crm.perm:tm.create']);
    $routes->get('tasks/recommendations', 'TaskManagement\TasksController::recommendations', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tasks/bulk', 'TaskManagement\TasksController::bulk', ['filter' => 'crm.perm:tm.bulk']);
    $routes->post('tasks/saved-views', 'TaskManagement\TasksController::saveView', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tasks/import/preview', 'TaskManagement\TasksController::importPreview', ['filter' => 'crm.perm:tm.bulk']);
    $routes->post('tasks/import/confirm', 'TaskManagement\TasksController::importConfirm', ['filter' => 'crm.perm:tm.bulk']);
    $routes->get('tasks/(:num)', 'TaskManagement\TasksController::show/$1', ['filter' => 'crm.perm:tm.view']);
    $routes->patch('tasks/(:num)', 'TaskManagement\TasksController::update/$1', ['filter' => 'crm.perm:tm.edit']);
    $routes->delete('tasks/(:num)', 'TaskManagement\TasksController::delete/$1', ['filter' => 'crm.perm:tm.delete']);
    $routes->post('tasks/(:num)/duplicate', 'TaskManagement\TasksController::duplicate/$1', ['filter' => 'crm.perm:tm.create']);
    $routes->post('tasks/(:num)/assign', 'TaskManagement\TasksController::assign/$1', ['filter' => 'crm.perm:tm.assign']);
    $routes->post('tasks/(:num)/reassign', 'TaskManagement\TasksController::reassign/$1', ['filter' => 'crm.perm:tm.assign']);
    $routes->post('tasks/(:num)/acknowledge', 'TaskManagement\TasksController::acknowledge/$1', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tasks/(:num)/status', 'TaskManagement\TasksController::changeStatus/$1', ['filter' => 'crm.perm:tm.edit']);
    $routes->post('tasks/(:num)/schedule', 'TaskManagement\TasksController::schedule/$1', ['filter' => 'crm.perm:tm.schedule']);
    $routes->post('tasks/(:num)/comments', 'TaskManagement\TasksController::addComment/$1', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tasks/(:num)/attachments', 'TaskManagement\TasksController::uploadAttachment/$1', ['filter' => 'crm.perm:tm.edit']);
    $routes->get('tasks/(:num)/attachments/(:num)/download', 'TaskManagement\TasksController::downloadAttachment/$1/$2', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tasks/(:num)/checklists', 'TaskManagement\TasksController::addChecklist/$1', ['filter' => 'crm.perm:tm.edit']);
    $routes->patch('tasks/(:num)/checklists/(:num)', 'TaskManagement\TasksController::toggleChecklist/$1/$2', ['filter' => 'crm.perm:tm.edit']);
    $routes->post('tasks/(:num)/dependencies', 'TaskManagement\TasksController::addDependency/$1', ['filter' => 'crm.perm:tm.edit']);
    $routes->delete('tasks/(:num)/dependencies/(:num)', 'TaskManagement\TasksController::removeDependency/$1/$2', ['filter' => 'crm.perm:tm.edit']);
    $routes->post('tasks/(:num)/submit', 'TaskManagement\TasksController::submit/$1', ['filter' => 'crm.perm:tm.edit']);
    $routes->post('tasks/(:num)/approve', 'TaskManagement\TasksController::approve/$1', ['filter' => 'crm.perm:tm.approve']);
    $routes->post('tasks/(:num)/reject', 'TaskManagement\TasksController::reject/$1', ['filter' => 'crm.perm:tm.approve']);
    $routes->post('tasks/(:num)/request-changes', 'TaskManagement\TasksController::requestChanges/$1', ['filter' => 'crm.perm:tm.approve']);
    $routes->post('tasks/(:num)/extension-request', 'TaskManagement\TasksController::requestExtension/$1', ['filter' => 'crm.perm:tm.edit']);
    $routes->post('tasks/(:num)/timer/start', 'TaskManagement\TasksController::startTimer/$1', ['filter' => 'crm.perm:tm.timesheets']);
    $routes->post('tasks/(:num)/timer/pause', 'TaskManagement\TasksController::pauseTimer/$1', ['filter' => 'crm.perm:tm.timesheets']);
    $routes->post('tasks/(:num)/timer/resume', 'TaskManagement\TasksController::resumeTimer/$1', ['filter' => 'crm.perm:tm.timesheets']);
    $routes->post('tasks/(:num)/timer/stop', 'TaskManagement\TasksController::stopTimer/$1', ['filter' => 'crm.perm:tm.timesheets']);

    // Recurrence
    $routes->get('tm/recurrence', 'TaskManagement\TasksController::recurrenceIndex', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tm/recurrence', 'TaskManagement\TasksController::createRecurrence', ['filter' => 'crm.perm:tm.create']);
    $routes->post('tm/recurrence/(:num)/status', 'TaskManagement\TasksController::toggleRecurrence/$1', ['filter' => 'crm.perm:tm.edit']);

    // Planning (Calendar, Gantt, Employee Scheduler, Workload)
    $routes->get('calendar', 'TaskManagement\PlanningController::calendar', ['filter' => 'crm.perm:tm.view']);
    $routes->get('tm/gantt', 'TaskManagement\PlanningController::gantt', ['filter' => 'crm.perm:tm.view']);
    $routes->get('tm/scheduler', 'TaskManagement\PlanningController::scheduler', ['filter' => 'crm.perm:tm.view']);
    $routes->get('workload', 'TaskManagement\PlanningController::workload', ['filter' => 'crm.perm:tm.view']);
    $routes->post('workload/redistribute', 'TaskManagement\PlanningController::redistribute', ['filter' => 'crm.perm:tm.assign']);

    // Timesheets
    $routes->get('tm/timesheets', 'TaskManagement\TimeTrackingController::index', ['filter' => 'crm.perm:tm.timesheets']);
    $routes->post('tm/timesheets/manual', 'TaskManagement\TimeTrackingController::addManual', ['filter' => 'crm.perm:tm.timesheets']);
    $routes->post('tm/timesheets/(:num)/submit', 'TaskManagement\TimeTrackingController::submit/$1', ['filter' => 'crm.perm:tm.timesheets']);
    $routes->post('tm/timesheets/(:num)/decide', 'TaskManagement\TimeTrackingController::decide/$1', ['filter' => 'crm.perm:tm.timesheets_approve']);

    // Approvals, Templates, Automation, Reports, Settings, Archive
    $routes->get('tm/approvals', 'TaskManagement\ApprovalsController::index', ['filter' => 'crm.perm:tm.approve']);
    $routes->post('tm/extensions/(:num)/decide', 'TaskManagement\ApprovalsController::decideExtension/$1', ['filter' => 'crm.perm:tm.approve']);
    $routes->get('tm/templates', 'TaskManagement\ApprovalsController::templates', ['filter' => 'crm.perm:tm.view']);
    $routes->post('tm/templates', 'TaskManagement\ApprovalsController::createTemplate', ['filter' => 'crm.perm:tm.templates']);
    $routes->post('tm/templates/(:num)/apply', 'TaskManagement\ApprovalsController::applyTemplate/$1', ['filter' => 'crm.perm:tm.create']);
    $routes->get('tm/automation', 'TaskManagement\ApprovalsController::automation', ['filter' => 'crm.perm:tm.automation']);
    $routes->post('tm/automation', 'TaskManagement\ApprovalsController::saveAutomationRule', ['filter' => 'crm.perm:tm.automation']);
    $routes->post('tm/automation/(:num)/toggle', 'TaskManagement\ApprovalsController::toggleAutomationRule/$1', ['filter' => 'crm.perm:tm.automation']);
    $routes->get('tm/reports', 'TaskManagement\ApprovalsController::reports', ['filter' => 'crm.perm:tm.reports']);
    $routes->get('tm/reports/export', 'TaskManagement\ApprovalsController::exportReport', ['filter' => 'crm.perm:tm.reports']);
    $routes->get('tm/settings', 'TaskManagement\ApprovalsController::settings', ['filter' => 'crm.perm:tm.settings']);
    $routes->post('tm/settings', 'TaskManagement\ApprovalsController::saveSettings', ['filter' => 'crm.perm:tm.settings']);
    $routes->get('tm/archive', 'TaskManagement\ApprovalsController::archive', ['filter' => 'crm.perm:tm.archive']);

    // =========================================================================
    // Enterprise Human Resource Management (HRM) Module
    // =========================================================================
    $routes->get('hr', 'Hrm\DashboardController::index', ['filter' => 'crm.perm:hr.view']);
    $routes->get('hr/dashboard', 'Hrm\DashboardController::index', ['filter' => 'crm.perm:hr.view']);

    // Employees & Masters & Exit
    $routes->get('hr/employees', 'Hrm\EmployeesController::index', ['filter' => 'crm.perm:hr.view']);
    $routes->get('hr/employees/new', 'Hrm\EmployeesController::createForm', ['filter' => 'crm.perm:hr.create']);
    $routes->post('hr/employees', 'Hrm\EmployeesController::create', ['filter' => 'crm.perm:hr.create']);
    $routes->get('hr/employees/(:num)', 'Hrm\EmployeesController::show/$1', ['filter' => 'crm.perm:hr.view']);
    $routes->patch('hr/employees/(:num)', 'Hrm\EmployeesController::update/$1', ['filter' => 'crm.perm:hr.edit']);
    $routes->post('hr/employees/(:num)/archive', 'Hrm\EmployeesController::archive/$1', ['filter' => 'crm.perm:hr.archive']);
    $routes->get('hr/documents', 'Hrm\EmployeesController::documents', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/employees/(:num)/documents', 'Hrm\EmployeesController::uploadDocument/$1', ['filter' => 'crm.perm:hr.edit']);
    $routes->get('hr/documents/(:num)/download', 'Hrm\EmployeesController::downloadDocument/$1', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/documents/(:num)/verify', 'Hrm\EmployeesController::verifyDocument/$1', ['filter' => 'crm.perm:hr.approve']);
    $routes->get('hr/masters', 'Hrm\EmployeesController::masters', ['filter' => 'crm.perm:hr.configure']);
    $routes->post('hr/masters', 'Hrm\EmployeesController::saveMaster', ['filter' => 'crm.perm:hr.configure']);
    $routes->get('hr/exit', 'Hrm\EmployeesController::exits', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/exit', 'Hrm\EmployeesController::initiateExit', ['filter' => 'crm.perm:hr.edit']);
    $routes->post('hr/exit/(:num)/approve', 'Hrm\EmployeesController::approveExit/$1', ['filter' => 'crm.perm:hr.approve']);

    // Onboarding & Probation
    $routes->get('hr/onboarding', 'Hrm\OnboardingController::index', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/onboarding/start', 'Hrm\OnboardingController::start', ['filter' => 'crm.perm:hr.create']);
    $routes->get('hr/onboarding/templates', 'Hrm\OnboardingController::templates', ['filter' => 'crm.perm:hr.configure']);
    $routes->post('hr/onboarding/templates', 'Hrm\OnboardingController::createTemplate', ['filter' => 'crm.perm:hr.configure']);
    $routes->get('hr/onboarding/tasks', 'Hrm\OnboardingController::tasks', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/onboarding/tasks/(:num)/complete', 'Hrm\OnboardingController::completeTask/$1', ['filter' => 'crm.perm:hr.edit']);
    $routes->get('hr/probation', 'Hrm\OnboardingController::probation', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/probation/(:num)/decide', 'Hrm\OnboardingController::decideProbation/$1', ['filter' => 'crm.perm:hr.approve']);

    // Attendance & Shifts
    $routes->get('hr/attendance/daily', 'Hrm\AttendanceController::daily', ['filter' => 'crm.perm:hr.view']);
    $routes->get('hr/attendance/monthly', 'Hrm\AttendanceController::monthly', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/attendance/check-in', 'Hrm\AttendanceController::checkIn', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/attendance/check-out', 'Hrm\AttendanceController::checkOut', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/attendance/manual', 'Hrm\AttendanceController::manualSave', ['filter' => 'crm.perm:hr.edit']);
    $routes->get('hr/attendance/regularization', 'Hrm\AttendanceController::regularization', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/attendance/regularization', 'Hrm\AttendanceController::submitRegularization', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/attendance/regularization/(:num)/decide', 'Hrm\AttendanceController::decideRegularization/$1', ['filter' => 'crm.perm:hr.approve']);
    $routes->get('hr/attendance/shifts', 'Hrm\AttendanceController::shifts', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/attendance/shifts', 'Hrm\AttendanceController::saveShift', ['filter' => 'crm.perm:hr.configure']);
    $routes->post('hr/attendance/shift-allocation', 'Hrm\AttendanceController::assignShift', ['filter' => 'crm.perm:hr.edit']);

    // Leave & Holidays
    $routes->get('hr/leave', 'Hrm\LeaveController::index', ['filter' => 'crm.perm:hr.view']);
    $routes->get('hr/leave/requests', 'Hrm\LeaveController::index', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/leave/apply', 'Hrm\LeaveController::apply', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/leave/(:num)/decide', 'Hrm\LeaveController::decide/$1', ['filter' => 'crm.perm:hr.approve']);
    $routes->get('hr/leave/balances', 'Hrm\LeaveController::balances', ['filter' => 'crm.perm:hr.view']);
    $routes->post('hr/leave/types', 'Hrm\LeaveController::saveLeaveType', ['filter' => 'crm.perm:hr.configure']);
    $routes->get('hr/leave/calendar', 'Hrm\LeaveController::calendar', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/leave/comp-off', 'Hrm\LeaveController::requestCompOff', ['filter' => 'crm.perm:hr.ess']);
    $routes->get('hr/holidays', 'Hrm\LeaveController::holidays', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/holidays', 'Hrm\LeaveController::createHoliday', ['filter' => 'crm.perm:hr.configure']);
    $routes->post('hr/holidays/copy', 'Hrm\LeaveController::copyHolidays', ['filter' => 'crm.perm:hr.configure']);

    // Payroll & Payslips & Loans
    $routes->get('hr/payroll', 'Hrm\PayrollController::index', ['filter' => 'crm.perm:hr.payroll_process']);
    $routes->get('hr/payroll/components', 'Hrm\PayrollController::components', ['filter' => 'crm.perm:hr.statutory_manage']);
    $routes->post('hr/payroll/components', 'Hrm\PayrollController::saveComponent', ['filter' => 'crm.perm:hr.statutory_manage']);
    $routes->post('hr/payroll/assign-salary', 'Hrm\PayrollController::assignSalary', ['filter' => 'crm.perm:hr.salary_view']);
    $routes->post('hr/payroll/process', 'Hrm\PayrollController::process', ['filter' => 'crm.perm:hr.payroll_process']);
    $routes->get('hr/payroll/runs/(:num)', 'Hrm\PayrollController::showRun/$1', ['filter' => 'crm.perm:hr.payroll_process']);
    $routes->post('hr/payroll/items/(:num)/adjust', 'Hrm\PayrollController::adjustItem/$1', ['filter' => 'crm.perm:hr.payroll_process']);
    $routes->post('hr/payroll/runs/(:num)/approve', 'Hrm\PayrollController::approveRun/$1', ['filter' => 'crm.perm:hr.approve']);
    $routes->post('hr/payroll/runs/(:num)/finalize', 'Hrm\PayrollController::finalizeRun/$1', ['filter' => 'crm.perm:hr.payroll_finalize']);
    $routes->post('hr/payroll/runs/(:num)/pay', 'Hrm\PayrollController::payRun/$1', ['filter' => 'crm.perm:hr.payroll_finalize']);
    $routes->get('hr/payroll/payslips', 'Hrm\PayrollController::payslips', ['filter' => 'crm.perm:hr.ess']);
    $routes->get('hr/payroll/payslips/(:num)/pdf', 'Hrm\PayrollController::downloadPayslip/$1', ['filter' => 'crm.perm:hr.ess']);
    $routes->get('hr/payroll/loans', 'Hrm\PayrollController::loans', ['filter' => 'crm.perm:hr.payroll_process']);
    $routes->post('hr/payroll/loans', 'Hrm\PayrollController::saveLoan', ['filter' => 'crm.perm:hr.payroll_process']);

    // Employee Self-Service, HR Reports, Settings & Bulk Import
    $routes->get('hr/ess', 'Hrm\EssController::index', ['filter' => 'crm.perm:hr.ess']);
    $routes->post('hr/ess/correction', 'Hrm\EssController::requestProfileCorrection', ['filter' => 'crm.perm:hr.ess']);
    $routes->get('hr/reports', 'Hrm\DashboardController::reports', ['filter' => 'crm.perm:hr.view']);
    $routes->get('hr/reports/export', 'Hrm\DashboardController::exportReport', ['filter' => 'crm.perm:hr.export']);
    $routes->get('hr/settings', 'Hrm\DashboardController::settings', ['filter' => 'crm.perm:hr.configure']);
    $routes->post('hr/settings', 'Hrm\DashboardController::saveSettings', ['filter' => 'crm.perm:hr.configure']);
    $routes->post('hr/import/preview', 'Hrm\DashboardController::importPreview', ['filter' => 'crm.perm:hr.import']);
    $routes->post('hr/import/confirm', 'Hrm\DashboardController::importConfirm', ['filter' => 'crm.perm:hr.import']);
});
