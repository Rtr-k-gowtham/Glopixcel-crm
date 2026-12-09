/* Glopixcel CRM Master Management JS */
(function (window, $) {
    'use strict';

    window.GlopixcelMasters = {
        init: function (config) {
            const tbody = document.getElementById(config.tbodyId);
            const searchInput = document.getElementById('masterSearch');
            const statusFilter = document.getElementById('masterStatusFilter');
            const modalEl = document.getElementById(config.modalId);
            const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
            const form = document.getElementById(config.formId);
            const addBtn = document.getElementById('btnAddMaster');
            const saveBtn = document.getElementById('btnSaveMaster');

            let allRows = [];

            async function loadRows() {
                const params = new URLSearchParams();
                if (searchInput && searchInput.value.trim()) params.set('search', searchInput.value.trim());
                if (statusFilter && statusFilter.value !== '') params.set('status', statusFilter.value);

                const res = await Glopixcel.apiFetch(config.apiUrl + '?' + params.toString());
                if (!res.ok || !res.data?.success) {
                    tbody.innerHTML = '<tr><td colspan="' + config.colCount + '" class="text-center text-danger py-3">Failed to load records.</td></tr>';
                    return;
                }

                allRows = res.data.data || [];
                if (!allRows.length) {
                    tbody.innerHTML = '<tr><td colspan="' + config.colCount + '" class="text-center glx-helper-text py-4">No matching master records found.</td></tr>';
                    return;
                }

                tbody.innerHTML = allRows.map(config.renderRow).join('');
                Glopixcel.refreshIcons();
            }

            if (addBtn && form && modal) {
                addBtn.addEventListener('click', function () {
                    form.reset();
                    Glopixcel.clearFormErrors(form);
                    form.querySelector('[name="id"]').value = '';
                    document.getElementById(config.modalTitleId).textContent = config.addTitle;
                    const activeChk = form.querySelector('[name="is_active"]');
                    if (activeChk) activeChk.checked = true;
                    if (config.onOpenCreate) config.onOpenCreate(form);
                    modal.show();
                });
            }

            if (form) {
                form.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    Glopixcel.clearFormErrors(form);
                    const id = form.querySelector('[name="id"]').value;
                    const fd = new FormData(form);
                    const payload = Object.fromEntries(fd.entries());
                    const activeChk = form.querySelector('[name="is_active"]');
                    if (activeChk) payload.is_active = activeChk.checked ? 1 : 0;

                    if (saveBtn) saveBtn.disabled = true;
                    const url = id ? (config.apiUrl + '/' + id) : config.apiUrl;
                    const method = id ? 'PUT' : 'POST';
                    const res = await Glopixcel.apiFetch(url, { method, body: JSON.stringify(payload) });
                    if (saveBtn) saveBtn.disabled = false;

                    if (res.ok && res.data?.success) {
                        modal.hide();
                        Glopixcel.toast(res.data.message, 'success');
                        loadRows();
                    } else {
                        Glopixcel.showFormErrors(form, res.data?.errors);
                        Glopixcel.toast(res.data?.message || 'Unable to save record.', 'error');
                    }
                });
            }

            tbody.addEventListener('click', async function (e) {
                const editBtn = e.target.closest('[data-action="edit"]');
                const toggleBtn = e.target.closest('[data-action="toggle"]');
                const delBtn = e.target.closest('[data-action="delete"]');

                if (editBtn) {
                    const id = editBtn.dataset.id;
                    const item = allRows.find(r => String(r.id) === String(id));
                    if (!item || !form || !modal) return;
                    form.reset();
                    Glopixcel.clearFormErrors(form);
                    document.getElementById(config.modalTitleId).textContent = config.editTitle;
                    config.fillForm(form, item);
                    modal.show();
                }

                if (toggleBtn) {
                    const id = toggleBtn.dataset.id;
                    const res = await Glopixcel.apiFetch(config.apiUrl + '/' + id + '/toggle', { method: 'POST' });
                    if (res.ok && res.data?.success) {
                        Glopixcel.toast(res.data.message, 'success');
                        loadRows();
                    } else {
                        Glopixcel.toast(res.data?.message || 'Unable to update status.', 'error');
                    }
                }

                if (delBtn) {
                    const id = delBtn.dataset.id;
                    const confirmed = await Swal.fire({
                        title: 'Delete Master Record?',
                        text: 'This action cannot be undone if the record is unreferenced.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#DC2626',
                        confirmButtonText: 'Delete',
                        heightAuto: false
                    });
                    if (!confirmed.isConfirmed) return;

                    const res = await Glopixcel.apiFetch(config.apiUrl + '/' + id, { method: 'DELETE' });
                    if (res.ok && res.data?.success) {
                        Glopixcel.toast(res.data.message, 'success');
                        loadRows();
                    } else {
                        Glopixcel.toast(res.data?.message || 'Cannot delete referenced record.', 'error');
                    }
                }
            });

            let timer = null;
            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(loadRows, 220);
                });
            }
            if (statusFilter) {
                statusFilter.addEventListener('change', loadRows);
            }

            loadRows();
        }
    };
})(window, window.jQuery);
