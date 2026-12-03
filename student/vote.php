<?php
require_once __DIR__ . '/../config/config.php';
requireRole('student');

$studentId = getMyStudentId($pdo);
if (!$studentId) {
    die('Your account is not linked to a student record. Please contact the Social Affairs Office.');
}

$eligibility = checkBaseEligibility($pdo, $studentId);
$election = $eligibility['election'];

$positions = [];
$allPositions = [];
$votedAt = [];
// Before the start time or after the end time the candidates stay visible, but voting is disabled.
$blocked = in_array($eligibility['window'] ?? '', ['before', 'after'], true);
if ($election) {
    $allPositions = getElectionPositionsForStudent($pdo, $election['id'], $studentId);
    $stmt = $pdo->prepare('SELECT position_id, voted_at FROM votes WHERE student_id = ? AND election_id = ?');
    $stmt->execute([$studentId, $election['id']]);
    foreach ($stmt->fetchAll() as $v) $votedAt[(int) $v['position_id']] = $v['voted_at'];
    if ($eligibility['eligible'] || $blocked) $positions = $allPositions;
}
$votedCount = count($votedAt);
$ballotTotal = count($allPositions);
// Once a student has voted for every position, Vote Now shows only their voting status.
$hasVotedAll = $election && $ballotTotal > 0 && $votedCount >= $ballotTotal;

