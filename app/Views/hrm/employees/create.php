<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Add Employee (8-Step Onboarding Wizard)</h1>
        <p class="glx-page-subtitle">Transactional registration covering personal, employment, shift, leave, compensation, CRM access &amp; review</p>
    </div>
    <a href="/hr/employees" class="btn btn-outline-secondary btn-sm">Back to Directory</a>
</div>

<div class="glx-card">
    <div class="glx-card-header py-2 px-3 d-flex flex-wrap gap-1" id="hrWizardSteps">
        <?php foreach (['1. Personal', '2. Employment', '3. Attendance', '4. Leave', '5. Salary & Bank', '6. Documents', '7. CRM Access', '8. Review & Submit'] as $i => $lbl): ?>
            <button type="button" class="btn btn-xs <?= $i === 0 ? 'btn-primary' : 'btn-outline-secondary' ?> hr-step-pill" onclick="hrGoStep(<?= $i + 1 ?>)"><?= esc($lbl) ?></button>
        <?php endforeach; ?>
    </div>

    <form id="hrEmpWizardForm" class="glx-card-body p-3">
        <!-- Step 1: Personal -->
        <div class="hr-step-pane" data-step="1">
            <h3 class="glx-section-title mb-2">Step 1 — Personal Information</h3>
            <div class="row g-2 mb-2">
                <div class="col-md-3"><label class="form-label">First Name <span class="text-danger">*</span></label><input type="text" name="first_name" class="form-control" required></div>
                <div class="col-md-3"><label class="form-label">Last Name</label><input type="text" name="last_name" class="form-control"></div>
                <div class="col-md-3"><label class="form-label">Phone Number <span class="text-danger">*</span></label><input type="text" name="phone_number" class="form-control" required></div>
                <div class="col-md-3"><label class="form-label">Date of Birth</label><input type="date" name="dob" class="form-control"></div>
            </div>
            <div class="row g-2">
                <div class="col-md-3"><label class="form-label">Personal Email</label><input type="email" name="personal_email" class="form-control"></div>
                <div class="col-md-3"><label class="form-label">Gender</label><select name="gender" class="form-select"><option value="">Select</option><option>Male</option><option>Female</option><option>Other</option></select></div>
                <div class="col-md-3"><label class="form-label">Emergency Contact Name</label><input type="text" name="emergency_contact_name" class="form-control"></div>
                <div class="col-md-3"><label class="form-label">Emergency Contact Phone</label><input type="text" name="emergency_contact_phone" class="form-control"></div>
                <div class="col-12"><label class="form-label">Address</label><input type="text" name="address" class="form-control"></div>
            </div>
        </div>

        <!-- Step 2: Employment -->
        <div class="hr-step-pane d-none" data-step="2">
            <h3 class="glx-section-title mb-2">Step 2 — Employment Information</h3>
            <div class="row g-2 mb-2">
                <div class="col-md-3"><label class="form-label">Official Email</label><input type="email" name="official_email" class="form-control"></div>
                <div class="col-md-3"><label class="form-label">Company</label><select name="company_id" class="form-select"><?php foreach ($companies as $c): ?><option value="<?= (int) $c['id'] ?>"><?= esc($c['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Branch</label><select name="branch_id" class="form-select"><option value="">Select</option><?php foreach ($branches as $b): ?><option value="<?= (int) $b['id'] ?>"><?= esc($b['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Department</label><select name="department_id" class="form-select"><option value="">Select</option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= esc($d['name']) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="row g-2">
                <div class="col-md-3"><label class="form-label">Designation</label><select name="designation_id" class="form-select"><option value="">Select</option><?php foreach ($designations as $g): ?><option value="<?= (int) $g['id'] ?>"><?= esc($g['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Employment Type</label><select name="employment_type_id" class="form-select"><?php foreach ($employmentTypes as $et): ?><option value="<?= (int) $et['id'] ?>"><?= esc($et['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Reporting Manager</label><select name="reporting_manager_id" class="form-select"><option value="">None</option><?php foreach ($employees as $em): ?><option value="<?= (int) $em['id'] ?>"><?= esc($em['employee_code'] . ' — ' . $em['full_name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Date of Joining</label><input type="date" name="date_of_joining" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                <div class="col-md-3"><label class="form-label">Probation (Months)</label><input type="number" name="probation_months" class="form-control" value="6"></div>
                <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="Active">Active</option><option value="Probation">Probation</option><option value="Onboarding">Onboarding</option><option value="Draft">Draft</option></select></div>
                <div class="col-md-3"><label class="form-label">Work Location</label><input type="text" name="work_location" class="form-control" value="Chennai HQ"></div>
                <div class="col-md-3"><label class="form-label">Onboarding Blueprint</label><select name="onboarding_template_id" class="form-select"><option value="">Optional</option><?php foreach ($onboardingTemplates as $ot): ?><option value="<?= (int) $ot['id'] ?>"><?= esc($ot['name']) ?></option><?php endforeach; ?></select></div>
            </div>
        </div>

        <!-- Step 3: Attendance -->
        <div class="hr-step-pane d-none" data-step="3">
            <h3 class="glx-section-title mb-2">Step 3 — Attendance Configuration</h3>
            <div class="row g-2">
                <div class="col-md-3"><label class="form-label">Assigned Shift</label><select name="shift_id" class="form-select"><?php foreach ($shifts as $s): ?><option value="<?= (int) $s['id'] ?>"><?= esc($s['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Weekly Off Policy</label><select name="weekly_off_policy_id" class="form-select"><?php foreach ($weeklyOffs as $w): ?><option value="<?= (int) $w['id'] ?>"><?= esc($w['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Attendance Policy</label><select name="attendance_policy_id" class="form-select"><?php foreach ($attendancePolicies as $ap): ?><option value="<?= (int) $ap['id'] ?>"><?= esc($ap['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Work Mode</label><select name="work_mode" class="form-select"><option>Office</option><option>Hybrid</option><option>Remote</option></select></div>
            </div>
        </div>

        <!-- Step 4: Leave -->
        <div class="hr-step-pane d-none" data-step="4">
            <h3 class="glx-section-title mb-2">Step 4 — Leave &amp; Holiday Configuration</h3>
            <div class="row g-2">
                <div class="col-md-4"><label class="form-label">Holiday Group</label><select name="holiday_group_id" class="form-select"><?php foreach ($holidayGroups as $hg): ?><option value="<?= (int) $hg['id'] ?>"><?= esc($hg['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-8 d-flex align-items-end"><div class="alert alert-light border py-1 px-3 mb-0 w-100" style="font-size:12px;">Initial annual leave balances will be automatically prorated from Date of Joining using active Leave Types.</div></div>
            </div>
        </div>

        <!-- Step 5: Salary & Bank -->
        <div class="hr-step-pane d-none" data-step="5">
            <h3 class="glx-section-title mb-2">Step 5 — Salary &amp; Bank Details</h3>
            <div class="row g-2 mb-2">
                <div class="col-md-4"><label class="form-label">Salary Template</label><select name="salary_template_id" class="form-select"><option value="">Assign later</option><?php foreach ($salaryTemplates as $st): ?><option value="<?= (int) $st['id'] ?>"><?= esc($st['name'] . ' (Gross ₹' . number_format((float) $st['monthly_gross']) . ')') ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label">Account Holder Name</label><input type="text" name="bank_holder_name" class="form-control"></div>
                <div class="col-md-4"><label class="form-label">Bank Name</label><input type="text" name="bank_name" class="form-control"></div>
            </div>
            <div class="row g-2">
                <div class="col-md-3"><label class="form-label">Bank Account Number</label><input type="text" name="bank_account_number" class="form-control"></div>
                <div class="col-md-3"><label class="form-label">IFSC Code</label><input type="text" name="bank_ifsc" class="form-control"></div>
                <div class="col-md-3"><label class="form-label">PAN (Stored Masked)</label><input type="text" name="pan_number" class="form-control"></div>
                <div class="col-md-3"><label class="form-label">UAN / PF ID</label><input type="text" name="uan_number" class="form-control"></div>
            </div>
        </div>

        <!-- Step 6: Documents -->
        <div class="hr-step-pane d-none" data-step="6">
            <h3 class="glx-section-title mb-2">Step 6 — Document Checklist</h3>
            <p class="glx-helper-text">Documents (ID Proof, Educational, Experience, Offer &amp; Appointment Letters) can be securely uploaded immediately after creation inside Employee Profile &rarr; Documents.</p>
        </div>

        <!-- Step 7: CRM Access -->
        <div class="hr-step-pane d-none" data-step="7">
            <h3 class="glx-section-title mb-2">Step 7 — CRM User Account Link / Provisioning</h3>
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label">Link Existing CRM User</label>
                    <select name="user_id" class="form-select">
                        <option value="">Create New / None</option>
                        <?php foreach ($crmUsers as $cu): ?><option value="<?= (int) $cu['id'] ?>"><?= esc(($cu['full_name'] ?: $cu['username']) . ' (' . $cu['username'] . ')') ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 d-flex align-items-end pb-1">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="create_crm_user" value="1" id="hrCreateCrmUser"><label class="form-check-label" for="hrCreateCrmUser" style="font-size:12.5px;">Provision new CRM account using Official Email</label></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">CRM / HR Role</label>
                    <select name="crm_role" class="form-select">
                        <option value="employee">Employee</option>
                        <option value="reporting_manager">Reporting Manager</option>
                        <option value="hr_executive">HR Executive</option>
                        <option value="hr_admin">HR Admin</option>
                        <option value="finance_manager">Finance Manager</option>
                        <option value="sales_executive">Sales Executive</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Step 8: Review -->
        <div class="hr-step-pane d-none" data-step="8">
            <h3 class="glx-section-title mb-2">Step 8 — Final Review &amp; Transactional Save</h3>
            <div id="hrWizardSummary" class="p-3 border rounded bg-light-subtle mb-2" style="font-size:12.5px;"></div>
        </div>

        <div class="d-flex justify-content-between pt-3 border-top mt-3">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="hrPrevBtn" onclick="hrStepNav(-1)" disabled>Previous</button>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-primary btn-sm" id="hrNextBtn" onclick="hrStepNav(1)">Next Step</button>
                <button type="submit" class="btn btn-primary btn-sm d-none" id="hrSubmitBtn">Create Employee</button>
            </div>
        </div>
    </form>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
let hrCurStep = 1;
function hrGoStep(s) {
    hrCurStep = s;
    $('.hr-step-pane').addClass('d-none');
    $(`.hr-step-pane[data-step="${s}"]`).removeClass('d-none');
    $('.hr-step-pill').removeClass('btn-primary').addClass('btn-outline-secondary').eq(s - 1).removeClass('btn-outline-secondary').addClass('btn-primary');
    $('#hrPrevBtn').prop('disabled', s === 1);
    $('#hrNextBtn').toggleClass('d-none', s === 8);
    $('#hrSubmitBtn').toggleClass('d-none', s !== 8);
    if (s === 8) {
        const fd = Object.fromEntries(new FormData(document.getElementById('hrEmpWizardForm')).entries());
        $('#hrWizardSummary').html(`
            <strong>Name:</strong> ${Glopixcel.escapeHtml(fd.first_name + ' ' + (fd.last_name || ''))} &middot;
            <strong>Phone:</strong> ${Glopixcel.escapeHtml(fd.phone_number)} &middot;
            <strong>Joining:</strong> ${Glopixcel.escapeHtml(fd.date_of_joining)} &middot;
            <strong>Status:</strong> ${Glopixcel.escapeHtml(fd.status)} &middot;
            <strong>Mode:</strong> ${Glopixcel.escapeHtml(fd.work_mode)}
        `);
    }
}
function hrStepNav(delta) {
    hrGoStep(Math.max(1, Math.min(8, hrCurStep + delta)));
}
$('#hrEmpWizardForm').on('submit', async function (e) {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(this).entries());
    data.create_crm_user = $('#hrCreateCrmUser').is(':checked') ? 1 : 0;
    const res = await Glopixcel.callJson('/hr/employees', { method: 'POST', body: data });
    if (res.success) {
        Glopixcel.toast('Employee created successfully', 'success');
        window.location.href = `/hr/employees/${res.data.id}`;
    } else {
        Glopixcel.toast(res.message || 'Validation failed', 'error');
    }
});
</script>
<?= $this->endSection() ?>
