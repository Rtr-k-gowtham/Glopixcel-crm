# Glopixcel CRM — Integration Management Module Setup Guide

## 1. Environment Variables
Add the following variables to your `.env` file (see `.env.example`):

```ini
META_APP_ID = ''
META_APP_SECRET = ''
META_REDIRECT_URI = 'https://your-domain.com/api/integrations/meta/callback'
META_WEBHOOK_VERIFY_TOKEN = 'your-random-verify-token'
META_GRAPH_VERSION = 'v21.0'

GOOGLE_CLIENT_ID = ''
GOOGLE_CLIENT_SECRET = ''
GOOGLE_REDIRECT_URI = 'https://your-domain.com/api/integrations/google/callback'
```

## 2. Meta Developer App Setup (Facebook & Instagram Lead Ads)
1. Go to [Meta for Developers](https://developers.facebook.com/) and create a **Business** app.
2. Add **Facebook Login for Business** and **Webhooks** products.
3. Under **Facebook Login → Settings**, add Valid OAuth Redirect URI:
   `https://your-domain.com/api/integrations/meta/callback`
4. Under **Webhooks**, select **Page** and subscribe to `leadgen`:
   - **Callback URL**: `https://your-domain.com/api/webhooks/meta`
   - **Verify Token**: Must match `META_WEBHOOK_VERIFY_TOKEN` in `.env`
5. Request permissions for App Review: `leads_retrieval`, `pages_show_list`, `pages_read_engagement`, `pages_manage_metadata`.

## 3. Google Cloud OAuth Setup (Google Sheets)
1. Go to [Google Cloud Console](https://console.cloud.google.com/) and create/select a project.
2. Enable **Google Sheets API** and **Google Drive API**.
3. Configure **OAuth Consent Screen** with scopes:
   - `https://www.googleapis.com/auth/spreadsheets.readonly`
   - `https://www.googleapis.com/auth/drive.readonly`
4. Create **OAuth 2.0 Client ID** (Web application) and add Authorized Redirect URI:
   `https://your-domain.com/api/integrations/google/callback`
5. Copy Client ID and Client Secret into `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.

## 4. Scheduled Sync Worker & Retries (Cron)
Google Sheets does not provide a native new-row webhook. Run the CodeIgniter Spark worker every 5 minutes via cron:

```bash
*/5 * * * * cd /path/to/glopixcel-crm && php spark integrations:sync >> writable/logs/integrations-cron.log 2>&1
```

## 5. Production Deployment Checklist
- [ ] `encryption.key` is set in `.env` / `app/Config/Encryption.php` (used to encrypt OAuth tokens at rest).
- [ ] `app.forceGlobalSecureRequests = true` and HTTPS enabled for OAuth & Meta Webhooks.
- [ ] `api/webhooks/*` excluded from CSRF (`app/Config/Filters.php`) while `X-Hub-Signature-256` HMAC verification is enforced in `Integrations::metaWebhookReceive`.
- [ ] Run migrations (`2026-12-11-000001_CreateIntegrationTables`) and seed `IntegrationSeeder`.
- [ ] Test OAuth connect/callback, Page/Form selection, Spreadsheet/Worksheet polling, Field Mapping, Duplicate Prevention, and Retry on a sandbox account before switching Meta App to Live mode.
