<?php
require_once __DIR__ . '/../config/config.php';
requireStaff(); // voting results: Social Affairs Officer and Chairperson

$elections = $pdo->query('SELECT id, election_name, status, start_date, end_date FROM elections ORDER BY created_at DESC, id DESC')->fetchAll();
$electionId = (int) ($_GET['election_id'] ?? 0);
if (!$electionId) {
    $current = getCurrentElection($pdo);
    $electionId = (int) ($current['id'] ?? ($elections[0]['id'] ?? 0));
}
$electionRow = null;
foreach ($elections as $er) { if ((int) $er['id'] === $electionId) { $electionRow = $er; break; } }
if (!$electionRow) $electionId = 0;

$rows = [];
$kpi = ['registered' => 0, 'present' => 0, 'voted' => 0, 'candidates' => 0, 'turnout' => 0.0];
if ($electionId) {
    $kpi['registered'] = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status='Active'")->fetchColumn();
    $kpi['present'] = (int) $pdo->query("SELECT COUNT(DISTINCT a.student_id) FROM attendance a JOIN students s ON s.id = a.student_id
                                         WHERE s.status = 'Active' AND a.attendance_date = CURDATE() AND a.status = 'Present'")->fetchColumn();
    $vq = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM votes WHERE election_id = ?');
    $vq->execute([$electionId]);
    $kpi['voted'] = (int) $vq->fetchColumn();
    $kpi['turnout'] = $kpi['registered'] ? round($kpi['voted'] / $kpi['registered'] * 100, 1) : 0;

    $stmt = $pdo->prepare(
        "SELECT cd.id, cd.candidate_id, cd.candidate_name, cd.photo, cd.candidate_profile, cd.gender, cd.position_id, cd.status,
                st.student_id AS student_code, c.name AS class_name, c.code AS class_code, COALESCE(b.code, '') AS section_name,
                pos.name AS position_name, pos.priority,
                (SELECT COUNT(*) FROM votes v WHERE v.candidate_id = cd.id) AS votes,
                (SELECT COUNT(*) FROM votes v WHERE v.election_id = cd.election_id AND v.position_id = cd.position_id) AS position_total_votes
         FROM candidates cd
         JOIN students st ON st.id = cd.student_id
         JOIN classes c ON c.id = cd.class_id LEFT JOIN batches b ON b.id = st.batch_id
         JOIN positions pos ON pos.id = cd.position_id
         WHERE cd.election_id = ?
         ORDER BY pos.priority, pos.name, votes DESC, cd.candidate_name"
    );
    $stmt->execute([$electionId]);
    foreach ($stmt->fetchAll() as $r) {
        $r['votes'] = (int) $r['votes'];
        $r['position_total_votes'] = (int) $r['position_total_votes'];
        $r['not_voted'] = max(0, $kpi['registered'] - $r['position_total_votes']);
        $r['percentage'] = $r['position_total_votes'] > 0 ? round($r['votes'] / $r['position_total_votes'] * 100, 2) : 0;
        $rows[$r['position_name']][] = $r;
        $kpi['candidates']++;
    }
}
// Same order as the ballot: by position priority (set on the Positions page), then name.
$prio = $pdo->query('SELECT name, priority FROM positions')->fetchAll(PDO::FETCH_KEY_PAIR);
uksort($rows, fn($a, $b) => [(int) ($prio[$a] ?? 99), $a] <=> [(int) ($prio[$b] ?? 99), $b]);

/** Who leads a position: ['state' => none|tie|lead, 'names' => [...], 'margin' => int]. */
function positionLeader(array $cands): array
{
    $top = $cands[0]['votes'] ?? 0;
    if ($top === 0) return ['state' => 'none', 'names' => [], 'margin' => 0];
    $leaders = array_values(array_filter($cands, fn($c) => $c['votes'] === $top));
    if (count($leaders) > 1) return ['state' => 'tie', 'names' => array_column($leaders, 'candidate_name'), 'margin' => 0];
    return ['state' => 'lead', 'names' => [$leaders[0]['candidate_name']], 'margin' => $top - ($cands[1]['votes'] ?? 0)];
}

$electionDate = $electionRow ? date('d M Y', strtotime($electionRow['start_date'])) . ($electionRow['end_date'] !== $electionRow['start_date'] ? ' – ' . date('d M Y', strtotime($electionRow['end_date'])) : '') : date('d M Y');
$palette = [['#1e88e5', '#1565c0'], ['#2e9e4f', '#1b7a37'], ['#f39c12', '#d87f00'], ['#e91e63', '#c2185b'], ['#7e57c2', '#5e35b1'], ['#26a69a', '#00897b']];
$medal = [1 => '#f2b52c', 2 => '#9aa5b1', 3 => '#cd7f32', 4 => '#4a6fa5'];
$statusColor = ['Active' => 'success', 'Scheduled' => 'warning', 'Draft' => 'secondary', 'Closed' => 'danger', 'Cancelled' => 'dark'];

$pageTitle = 'Live Results';
$activeMenu = 'live_results';
require_once __DIR__ . '/../includes/layout_start.php';

$navElectionId = $electionId;
$navActive = 'live';
$navActions = '<span id="liveBadge" class="badge text-bg-success text-nowrap" title="Updates automatically every few seconds"><i class="bi bi-broadcast"></i> Live</span>'
    . '<button type="button" class="btn btn-outline-danger btn-sm" id="btnPdf" onclick="exportPdf()"><i class="bi bi-file-earmark-pdf"></i> PDF</button>'
    . '<button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>';
require __DIR__ . '/../includes/results_nav.php';
?>

<style>
.vr-wrap { width: 100%; max-width: 1700px; margin: 0 auto; }
.vr-header { display: flex; align-items: center; gap: 14px; margin-bottom: 1rem; }
.vr-header img { height: 52px; width: auto; }
.vr-header h4 { margin: 0; font-weight: 800; color: var(--sjs-green-dark); font-size: 1.15rem; letter-spacing: .01em; }
[data-bs-theme="dark"] .vr-header h4 { color: #86efac; }
.vr-header .vr-meta { font-size: .85rem; color: var(--sjs-text-muted); display: flex; flex-wrap: wrap; gap: .2rem 1rem; margin-top: 2px; }

.vk-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 1rem; }
.vk { background: var(--sjs-surface); border: 1px solid var(--sjs-border); border-radius: 14px; padding: 12px 14px; display: flex; gap: 12px; align-items: center; }
.vk .ic { width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; font-size: 1.25rem; background: var(--sjs-green-lighter); color: var(--sjs-green-dark); flex-shrink: 0; }
.vk .v { font-size: 1.35rem; font-weight: 800; line-height: 1.1; color: var(--sjs-text); }
.vk .l { font-size: .76rem; color: var(--sjs-text-muted); }
.vk .turnout-track { height: 6px; border-radius: 99px; background: var(--sjs-gray-bg); overflow: hidden; margin-top: 4px; width: 100%; }
.vk .turnout-fill { height: 100%; background: var(--sjs-green); border-radius: 99px; }

.vp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; align-items: start; }
.vp-col { background: var(--sjs-surface); border-radius: 14px; overflow: hidden; box-shadow: 0 6px 18px rgba(20, 40, 30, .08); border: 1px solid var(--sjs-border); break-inside: avoid; page-break-inside: avoid; }
.vp-head { display: flex; align-items: center; gap: 12px; padding: 12px 14px; color: #fff; background: linear-gradient(135deg, var(--c1), var(--c2)); }
.vp-head .ic { width: 40px; height: 40px; border-radius: 12px; background: rgba(255, 255, 255, .22); display: grid; place-items: center; font-size: 1.35rem; flex-shrink: 0; }
.vp-head h5 { margin: 0; font-weight: 800; font-size: 1.05rem; line-height: 1.15; }
.vp-head small { display: block; opacity: .92; font-size: .76rem; margin-top: 2px; }
.vp-lead { display: flex; align-items: center; gap: 8px; padding: 8px 14px; font-size: .82rem; border-bottom: 1px solid var(--sjs-border); color: var(--sjs-text); }
.vp-lead i { font-size: 1rem; }
.vp-lead.none { color: var(--sjs-text-muted); }
.vp-list { padding: 10px; display: grid; gap: 9px; background: var(--sjs-gray-bg); }
.vp-cand { position: relative; display: grid; grid-template-columns: 56px 1fr; gap: 10px; align-items: center; padding: 10px 40px 10px 10px; background: var(--sjs-surface); border-radius: 12px; border: 1px solid var(--sjs-border); }
.vp-cand.top { border-color: var(--c1); box-shadow: 0 0 0 1px var(--c1) inset; }
.vp-cand.inactive { opacity: .55; }
.vp-photo { width: 56px; height: 68px; border-radius: 10px; object-fit: cover; background: var(--sjs-gray-bg); display: block; }
.vp-medal { position: absolute; right: 10px; top: 8px; width: 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; color: #fff; font-weight: 800; font-size: .9rem; line-height: 1; border: 2px solid var(--sjs-surface); box-shadow: 0 2px 5px rgba(0,0,0,.25); }
.vp-name { font-weight: 800; font-size: .9rem; color: var(--sjs-text); line-height: 1.2; overflow-wrap: anywhere; }
.vp-meta { font-size: .72rem; color: var(--sjs-text-muted); margin: 3px 0 6px; line-height: 1.35; }
.vp-meta span + span::before { content: '·'; margin: 0 6px; }
.vp-barrow { display: flex; align-items: center; gap: 8px; }
.vp-bar-track { flex: 1; height: 9px; border-radius: 999px; background: var(--sjs-gray-bg); overflow: hidden; }
.vp-bar-fill { height: 100%; border-radius: 999px; background: linear-gradient(90deg, var(--c1), var(--c2)); transition: width .6s ease; }
.vp-pct { font-weight: 800; font-size: .84rem; color: var(--sjs-text); white-space: nowrap; min-width: 46px; text-align: right; }
.vp-votes { margin-top: 5px; font-size: .76rem; color: var(--sjs-text-muted); display: flex; align-items: center; gap: 5px; }
.vp-votes i { color: var(--c2); }
.vp-votes strong { color: var(--sjs-text); }

@media (max-width: 1199.98px) { .vk-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 575.98px) { .vk-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .vp-grid { grid-template-columns: 1fr; } }
@media print {
    @page { size: A4 landscape; margin: 8mm 8mm 12mm; }
    .print-header { display: none !important; }
    .vr-wrap { max-width: none; }
    .vk-grid { grid-template-columns: repeat(5, 1fr); gap: 6px; } .vk { padding: 6px 8px; } .vk .ic { display: none; } .vk .v { font-size: 12pt; }
    .vp-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
    .vp-col { box-shadow: none; }
    .vp-head, .vp-bar-fill, .vp-medal, .vk .turnout-fill { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .vp-cand { break-inside: avoid; }
}
</style>

<div class="vr-wrap">
<div class="vr-header">
    <?php if ($schoolLogoUrl): ?><img src="<?= e($schoolLogoUrl) ?>" alt=""><?php endif; ?>
    <div>
        <h4><?= e($electionRow['election_name'] ?? 'Voting Results') ?>
            <?php if ($electionRow): ?><span class="badge bg-<?= $statusColor[$electionRow['status']] ?? 'secondary' ?> align-middle ms-1" style="font-size:.7rem;"><?= e($electionRow['status']) ?></span><?php endif; ?></h4>
        <div class="vr-meta">
            <span><i class="bi bi-building"></i> <?= e($schoolName) ?></span>
            <span><i class="bi bi-calendar3"></i> <?= e($electionDate) ?></span>
            <span><i class="bi bi-clock"></i> <span id="vrTime"><?= e(date('g:i A')) ?></span></span>
        </div>
    </div>
</div>

<div id="liveResults">
<?php if (!$electionRow): ?>
    <div class="empty-state card rounded-4"><i class="bi bi-trophy"></i>No elections have been created yet.</div>
<?php else: ?>
    <div class="vk-grid">
        <div class="vk"><span class="ic"><i class="bi bi-people"></i></span><div><div class="v"><?= $kpi['registered'] ?></div><div class="l">Registered voters</div></div></div>
        <div class="vk"><span class="ic"><i class="bi bi-person-check"></i></span><div><div class="v"><?= $kpi['present'] ?></div><div class="l">Present today (can vote)</div></div></div>
        <div class="vk"><span class="ic"><i class="bi bi-check2-square"></i></span><div><div class="v"><?= $kpi['voted'] ?></div><div class="l">Students who voted</div></div></div>
        <div class="vk"><span class="ic"><i class="bi bi-graph-up-arrow"></i></span><div class="flex-grow-1"><div class="v"><?= number_format($kpi['turnout'], 1) ?>%</div><div class="l">Turnout</div>
            <div class="turnout-track"><div class="turnout-fill" style="width: <?= min(100, $kpi['turnout']) ?>%;"></div></div></div></div>
        <div class="vk"><span class="ic"><i class="bi bi-person-badge"></i></span><div><div class="v"><?= $kpi['candidates'] ?></div><div class="l">Candidates · <?= count($rows) ?> positions</div></div></div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="empty-state card rounded-4"><i class="bi bi-person-badge"></i>No candidates are registered for this election.</div>
    <?php else: ?>
    <div class="vp-grid">
    <?php $ti = 0; foreach ($rows as $positionName => $candidates):
        [$c1, $c2] = $palette[$ti++ % count($palette)];
        $totalVotes = $candidates[0]['position_total_votes'];
        $notVoted = $candidates[0]['not_voted'];
        $lead = positionLeader($candidates);
    ?>
        <div class="vp-col" style="--c1: <?= $c1 ?>; --c2: <?= $c2 ?>;" data-position="<?= e($positionName) ?>">
            <div class="vp-head">
                <span class="ic"><i class="bi bi-person-fill"></i></span>
                <div><h5><?= e($positionName) ?></h5><small><?= $totalVotes ?> votes · <?= $notVoted ?> not voted · <?= count($candidates) ?> candidates</small></div>
            </div>
            <?php if ($lead['state'] === 'none'): ?>
                <div class="vp-lead none"><i class="bi bi-hourglass-split"></i> No votes yet</div>
            <?php elseif ($lead['state'] === 'tie'): ?>
                <div class="vp-lead"><i class="bi bi-distribute-horizontal text-warning"></i> <span><strong>Tie:</strong> <?= e(implode(' & ', $lead['names'])) ?></span></div>
            <?php else: ?>
                <div class="vp-lead"><i class="bi bi-trophy-fill" style="color:#f2b52c;"></i> <span><strong><?= e($lead['names'][0]) ?></strong> is leading by <?= $lead['margin'] ?> vote<?= $lead['margin'] === 1 ? '' : 's' ?></span></div>
            <?php endif; ?>
            <div class="vp-list">
            <?php foreach ($candidates as $i => $r):
                // Equal votes share a rank (a tie shows the same medal number).
                $rank = 1 + count(array_filter($candidates, fn($o) => $o['votes'] > $r['votes']));
                $pct = (float) $r['percentage']; ?>
                <div class="vp-cand<?= $rank === 1 && $r['votes'] > 0 && $lead['state'] === 'lead' ? ' top' : '' ?><?= $r['status'] !== 'Active' ? ' inactive' : '' ?>"
                     data-cid="<?= e($r['candidate_id']) ?>" data-sid="<?= e($r['student_code']) ?>" data-name="<?= e($r['candidate_name']) ?>"
                     data-class="<?= e($r['class_name']) ?>" data-votes="<?= $r['votes'] ?>"
                     data-total="<?= $r['position_total_votes'] ?>" data-notvoted="<?= $r['not_voted'] ?>" data-pct="<?= e((string) $r['percentage']) ?>"
                     data-photo="<?= e(candidateImageUrl($r)) ?>">
                    <img class="vp-photo" src="<?= e(candidateImageUrl($r)) ?>" alt="">
                    <span class="vp-medal" style="background: <?= $medal[min($rank, 4)] ?>;"><?= $rank ?></span>
                    <div>
                        <div class="vp-name"><?= e($r['candidate_name']) ?><?= $r['status'] !== 'Active' ? ' <span class="badge text-bg-secondary">Inactive</span>' : '' ?></div>
                        <div class="vp-meta"><span><?= e($r['class_code'] ?: $r['class_name']) ?> · <?= e($r['section_name']) ?></span><span><?= e($r['student_code']) ?></span></div>
                        <div class="vp-barrow"><div class="vp-bar-track"><div class="vp-bar-fill" style="width: <?= min(100, $pct) ?>%;"></div></div><span class="vp-pct"><?= number_format($pct, 1) ?>%</span></div>
                        <div class="vp-votes"><i class="bi bi-hand-thumbs-up-fill"></i><span><strong><?= $r['votes'] ?></strong> vote<?= $r['votes'] === 1 ? '' : 's' ?></span></div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>
</div>

<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js"></script>
<script>
const SCHOOL_NAME = ' . json_encode(strtoupper($schoolName)) . ';
const SCHOOL_LOGO = ' . json_encode($schoolLogoUrl) . ';
const ELECTION_NAME = ' . json_encode($electionRow['election_name'] ?? '') . ';
const ELECTION_DATE = ' . json_encode($electionDate) . ';

async function imageData(url, size) {
    if (!url) return null;
    try {
        const img = new Image(); img.crossOrigin = "anonymous";
        await new Promise((ok, fail) => { img.onload = ok; img.onerror = fail; img.src = url; });
        const c = document.createElement("canvas"); c.width = size || img.naturalWidth; c.height = size ? size : img.naturalHeight;
        const x = c.getContext("2d"); x.fillStyle = "#fff"; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
        return { data: c.toDataURL("image/jpeg", 0.9), ratio: img.naturalHeight / img.naturalWidth };
    } catch (e) { return null; }
}

async function exportPdf() {
    if (!window.jspdf) { SJS.toast("PDF library could not be loaded. Check your internet connection.", "error"); return; }
    const cols = [...document.querySelectorAll(".vp-col")];
    if (!cols.length) { SJS.toast("There are no results to download.", "error"); return; }
    const btn = document.getElementById("btnPdf"); btn.disabled = true;
    try {
        const doc = new window.jspdf.jsPDF({ orientation: "portrait", unit: "mm", format: "a4" });
        const W = doc.internal.pageSize.getWidth(), H = doc.internal.pageSize.getHeight(), M = 12;
        const logo = await imageData(SCHOOL_LOGO);
        const now = new Date();
        let y = 12;
        if (logo) { const lw = 18; doc.addImage(logo.data, "JPEG", W / 2 - lw / 2, y, lw, lw * logo.ratio); y += lw * logo.ratio + 3; }
        doc.setFont("helvetica", "bold"); doc.setFontSize(15); doc.setTextColor(20, 83, 45); doc.text(SCHOOL_NAME, W / 2, y + 4, { align: "center" });
        doc.setFont("helvetica", "normal"); doc.setFontSize(10.5); doc.setTextColor(70); doc.text("Live Voting Results", W / 2, y + 10, { align: "center" });
        doc.setFontSize(9.5); doc.setTextColor(30);
        doc.text("Election: " + ELECTION_NAME + "     Date: " + ELECTION_DATE + "     Printed: " + now.toLocaleString(), W / 2, y + 16, { align: "center" });
        doc.setDrawColor(30, 126, 52); doc.setLineWidth(0.6); doc.line(M, y + 20, W - M, y + 20);
        y += 26;

        const head = ["Photo", "Candidate ID", "Student ID", "Candidate Name", "Faculty", "Votes", "Total Votes", "Not Voted", "Percentage"];
        const ROW_H = 12;
        for (const col of cols) {
            const title = col.dataset.position;
            const cands = [...col.querySelectorAll(".vp-cand")];
            const photos = await Promise.all(cands.map(c => imageData(c.dataset.photo, 80)));
            const body = cands.map(c => ["", c.dataset.cid, c.dataset.sid, c.dataset.name, c.dataset["class"], c.dataset.votes, c.dataset.total, c.dataset.notvoted, c.dataset.pct + "%"]);
            if (y + 14 + ROW_H * Math.min(body.length, 3) > H - 18) { doc.addPage(); y = 14; }
            doc.setFont("helvetica", "bold"); doc.setFontSize(11); doc.setTextColor(20, 83, 45); doc.text(title.toUpperCase(), M, y + 4);
            doc.autoTable({
                head: [head], body, startY: y + 7, margin: { left: M, right: M, top: 14, bottom: 18 },
                styles: { fontSize: 8.5, cellPadding: { top: 1.6, bottom: 1.6, left: 1.8, right: 1.8 }, valign: "middle", minCellHeight: ROW_H, lineColor: [190, 200, 194], lineWidth: 0.1, textColor: 30 },
                headStyles: { fillColor: [30, 126, 52], textColor: 255, fontStyle: "bold", minCellHeight: 8 },
                alternateRowStyles: { fillColor: [246, 250, 247] },
                columnStyles: { 0: { cellWidth: 14 }, 1: { cellWidth: 23 }, 2: { cellWidth: 24 }, 5: { halign: "right" }, 6: { halign: "right" }, 7: { halign: "right" }, 8: { halign: "right", cellWidth: 21 } },
                didParseCell: d => { if (d.section === "head" && d.column.index >= 5) d.cell.styles.halign = "right"; },
                didDrawCell: d => {
                    if (d.section !== "body" || d.column.index !== 0) return;
                    const ph = photos[d.row.index];
                    if (ph) { const s = 9.5; doc.addImage(ph.data, "JPEG", d.cell.x + (d.cell.width - s) / 2, d.cell.y + (d.cell.height - s) / 2, s, s); }
                },
            });
            y = doc.lastAutoTable.finalY + 8;
        }
        const pages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= pages; i++) {
            doc.setPage(i); doc.setFontSize(8); doc.setTextColor(110); doc.setFont("helvetica", "normal");
            doc.text(SCHOOL_NAME + " — Live Voting Results", M, H - 8);
            doc.text("Page " + i + " of " + pages, W - M, H - 8, { align: "right" });
            SJS.pdfCredit(doc, W, H);
        }
        doc.save("live_results_" + now.toISOString().slice(0, 10) + ".pdf");
    } catch (e) { console.error(e); SJS.toast("Could not create the PDF.", "error"); }
    finally { btn.disabled = false; }
}

setInterval(() => { const t = document.getElementById("vrTime"); if (t) t.textContent = new Date().toLocaleTimeString([], { hour: "numeric", minute: "2-digit" }); }, 15000);
(function () {
    const box = document.getElementById("liveResults"), badge = document.getElementById("liveBadge");
    async function refresh() {
        if (document.hidden) return;
        try {
            const html = await fetch(location.href, { cache: "no-store" }).then(r => r.text());
            const next = new DOMParser().parseFromString(html, "text/html").getElementById("liveResults");
            if (!next) return;
            if (next.innerHTML !== box.innerHTML) box.innerHTML = next.innerHTML;
            badge.className = "badge text-bg-success text-nowrap";
            badge.innerHTML = "<i class=\"bi bi-broadcast\"></i> Live · " + new Date().toLocaleTimeString();
        } catch (e) {
            badge.className = "badge text-bg-warning text-nowrap";
            badge.textContent = "Reconnecting...";
        }
    }
    setInterval(refresh, 4000);
    document.addEventListener("visibilitychange", () => { if (!document.hidden) refresh(); });
})();
</script>';
?>

<?php require_once __DIR__ . '/../includes/layout_end.php'; ?>
