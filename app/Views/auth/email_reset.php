<!DOCTYPE html>
<html>
<body style="font-family:Arial,sans-serif;font-size:13px;color:#25252D;background:#F8F9FC;padding:24px;">
<div style="max-width:520px;margin:0 auto;background:#FFFFFF;border:1px solid #E2E8F0;border-radius:6px;padding:24px;">
    <h2 style="margin:0 0 12px;font-size:16px;color:#25252D;">Glopixcel CRM Password Recovery</h2>
    <p>Hello <?= esc($name) ?>,</p>
    <p>We received a request to reset your Glopixcel CRM password. Click the button below to set a new password (valid for 1 hour):</p>
    <p style="margin:20px 0;">
        <a href="<?= esc($resetUrl) ?>" style="display:inline-block;background:#9224CC;color:#FFFFFF;text-decoration:none;padding:10px 18px;border-radius:5px;font-weight:600;">Reset Password</a>
    </p>
    <p style="font-size:11px;color:#64748B;">If you did not request this, you can safely ignore this email.</p>
</div>
</body>
</html>
