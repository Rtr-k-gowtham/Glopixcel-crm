<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Employee Documents</h1><p class="glx-page-subtitle">Secure private vault for KYC, offer, appointment &amp; verification records</p></div>
</div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Type</th><th>Title</th><th>Status</th><th class="text-end">Action</th></tr></thead>
<tbody>
<?php if ($docs === []): ?><tr><td colspan="5" class="text-center py-4 glx-helper-text">No documents uploaded yet.</td></tr>
<?php else: foreach ($docs as $d): ?>
<tr>
    <td><a href="/hr/employees/<?= (int) $d['employee_id'] ?>"><?= esc($d['employee_code'] . ' — ' . $d['full_name']) ?></a></td>
    <td><?= esc($d['document_type']) ?></td>
    <td><?= esc($d['document_title']) ?></td>
    <td><span class="glx-badge glx-badge-<?= $d['verified_status'] === 'Verified' ? 'success' : 'warning' ?>"><?= esc($d['verified_status']) ?></span></td>
    <td class="text-end"><a href="/hr/documents/<?= (int) $d['id'] ?>/download" class="btn btn-xs btn-outline-primary">Download</a></td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
