<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="mb-3">
    <h1 class="glx-section-title mb-1" style="font-size:16px;">Sign in to Glopixcel CRM</h1>
    <p class="glx-helper-text mb-0">Enter your workspace credentials to continue.</p>
</div>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success py-2 px-3 mb-3" style="font-size:12px;"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger py-2 px-3 mb-3" style="font-size:12px;"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php $errors = session()->getFlashdata('errors') ?? []; ?>

<form action="/login" method="post" novalidate>
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="loginInput" class="form-label">Email or Username <span class="text-danger">*</span></label>
        <input type="text"
               id="loginInput"
               name="login"
               class="form-control <?= isset($errors['login']) ? 'is-invalid' : '' ?>"
               value="<?= esc(old('login') ?? '') ?>"
               placeholder="name@company.com"
               required
               autofocus>
        <?php if (isset($errors['login'])): ?>
            <div class="invalid-feedback"><?= esc($errors['login']) ?></div>
        <?php endif; ?>
    </div>

    <div class="mb-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <label for="passwordInput" class="form-label mb-0">Password <span class="text-danger">*</span></label>
            <a href="/forgot-password" style="font-size:11.5px;">Forgot password?</a>
        </div>
        <input type="password"
               id="passwordInput"
               name="password"
               class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
               placeholder="Enter password"
               required>
        <?php if (isset($errors['password'])): ?>
            <div class="invalid-feedback"><?= esc($errors['password']) ?></div>
        <?php endif; ?>
    </div>

    <div class="d-flex align-items-center justify-content-between mb-3">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="remember" value="1" id="rememberCheck" <?= old('remember') ? 'checked' : '' ?>>
            <label class="form-check-label" for="rememberCheck" style="font-size:12px;color:var(--glx-text-secondary);">
                Remember me for 30 days
            </label>
        </div>
    </div>

    <button type="submit" class="btn btn-primary w-100">
        <i data-lucide="log-in"></i> Sign In
    </button>
</form>
<?= $this->endSection() ?>
