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
                <thead><tr><th>No</th><th>Election ID</th><th>Election Name</th><th>Academic Year</th><th>Starts</th><th>Ends</th><th>Status</th><th>Total Candidates</th><th>Total Votes</th><th class="no-print">Action</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Extend Time -->
<div class="modal fade" id="extendModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title"><i class="bi bi-stopwatch"></i> Extend Voting Time</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div id="extendAlert"></div>
                <p class="mb-1 fw-semibold" id="x_name"></p>
                <p class="small text-muted mb-3">Closes now: <strong id="x_end"></strong></p>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" class="btn btn-outline-primary" onclick="extendBy(15)">+15 min</button>
                    <button type="button" class="btn btn-outline-primary" onclick="extendBy(30)">+30 min</button>
                    <button type="button" class="btn btn-outline-primary" onclick="extendBy(60)">+1 hour</button>
                    <button type="button" class="btn btn-outline-primary" onclick="extendBy(120)">+2 hours</button>
                </div>
                <div class="fw-semibold small mb-1">Or choose the new end</div>
                <div class="row g-2">
                    <div class="col-7"><input type="date" id="x_date" class="form-control" min="<?= e($today) ?>" max="<?= e($maxDate) ?>"></div>
                    <div class="col-5"><input type="time" id="x_time" class="form-control"></div>
                </div>
                <div class="form-text">If voting already closed, it opens again until the new time. Every change is written to the activity log.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-primary" onclick="extendTo()"><i class="bi bi-check2"></i> Set New End</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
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
                        <div class="col-7 mb-3"><label class="form-label">Start Date</label><input type="date" name="start_date" id="e_start" class="form-control" required min="<?= e($today) ?>" max="<?= e($maxDate) ?>" oninput="startChanged()"></div>
                        <div class="col-5 mb-3"><label class="form-label">Start Time</label><input type="time" name="start_time" id="e_stime" class="form-control" required value="08:00" oninput="dateChanged()"></div>
                        <div class="col-7 mb-3"><label class="form-label">End Date</label><input type="date" name="end_date" id="e_end" class="form-control" required min="<?= e($today) ?>" max="<?= e($maxDate) ?>" oninput="dateChanged()"></div>
                        <div class="col-5 mb-3"><label class="form-label">End Time</label><input type="time" name="end_time" id="e_etime" class="form-control" required value="16:00" oninput="dateChanged()"></div>
                    </div>
                    <div class="small text-muted mb-2" id="windowInfo"></div>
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
                    <div class="text-muted small mb-2"><i class="bi bi-calendar-check"></i> From now until <strong><?= e(date('d F Y', strtotime($maxDate))) ?></strong>. A one-day election uses the same date with a later end time. Times are Somalia time.</div>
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
const MSG_PAST = "Past dates and times are not allowed. Please choose a time from now on.";
const MSG_FAR = "Election dates cannot be scheduled too far in the future.";
const MSG_END = "The end (date and time) must be after the start.";
// Server clock (Somalia time) at page load, so the check does not depend on the computer clock.
const SERVER_NOW = ' . json_encode(date('Y-m-d\TH:i')) . ', LOADED = Date.now();
const nowStr = () => { const d = new Date(new Date(SERVER_NOW + ":00Z").getTime() + (Date.now() - LOADED)); return d.toISOString().slice(0, 16); };
const at = (d, t) => d && t ? d + "T" + t.slice(0, 5) : "";
const hhmm = t => (t || "").slice(0, 5);

function dateError() {
    const s = document.getElementById("e_start").value, e = document.getElementById("e_end").value;
    const sa = at(s, document.getElementById("e_stime").value), ea = at(e, document.getElementById("e_etime").value), now = nowStr();
    if (sa && sa < now && sa !== origStart) return MSG_PAST;
    if (ea && ea < now && ea !== origEnd) return MSG_PAST;
    if ((s && s > MAX_DATE) || (e && e > MAX_DATE)) return MSG_FAR;
    if (sa && ea && ea <= sa) return MSG_END;
    return "";
}

// A new start date moves an empty or earlier end date to the same day (one-day election).
function startChanged() {
    const s = document.getElementById("e_start"), e = document.getElementById("e_end");
    if (s.value && (!e.value || e.value < s.value)) e.value = s.value;
    dateChanged();
}

