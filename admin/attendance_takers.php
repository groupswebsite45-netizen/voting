<?php
/** Attendance Takers: students on the Election Committee who take attendance. */
require_once __DIR__ . '/../config/config.php';
requireStaff();

$faculties = getFaculties($pdo);
$batches = $pdo->query("SELECT id, class_id, code, name FROM batches ORDER BY batch_number")->fetchAll();

$pageTitle = 'Attendance Takers';
$activeMenu = 'attendance_takers';
require_once __DIR__ . '/../includes/layout_start.php';
?>
<style>
/* Faculty pill picker. */
.class-picker { border: 1px solid var(--sjs-border); border-radius: 12px; padding: .5rem .75rem; background: var(--sjs-gray-bg); }
.cp-row { display: flex; align-items: center; gap: .75rem; padding: .4rem 0; }
.cp-row + .cp-row { border-top: 1px dashed var(--sjs-border); }
.cp-class { width: 200px; font-size: .85rem; font-weight: 600; flex-shrink: 0; }
.cp-streams { display: flex; flex-wrap: wrap; gap: .35rem; }
.cp-pill { position: relative; margin: 0; }
.cp-pill input { position: absolute; opacity: 0; pointer-events: none; }
.cp-pill span { display: inline-flex; align-items: center; height: 30px; padding: 0 .7rem; border: 1px solid var(--sjs-border); border-radius: 8px; background: var(--sjs-surface); font-weight: 600; font-size: .82rem; cursor: pointer; transition: all .15s ease; }
.cp-pill:hover span { border-color: var(--sjs-green); }
.cp-pill input:checked + span { background: var(--sjs-green); border-color: var(--sjs-green); color: #fff; }
.cp-pill input:focus-visible + span { box-shadow: 0 0 0 .2rem rgba(30, 126, 52, .25); }
@media (max-width: 575.98px) { .cp-row { flex-direction: column; align-items: flex-start; } .cp-class { width: auto; } }
</style>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="text-muted small"><i class="bi bi-info-circle"></i> Attendance Takers are <strong>students</strong> on the Election Committee. Enter a Student ID: the name, faculty and batch appear automatically. They log in with their own Student ID and password, and can never mark their own attendance.</div>
        <button class="btn btn-primary btn-sm" onclick="openTaker()"><i class="bi bi-person-plus"></i> Add Attendance Taker</button>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100" id="takersTable">
                <thead><tr><th>#</th><th>Code</th><th>Student ID</th><th>Name</th><th>Faculty</th><th>Telephone</th><th>Batch</th><th>Takes attendance for</th><th>Batches</th><th>Status</th><th class="no-print">Action</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="takerModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <form id="takerForm" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="takerTitle">Add Attendance Taker</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div id="takerAlert"></div>
            <input type="hidden" name="id" id="tk_id">
            <div class="mb-3" id="tk_findWrap">
                <label class="form-label">Student ID</label>
                <div class="input-group">
                    <input name="student_id" id="tk_student" class="form-control text-uppercase" maxlength="30" placeholder="e.g. SNU2026002" required>
                    <button type="button" class="btn btn-outline-primary" onclick="lookup()"><i class="bi bi-search"></i> Find</button>
                </div>
                <div class="form-text">Type the Student ID (or Voter ID) and press Find or Enter.</div>
            </div>
            <div id="tk_card" class="d-none border rounded-3 p-3 mb-3 bg-light">
                <div class="d-flex gap-3 align-items-center">
                    <div>
                        <div class="fw-bold fs-5" id="tk_name"></div>
                        <div class="small"><span class="text-muted">Faculty:</span> <strong id="tk_faculty"></strong> &middot; <span class="text-muted">Batch:</span> <strong id="tk_batch"></strong></div>
                        <div class="small text-muted">Student ID <span id="tk_sid" class="font-monospace"></span> &middot; Voter ID <span id="tk_vid" class="font-monospace"></span></div>
                        <div class="small text-muted"><i class="bi bi-phone"></i> <span id="tk_phone"></span></div>
                    </div>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="tk_class">Faculty (one)</label>
                <select name="class_id" id="tk_class" class="form-select" required>
                    <option value="">Choose faculty</option>
                    <?php foreach ($faculties as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label d-flex justify-content-between">Batches <span class="text-muted fw-normal small" id="tk_count">All batches</span></label>
                <div class="class-picker" id="tk_batches">
                    <div class="cp-streams py-1">
                        <label class="cp-pill"><input type="checkbox" id="tk_all" checked><span>All batches</span></label>
                        <span id="tk_batchPills" style="display:contents"></span>
                    </div>
                </div>
                <div class="form-text">"All batches" = every batch of the faculty. Or choose one or more batches: they take attendance only for those students.</div>
            </div>
            <div class="mb-1"><label class="form-label">Status</label><select name="status" id="tk_status" class="form-select"><option>Active</option><option>Inactive</option></select></div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary" id="tk_save">Save</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
    </form>
</div></div></div>

<?php
$extraScripts = '<script>
const CAN_MANAGE = ' . (canManage() ? 'true' : 'false') . ';
const API = SJS.baseUrl + "/api/attendance_takers.php";
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };
const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
let table, rows = [], found = null;

const BATCHES = ' . json_encode($batches) . ';
const classSel = document.getElementById("tk_class"), allBox = document.getElementById("tk_all");
const boxes = () => [...document.querySelectorAll("#tk_batchPills input[type=checkbox]")];
function countPairs() {
    const n = boxes().filter(b => b.checked).length;
    if (!n) allBox.checked = true;
    document.getElementById("tk_count").textContent = allBox.checked ? "All batches" : n + " batch" + (n > 1 ? "es" : "") + " selected";
}
// Batch pills of the chosen faculty; checked = the given batch ids (none = all batches).
function fillBatches(checked) {
    const list = BATCHES.filter(b => String(b.class_id) === classSel.value);
    document.getElementById("tk_batchPills").innerHTML = list.map(b => `<label class="cp-pill"><input type="checkbox" name="batches[]" value="${b.id}"${checked.includes(String(b.id)) ? " checked" : ""}><span>${esc(b.code)} - ${esc(b.name)}</span></label>`).join("")
        || (classSel.value ? `<span class="text-muted small align-self-center">This faculty has no batches.</span>` : `<span class="text-muted small align-self-center">Choose the faculty first.</span>`);
    allBox.checked = !checked.length;
    countPairs();
}
classSel.addEventListener("change", () => fillBatches([]));
allBox.addEventListener("change", () => { if (allBox.checked) boxes().forEach(b => b.checked = false); countPairs(); });
document.getElementById("tk_batchPills").addEventListener("change", e => { if (e.target.checked) allBox.checked = false; countPairs(); });

function showStudent(s) {
    document.getElementById("tk_card").classList.toggle("d-none", !s);
    if (!s) return;
    document.getElementById("tk_name").textContent = s.name;
    document.getElementById("tk_faculty").textContent = s.faculty;
    document.getElementById("tk_batch").textContent = s.batch || "No batch";
    document.getElementById("tk_sid").textContent = s.student_id;
    document.getElementById("tk_vid").textContent = s.voter_id;
    document.getElementById("tk_phone").textContent = s.phone || "not set";
}
async function lookup() {
    const code = document.getElementById("tk_student").value.trim();
    const alertBox = document.getElementById("takerAlert");
    alertBox.innerHTML = ""; found = null; showStudent(null);
    if (!code) return;
    const r = await SJS.api(API + "?action=lookup&student_id=" + encodeURIComponent(code));
    if (!r.success) { alertBox.innerHTML = `<div class="alert alert-danger py-2">${esc(r.message)}</div>`; return; }
    const s = r.student;
    if (s.already) { alertBox.innerHTML = `<div class="alert alert-warning py-2">${esc(s.name)} is already an Attendance Taker.</div>`; }
    else if (s.status !== "Active") { alertBox.innerHTML = `<div class="alert alert-warning py-2">${esc(s.name)} is inactive and cannot be an Attendance Taker.</div>`; }
    found = s;
    showStudent(s);
    classSel.value = s.own_faculty; fillBatches([]);
}
document.getElementById("tk_student").addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); lookup(); } });
document.getElementById("tk_student").addEventListener("blur", () => { if (!document.getElementById("tk_id").value) lookup(); });

