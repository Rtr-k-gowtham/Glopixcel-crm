<?php
$tmDb = \Config\Database::connect();
$tmTenantId = crm_current_tenant_id();
$tmProjRows = $tmDb->table('tm_projects')->select('id, project_code, name')->where('tenant_id', $tmTenantId)->where('deleted_at', null)->where('status !=', 'Archived')->orderBy('name', 'ASC')->get()->getResultArray();
$tmMlsRows  = $tmDb->table('tm_milestones')->select('id, project_id, milestone_code, name')->where('tenant_id', $tmTenantId)->where('deleted_at', null)->orderBy('sort_order', 'ASC')->get()->getResultArray();
$tmDeptRows = $tmDb->table('tm_departments')->select('id, name')->where('tenant_id', $tmTenantId)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray();
$tmEmpRows    = $tmDb->table('users')->select('id, full_name, username')->where('tenant_id', $tmTenantId)->where('active', 1)->orderBy('full_name', 'ASC')->get()->getResultArray();
$tmClientRows = $tmDb->table('clients')->select('id, client_code, company_name')->where('tenant_id', $tmTenantId)->where('deleted_at', null)->where('status', 'Active')->orderBy('company_name', 'ASC')->get()->getResultArray();
?>
<div class="offcanvas offcanvas-end" tabindex="-1" id="tmQuickTaskDrawer" style="width:460px;">
    <div class="offcanvas-header py-2 px-3 border-bottom">
        <h6 class="offcanvas-title fw-semibold mb-0" style="font-size:14px;">
            <i data-lucide="check-square" class="me-1" style="width:16px;height:16px;color:var(--glx-primary);"></i>
            Quick Create Task
        </h6>
        <button type="button" class="btn-close btn-sm" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-3">
        <form id="tmQuickTaskForm">
            <input type="hidden" name="crm_entity_type" id="tmQuickCrmType" value="">
            <input type="hidden" name="crm_entity_id" id="tmQuickCrmId" value="">

            <div class="mb-2">
                <label class="form-label">Task Title <span class="text-danger">*</span></label>
                <input type="text" name="title" class="form-control" required placeholder="e.g., Prepare commercial implementation plan">
            </div>

            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label">Task Type</label>
                    <select name="task_type" class="form-select">
                        <option value="Independent Task">Independent Task</option>
                        <option value="Project Task">Project Task</option>
                        <option value="Milestone Task">Milestone Task</option>
                        <option value="Internal Operations">Internal Operations</option>
                        <option value="Department Task">Department Task</option>
                        <option value="Personal Task">Personal Task</option>
                        <option value="CRM Lead Task">CRM Lead Task</option>
                        <option value="Client Task">Client Task</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label">Priority</label>
                    <select name="priority" class="form-select">
                        <option value="Medium">Medium</option>
                        <option value="Low">Low</option>
                        <option value="High">High</option>
                        <option value="Critical">Critical</option>
                    </select>
                </div>
            </div>

            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label">Project (Optional)</label>
                    <select name="project_id" id="tmQuickProjectId" class="form-select">
                        <option value="">Independent (No Project)</option>
                        <?php foreach ($tmProjRows as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= esc($p['project_code'] . ' — ' . $p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label">Milestone (Optional)</label>
                    <select name="milestone_id" id="tmQuickMilestoneId" class="form-select">
                        <option value="">None</option>
                        <?php foreach ($tmMlsRows as $m): ?>
                            <option value="<?= (int) $m['id'] ?>" data-project="<?= (int) $m['project_id'] ?>"><?= esc($m['milestone_code'] . ' — ' . $m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label d-flex justify-content-between">
                        <span>Primary Assignee</span>
                        <button type="button" class="btn btn-link btn-xs p-0 text-decoration-none" id="tmBtnRecommendAssignee" style="font-size:11px;">Suggest Best</button>
                    </label>
                    <select name="primary_assignee_id" id="tmQuickAssigneeId" class="form-select">
                        <option value="">Unassigned</option>
                        <?php foreach ($tmEmpRows as $e): ?>
                            <option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name'] ?: $e['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label">Department</label>
                    <select name="department_id" class="form-select">
                        <option value="">All / None</option>
                        <?php foreach ($tmDeptRows as $d): ?>
                            <option value="<?= (int) $d['id'] ?>"><?= esc($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-2">
                <label class="form-label">Client (Optional — from Client Master)</label>
                <select id="tmQuickClientId" class="form-select" onchange="const ct=document.getElementById('tmQuickCrmType'), ci=document.getElementById('tmQuickCrmId'); if(this.value){ct.value='client'; ci.value=this.value;}else if(ct.value==='client'){ct.value=''; ci.value='';}">
                    <option value="">-- No Client Linked --</option>
                    <?php foreach ($tmClientRows as $cl): ?>
                        <option value="<?= (int) $cl['id'] ?>"><?= esc($cl['client_code'] . ' — ' . $cl['company_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="tmRecommendBox" class="alert alert-light border p-2 mb-2 d-none" style="font-size:11px;"></div>

            <div class="row g-2 mb-2">
                <div class="col-4">
                    <label class="form-label">Start Date</label>
                    <input type="date" name="planned_start_date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-4">
                    <label class="form-label">Due Date</label>
                    <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+2 days')) ?>">
                </div>
                <div class="col-4">
                    <label class="form-label">Est. Hours</label>
                    <input type="number" step="0.5" min="0" name="estimated_hours" class="form-control" value="2">
                </div>
            </div>

            <div class="row g-2 mb-2">
                <div class="col-7">
                    <label class="form-label">Schedule Future Activation (Optional)</label>
                    <input type="datetime-local" name="scheduled_publish_at" class="form-control">
                </div>
                <div class="col-5 d-flex align-items-end pb-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="tmQuickApproval" name="approval_required">
                        <label class="form-check-label" for="tmQuickApproval" style="font-size:12px;">Require Approval</label>
                    </div>
                </div>
            </div>

            <div class="mb-2">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-control" rows="3" placeholder="Acceptance criteria, instructions, or notes..."></textarea>
            </div>

            <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-3">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="offcanvas">Cancel</button>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-outline-primary btn-sm" data-mode="another">Save &amp; Another</button>
                    <button type="submit" class="btn btn-primary btn-sm" data-mode="save">Save Task</button>
                </div>
            </div>
        </form>
    </div>
</div>
