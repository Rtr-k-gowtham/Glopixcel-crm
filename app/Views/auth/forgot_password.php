<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<div class="mb-3">
    <h1 class="glx-section-title mb-1" style="font-size:16px;">Reset your password</h1>
    <p class="glx-helper-text mb-0">Enter your registered email address and we will send a password recovery link.</p>
</div>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success py-2 px-3 mb-3" style="font-size:12px;"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger py-2 px-3 mb-3" style="font-size:12px;"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php $errors = session()->getFlashdata('errors') ?? []; ?>

<form action="/forgot-password" method="post">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label for="emailInput" class="form-label">Work Email <span class="text-danger">*</span></label>
        <input type="email"
               id="emailInput"
               name="email"
               class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
               value="<?= esc(old('email') ?? '') ?>"
               placeholder="name@company.com"
               required
               autofocus>
        <?php if (isset($errors['email'])): ?>
            <div class="invalid-feedback"><?= esc($errors['email']) ?></div>
        <?php endif; ?>
    </div>

    <button type="submit" class="btn btn-primary w-100 mb-2">
        <i data-lucide="mail"></i> Send Recovery Link
    </button>
    <div class="text-center">
        <a href="/login" style="font-size:12px;">Back to Sign In</a>
    </div>
</form>
<?= $this->endSection() ?>
