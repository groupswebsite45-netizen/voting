<?php
/** Confirmation letter for a deleted Social Affairs Officer account (Users > Delete). Printable on A4. */
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$stmt = $pdo->prepare('SELECT * FROM user_deletions WHERE id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$rec = $stmt->fetch();
if (!$rec) {
    flash('danger', 'Confirmation letter not found.');
    redirect(BASE_URL . '/admin/users.php');
}

$fmtDate = fn(?string $d) => $d ? date('j F Y', strtotime($d)) : '-';
$photoFile = $rec['photo'] ? UPLOAD_PATH_ADMINS . '/' . $rec['photo'] : '';
$photoUrl = ($photoFile && is_file($photoFile)) ? UPLOAD_URL_ADMINS . '/' . $rec['photo'] : BASE_URL . '/img/avar.png';
$officerName = $rec['full_name'] ?: $rec['username'];

$pageTitle = 'Account Removal Letter';
$activeMenu = 'users';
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
.dl-sign { display: grid; grid-template-columns: 1fr 110px 1fr; gap: 28px; align-items: end; margin-top: 34px; font-size: .92rem; break-inside: avoid; }
.dl-line { border-top: 1px solid #333; margin-top: 40px; padding-top: 4px; }
.dl-stamp { width: 106px; height: 106px; border: 2px dashed #b9c4bd; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #9aa69e; font-size: .8rem; text-align: center; }
.dl-foot { margin-top: 26px; padding-top: 8px; border-top: 1px solid #ddd; font-size: .78rem; color: #666; text-align: center; }
@media print {
    .dl-letter { border: 0; border-radius: 0; padding: 0; max-width: none; font-size: 11.5pt; }
    .dl-table th { background: #f1f7f2 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .print-credit, .print-header { display: none !important; }
    @page { size: A4 portrait; margin: 16mm; }
}
</style>

<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3 no-print">
    <a href="<?= e(BASE_URL) ?>/admin/users.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back to Users</a>
    <div class="d-flex gap-2 align-items-center">
        <span class="small text-success"><i class="bi bi-check-circle-fill"></i> The account was deleted. Print or save this letter as PDF.</span>
        <button class="btn btn-primary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print / Save PDF</button>
    </div>
</div>

<div class="dl-letter">
    <div class="dl-head">
        <?php if ($schoolLogoUrl): ?><img src="<?= e($schoolLogoUrl) ?>" alt=""><?php endif; ?>
        <div>
            <div class="dl-school"><?= e($schoolName) ?></div>
            <div class="dl-office">Office of Social Affairs</div>
            <div class="small text-muted">Students Voting Management System</div>
        </div>
    </div>

    <div class="dl-ref">
        <div><strong>Ref:</strong> <?= e($rec['letter_no']) ?></div>
        <div><strong>Date:</strong> <?= e($fmtDate($rec['deleted_at'])) ?></div>
    </div>

    <div class="dl-title">CONFIRMATION OF ACCOUNT REMOVAL</div>

    <p>This letter confirms that the system account of the officer named below has been permanently removed from the
        Students Voting Management System of <?= e($schoolName) ?>.</p>

    <div class="dl-box">
        <img src="<?= e($photoUrl) ?>" alt="">
        <table class="dl-table">
            <tr><th>Full name</th><td><?= e($officerName) ?></td></tr>
            <tr><th>Officer ID</th><td><?= e($rec['admin_id'] ?: '-') ?></td></tr>
            <tr><th>Username</th><td><?= e($rec['username']) ?></td></tr>
            <tr><th>Position</th><td><?= e($rec['position_title'] ?: 'Social Affairs Office') ?></td></tr>
            <tr><th>Telephone</th><td><?= e($rec['phone'] ? formatPhone($rec['phone']) : '-') ?></td></tr>
            <tr><th>Account created</th><td><?= e($fmtDate($rec['account_created_at'])) ?></td></tr>
            <tr><th>Account removed</th><td><?= e(date('j F Y, H:i', strtotime($rec['deleted_at']))) ?></td></tr>
        </table>
    </div>

    <p class="mb-1"><strong>Reason for removal:</strong></p>
    <p style="white-space:pre-line"><?= e($rec['reason']) ?></p>

    <p>From the date above, <?= e($officerName) ?> can no longer sign in to the system or act on its behalf for the Office of
        Social Affairs. Records created while the account was active, such as attendance, elections and chairperson
        appointments, remain in the system.</p>

    <div class="dl-sign">
        <div>
            <div><strong>Removed by</strong></div>
            <div><?= e($rec['deleted_by_name']) ?></div>
            <div class="text-muted"><?= e($rec['deleted_by_position'] ?: 'Social Affairs Office') ?></div>
            <div class="dl-line">Signature</div>
        </div>
        <div class="dl-stamp">Official<br>stamp</div>
        <div>
            <div><strong>Acknowledged by</strong></div>
            <div><?= e($officerName) ?></div>
            <div class="text-muted">Former <?= e($rec['position_title'] ?: 'Social Affairs Officer') ?></div>
            <div class="dl-line">Signature &amp; date</div>
        </div>
    </div>

    <div class="dl-foot">Letter <?= e($rec['letter_no']) ?> &middot; produced by the Students Voting Management System on <?= e(date('j F Y, H:i', strtotime($rec['deleted_at']))) ?></div>
</div>
<?php require_once __DIR__ . '/../includes/layout_end.php'; ?>
