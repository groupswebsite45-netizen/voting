<?php
require_once __DIR__ . '/../config/config.php';
requireAttendanceAccess();

$faculties = getAllowedFaculties($pdo);
$batches = getAttendanceBatches($pdo);
$today = date('Y-m-d');
$date = $_GET['date'] ?? $today;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $today) {
    $date = $today;
}

$pageTitle = 'Take Attendance';
$activeMenu = 'attendance_take';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-md-4 col-xl-3">
                <label class="form-label">Select Faculty</label>
                <select id="at_class" class="form-select">
                    <option value="">-- Select Faculty --</option>
                    <?php foreach ($faculties as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-6 col-md-4 col-xl-3">
                <label class="form-label">Batch</label>
                <select id="at_batch" class="form-select"><option value="">All Batches</option></select>
            </div>
            <div class="col-6 col-sm-6 col-md-4 col-xl-3">
                <label class="form-label">Attendance Date</label>
                <input type="date" id="at_date" class="form-control" value="<?= e($date) ?>" max="<?= e($today) ?>">
            </div>
            <div class="col-12 col-sm-6 col-md-12 col-xl-3 d-flex align-items-end">
                <button class="btn btn-outline-primary w-100" id="btnLoad"><i class="bi bi-people"></i> Load Students</button>
            </div>
        </div>
        <div class="text-muted small mt-2"><i class="bi bi-calendar3"></i> Date: <strong id="at_dateLabel"></strong> &middot; <i class="bi bi-collection"></i> <span id="at_batchLabel">All Batches</span></div>
    </div>
</div>

<div id="attEmpty" class="empty-state card rounded-4"><i class="bi bi-clipboard-check"></i>Select a Faculty (and a Batch) to load its students.</div>

<div id="attPanel" class="d-none">
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-people"></i></div><div><div class="stat-label">Students</div><div class="stat-value" id="cntTotal">0</div></div></div></div>
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-check-circle"></i></div><div><div class="stat-label">Present</div><div class="stat-value" id="cntPresent">0</div></div></div></div>
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-x-circle"></i></div><div><div class="stat-label">Absent</div><div class="stat-value" id="cntAbsent">0</div></div></div></div>
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-question-circle"></i></div><div><div class="stat-label">Not Marked</div><div class="stat-value" id="cntNone">0</div></div></div></div>
    </div>

    <div class="card rounded-4 mb-3 no-print">
        <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-success btn-sm" onclick="markAll(&quot;Present&quot;)"><i class="bi bi-check2-all"></i> Mark All Present</button>
                <button class="btn btn-danger btn-sm" onclick="markAll(&quot;Absent&quot;)"><i class="bi bi-x-lg"></i> Mark All Absent</button>
                <span class="badge text-bg-warning align-self-center d-none" id="dirtyBadge">Unsaved changes</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-primary btn-sm" id="btnSave" onclick="saveAttendance()"><i class="bi bi-save"></i> Save Attendance</button>
            </div>
        </div>
    </div>

    <div class="card rounded-4">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle w-100 students-table" id="attTable">
                    <thead><tr><th>No</th><th>Profile</th><th>Student Name</th><th>Gender</th><th>Student ID</th><th>Batch</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>



<?php
$extraScripts = '<script>
const LIMITED = ' . (getTakerBatchIds($pdo) ? 'true' : 'false') . ';   // taker limited to some batches
const BATCHES = ' . json_encode($batches) . ';
const DEFAULT_AVATARS = { Male: SJS.baseUrl + "/img/male_profile.jpg", Female: SJS.baseUrl + "/img/Female_profile.png" };

const classSel = document.getElementById("at_class");
const dateInput = document.getElementById("at_date");
const batchSel = document.getElementById("at_batch");
// Batches of the chosen faculty.
function refreshBatches() {
    const list = BATCHES.filter(b => b.status === "Active" && String(b.class_id) === classSel.value);
    batchSel.innerHTML = (LIMITED ? "" : `<option value="">All Batches</option>`) + (classSel.value ? list.map(b => `<option value="${b.id}">${b.code} - ${b.name}</option>`).join("") + (LIMITED ? "" : `<option value="-1">No batch</option>`) : "");
    batchSel.disabled = !classSel.value;
    showBatchInfo();
}
function showBatchInfo() {
    const b = BATCHES.find(x => String(x.id) === batchSel.value);
    document.getElementById("at_batchLabel").textContent = b ? "Batch " + b.code + " - " + b.name : (batchSel.value === "-1" ? "Students without batch" : "All Batches");
}

let attTable = null;
let roster = [];
let loadedKey = "";
let dirty = false;

const fmtLong = iso => new Date(iso + "T00:00:00").toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" });
const statusOf = r => r.status || "";
const badgeFor = s => ({ Present: "success", Absent: "danger", Late: "warning", Excused: "info" }[s] || "secondary");
const selectedText = sel => sel.value ? sel.selectedOptions[0].text : "";

function updateDateLabel() { document.getElementById("at_dateLabel").textContent = dateInput.value ? fmtLong(dateInput.value) : "-"; }
function setDirty(v) { dirty = v; document.getElementById("dirtyBadge").classList.toggle("d-none", !v); }

// Auto-save: every change (one student or Mark All) is saved to the server at once, in order.
// The Save Attendance button still works as before (it saves the whole list again).
let saveQueue = Promise.resolve();
let pendingSaves = 0;
let autoSaveFailed = false;
function autoSave(records) {
    if (!records.length) return;
    const body = { class_id: Number(classSel.value), batch_id: Number(batchSel.value || 0), date: dateInput.value, records };
    pendingSaves++;
    saveQueue = saveQueue.then(async () => {
        const res = await SJS.api(SJS.baseUrl + "/api/attendance.php", { method: "POST", body }).catch(() => null);
        pendingSaves--;
        if (res && res.success) {
            if (!pendingSaves && !autoSaveFailed) setDirty(false);
        } else {
            autoSaveFailed = true;
            setDirty(true);
            SJS.toast((res && res.message ? res.message : "Could not save.") + " Press Save Attendance to try again.", "error");
        }
    });
}

function updateCounts() {
    const c = { Present: 0, Absent: 0, none: 0 };
    roster.forEach(r => { if (r.status === "Present") c.Present++; else if (r.status === "Absent") c.Absent++; else if (!r.status) c.none++; });
    document.getElementById("cntTotal").textContent = roster.length;
    document.getElementById("cntPresent").textContent = c.Present;
    document.getElementById("cntAbsent").textContent = c.Absent;
    document.getElementById("cntNone").textContent = c.none;
}

function refreshTable() {
    attTable.rows().invalidate("data").draw(false);
    updateCounts();
}

function setStatus(id, status) {
    const r = roster.find(x => x.id === id);
    if (!r || r.is_self) return;           // an Attendance Taker never marks themselves
    r.status = status;
    setDirty(true);
    refreshTable();
    autoSave([{ student_id: r.id, status }]);
}
function toggleOne(id) {
    const r = roster.find(x => x.id === id);
    setStatus(id, r.status === "Present" ? "Absent" : "Present");
}
function markAll(status) {
    if (!roster.length) return;
    roster.forEach(r => { if (!r.is_self) r.status = status; });
    setDirty(true);
    refreshTable();
    autoSave(roster.filter(r => !r.is_self).map(r => ({ student_id: r.id, status })));
    SJS.toast("All " + roster.length + " students marked " + status + " (saved automatically).", "info");
}

function buildTable() {
    if (attTable) { attTable.destroy(); document.querySelector("#attTable tbody").innerHTML = ""; }
    attTable = $("#attTable").DataTable(SJS.dataTableDefaults({
        data: roster,
        responsive: false,
        order: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "photo_url", orderable: false, searchable: false, render: (d, t, r) => `<img class="stu-photo" src="${d || DEFAULT_AVATARS[r.gender] || DEFAULT_AVATARS.Male}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">` },
            { data: "student_name" },
            { data: "gender", render: (g, t) => t === "display" ? (g === "Female" ? `<i class="bi bi-gender-female text-danger"></i> Female` : g === "Male" ? `<i class="bi bi-gender-male text-primary"></i> Male` : "-") : (g || "") },
            { data: "student_id", render: d => `<code>${d}</code>` },
            { data: "batch_label", render: (d, t, row) => t === "display" ? (row.batch_id ? `<span class="badge text-bg-light border">${d}</span>` : `<span class="text-muted small">No batch</span>`) : d },
            { data: "status", defaultContent: "", render: (d, t) => t === "display" ? `<span class="badge bg-${badgeFor(d)}">${d || "Not Marked"}</span>` : (d || "Not Marked") },
            { data: null, orderable: false, searchable: false, className: "text-nowrap", render: (d, t, row) => row.is_self
                ? `<span class="badge text-bg-light border" title="Another Attendance Taker or the Social Affairs Officer marks you">You &mdash; marked by someone else</span>`
                : row.status === "Present"
                ? `<button class="btn btn-sm btn-outline-danger" onclick="toggleOne(${row.id})"><i class="bi bi-x-circle"></i> Absent</button>`
                : `<button class="btn btn-sm btn-outline-success" onclick="toggleOne(${row.id})"><i class="bi bi-check-circle"></i> Present</button>` },
        ],
    }));
}

