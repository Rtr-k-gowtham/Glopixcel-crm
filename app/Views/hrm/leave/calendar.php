<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Leave Calendar &amp; Compensatory Off</h1><p class="glx-page-subtitle">Team availability view (confidential medical details hidden from unauthorized roles)</p></div></div>
<div class="row g-3">
    <div class="col-lg-8"><div class="glx-card p-3"><div id="hrLeaveCal"></div></div></div>
    <div class="col-lg-4"><div class="glx-card"><div class="glx-card-header"><h2 class="glx-section-title">Comp-Off Requests</h2></div><div class="glx-card-body">
        <form id="compOffForm" class="mb-3">
            <div class="mb-2"><label class="form-label">Worked Holiday / Off Date</label><input type="date" name="worked_date" class="form-control form-control-sm" required></div>
            <div class="mb-2"><label class="form-label">Reason</label><input type="text" name="reason" class="form-control form-control-sm" required></div>
            <button type="submit" class="btn btn-primary btn-sm w-100">Request Comp-Off</button>
        </form>
        <?php foreach ($compOffs as $co): ?><div class="py-1 border-bottom" style="font-size:12px;"><strong><?= esc($co['full_name']) ?></strong> · <?= esc($co['worked_date']) ?> <span class="glx-badge glx-badge-neutral"><?= esc($co['status']) ?></span></div><?php endforeach; ?>
    </div></div></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const evs = <?= json_encode(array_map(static fn ($r) => ['title' => $r['full_name'] . ' (' . $r['leave_name'] . ')', 'start' => $r['start_date'], 'end' => date('Y-m-d', strtotime($r['end_date'] . ' +1 day')), 'backgroundColor' => $r['status'] === 'Approved' ? '#9224CC' : '#D97706'], $events)) ?>;
    new FullCalendar.Calendar(document.getElementById('hrLeaveCal'), { initialView: 'dayGridMonth', height: 500, events: evs }).render();
});
$('#compOffForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.callJson('/hr/leave/comp-off', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); });
</script>
<?= $this->endSection() ?>
