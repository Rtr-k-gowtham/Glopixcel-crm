<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">User Management</h1>
        <p class="glx-page-subtitle">Manage CRM team accounts, Shield roles, and backend permission enforcement.</p>
    </div>
    <button type="button" class="btn btn-primary" id="btnAddUser">
        <i data-lucide="user-plus"></i> Add User
    </button>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Workspace Users</h2>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead>
                        <tr>
                            <th>User Name</th>
                            <th>Email</th>
                            <th>Phone Number</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="usersTbody">
                        <tr><td colspan="7" class="text-center glx-helper-text py-4">Loading users...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Role Permission Matrix</h2>
            </div>
            <div class="glx-card-body">
                <?php foreach ($roles as $rKey => $rInfo): ?>
                    <div class="pb-2 mb-2 border-bottom">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold" style="font-size:12.5px;"><?= esc($rInfo['title']) ?></span>
                            <span class="glx-badge glx-badge-primary"><?= esc($rKey) ?></span>
                        </div>
                        <div class="glx-helper-text mb-1"><?= esc($rInfo['description']) ?></div>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach (($matrix[$rKey] ?? []) as $perm): ?>
                                <span class="glx-badge glx-badge-neutral"><?= esc($perm) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Compact User Modal -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px;">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle">Add User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="userForm">
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone_number" class="form-control" placeholder="+91 98XXXXXXXX">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Role <span class="text-danger">*</span></label>
                            <select name="role" class="form-select" required>
                                <?php foreach ($roles as $rKey => $rInfo): ?>
                                    <option value="<?= esc($rKey) ?>"><?= esc($rInfo['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Password <span class="glx-helper-text" id="pwdHint">(min 8 chars)</span></label>
                            <input type="password" name="password" class="form-control">
                        </div>
                    </div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="active" id="userActiveChk" checked>
                        <label class="form-check-label" for="userActiveChk" style="font-size:12.5px;">Account Active</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save User</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const tbody = document.getElementById('usersTbody');
    const modal = new bootstrap.Modal(document.getElementById('userModal'));
    const form = document.getElementById('userForm');
    let users = [];

    async function loadUsers() {
        const res = await Glopixcel.apiFetch('/api/users');
        if (!res.ok || !res.data?.success) return;
        users = res.data.data || [];

        tbody.innerHTML = users.map(u => {
            const active = Number(u.active) === 1;
            const statusBadge = active
                ? '<span class="glx-badge glx-badge-success">Active</span>'
                : '<span class="glx-badge glx-badge-neutral">Inactive</span>';
            return '<tr>' +
                '<td><div class="fw-semibold">' + Glopixcel.escapeHtml(u.full_name) + '</div><div class="glx-helper-text">@' + Glopixcel.escapeHtml(u.username) + '</div></td>' +
                '<td>' + Glopixcel.escapeHtml(u.email) + '</td>' +
                '<td class="text-nowrap">' + Glopixcel.escapeHtml(u.phone_number || '-') + '</td>' +
                '<td><span class="glx-badge glx-badge-primary">' + Glopixcel.escapeHtml(u.role_title) + '</span></td>' +
                '<td>' + statusBadge + '</td>' +
                '<td class="text-nowrap">' + Glopixcel.escapeHtml(u.last_login_at) + '</td>' +
                '<td class="text-end text-nowrap">' +
                    '<button class="btn btn-outline-secondary btn-xs me-1" data-action="edit" data-id="' + u.id + '"><i data-lucide="pencil"></i></button>' +
                    '<button class="btn btn-outline-secondary btn-xs" data-action="toggle" data-id="' + u.id + '">' + (active ? 'Deactivate' : 'Activate') + '</button>' +
                '</td>' +
            '</tr>';
        }).join('');
        Glopixcel.refreshIcons();
    }

    document.getElementById('btnAddUser').addEventListener('click', function () {
        form.reset();
        Glopixcel.clearFormErrors(form);
        form.querySelector('[name="id"]').value = '';
        form.querySelector('[name="username"]').disabled = false;
        form.querySelector('[name="email"]').disabled = false;
        form.querySelector('[name="password"]').required = true;
        document.getElementById('pwdHint').textContent = '(required, min 8)';
        document.getElementById('userModalTitle').textContent = 'Add User';
        document.getElementById('userActiveChk').checked = true;
        modal.show();
    });

    tbody.addEventListener('click', async function (e) {
        const editBtn = e.target.closest('[data-action="edit"]');
        const toggleBtn = e.target.closest('[data-action="toggle"]');

        if (editBtn) {
            const u = users.find(r => String(r.id) === String(editBtn.dataset.id));
            if (!u) return;
            form.reset();
            Glopixcel.clearFormErrors(form);
            form.querySelector('[name="id"]').value = u.id;
            form.querySelector('[name="full_name"]').value = u.full_name;
            form.querySelector('[name="username"]').value = u.username;
            form.querySelector('[name="username"]').disabled = true;
            form.querySelector('[name="email"]').value = u.email;
            form.querySelector('[name="email"]').disabled = true;
            form.querySelector('[name="phone_number"]').value = u.phone_number || '';
            form.querySelector('[name="role"]').value = u.role;
            form.querySelector('[name="password"]').required = false;
            document.getElementById('pwdHint').textContent = '(leave blank to keep)';
            document.getElementById('userActiveChk').checked = Number(u.active) === 1;
            document.getElementById('userModalTitle').textContent = 'Edit User — ' + u.full_name;
            modal.show();
        }

        if (toggleBtn) {
            const res = await Glopixcel.apiFetch('/api/users/' + toggleBtn.dataset.id + '/toggle', { method: 'POST' });
            if (res.ok && res.data?.success) {
                Glopixcel.toast(res.data.message, 'success');
                loadUsers();
            } else {
                Glopixcel.toast(res.data?.message || 'Action blocked.', 'error');
            }
        }
    });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        Glopixcel.clearFormErrors(form);
        const id = form.querySelector('[name="id"]').value;
        const payload = Object.fromEntries(new FormData(form).entries());
        payload.active = document.getElementById('userActiveChk').checked ? 1 : 0;

        const url = id ? ('/api/users/' + id) : '/api/users';
        const method = id ? 'PUT' : 'POST';
        const res = await Glopixcel.apiFetch(url, { method, body: JSON.stringify(payload) });

        if (res.ok && res.data?.success) {
            modal.hide();
            Glopixcel.toast(res.data.message, 'success');
            loadUsers();
        } else {
            Glopixcel.showFormErrors(form, res.data?.errors);
            Glopixcel.toast(res.data?.message || 'Unable to save user.', 'error');
        }
    });

    loadUsers();
})();
</script>
<?= $this->endSection() ?>