async function loadRoster(force) {
    updateDateLabel();
    if (!classSel.value || !dateInput.value) {
        document.getElementById("attPanel").classList.add("d-none");
        document.getElementById("attEmpty").classList.remove("d-none");
        return;
    }
    const key = [classSel.value, batchSel.value, dateInput.value].join("|");
    if (!force && key === loadedKey) return;
    if (dirty && !confirm("You have unsaved attendance changes. Load a different list and discard them?")) {
        return;
    }
    const res = await fetch(SJS.baseUrl + "/api/attendance.php?action=roster&class_id=" + classSel.value + "&batch_id=" + (batchSel.value || 0) + "&date=" + dateInput.value)
        .then(r => r.json()).catch(() => null);
    if (!res || !res.success) { SJS.toast(res ? res.message : "Could not load students.", "error"); return; }
    roster = res.data.map(r => Object.assign(r, { id: Number(r.id), status: r.status || "" }));
    loadedKey = key;
    autoSaveFailed = false;
    setDirty(false);
    document.getElementById("attEmpty").classList.add("d-none");
    document.getElementById("attPanel").classList.remove("d-none");
    buildTable();
    updateCounts();
    if (!roster.length) SJS.toast("No active students in " + selectedText(classSel) + (batchSel.value ? " - " + selectedText(batchSel) : "") + ".", "warning");
}

