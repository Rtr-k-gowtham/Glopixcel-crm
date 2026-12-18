<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Probation Management</h1><p class="glx-page-subtitle">Track probation milestones, manager feedback, confirmation &amp; extensions</p></div></div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Department</th><th>Start</th><th>End Date</th><th>Decision</th><th class="text-end">Action</th></tr></thead>
<tbody>
<?php if ($reviews === []): ?><tr><td colspan="6" class="text-center py-4 glx-helper-text">No probation reviews pending.</td></tr>
<?php else: foreach ($reviews as $r): ?>
<tr>
    <td><?= esc($r['employee_code'] . ' — ' . $r['full_name']) ?></td>
    <td><?= esc($r['department_name'] ?: '-') ?></td>
    <td><?= esc($r['probation_start_date']) ?></td>
    <td><?= esc($r['probation_end_date']) ?></td>
    <td><span class="glx-badge glx-badge-<?= $r['decision'] === 'Confirmed' ? 'success' : 'warning' ?>"><?= esc($r['decision']) ?></span></td>
    <td class="text-end">
        <?php if ($r['decision'] === 'Pending'): ?>
        <button type="button" class="btn btn-xs btn-success" onclick="hrDecideProb(<?= (int) $r['id'] ?>, 'Confirmed')">Confirm</button>
        <button type="button" class="btn btn-xs btn-outline-warning" onclick="hrExtendProb(<?= (int) $r['id'] ?>)">Extend</button>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
async function hrDecideProb(id, decision) {
    const res = await Glopixcel.callJson(`/hr/probation/${id}/decide`, { method: 'POST', body: { decision } });
    if (res.success) window.location.reload();
}
async function hrExtendProb(id) {
    const { value: d } = await Swal.fire({ title: 'Extend Until (YYYY-MM-DD)', input: 'text', inputValue: '<?= date('Y-m-d', strtotime('+3 months')) ?>', showCancelButton: true });
    if (d) {
        const res = await Glopixcel.callJson(`/hr/probation/${id}/decide`, { method: 'POST', body: { decision: 'Extended', extended_until: d } });
        if (res.success) window.location.reload();
    }
}
</script>
<?= $this->endSection() ?>
