<?php
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

// Owner only (Najiib). Everyone else is sent back to the dashboard; the API enforces the same rule.
if (!canResetVotes()) {
    flash('danger', 'Only the owner Social Affairs Officer (Najiib) can reset the voting results.');
    redirect(BASE_URL . '/admin/dashboard.php');
}

$pageTitle = 'Reset Votes';
$activeMenu = 'reset_votes';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<?php require __DIR__ . '/../includes/reset_votes_panel.php'; ?>

<div class="card rounded-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-info-circle"></i> Before you reset</h6>
        <ul class="small mb-0">
            <li>This deletes <strong>every vote</strong> of <strong>every election</strong>. Vote counts, winners and each student&apos;s &ldquo;Voted&rdquo; status go back to zero, and students can vote again.</li>
            <li>Candidates, elections, positions, students, attendance takers and attendance are <strong>not</strong> deleted.</li>
            <li>You must confirm with your password, the phrase <code>RESET VOTES</code> and the tick box.</li>
            <li>A CSV backup of all votes is saved automatically in <code>database/backups/</code> before anything is deleted.</li>
            <li>Only the owner Social Affairs Officer (Najiib) can see this menu and use this page.</li>
        </ul>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout_end.php'; ?>