async function saveAttendance() {
    const records = roster.filter(r => r.status && !r.is_self).map(r => ({ student_id: r.id, status: r.status }));
    if (!records.length) { SJS.toast("Mark at least one student before saving.", "warning"); return; }
    const btn = document.getElementById("btnSave"); btn.disabled = true;
    const res = await SJS.api(SJS.baseUrl + "/api/attendance.php", {
        method: "POST",
        body: { class_id: Number(classSel.value), batch_id: Number(batchSel.value || 0), date: dateInput.value, records },
    });
    btn.disabled = false;
    if (res.success) {
        autoSaveFailed = false;
        setDirty(false);
        const left = roster.length - records.length;
        SJS.toast("Attendance saved for " + res.saved + " students." + (left ? " " + left + " not marked." : ""), "success");
    } else {
        SJS.toast(res.message, "error");
    }
}

batchSel.addEventListener("change", () => { showBatchInfo(); loadRoster(false); });
dateInput.addEventListener("change", () => loadRoster(false));
classSel.addEventListener("change", () => { refreshBatches(); loadedKey = ""; loadRoster(false); });
document.getElementById("btnLoad").addEventListener("click", () => loadRoster(true));
window.addEventListener("beforeunload", e => { if (dirty) { e.preventDefault(); e.returnValue = ""; } });
updateDateLabel();
refreshBatches();
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
