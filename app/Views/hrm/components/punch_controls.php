<?php
/**
 * Shared Attendance Web Check-In / Check-Out Controls
 *
 * @var array|null $selfPunchState
 */
$ps            = $selfPunchState ?? [];
$hasEmployee   = ! empty($ps['has_employee']);
$checkedIn     = ! empty($ps['checked_in']);
$checkedOut    = ! empty($ps['checked_out']);
$att           = $ps['attendance'] ?? null;
$wh            = $ps['working_hours'] ?? [];
$earlyPerm     = $ps['early_permission'] ?? null;
$inTimeLabel   = ! empty($att['check_in_at']) ? date('h:i A', strtotime((string) $att['check_in_at'])) : '';
$outTimeLabel  = ! empty($att['check_out_at']) ? date('h:i A', strtotime((string) $att['check_out_at'])) : '';
$netHrsLabel   = ! empty($att['net_minutes']) ? round(((int) $att['net_minutes']) / 60, 1) . 'h' : '';
?>
<?php if ($hasEmployee): ?>
<div class="d-inline-flex align-items-center gap-2 flex-wrap" id="hrPunchControls">
    <button type="button"
            id="hrBtnCheckIn"
            class="btn btn-success btn-sm <?= $checkedIn ? 'd-none' : '' ?>"
            onclick="hrPunchAction('check-in')">
        <i data-lucide="log-in"></i> Check In
    </button>

    <button type="button"
            id="hrBtnCheckOut"
            class="btn btn-outline-danger btn-sm <?= ($checkedIn && ! $checkedOut) ? '' : 'd-none' ?>"
            onclick="hrPunchAction('check-out')">
        <i data-lucide="log-out"></i> Check Out
    </button>

    <span id="hrPunchBadge"
          class="glx-badge <?= $checkedOut ? 'glx-badge-success' : ($checkedIn ? 'glx-badge-primary' : 'd-none') ?>">
        <?php if ($checkedOut): ?>
            Checked Out<?= $inTimeLabel && $outTimeLabel ? ' · ' . esc($inTimeLabel . ' – ' . $outTimeLabel) : '' ?><?= $netHrsLabel ? ' (' . esc($netHrsLabel) . ')' : '' ?>
        <?php elseif ($checkedIn): ?>
            Checked In: <?= esc($inTimeLabel) ?><?= ! empty($wh['shift_end_label']) ? ' · Shift ends ' . esc((string) $wh['shift_end_label']) : '' ?>
        <?php endif; ?>
    </span>

    <?php if (! empty($earlyPerm)): ?>
        <span class="glx-badge <?= $earlyPerm['status'] === 'Approved' ? 'glx-badge-success' : ($earlyPerm['status'] === 'Rejected' ? 'glx-badge-error' : 'glx-badge-warning') ?>"
              title="<?= esc((string) ($earlyPerm['reason'] ?? '')) ?>">
            Early Permission: <?= esc((string) $earlyPerm['status']) ?>
        </span>
    <?php endif; ?>
</div>

