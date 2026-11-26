<?php
/**
 * Shared toolbar for the three Voting Results pages (Social Affairs Officer only):
 * election picker + tabs Live Results | Result Paper | Result Poster + the page's own buttons.
 *
 * Expects: $elections (id, election_name, status), $navElectionId (int), $navActive ('live'|'paper'|'poster'),
 *          optional $navActions (HTML for the buttons on the right).
 */
$__tabs = [
    'live'   => ['Live Results', 'broadcast', 'results.php'],
    'paper'  => ['Result Paper', 'file-earmark-text', 'result_paper.php'],
    'poster' => ['Result Poster', 'image', 'result_poster.php'],
];
$__q = $navElectionId ? '?election_id=' . (int) $navElectionId : '';
?>
<style>
.rn-bar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; padding: .75rem 1rem; }
.rn-left { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; min-width: 0; max-width: 100%; }
.rn-tabs { display: inline-flex; max-width: 100%; padding: 3px; border-radius: 12px; background: var(--sjs-gray-bg); border: 1px solid var(--sjs-border); }
.rn-tabs a { display: inline-flex; align-items: center; gap: .4rem; padding: .38rem .85rem; border-radius: 9px; font-size: .85rem; font-weight: 600; color: var(--sjs-text-muted); text-decoration: none; white-space: nowrap; }
.rn-tabs a:hover { color: var(--sjs-green-dark); }
.rn-tabs a.active { background: var(--sjs-surface); color: var(--sjs-green-dark); box-shadow: 0 1px 4px rgba(15, 40, 25, .12); }
[data-bs-theme="dark"] .rn-tabs a.active { color: #86efac; }
.rn-election { display: flex; align-items: center; gap: .45rem; }
.rn-election label { font-size: .8rem; font-weight: 600; color: var(--sjs-text-muted); margin: 0; }
.rn-election select { min-width: 240px; max-width: 360px; }
.rn-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
@media (max-width: 575.98px) { .rn-tabs { width: 100%; } .rn-tabs a { flex: 1; justify-content: center; padding: .38rem .4rem; font-size: .78rem; } .rn-election select { min-width: 0; width: 100%; } .rn-election { width: 100%; } }
</style>
<div class="card rounded-4 mb-3 no-print">
    <div class="rn-bar">
        <div class="rn-left">
            <nav class="rn-tabs" aria-label="Voting results pages">
                <?php foreach ($__tabs as $__k => [$__label, $__icon, $__file]): ?>
                    <a href="<?= e(BASE_URL . '/admin/' . $__file . $__q) ?>" class="<?= $navActive === $__k ? 'active' : '' ?>"<?= $navActive === $__k ? ' aria-current="page"' : '' ?>><i class="bi bi-<?= $__icon ?>"></i> <?= $__label ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (!empty($elections)): ?>
            <form method="get" class="rn-election">
                <label for="rnElection"><i class="bi bi-award"></i> Election</label>
                <select name="election_id" id="rnElection" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($elections as $__el): ?>
                        <option value="<?= (int) $__el['id'] ?>" <?= (int) $navElectionId === (int) $__el['id'] ? 'selected' : '' ?>><?= e($__el['election_name']) ?> (<?= e($__el['status']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
        </div>
        <div class="rn-actions">
            <?= $navActions ?? '' ?>
            <?php if ($navElectionId): ?>
                <button type="button" class="btn btn-warning btn-sm fw-semibold" id="btnPptx" onclick="SJSElectionReport.download(<?= (int) $navElectionId ?>, this)" title="Official Election Report as a PowerPoint file">
                    <i class="bi bi-file-earmark-slides"></i> Download PowerPoint
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/pptxgenjs@3.12.0/dist/pptxgen.bundle.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/election_report.js?v=2"></script>
