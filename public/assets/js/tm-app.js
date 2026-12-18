/* Glopixcel Task Management Common Client Helpers */
window.GlopixcelTM = (function () {
    function openQuickTask(prefill) {
        const drawerEl = document.getElementById('tmQuickTaskDrawer');
        if (!drawerEl) return;
        const form = document.getElementById('tmQuickTaskForm');
        if (form) {
            form.reset();
            $('#tmQuickCrmType').val(prefill && prefill.crm_entity_type ? prefill.crm_entity_type : '');
            $('#tmQuickCrmId').val(prefill && prefill.crm_entity_id ? prefill.crm_entity_id : '');
            if (prefill && prefill.project_id) {
                $('#tmQuickProjectId').val(String(prefill.project_id)).trigger('change');
            }
            if (prefill && prefill.task_type) {
                $(form).find('[name="task_type"]').val(prefill.task_type);
            }
            if (prefill && prefill.title) {
                $(form).find('[name="title"]').val(prefill.title);
            }
        }
        bootstrap.Offcanvas.getOrCreateInstance(drawerEl).show();
    }

    async function timerAction(taskId, action) {
        const res = await Glopixcel.callJson(`/tasks/${taskId}/timer/${action}`, { method: 'POST', body: {} });
        if (res.success) {
            Glopixcel.toast(res.message || `Timer ${action}ed`, 'success');
            if (typeof window.onTmRefresh === 'function') {
                window.onTmRefresh();
            } else {
                setTimeout(() => window.location.reload(), 400);
            }
        } else {
            Glopixcel.toast(res.message || 'Timer action failed', 'error');
        }
    }

    async function changeStatus(taskId, status, reason) {
        const res = await Glopixcel.callJson(`/tasks/${taskId}/status`, {
            method: 'POST',
            body: { status: status, reason: reason || '' }
        });
        if (res.success) {
            Glopixcel.toast(`Task moved to ${status}`, 'success');
            if (typeof window.onTmRefresh === 'function') {
                window.onTmRefresh();
            } else {
                setTimeout(() => window.location.reload(), 350);
            }
        } else {
            Glopixcel.toast(res.message || 'Status transition failed', 'error');
        }
        return res;
    }

    $(document).ready(function () {
        // Cascade milestones by project in quick drawer
        $('#tmQuickProjectId').on('change', function () {
            const pid = $(this).val();
            $('#tmQuickMilestoneId option').each(function () {
                const optProj = $(this).data('project');
                if (!optProj || !pid || String(optProj) === String(pid)) {
                    $(this).prop('disabled', false).show();
                } else {
                    $(this).prop('disabled', true).hide();
                }
            });
            $('#tmQuickMilestoneId').val('').trigger('change.select2');
        });

        // Suggest Best Employee
        $('#tmBtnRecommendAssignee').on('click', async function () {
            const dept = $('#tmQuickTaskForm [name="department_id"]').val();
            const due = $('#tmQuickTaskForm [name="due_date"]').val();
            const res = await Glopixcel.callJson(`/tasks/recommendations?department_id=${dept || ''}&due_date=${due || ''}`);
            if (res.success && res.data && res.data.employees) {
                const top = res.data.employees.slice(0, 3);
                const html = top.map(e =>
                    `<div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                        <div><strong>${Glopixcel.escapeHtml(e.name)}</strong> <span class="text-muted">(${e.match_score}%) · ${Glopixcel.escapeHtml(e.reason)}</span></div>
                        <button type="button" class="btn btn-xs btn-outline-primary py-0 px-1" onclick="$('#tmQuickAssigneeId').val('${e.user_id}')">Select</button>
                    </div>`
                ).join('');
                $('#tmRecommendBox').html(html || 'No suggestions available.').removeClass('d-none');
            }
        });

        // Submit quick create form
        let submitMode = 'save';
        $('#tmQuickTaskForm button[type="submit"]').on('click', function () {
            submitMode = $(this).data('mode') || 'save';
        });

        $('#tmQuickTaskForm').on('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(this);
            const payload = Object.fromEntries(fd.entries());
            payload.approval_required = $('#tmQuickApproval').is(':checked') ? 1 : 0;

            const res = await Glopixcel.callJson('/tasks', { method: 'POST', body: payload });
            if (res.success) {
                Glopixcel.toast(`Created ${res.data.task_code}`, 'success');
                if (submitMode === 'another') {
                    this.reset();
                    $('#tmQuickTaskForm [name="title"]').focus();
                } else {
                    const inst = bootstrap.Offcanvas.getInstance(document.getElementById('tmQuickTaskDrawer'));
                    if (inst) inst.hide();
                    if (typeof window.onTmRefresh === 'function') {
                        window.onTmRefresh();
                    } else if (window.location.pathname.startsWith('/tasks') || window.location.pathname.startsWith('/projects') || window.location.pathname.startsWith('/tm/')) {
                        setTimeout(() => window.location.reload(), 350);
                    }
                }
            } else {
                Glopixcel.toast(res.message || 'Validation error', 'error');
            }
        });

        // Keyboard shortcut: Shift + N opens Quick Task Drawer
        $(document).on('keydown', function (e) {
            if (e.shiftKey && e.key.toUpperCase() === 'N' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
                e.preventDefault();
                openQuickTask();
            }
        });
    });

    return {
        openQuickTask,
        timerAction,
        changeStatus
    };
})();