<script>
window.glxPunchState = <?= json_encode([
    'checked_in'       => $checkedIn,
    'checked_out'      => $checkedOut,
    'working_hours'    => $wh,
    'early_permission' => $earlyPerm ? ['status' => $earlyPerm['status']] : null,
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

window.hrApplyPunchUi = function (state) {
    if (!state) return;
    window.glxPunchState = state;
    const btnIn  = document.getElementById('hrBtnCheckIn');
    const btnOut = document.getElementById('hrBtnCheckOut');
    const badge  = document.getElementById('hrPunchBadge');
    if (btnIn) btnIn.classList.toggle('d-none', !!state.checked_in);
    if (btnOut) btnOut.classList.toggle('d-none', !(state.checked_in && !state.checked_out));
    if (badge && state.attendance) {
        badge.classList.remove('d-none', 'glx-badge-primary', 'glx-badge-success');
        if (state.checked_out) {
            badge.classList.add('glx-badge-success');
            badge.textContent = 'Checked Out';
        } else if (state.checked_in) {
            badge.classList.add('glx-badge-primary');
            badge.textContent = 'Checked In';
        }
    }
};

window.hrAskEarlyCheckoutPermission = async function (whInfo) {
    const endLbl  = (whInfo && whInfo.shift_end_label) ? whInfo.shift_end_label : 'shift completion';
    const remMins = (whInfo && whInfo.remaining_minutes) ? Number(whInfo.remaining_minutes) : 0;
    const remText = remMins > 0
        ? (Math.floor(remMins / 60) > 0 ? `${Math.floor(remMins / 60)}h ${remMins % 60}m remaining` : `${remMins}m remaining`)
        : '';

    const result = await Swal.fire({
        title: 'Early Check-Out Permission Required',
        html: `<div class="text-start" style="font-size:12.5px;color:var(--glx-text-secondary);">
                You are still within working hours (ends at <strong>${Glopixcel.escapeHtml(endLbl)}</strong>${remText ? ', ' + Glopixcel.escapeHtml(remText) : ''}).
                <br>Please enter a reason to ask your Reporting Manager / HR for permission to check out now.
               </div>`,
        input: 'textarea',
        inputPlaceholder: 'Enter reason for early check-out permission...',
        inputAttributes: { rows: 3, 'aria-label': 'Early check-out permission reason' },
        showCancelButton: true,
        confirmButtonText: 'Ask Permission & Check Out',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#9224CC',
        preConfirm: (val) => {
            if (!val || !val.trim()) {
                Swal.showValidationMessage('Please provide a reason for early check-out permission.');
                return false;
            }
            return val.trim();
        }
    });

    if (!result.isConfirmed) return null;
    return result.value;
};

window.hrPunchAction = async function (action) {
    const btnIn  = document.getElementById('hrBtnCheckIn');
    const btnOut = document.getElementById('hrBtnCheckOut');

    if (action === 'check-in') {
        if (btnIn) btnIn.disabled = true;
        const res = await Glopixcel.callJson('/hr/attendance/check-in', { method: 'POST', body: {} });
        if (res.success) {
            window.hrApplyPunchUi((res.data && res.data.punch_state) ? res.data.punch_state : { checked_in: true, checked_out: false });
            Glopixcel.toast(res.message || 'Checked in.', 'success');
            setTimeout(() => window.location.reload(), 450);
        } else {
            if (res.errors && res.errors.punch_state) {
                window.hrApplyPunchUi(res.errors.punch_state);
            } else if (btnIn) {
                btnIn.disabled = false;
            }
            Glopixcel.toast(res.message || 'Check-in failed', 'error');
        }
        return;
    }

    if (action === 'check-out') {
        const st = window.glxPunchState || {};
        const wh = st.working_hours || {};
        const approvedAlready = st.early_permission && st.early_permission.status === 'Approved';
        let body = {};

        if (wh.is_working_hours && !approvedAlready) {
            const reason = await window.hrAskEarlyCheckoutPermission(wh);
            if (!reason) return;
            body.permission_reason = reason;
        }

        if (btnOut) btnOut.disabled = true;
        let res = await Glopixcel.callJson('/hr/attendance/check-out', { method: 'POST', body });

        // Server-side safety fallback if page stayed open past working hours boundary or state changed
        if (!res.success && res.errors && res.errors.early_permission_required) {
            if (btnOut) btnOut.disabled = false;
            const reason = await window.hrAskEarlyCheckoutPermission(res.errors.working_hours || wh);
            if (!reason) return;
            if (btnOut) btnOut.disabled = true;
            res = await Glopixcel.callJson('/hr/attendance/check-out', { method: 'POST', body: { permission_reason: reason } });
        }

        if (res.success) {
            window.hrApplyPunchUi((res.data && res.data.punch_state) ? res.data.punch_state : { checked_in: true, checked_out: true });
            Glopixcel.toast(res.message || 'Checked out.', 'success');
            setTimeout(() => window.location.reload(), 550);
        } else {
            if (btnOut) btnOut.disabled = false;
            Glopixcel.toast(res.message || 'Check-out failed', 'error');
        }
    }
};
</script>
<?php endif; ?>
