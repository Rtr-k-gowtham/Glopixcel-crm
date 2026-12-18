<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Employee Directory <span class="glx-badge glx-badge-neutral ms-1"><?= (int) $totalEmp ?></span></h1>
        <p class="glx-page-subtitle">Centralized workforce directory linked cleanly to CRM users, tasks &amp; payroll</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/hr/reports/export?report=employee_master&format=xlsx" class="btn btn-outline-secondary btn-sm"><i data-lucide="download"></i> Export Excel</a>
        <a href="/hr/settings#importPanel" class="btn btn-outline-secondary btn-sm"><i data-lucide="upload"></i> Bulk Import</a>
        <a href="/hr/employees/new" class="btn btn-primary btn-sm"><i data-lucide="user-plus"></i> Add Employee</a>
    </div>
</div>

<form method="get" class="glx-card mb-3">
    <div class="glx-card-body py-2 px-3 row g-2 align-items-end">
        <div class="col-md-3"><label class="form-label mb-1">Search</label><input type="text" name="search" class="form-control form-control-sm" placeholder="Emp code, name, email, phone..." value="<?= esc((string) ($filters['search'] ?? '')) ?>"></div>
        <div class="col-md-2"><label class="form-label mb-1">Department</label><select name="department_id" class="form-select form-select-sm"><option value="">All</option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><label class="form-label mb-1">Branch</label><select name="branch_id" class="form-select form-select-sm"><option value="">All</option><?php foreach ($branches as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (string) ($filters['branch_id'] ?? '') === (string) $b['id'] ? 'selected' : '' ?>><?= esc($b['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><label class="form-label mb-1">Status</label><select name="status" class="form-select form-select-sm"><option value="">All</option><?php foreach (config('Hrm')->employeeStatuses as $st): ?><option value="<?= esc($st) ?>" <?= (string) ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= esc($st) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3 d-flex gap-1">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="/hr/employees" class="btn btn-outline-secondary btn-sm">Reset</a>
            <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" onclick="$('#empTableWrap,#empGridWrap').toggleClass('d-none')">Grid/Table</button>
        </div>
    </div>
</form>

<div class="glx-card" id="empTableWrap">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Emp ID</th><th>Employee</th><th>Phone / Email</th><th>Department &amp; Designation</th>
                    <th>Manager</th><th>Branch</th><th>Joined</th><th>Status</th><th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($empList === []): ?>
                <tr><td colspan="9" class="text-center py-4 glx-helper-text">No employees found.</td></tr>
                <?php else: foreach ($empList as $e): ?>
                <tr>
                    <td class="fw-semibold text-nowrap"><a href="/hr/employees/<?= (int) $e['id'] ?>"><?= esc($e['employee_code']) ?></a></td>
                    <td><a href="/hr/employees/<?= (int) $e['id'] ?>" class="text-decoration-none fw-medium" style="color:var(--glx-text);"><?= esc($e['full_name']) ?></a><div class="glx-helper-text"><?= esc($e['employment_type_name'] ?: '-') ?></div></td>
                    <td><div><?= esc($e['phone_number'] ?: '-') ?></div><div class="glx-helper-text"><?= esc($e['official_email'] ?: '-') ?></div></td>
                    <td><div><?= esc($e['department_name'] ?: '-') ?></div><div class="glx-helper-text"><?= esc($e['designation_name'] ?: '-') ?></div></td>
                    <td><?= esc($e['manager_name'] ?: '-') ?></td>
                    <td><?= esc($e['branch_name'] ?: '-') ?></td>
                    <td class="text-nowrap"><?= esc($e['date_of_joining']) ?></td>
                    <td><span class="glx-badge glx-badge-<?= $e['status'] === 'Active' ? 'success' : ($e['status'] === 'Probation' ? 'warning' : 'neutral') ?>"><?= esc($e['status']) ?></span></td>
                    <td class="text-end"><a href="/hr/employees/<?= (int) $e['id'] ?>" class="btn btn-xs btn-outline-secondary">Profile</a></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3 d-none" id="empGridWrap">
    <?php foreach ($empList as $e): ?>
    <div class="col-md-3">
        <div class="glx-card p-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <a href="/hr/employees/<?= (int) $e['id'] ?>" class="fw-semibold"><?= esc($e['employee_code']) ?></a>
                <span class="glx-badge glx-badge-neutral"><?= esc($e['status']) ?></span>
            </div>
            <div class="fw-semibold" style="font-size:14px;"><?= esc($e['full_name']) ?></div>
            <div class="glx-helper-text mb-2"><?= esc(($e['designation_name'] ?: 'Staff') . ' · ' . ($e['department_name'] ?: '-')) ?></div>
            <a href="/hr/employees/<?= (int) $e['id'] ?>" class="btn btn-xs btn-outline-primary">View Profile</a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