function dateChanged() {
    const s = document.getElementById("e_start"), e = document.getElementById("e_end");
    s.min = origStart && origStart.slice(0, 10) < TODAY ? origStart.slice(0, 10) : TODAY; s.max = MAX_DATE;
    e.min = s.value || TODAY; e.max = MAX_DATE;
    updateYear();
    const msg = dateError();
    document.getElementById("e_etime").setCustomValidity(msg === MSG_END ? msg : "");
    s.setCustomValidity(msg && msg !== MSG_END ? msg : "");
    document.getElementById("dateHint").textContent = msg;
    const st = document.getElementById("e_stime").value, et = document.getElementById("e_etime").value;
    document.getElementById("windowInfo").innerHTML = s.value && e.value && st && et && !msg
        ? `<i class="bi bi-clock"></i> Voting is open ${s.value === e.value ? "on <strong>" + fmtDate(s.value) + "</strong> from <strong>" + st + "</strong> to <strong>" + et + "</strong> (one day)" : "from <strong>" + fmtDate(s.value) + " " + st + "</strong> to <strong>" + fmtDate(e.value) + " " + et + "</strong>"}.` : "";
}

// ---- Extend Time ----
let extendId = null;
function openExtend(id) {
    const r = rowById(id); extendId = id;
    document.getElementById("extendAlert").innerHTML = "";
    document.getElementById("x_name").textContent = r.election_name;
    document.getElementById("x_end").textContent = fmtDate(r.end_date) + " " + hhmm(r.end_time) + (r.status === "Closed" ? " (closed)" : "");
    document.getElementById("x_date").value = r.end_date > TODAY ? r.end_date : TODAY;
    document.getElementById("x_time").value = "";
    bootstrap.Modal.getOrCreateInstance(document.getElementById("extendModal")).show();
}
async function sendExtend(fields) {
    const fd = new FormData(); fd.append("action", "extend"); fd.append("id", extendId);
    Object.entries(fields).forEach(([k, v]) => fd.append(k, v));
    const res = await SJS.api(SJS.baseUrl + "/api/elections.php", { method: "POST", body: fd });
    if (!res.success) { document.getElementById("extendAlert").innerHTML = `<div class="alert alert-danger py-2">${esc(res.message)}</div>`; return; }
    bootstrap.Modal.getInstance(document.getElementById("extendModal")).hide();
    SJS.toast(res.message, "success");
    electionsTable.ajax.reload(null, false);
}
const extendBy = m => sendExtend({ minutes: m });
function extendTo() {
    const d = document.getElementById("x_date").value, t = document.getElementById("x_time").value;
    if (!d || !t) { document.getElementById("extendAlert").innerHTML = `<div class="alert alert-warning py-2">Choose the new end date and time, or use a + button.</div>`; return; }
    sendExtend({ end_date: d, end_time: t });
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
    document.getElementById("e_stime").value = "08:00";
    document.getElementById("e_etime").value = "16:00";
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
    document.getElementById("e_stime").value = hhmm(r.start_time);
    document.getElementById("e_etime").value = hhmm(r.end_time);
    document.getElementById("e_status").value = r.status;
    origStart = at(r.start_date, r.start_time); origEnd = at(r.end_date, r.end_time);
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
            { data: "start_date", render: (d, t, r) => t === "display" ? fmtDate(d) + `<br><small class="text-muted"><i class="bi bi-clock"></i> ${hhmm(r.start_time)}</small>` : d + " " + r.start_time },
            { data: "end_date", render: (d, t, r) => t === "display" ? fmtDate(d) + `<br><small class="text-muted"><i class="bi bi-clock"></i> ${hhmm(r.end_time)}</small>` : d + " " + r.end_time },
            { data: "status", render: s => `<span class="badge bg-${statusColor[s] || "secondary"}">${s}</span>` },
            { data: "candidate_count" },
            { data: "vote_count" },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, row) =>
                (["Scheduled", "Active"].includes(row.status)
                    ? `<button class="btn btn-sm btn-warning" onclick="changeStatus(${row.id}, &quot;Closed&quot;)"><i class="bi bi-lock"></i> Close</button> `
                    : (["Draft", "Closed", "Cancelled"].includes(row.status) ? `<button class="btn btn-sm btn-success" onclick="changeStatus(${row.id}, &quot;Active&quot;)"><i class="bi bi-play-circle"></i> Activate</button> ` : "")) +
                (["Scheduled", "Active", "Closed"].includes(row.status) ? `<button class="btn btn-sm btn-outline-success" onclick="openExtend(${row.id})" title="Extend voting time"><i class="bi bi-stopwatch"></i> Extend</button> ` : "") +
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
