<?php
require_once __DIR__ . '/../config/config.php';
requireStaff();

$today = date('Y-m-d');
$maxDate = electionMaxDate();
$pageTitle = 'Elections';
$activeMenu = 'elections';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="text-muted small d-flex flex-wrap gap-3">
            <span>🟢 <strong>Active</strong> &ndash; voting is open for eligible students</span>
            <span>🟡 <strong>Scheduled</strong> &ndash; planned, not started yet</span>
            <span>⚪ <strong>Draft</strong> &ndash; still being prepared</span>
            <span>🔴 <strong>Closed</strong> &ndash; finished, no new votes</span>
            <span>⛔ <strong>Cancelled</strong> &ndash; stopped</span>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#electionModal" onclick="resetElectionForm()"><i class="bi bi-plus-circle"></i> Create Election</button>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100 elections-table" id="electionsTable">
                <thead><tr><th>No</th><th>Election ID</th><th>Election Name</th><th>Academic Year</th><th>Start Date</th><th>End Date</th><th>Status</th><th>Total Candidates</th><th>Total Votes</th><th class="no-print">Action</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create / Edit -->
<div class="modal fade" id="electionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="electionForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="electionModalTitle">Create Election</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="electionFormAlert"></div>
                    <input type="hidden" name="id" id="e_id">
                    <div class="mb-3">
                        <label class="form-label">Election ID</label>
                        <input type="text" id="e_election_id" class="form-control" readonly placeholder="Auto-generated (SNUGM-EL26####)">
                    </div>
                    <div class="mb-3"><label class="form-label">Election Name</label><input type="text" name="election_name" id="e_name" class="form-control" maxlength="150" required placeholder="Student Council Election 2026"></div>
                    <div class="mb-3"><label class="form-label">Election Description</label><textarea name="description" id="e_desc" class="form-control" rows="2" placeholder="Annual student leadership election for academic year 2026-2027."></textarea></div>
                    <div class="row g-2">
                        <div class="col-6 mb-3"><label class="form-label">Start Date</label><input type="date" name="start_date" id="e_start" class="form-control" required min="<?= e($today) ?>" max="<?= e($maxDate) ?>" oninput="dateChanged()"></div>
                        <div class="col-6 mb-3"><label class="form-label">End Date</label><input type="date" name="end_date" id="e_end" class="form-control" required min="<?= e(date('Y-m-d', strtotime($today . ' +1 day'))) ?>" max="<?= e($maxDate) ?>" oninput="dateChanged()"></div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6 mb-2"><label class="form-label">Academic Year</label><input type="text" id="e_year" class="form-control" readonly placeholder="Auto from start date"></div>
                        <div class="col-6 mb-2"><label class="form-label">Status</label><input type="text" id="e_status" class="form-control" readonly value="Draft"></div>
                    </div>
                    <div id="editExtras" class="d-none border-top pt-3 mt-2">
                        <div class="fw-semibold mb-2">Election Status</div>
                        <div id="statusActions" class="d-flex flex-wrap gap-2 mb-3"></div>
                        <div class="fw-semibold mb-1">Assigned Positions</div>
                        <div class="text-muted small mb-2">Candidates can only be registered for assigned positions.</div>
                        <div id="e_positions"></div>
                    </div>
                    <div class="text-danger small mb-1" id="dateHint"></div>
                    <div class="text-muted small mb-2"><i class="bi bi-calendar-check"></i> Dates must be from today until <strong><?= e(date('d F Y', strtotime($maxDate))) ?></strong>, and the end date must be after the start date.</div>
                    <p class="text-muted small mb-0">New elections start as <strong>Draft</strong>. Use <strong>Edit</strong> to assign positions and activate it.</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary" id="electionSubmitBtn">Save</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
const CAN_MANAGE = ' . (canManage() ? 'true' : 'false') . ';
let electionsTable;
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };
const fmtDate = iso => iso ? new Date(iso + "T00:00:00").toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" }) : "";
const statusColor = { Draft: "secondary", Scheduled: "warning", Active: "success", Closed: "danger", Cancelled: "dark" };
const rowById = id => electionsTable.rows().data().toArray().find(r => String(r.id) === String(id));

function academicYearFor(iso) {
    if (!iso) return "";
    const y = Number(iso.slice(0, 4)), m = Number(iso.slice(5, 7));
    return m >= 8 ? y + "-" + (y + 1) : (y - 1) + "-" + y;
}
function updateYear() { document.getElementById("e_year").value = academicYearFor(document.getElementById("e_start").value); }

