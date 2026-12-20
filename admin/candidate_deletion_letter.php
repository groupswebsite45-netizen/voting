<?php
/** Confirmation letter for a deleted candidate (Candidates > Delete). Printable on A4. */
require_once __DIR__ . '/../config/config.php';
requireStaff();

$stmt = $pdo->prepare('SELECT * FROM candidate_deletions WHERE id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$rec = $stmt->fetch();
if (!$rec) {
    flash('danger', 'Confirmation letter not found.');
    redirect(BASE_URL . '/admin/candidates.php');
}

$fmtDate = fn(?string $d) => $d ? date('j F Y', strtotime($d)) : '-';
$custom = $rec['candidate_profile'] && !str_starts_with($rec['candidate_profile'], 'img/candidate_');
$photoUrl = $custom ? BASE_URL . '/' . $rec['candidate_profile'] : BASE_URL . '/' . defaultCandidateProfile($rec['gender']);

$pageTitle = 'Candidate Removal Letter';
$activeMenu = 'candidates';
require_once __DIR__ . '/../includes/layout_start.php';
?>
<style>
.dl-letter { max-width: 800px; margin: 0 auto; background: #fff; border: 1px solid #dfe5e1; border-radius: 14px; padding: 42px 52px; color: #1d1d1d; font-size: .98rem; line-height: 1.6; }
.dl-head { display: flex; align-items: center; gap: 16px; padding-bottom: 14px; border-bottom: 3px double var(--sjs-green-dark, #1b5e20); }
.dl-head img { height: 70px; }
.dl-school { font-weight: 800; font-size: 1.15rem; text-transform: uppercase; color: var(--sjs-green-dark, #1b5e20); line-height: 1.25; }
.dl-office { font-weight: 600; color: #444; }
.dl-ref { display: flex; justify-content: space-between; margin: 18px 0 10px; font-size: .92rem; }
.dl-title { text-align: center; font-weight: 800; letter-spacing: .06em; text-decoration: underline; margin: 18px 0 16px; font-size: 1.08rem; }
.dl-box { display: flex; gap: 18px; align-items: flex-start; margin: 14px 0 16px; }
.dl-box img { width: 96px; height: 112px; object-fit: cover; border: 1px solid #ccc; border-radius: 6px; }
.dl-table { width: 100%; border-collapse: collapse; font-size: .93rem; }
.dl-table th, .dl-table td { border: 1px solid #c9d3cc; padding: 5px 9px; vertical-align: top; }
.dl-table th { width: 34%; background: #f1f7f2; font-weight: 600; }
.dl-reason { background: #fff8f0; border: 1px solid #f0dcc0; border-radius: 6px; padding: 10px 14px; margin: 6px 0 14px; white-space: pre-line; }
.dl-sign { display: grid; grid-template-columns: 1fr 110px 1fr; gap: 28px; align-items: end; margin-top: 34px; font-size: .92rem; break-inside: avoid; }
.dl-line { border-top: 1px solid #333; margin-top: 40px; padding-top: 4px; }
.dl-stamp { width: 106px; height: 106px; border: 2px dashed #b9c4bd; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #9aa69e; font-size: .8rem; text-align: center; }
.dl-foot { margin-top: 26px; padding-top: 8px; border-top: 1px solid #ddd; font-size: .78rem; color: #666; text-align: center; }
@media print {
    .dl-letter { border: 0; border-radius: 0; padding: 0; max-width: none; font-size: 11.5pt; }
    .dl-table th { background: #f1f7f2 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .print-header { display: none !important; }
    @page { size: A4 portrait; margin: 16mm; }
}
</style>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3 no-print">
    <a href="<?= e(BASE_URL) ?>/admin/candidates.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back to Candidates</a>
    <div class="d-flex gap-2 align-items-center">
        <span class="small text-success"><i class="bi bi-check-circle-fill"></i> The candidate was deleted. Print or save this letter as PDF.</span>
        <button class="btn btn-primary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print / Save PDF</button>
    </div>
</div>

<div class="dl-letter">
    <div class="dl-head">
        <?php if ($schoolLogoUrl): ?><img src="<?= e($schoolLogoUrl) ?>" alt=""><?php endif; ?>
        <div>
            <div class="dl-school"><?= e($schoolName) ?></div>
            <div class="dl-office">Election Committee / Office of Social Affairs</div>
            <div class="small text-muted">Students Voting Management System</div>
        </div>
    </div>

    <div class="dl-ref">
        <div><strong>Ref:</strong> <?= e($rec['letter_no']) ?></div>
        <div><strong>Date:</strong> <?= e($fmtDate($rec['deleted_at'])) ?></div>
    </div>

    <div class="dl-title">CONFIRMATION OF CANDIDATE REMOVAL</div>

    <p>This letter confirms that the candidacy named below has been permanently removed from the
        Students Voting Management System of <?= e($schoolName) ?>.</p>

    <div class="dl-box">
        <img src="<?= e($photoUrl) ?>" alt="">
        <table class="dl-table">
            <tr><th>Candidate ID</th><td><?= e($rec['candidate_code']) ?></td></tr>
            <tr><th>Candidate name</th><td><?= e($rec['candidate_name']) ?></td></tr>
            <tr><th>Student ID</th><td><?= e($rec['student_code'] ?: '-') ?></td></tr>
            <tr><th>Faculty</th><td><?= e($rec['class_name'] ?: '-') ?></td></tr>
            <tr><th>Position</th><td><?= e($rec['position_name'] ?: '-') ?></td></tr>
            <tr><th>Election</th><td><?= e($rec['election_name'] ?: '-') ?></td></tr>
            <tr><th>Registered on</th><td><?= e($fmtDate($rec['registered_at'])) ?></td></tr>
            <tr><th>Removed on</th><td><?= e(date('j F Y, H:i', strtotime($rec['deleted_at']))) ?></td></tr>
        </table>
    </div>

    <p class="mb-1"><strong>Reason for removal:</strong></p>
    <div class="dl-reason"><?= e($rec['reason']) ?></div>

    <p>From the date above, this candidacy is no longer part of the above election, and the candidate cannot receive or
        be shown as having received any vote in it. This candidate had received no votes at the time of removal.</p>

    <div class="dl-sign">
        <div>
            <div><strong>Removed by</strong></div>
            <div><?= e($rec['deleted_by_name']) ?></div>
            <div class="text-muted"><?= e($rec['deleted_by_position'] ?: 'Social Affairs Office') ?></div>
            <div class="dl-line">Signature</div>
        </div>
        <div class="dl-stamp">Official<br>stamp</div>
        <div>
            <div><strong>Witnessed by</strong></div>
            <div>Election Committee Chairperson</div>
            <div class="text-muted">&nbsp;</div>
            <div class="dl-line">Signature &amp; date</div>
        </div>
    </div>

    <div class="dl-foot">Letter <?= e($rec['letter_no']) ?> &middot; produced by the Students Voting Management System on <?= e(date('j F Y, H:i', strtotime($rec['deleted_at']))) ?></div>
</div>
<?php require_once __DIR__ . '/../includes/layout_end.php'; ?>