$pageTitle = 'Vote Now';
$activeMenu = 'vote';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="text-center mb-4">
    <h4 class="fw-bold mb-0"><?= e(getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch')) ?></h4>
    <p class="text-muted">STUDENT ELECTION<?= $election ? ' &mdash; ' . e($election['election_name']) : '' ?></p>
</div>

<?php if ($election && $votedCount > 0): ?>
    <div class="card rounded-4 mb-4 border-success">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-patch-check-fill text-success"></i> Your Voting Status</h6>
                <?php if ($ballotTotal > 0 && $votedCount >= $ballotTotal): ?>
                    <span class="badge bg-success">VOTED (<?= $votedCount ?>/<?= $ballotTotal ?>)</span>
                <?php else: ?>
                    <span class="badge bg-warning text-dark">PENDING (<?= $votedCount ?>/<?= $ballotTotal ?>)</span>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead><tr><th>Election</th><th>Position</th><th>Status</th><th>Voted At</th></tr></thead>
                    <tbody>
                    <?php foreach ($allPositions as $ap): $at = $votedAt[(int) $ap['id']] ?? null; ?>
                        <tr>
                            <td><?= e($election['election_name']) ?> (<?= e($election['election_year']) ?>)</td>
                            <td class="fw-semibold"><?= e($ap['name']) ?></td>
                            <td><?= $at ? '<span class="badge bg-success">VOTED</span>' : '<span class="badge bg-danger">NOT VOTED</span>' ?></td>
                            <td><?= $at ? e(formatDateTime($at)) : '&mdash;' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($election && !$hasVotedAll): ?>
    <div class="small text-muted mb-2"><i class="bi bi-clock"></i> <?= e($election['election_name']) ?>: <?= e(formatElectionWindow($election)) ?></div>
    <?= electionCountdownHtml($election) ?>
<?php endif; ?>
<?php if (!$hasVotedAll): ?>
<?php if (!$eligibility['eligible']): ?>
    <div class="alert alert-<?= $blocked ? 'info' : 'warning' ?> text-center"><i class="bi bi-<?= $blocked ? 'calendar-x' : 'exclamation-triangle' ?>"></i> <?= e($eligibility['reason']) ?></div>
<?php endif; ?>
<?php if (!$eligibility['eligible'] && !$blocked): ?>
<?php elseif (empty($positions)): ?>
    <div class="empty-state"><i class="bi bi-person-x"></i>No candidates have been registered yet.</div>
<?php else: ?>

    <div id="voteAlert"></div>

    <style>
    .vote-table th { font-size: .85rem; white-space: nowrap; }
    .vote-table td { vertical-align: middle; }
    .vote-table tbody tr.vt-row { cursor: pointer; transition: background .2s ease; }
    .vote-table tbody tr.vt-row.selected > *, .vote-table tbody tr.vt-row.mine > * { background-color: #e8f5e9 !important; box-shadow: none !important; }
    .vote-table .vt-radio { width: 1.35rem; height: 1.35rem; cursor: pointer; accent-color: var(--sjs-green); }
    .vote-table .vt-photo { width: 62px; height: 62px; border-radius: 50%; object-fit: cover; border: 3px solid #e3e8e6; }
    .vote-table tr.selected .vt-photo, .vote-table tr.mine .vt-photo { border-color: #4ade80; }
    .vote-table .vt-name { font-weight: 700; }
    .vote-table .vt-pos { display: inline-block; padding: .25rem .8rem; border-radius: 8px; background: #d3f0dc; color: #14883c; font-weight: 800; letter-spacing: .03em; font-size: .82rem; }
    .vote-table .vt-platform { color: #4b5b52; min-width: 240px; max-width: 360px; white-space: normal; line-height: 1.5; font-size: .92rem; }
    /* Phones / small tablets: every candidate becomes a tappable card (no sideways scrolling). */
    @media (max-width: 767.98px) {
        .vote-wrap { overflow: visible !important; }
        .vote-table, .vote-table tbody { display: block; width: 100%; }
        .vote-table thead { display: none; }
        .vote-table tbody tr.vt-row { display: grid; grid-template-columns: 30px 60px minmax(0, 1fr); grid-template-areas: "radio photo name" "radio photo meta" "plat plat plat";
            gap: 2px 12px; align-items: center; padding: 12px; margin-bottom: 10px; border: 1px solid #e3e8e6; border-radius: 14px; background: #fff; }
        .vote-table tbody tr.vt-row > td { display: block; border: 0; padding: 0; background: none; }
        .vote-table tbody tr.vt-row.selected, .vote-table tbody tr.vt-row.mine { border-color: #4ade80; background: #e8f5e9; }
        .vote-table td.vt-c-radio { grid-area: radio; }
        .vote-table td.vt-c-photo { grid-area: photo; }
        .vote-table td.vt-name { grid-area: name; font-size: 1rem; line-height: 1.25; }
        .vote-table td.vt-c-meta { grid-area: meta; font-size: .8rem; color: #5b6b62; }
        .vote-table td.vt-c-id, .vote-table td.vt-c-pos { display: none !important; }
        .vote-table td.vt-platform { grid-area: plat; min-width: 0; max-width: none; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e3e8e6; font-size: .86rem; }
        .vote-table .vt-photo { width: 56px; height: 56px; }
        #btnSubmitAll { width: 100%; }
    }
    </style>

    <?php foreach ($positions as $position): ?>
    <div class="card rounded-4 mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-award text-primary"></i> <?= e($position['name']) ?></h6>
                <span class="position-status" data-position="<?= (int) $position['id'] ?>">
                    <?= $position['has_voted'] ? '<span class="badge bg-success">VOTED</span>' : '<span class="badge bg-secondary">NOT VOTED</span>' ?>
                </span>
            </div>

            <div class="table-responsive vote-wrap">
                <table class="table table-hover align-middle vote-table mb-3">
                    <thead><tr><th style="width:52px;"></th><th>Photo</th><th>Candidate Name</th><th>Student ID</th><th>Faculty</th><th>Position</th><th>Platform</th></tr></thead>
                    <tbody>
                    <?php foreach ($position['candidates'] as $c):
                        $isMine = $position['voted_candidate_id'] === (int) $c['id'];
                        $locked = $position['has_voted'] || $blocked; ?>
                        <tr class="vt-row <?= $isMine ? 'mine' : '' ?>" data-position="<?= (int) $position['id'] ?>">
                            <td class="text-center vt-c-radio">
                                <input type="radio" class="vt-radio" name="pos_<?= (int) $position['id'] ?>" value="<?= (int) $c['id'] ?>"
                                       data-candidate-name="<?= e($c['candidate_name']) ?>" data-position-name="<?= e($position['name']) ?>"
                                       <?= $isMine ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
                            </td>
                            <td class="vt-c-photo"><img src="<?= e(candidateImageUrl($c)) ?>" class="vt-photo" alt="<?= e($c['candidate_name']) ?>"></td>
                            <td class="vt-name"><?= e($c['candidate_name']) ?><?= $isMine ? ' <span class="badge bg-success ms-1">Your Vote</span>' : '' ?></td>
                            <td class="vt-c-id"><?= e($c['candidate_id']) ?></td>
                            <td class="vt-c-meta"><?= e($c['class_name']) ?></td>
                            <td class="vt-c-pos"><span class="vt-pos"><?= e(strtoupper($position['name'])) ?></span></td>
                            <td class="vt-platform"><?= e($c['platform'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($position['has_voted']): ?>
                <div class="text-success small"><i class="bi bi-check-circle-fill"></i> You have already voted for this position.</div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <?php $remaining = count(array_filter($positions, fn($p) => !$p['has_voted'])); ?>
    <div class="card rounded-4 mb-4 border-success">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <?php if ($remaining === 0): ?>
                <div class="text-success fw-semibold"><i class="bi bi-check-circle-fill"></i> You have voted in every position. Thank you!</div>
            <?php else: ?>
                <div>
                    <div class="fw-semibold">Select one candidate for each position, then submit your votes together.</div>
                    <div class="text-muted small"><span id="selCount">0</span> of <?= $remaining ?> positions selected</div>
                </div>
                <button type="button" class="btn btn-primary btn-lg px-4" id="btnSubmitAll" data-required="<?= $remaining ?>" disabled>
                    <i class="bi <?= $blocked ? 'bi-lock' : 'bi-check2-circle' ?>"></i> SUBMIT VOTE
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Vote confirmation modal -->
    <div class="modal fade" id="voteConfirmModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-question-circle text-primary"></i> Confirm Your Vote</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <strong>Hubi codadkaaga:</strong>
                    <ul class="mt-2 mb-0" id="voteConfirmList"></ul>
                    <p class="text-muted small mt-3 mb-0">Codka marka la diro dib looma beddeli karo.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="voteConfirmBtn">Confirm Vote</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success modal -->
    <div class="modal fade" id="voteSuccessModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center p-4">
                    <i class="bi bi-check-circle-fill text-success" style="font-size:3rem;"></i>
                    <h5 class="fw-bold mt-3">Your vote has been successfully recorded.</h5>
                    <p class="text-muted mb-1" id="voteSuccessElection"></p>
                    <p class="text-muted mb-3" id="voteSuccessTime"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    <?php
    $extraScripts = <<<JS
    <script>
    const confirmModalEl = document.getElementById('voteConfirmModal');
    const confirmModal = new bootstrap.Modal(confirmModalEl);
    const successModal = new bootstrap.Modal(document.getElementById('voteSuccessModal'));

    // Whole row is clickable; SUBMIT VOTE enables once every open position has a selection.
    const submitAll = document.getElementById('btnSubmitAll');
    function refreshSelection() {
        document.querySelectorAll('tr.vt-row').forEach(tr => tr.classList.toggle('selected', tr.querySelector('.vt-radio').checked && !tr.classList.contains('mine')));
        if (!submitAll) return;
        const picked = new Set([...document.querySelectorAll('.vt-radio:checked:not(:disabled)')].map(r => r.name));
        document.getElementById('selCount').textContent = picked.size;
        submitAll.disabled = picked.size < Number(submitAll.dataset.required);
    }
    document.querySelectorAll('tr.vt-row').forEach(row => {
        const radio = row.querySelector('.vt-radio');
        row.addEventListener('click', ev => { if (!radio.disabled && ev.target !== radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); } });
    });
    document.querySelectorAll('.vt-radio').forEach(r => r.addEventListener('change', refreshSelection));

    let selectedCandidateIds = [];
    submitAll?.addEventListener('click', () => {
        const picked = [...document.querySelectorAll('.vt-radio:checked:not(:disabled)')];
        selectedCandidateIds = picked.map(r => Number(r.value));
        document.getElementById('voteConfirmList').innerHTML = picked.map(r => '<li><strong>' + r.dataset.positionName + '</strong>: ' + r.dataset.candidateName + '</li>').join('');
        confirmModal.show();
    });

    document.getElementById('voteConfirmBtn').addEventListener('click', async () => {
        const btn = document.getElementById('voteConfirmBtn');
        btn.disabled = true;
        btn.innerHTML = 'Submitting...';
        const res = await SJS.api(SJS.baseUrl + '/api/voting.php', {
            method: 'POST',
            body: { candidate_ids: selectedCandidateIds }
        });
        btn.disabled = false;
        btn.innerHTML = 'Confirm Vote';
        confirmModal.hide();

        if (res.success) {
            document.getElementById('voteSuccessElection').textContent = 'Election: ' + res.election_name;
            document.getElementById('voteSuccessTime').textContent = 'Time: ' + res.voted_at;
            successModal.show();
            setTimeout(() => location.reload(), 1200);
        } else {
            document.getElementById('voteAlert').innerHTML =
                '<div class="alert alert-danger"><i class="bi bi-x-circle"></i> ' + res.message + '</div>';
            window.scrollTo({top: 0, behavior: 'smooth'});
        }
    });
    </script>
    JS;
    ?>
<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout_end.php'; ?>
