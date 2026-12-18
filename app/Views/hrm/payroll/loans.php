<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Employee Loans &amp; Salary Advances</h1><p class="glx-page-subtitle">Automated EMI recovery integrated into monthly payroll</p></div></div>
<div class="row g-3">
    <div class="col-lg-6"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Employee Loans</h2></div><div class="glx-card-body">
        <form id="loanForm" class="row g-2 mb-3">
            <input type="hidden" name="kind" value="loan">
            <div class="col-4"><select name="employee_id" class="form-select form-select-sm"><?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-3"><input type="text" name="loan_title" class="form-control form-control-sm" placeholder="Title" required></div>
            <div class="col-2"><input type="number" name="principal_amount" class="form-control form-control-sm" placeholder="Principal" required></div>
            <div class="col-2"><input type="number" name="monthly_emi" class="form-control form-control-sm" placeholder="EMI" required></div>
            <div class="col-1"><button type="submit" class="btn btn-primary btn-sm px-2">+</button></div>
        </form>
        <?php foreach ($loans as $l): ?><div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><?= esc($l['full_name'] . ' — ' . $l['loan_title']) ?></span><span>EMI <?= esc(crm_format_inr($l['monthly_emi'])) ?> / Bal <?= esc(crm_format_inr($l['outstanding_amount'])) ?></span></div><?php endforeach; ?>
    </div></div></div>
    <div class="col-lg-6"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Salary Advances</h2></div><div class="glx-card-body">
        <form id="advForm" class="row g-2 mb-3">
            <input type="hidden" name="kind" value="advance">
            <div class="col-4"><select name="employee_id" class="form-select form-select-sm"><?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-3"><input type="number" name="amount" class="form-control form-control-sm" placeholder="Amount" required></div>
            <div class="col-3"><input type="date" name="advance_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-2"><button type="submit" class="btn btn-primary btn-sm w-100">Issue</button></div>
        </form>
        <?php foreach ($advances as $a): ?><div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><?= esc($a['full_name']) ?> (<?= esc($a['advance_date']) ?>)</span><span><?= esc(crm_format_inr($a['amount'])) ?></span></div><?php endforeach; ?>
    </div></div></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>$('#loanForm, #advForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.callJson('/hr/payroll/loans', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); });</script>
<?= $this->endSection() ?>
