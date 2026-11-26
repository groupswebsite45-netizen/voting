<?php
/**
 * "Reset Voting Results" panel (red bar + confirmation modal + script).
 * Included at the top of Settings > General and Settings > Users. Shown ONLY to the owner admin (Najiib).
 * The real protection is server-side in api/reset_votes.php; this only hides the button from everyone else.
 */
if (!canResetVotes()) {
    return;
}
?>
<div class="card rounded-4 mb-3 border-danger">
    <div class="card-body py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <div class="fw-bold text-danger"><i class="bi bi-exclamation-octagon-fill"></i> Reset Voting Results</div>
            <div class="small text-muted">Deletes <strong>all votes</strong> of every election (results go back to zero, students can vote again). Candidates, elections and students are kept. Owner only.
                <span id="resetInfo" class="ms-1">Loading&hellip;</span></div>
        </div>
        <button type="button" class="btn btn-danger" id="btnOpenReset"><i class="bi bi-arrow-counterclockwise"></i> Reset All Voting Results</button>
    </div>
</div>

<div class="modal fade" id="resetModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-danger">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle-fill"></i> Reset all voting results?</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="resetAlert"></div>
                <ul class="small mb-3">
                    <li>All <strong id="rmVotes">0</strong> votes from <strong id="rmVoters">0</strong> students will be <strong>permanently deleted</strong>.</li>
                    <li>All vote counts and winners go back to zero, and students can vote again.</li>
                    <li>A backup file (CSV) is saved on the server automatically before deleting.</li>
                    <li><strong>This cannot be undone from the system.</strong></li>
                </ul>
                <div class="mb-3">
                    <label class="form-label">Your password</label>
                    <input type="password" id="rmPassword" class="form-control" autocomplete="current-password">
                </div>
                <div class="mb-3">
                    <label class="form-label">Type <code>RESET VOTES</code> to confirm</label>
                    <input type="text" id="rmPhrase" class="form-control" autocomplete="off" placeholder="RESET VOTES">
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="rmUnderstand">
                    <label class="form-check-label small" for="rmUnderstand">I understand that all votes will be deleted.</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="rmConfirm" disabled><i class="bi bi-trash3"></i> Delete all votes</button>
            </div>
        </div>
    </div>
</div>
<div id="resetResult"></div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const resetBtn = document.getElementById("btnOpenReset");
    if (!resetBtn) return;
    const info = document.getElementById("resetInfo");
    const modalEl = document.getElementById("resetModal");
    const pw = document.getElementById("rmPassword"), ph = document.getElementById("rmPhrase"), ck = document.getElementById("rmUnderstand"), go = document.getElementById("rmConfirm");
    const check = () => { go.disabled = !(pw.value.length > 0 && ph.value.trim() === "RESET VOTES" && ck.checked); };
    [pw, ph].forEach(el => el.addEventListener("input", check));
    ck.addEventListener("change", check);
    async function loadInfo() {
        const r = await SJS.api(SJS.baseUrl + "/api/reset_votes.php?action=info");
        if (!r.success) { info.textContent = r.message; resetBtn.disabled = true; return null; }
        info.innerHTML = "<strong>Now: " + r.votes + " votes from " + r.voters + " students.</strong>";
        resetBtn.disabled = r.votes === 0;
        return r;
    }
    loadInfo();
    resetBtn.addEventListener("click", async () => {
        const r = await loadInfo();
        if (!r || !r.votes) return;
        document.getElementById("rmVotes").textContent = r.votes;
        document.getElementById("rmVoters").textContent = r.voters;
        pw.value = ""; ph.value = ""; ck.checked = false; check();
        document.getElementById("resetAlert").innerHTML = "";
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
    go.addEventListener("click", async () => {
        go.disabled = true;
        const fd = new FormData();
        fd.append("action", "reset"); fd.append("password", pw.value); fd.append("confirm_text", ph.value.trim());
        const res = await SJS.api(SJS.baseUrl + "/api/reset_votes.php", { method: "POST", body: fd });
        if (res.success) {
            bootstrap.Modal.getInstance(modalEl).hide();
            SJS.toast(res.message, "success");
            document.getElementById("resetResult").innerHTML = '<div class="alert alert-success py-2">' + res.message + '</div>';
            loadInfo();
        } else {
            document.getElementById("resetAlert").innerHTML = '<div class="alert alert-danger py-2">' + res.message + '</div>';
            pw.value = ""; check();
        }
    });
});
</script>