const TODAY = ' . json_encode($today) . ';
const MAX_DATE = ' . json_encode($maxDate) . ';
let origStart = null, origEnd = null;
const addDays = (iso, n) => { const d = new Date(iso + "T00:00:00Z"); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
const MSG_PAST = "Past dates are not allowed. Please select a future date.";
const MSG_FAR = "Election dates cannot be scheduled too far in the future.";
const MSG_END = "End date must be after the start date.";

function dateError() {
    const s = document.getElementById("e_start"), e = document.getElementById("e_end");
    let msg = "";
    if (s.value && ((s.value < TODAY && s.value !== origStart))) msg = MSG_PAST;
    else if (e.value && (e.value < TODAY && e.value !== origEnd)) msg = MSG_PAST;
    else if ((s.value && s.value > MAX_DATE) || (e.value && e.value > MAX_DATE)) msg = MSG_FAR;
    else if (s.value && e.value && e.value <= s.value) msg = MSG_END;
    return msg;
}

function dateChanged() {
    const s = document.getElementById("e_start"), e = document.getElementById("e_end");
    // Picker limits: start from today (or its saved value when editing a running election), end at least one day after the start.
    s.min = origStart && origStart < TODAY ? origStart : TODAY; s.max = MAX_DATE;
    e.min = s.value ? addDays(s.value, 1) : addDays(TODAY, 1); e.max = MAX_DATE;
    updateYear();
    const msg = dateError();
    s.setCustomValidity(""); e.setCustomValidity("");
    if (msg) { (msg === MSG_END ? e : (s.value && (s.value < TODAY && s.value !== origStart || s.value > MAX_DATE) ? s : e)).setCustomValidity(msg); }
    document.getElementById("dateHint").textContent = msg;
}

function renderStatusActions(r) {
    const btn = (status, cls, icon, label) => `<button type="button" class="btn btn-sm ${cls}" onclick="changeStatus(${r.id}, &quot;${status}&quot;)"><i class="bi bi-${icon}"></i> ${label}</button>`;
    let html = "";
    if (["Draft", "Closed", "Cancelled"].includes(r.status)) html += btn("Active", "btn-success", "play-circle", "Activate Election");
    if (["Scheduled", "Active"].includes(r.status)) html += btn("Closed", "btn-warning", "lock", "Close Election");
    if (["Draft", "Scheduled", "Active", "Closed"].includes(r.status)) html += btn("Cancelled", "btn-outline-danger", "x-circle", "Cancel Election");
    document.getElementById("statusActions").innerHTML = html || `<span class="text-muted small">No status actions available.</span>`;
}

function changeStatus(id, status) {
    const label = { Active: "Activate this election? From now on its status follows the start and end dates.", Closed: "Close this election? Nobody can vote in it until it is activated again.", Cancelled: "Cancel this election? Voting will be closed.", Draft: "Reopen this election as a Draft?" }[status];
    SJS.confirmAction(label, async () => {
        const fd = new FormData(); fd.append("action", "set_status"); fd.append("id", id); fd.append("status", status);
        const res = await SJS.api(SJS.baseUrl + "/api/elections.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) {
            await electionsTable.ajax.reload(null, false).promise?.();
            setTimeout(() => { const r = rowById(id); if (r && document.getElementById("e_id").value === String(id)) { document.getElementById("e_status").value = r.status; renderStatusActions(r); } }, 400);
        }
    });
}

async function loadEditPositions(id) {
    const res = await fetch(SJS.baseUrl + "/api/elections.php?action=positions&id=" + id).then(r => r.json());
    document.getElementById("e_positions").innerHTML = res.data.map(p => `
        <label class="d-flex align-items-center gap-2 border rounded-3 p-2 mb-2 assign-row">
            <input type="checkbox" class="form-check-input mt-0" name="position_ids[]" value="${p.id}" ${Number(p.assigned) ? "checked" : ""}>
            <span class="flex-grow-1"><span class="fw-semibold">${esc(p.name)}</span><br><small class="text-muted">${esc(p.position_id)} &middot; ${p.candidate_count} candidates</small></span>
        </label>`).join("") || `<div class="text-muted small">No active positions. Create positions first.</div>`;
}

function resetElectionForm() {
    document.getElementById("editExtras").classList.add("d-none");
    document.getElementById("electionForm").reset();
    document.getElementById("e_id").value = "";
    document.getElementById("e_election_id").value = "";
    document.getElementById("e_status").value = "Draft";
    document.getElementById("e_year").value = "";
    origStart = origEnd = null;
    dateChanged();
    document.getElementById("electionModalTitle").textContent = "Create Election";
    document.getElementById("electionFormAlert").innerHTML = "";
}

function editElection(id) {
    const r = rowById(id);
    resetElectionForm();
    document.getElementById("electionModalTitle").textContent = "Edit Election";
    document.getElementById("e_id").value = r.id;
    document.getElementById("e_election_id").value = r.election_id;
    document.getElementById("e_name").value = r.election_name;
    document.getElementById("e_desc").value = r.description || "";
    document.getElementById("e_start").value = r.start_date;
    document.getElementById("e_end").value = r.end_date;
    document.getElementById("e_status").value = r.status;
    origStart = r.start_date; origEnd = r.end_date;
    dateChanged();
    document.getElementById("editExtras").classList.remove("d-none");
    renderStatusActions(r);
    loadEditPositions(r.id);
    new bootstrap.Modal(document.getElementById("electionModal")).show();
}

function deleteElection(id) {
    const r = rowById(id);
    SJS.confirmAction(`Delete the election "${r.election_name}"? Its candidates${Number(r.vote_count) ? " and its " + r.vote_count + " votes" : ""} will be permanently removed. This cannot be undone.`, async () => {
        const fd = new FormData(); fd.append("action", "delete"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/elections.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) electionsTable.ajax.reload(null, false);
    });
}

$(function () {
    electionsTable = $("#electionsTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: SJS.baseUrl + "/api/elections.php?action=list", dataSrc: "data" },
        order: [],
        responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "election_id", render: d => `<span class="badge text-bg-light border">${esc(d)}</span>` },
            { data: "election_name", render: (d, t) => t === "display" ? `<span class="name-cell" title="${esc(d).replace(/"/g, "&quot;")}">${esc(d)}</span>` : d },
            { data: "academic_year" },
            { data: "start_date", render: (d, t) => t === "display" ? fmtDate(d) : d },
            { data: "end_date", render: (d, t) => t === "display" ? fmtDate(d) : d },
            { data: "status", render: s => `<span class="badge bg-${statusColor[s] || "secondary"}">${s}</span>` },
            { data: "candidate_count" },
            { data: "vote_count" },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, row) =>
                (["Scheduled", "Active"].includes(row.status)
                    ? `<button class="btn btn-sm btn-warning" onclick="changeStatus(${row.id}, &quot;Closed&quot;)"><i class="bi bi-lock"></i> Close</button> `
                    : (["Draft", "Closed", "Cancelled"].includes(row.status) ? `<button class="btn btn-sm btn-success" onclick="changeStatus(${row.id}, &quot;Active&quot;)"><i class="bi bi-play-circle"></i> Activate</button> ` : "")) +
                `<button class="btn btn-sm btn-outline-primary" onclick="editElection(${row.id})"><i class="bi bi-pencil-square"></i> Edit</button> ` +
                `<button class="btn btn-sm btn-outline-danger" onclick="deleteElection(${row.id})"><i class="bi bi-trash"></i> Delete</button>`
            },
        ],
    }));

    document.getElementById("electionForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        dateChanged();
        const msg = dateError();
        if (msg) { document.getElementById("electionFormAlert").innerHTML = `<div class="alert alert-danger py-2">${msg}</div>`; this.reportValidity(); return; }
        const id = document.getElementById("e_id").value;
        const fd = new FormData(this);
        fd.append("action", id ? "update" : "create");
        let res = await SJS.api(SJS.baseUrl + "/api/elections.php", { method: "POST", body: fd });
        if (res.success && id) {
            const pf = new FormData(); pf.append("action", "assign_positions"); pf.append("id", id);
            document.querySelectorAll("#e_positions input[type=checkbox]:checked").forEach(c => pf.append("position_ids[]", c.value));
            const pr = await SJS.api(SJS.baseUrl + "/api/elections.php", { method: "POST", body: pf });
            if (!pr.success) res = pr;
        }
        if (res.success) {
            bootstrap.Modal.getInstance(document.getElementById("electionModal")).hide();
            SJS.toast(res.message, "success");
            electionsTable.ajax.reload(null, false);
        } else {
            document.getElementById("electionFormAlert").innerHTML = `<div class="alert alert-danger py-2">${res.message}</div>`;
        }
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