function openTaker(id) {
    const t = rows.find(x => String(x.id) === String(id));
    document.getElementById("takerForm").reset();
    document.getElementById("takerAlert").innerHTML = "";
    document.getElementById("tk_id").value = t ? t.id : "";
    document.getElementById("takerTitle").textContent = t ? "Edit Attendance Taker" : "Add Attendance Taker";
    const input = document.getElementById("tk_student");
    input.value = t ? t.student_id : ""; input.readOnly = !!t;
    found = null;
    showStudent(t ? { name: t.student_name, phone: t.phone ? SJS.fmtPhone(t.phone) : "not set", faculty: t.faculty, batch: t.batch_label, student_id: t.student_id, voter_id: t.voter_id } : null);
    classSel.value = t && t.scope ? t.scope.class_id : "";
    fillBatches(t && t.scope ? t.scope.batches.map(b => b.id) : []);
    document.getElementById("tk_status").value = t ? t.status : "Active";
    modal("takerModal").show();
}
async function act(action, id, msg) {
    const go = async () => {
        const fd = new FormData(); fd.append("action", action); fd.append("id", id);
        const r = await SJS.api(API, { method: "POST", body: fd });
        SJS.toast(r.message, r.success ? "success" : "error");
        if (r.success) table.ajax.reload(null, false);
    };
    msg ? SJS.confirmAction(msg, go) : go();
}
$(function () {
    table = $("#takersTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: API + "?action=list", dataSrc: j => (rows = j.data || []) },
        order: [], responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, m) => m.row + m.settings._iDisplayStart + 1 },
            { data: "taker_code", render: d => `<span class="badge text-bg-light border font-monospace">${esc(d)}</span>` },
            { data: "student_id", render: d => `<code>${esc(d)}</code>` },
            { data: "student_name", render: d => `<strong>${esc(d)}</strong>` },
            { data: "faculty", render: d => esc(d) },
            { data: "phone", render: d => d ? SJS.fmtPhone(d) : `<span class="text-warning small">No phone</span>` },
            { data: "batch_label", render: d => esc(d || "No batch") },
            { data: "scope", render: s => s ? esc(s.faculty) : `<span class="text-danger small">Not set</span>` },
            { data: "scope", render: (s, t) => !s ? "" : (!s.batches.length ? (t === "display" ? `<span class="badge bg-success-subtle text-success-emphasis border">All batches</span>` : "All batches")
                : (t === "display" ? s.batches.map(b => `<span class="badge text-bg-light border me-1 mb-1">${esc(b.label)}</span>`).join("") : s.batches.map(b => b.label).join(", "))) },
            { data: "status", render: (s, t, r) => `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` + (r.student_status !== "Active" ? ` <span class="badge bg-danger" title="The student record is inactive">Student inactive</span>` : "") },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, r) =>
                `<button class="btn btn-sm btn-outline-primary" onclick="openTaker(${r.id})" title="Edit"><i class="bi bi-pencil-square"></i></button> ` +
                `<button class="btn btn-sm btn-outline-secondary" onclick="act(\'toggle\', ${r.id})" title="${r.status === "Active" ? "Deactivate" : "Activate"}"><i class="bi bi-toggle-${r.status === "Active" ? "on" : "off"}"></i></button> ` +
                (`<button class="btn btn-sm btn-outline-danger" onclick="act(\'delete\', ${r.id}, \'Remove this Attendance Taker? They stay a normal student.\')" title="Remove"><i class="bi bi-trash"></i></button>`) },
        ],
    }));
    document.getElementById("takerForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const id = document.getElementById("tk_id").value;
        const fd = new FormData(this); fd.append("action", id ? "update" : "create");
        const r = await SJS.api(API, { method: "POST", body: fd });
        if (r.success) { modal("takerModal").hide(); SJS.toast(r.message, "success"); table.ajax.reload(null, false); }
        else document.getElementById("takerAlert").innerHTML = `<div class="alert alert-danger py-2">${esc(r.message)}</div>`;
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
