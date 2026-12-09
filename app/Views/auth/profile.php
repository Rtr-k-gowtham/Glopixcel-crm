<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= view('components/page_header', [
    'pageTitle'    => 'My Profile',
    'pageSubtitle' => 'Manage your personal details and account security.',
]) ?>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Account Information</h2>
                <span class="glx-badge glx-badge-primary"><?= esc($user->getPrimaryRoleTitle()) ?></span>
            </div>
            <div class="glx-card-body">
                <form id="glxProfileForm">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" class="form-control" value="<?= esc($user->full_name ?? '') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" value="<?= esc($user->username ?? '') ?>" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email Address</label>
                            <input type="email" class="form-control" value="<?= esc($user->email ?? '') ?>" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone_number" class="form-control" value="<?= esc($user->phone_number ?? '') ?>" placeholder="+91 98XXXXXXXX">
                        </div>
                    </div>
                    <div class="mt-3 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary">
                            <i data-lucide="save"></i> Save Profile
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Change Password</h2>
                <span class="glx-helper-text">Last login: <?= esc($user->last_login_at ? crm_format_date($user->last_login_at, 'd M Y, h:i A') : 'Current session') ?></span>
            </div>
            <div class="glx-card-body">
                <form id="glxPasswordForm">
                    <div class="mb-2">
                        <label class="form-label">Current Password <span class="text-danger">*</span></label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label">New Password <span class="text-danger">*</span></label>
                            <input type="password" name="new_password" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                    </div>
                    <div class="mt-3 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary">
                            <i data-lucide="lock"></i> Update Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.getElementById('glxProfileForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = this;
    Glopixcel.clearFormErrors(form);
    const body = Object.fromEntries(new FormData(form).entries());
    const res = await Glopixcel.apiFetch('/profile', { method: 'POST', body: JSON.stringify(body) });
    if (res.ok && res.data.success) {
        Glopixcel.toast(res.data.message, 'success');
    } else {
        Glopixcel.showFormErrors(form, res.data.errors);
        Glopixcel.toast(res.data.message || 'Unable to update profile.', 'error');
    }
});

document.getElementById('glxPasswordForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = this;
    Glopixcel.clearFormErrors(form);
    const body = Object.fromEntries(new FormData(form).entries());
    const res = await Glopixcel.apiFetch('/profile/password', { method: 'POST', body: JSON.stringify(body) });
    if (res.ok && res.data.success) {
        form.reset();
        Glopixcel.toast(res.data.message, 'success');
    } else {
        Glopixcel.showFormErrors(form, res.data.errors);
        Glopixcel.toast(res.data.message || 'Unable to change password.', 'error');
    }
});
</script>
<?= $this->endSection() ?>
