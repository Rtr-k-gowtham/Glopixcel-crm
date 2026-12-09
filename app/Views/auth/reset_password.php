<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="mb-3">
    <h1 class="glx-section-title mb-1" style="font-size:16px;">Create new password</h1>
    <p class="glx-helper-text mb-0">Set a strong password of at least 8 characters for <?= esc($email) ?>.</p>
</div>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger py-2 px-3 mb-3" style="font-size:12px;"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php $errors = session()->getFlashdata('errors') ?? []; ?>

<form action="/reset-password" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= esc($token) ?>">
    <input type="hidden" name="email" value="<?= esc($email) ?>">

    <div class="mb-3">
        <label class="form-label">New Password <span class="text-danger">*</span></label>
        <input type="password"
               name="password"
               class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
               placeholder="Minimum 8 characters"
               required>
        <?php if (isset($errors['password'])): ?>
            <div class="invalid-feedback"><?= esc($errors['password']) ?></div>
        <?php endif; ?>
    </div>

    <div class="mb-3">
        <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
        <input type="password"
               name="password_confirm"
               class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>"
               placeholder="Re-enter new password"
               required>
        <?php if (isset($errors['password_confirm'])): ?>
            <div class="invalid-feedback"><?= esc($errors['password_confirm']) ?></div>
        <?php endif; ?>
    </div>

    <button type="submit" class="btn btn-primary w-100 mb-2">Update Password</button>
    <div class="text-center">
        <a href="/login" style="font-size:12px;">Back to Sign In</a>
    </div>
</form>
<?= $this->endSection() ?>
