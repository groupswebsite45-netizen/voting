<?php
require_once __DIR__ . '/../config/config.php';
requireStaff(); // Social Affairs Officer and Chairperson

$elections = $pdo->query('SELECT id, election_id, election_name, status FROM elections ORDER BY created_at DESC, id DESC')->fetchAll();
$electionPk = (int) ($_GET['election_id'] ?? 0);
if (!$electionPk) {
    // Prefer the newest election that already has votes, otherwise the current one.
    $withVotes = $pdo->query('SELECT e.id FROM elections e WHERE EXISTS (SELECT 1 FROM votes v WHERE v.election_id = e.id) ORDER BY e.created_at DESC, e.id DESC LIMIT 1')->fetchColumn();
    $current = getCurrentElection($pdo);
    $electionPk = (int) ($withVotes ?: ($current['id'] ?? ($elections[0]['id'] ?? 0)));
}
$stmt = $pdo->prepare('SELECT * FROM elections WHERE id = ?');
$stmt->execute([$electionPk]);
$election = $stmt->fetch() ?: null;

$winners = [];   // decided positions (highest office first)
$pending = [];   // positions with a tie or no votes yet
$stats = ['registered' => 0, 'voted' => 0, 'turnout' => 0, 'votes' => 0, 'positions' => 0, 'candidates' => 0];
if ($election) {
    $stats['registered'] = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'")->fetchColumn();
    $q = $pdo->prepare('SELECT COUNT(DISTINCT student_id), COUNT(*) FROM votes WHERE election_id = ?');
    $q->execute([$election['id']]);
    [$stats['voted'], $stats['votes']] = array_map('intval', $q->fetch(PDO::FETCH_NUM));
    $stats['turnout'] = $stats['registered'] ? round($stats['voted'] / $stats['registered'] * 100, 1) : 0;

    $stmt = $pdo->prepare(
        "SELECT p.id AS pid, p.name AS position_name, p.priority, st.student_id AS student_code, cd.candidate_name, cd.photo, cd.candidate_profile, cd.gender,
                cl.name AS class_name, cl.code AS class_code, COALESCE(b.name, '') AS stream,
                (SELECT COUNT(*) FROM votes v WHERE v.candidate_id = cd.id) AS votes,
                (SELECT COUNT(*) FROM votes v WHERE v.election_id = cd.election_id AND v.position_id = cd.position_id) AS total
         FROM candidates cd
         JOIN election_positions ep ON ep.election_id = cd.election_id AND ep.position_id = cd.position_id
         JOIN positions p ON p.id = cd.position_id
         JOIN students st ON st.id = cd.student_id
         JOIN classes cl ON cl.id = cd.class_id
         LEFT JOIN batches b ON b.id = st.batch_id
         WHERE cd.election_id = ? AND cd.status = 'Active'
         ORDER BY p.priority, p.name, votes DESC, cd.candidate_name"
    );
    $stmt->execute([$election['id']]);
    $byPos = [];
    foreach ($stmt->fetchAll() as $r) {
        $r['votes'] = (int) $r['votes']; $r['total'] = (int) $r['total'];
        $byPos[$r['pid']][] = $r;
    }
    $stats['positions'] = count($byPos);
    foreach ($byPos as $cands) {
        $stats['candidates'] += count($cands);
        $top = $cands[0]; $second = $cands[1] ?? null;
        if ($top['votes'] <= 0) { $pending[] = ['position' => $top['position_name'], 'reason' => 'No votes yet']; continue; }
        if ($second && $second['votes'] === $top['votes']) { $pending[] = ['position' => $top['position_name'], 'reason' => 'Tie for first place']; continue; }
        $top['pct'] = $top['total'] ? round($top['votes'] / $top['total'] * 100, 1) : 0;
        $top['margin'] = $top['votes'] - ($second['votes'] ?? 0);
        $top['photo_url'] = candidateImageUrl($top);
        $top['others'] = array_map(fn($c) => ['name' => $c['candidate_name'], 'votes' => $c['votes']], array_slice($cands, 1));
        $winners[] = $top;
    }
}

$pageTitle = 'Result Poster';
$activeMenu = 'result_poster';
require_once __DIR__ . '/../includes/layout_start.php';

$caption = $election && $winners
    ? "\u{1F3C6} NATIIJADA RASMIGA AH — {$election['election_name']}\n\u{1F393} {$schoolName}\n\n" .
      implode("\n", array_map(fn($w) => "\u{1F947} {$w['position_name']}: {$w['candidate_name']} — {$w['votes']} cod ({$w['pct']}%)", $winners)) .
      "\n\nHambalyo guuleystayaasha! Waad ku mahadsan tihiin musharraxiinta iyo codbixiyeyaasha oo dhan. \u{1F49A}\n" .
      "Congratulations to all winners!\n#SNUGM #StudentElection{$election['election_year']} #NAJUS"
    : '';
$certified = date('j F Y');
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800;900&family=Poppins:wght@400;500;600;700;800&display=swap">

<?php
$navElectionId = $electionPk;
$navActive = 'poster';
$__dis = $winners ? '' : 'disabled';
$navActions = '<div class="btn-group btn-group-sm" role="group" aria-label="Poster size">'
    . '<button type="button" class="btn btn-outline-secondary fmt-btn active" data-fmt="portrait" title="1080 × 1350 — Facebook / Instagram feed">Portrait</button>'
    . '<button type="button" class="btn btn-outline-secondary fmt-btn" data-fmt="square" title="1080 × 1080 — WhatsApp / square post">Square</button>'
    . '<button type="button" class="btn btn-outline-secondary fmt-btn" data-fmt="landscape" title="1920 × 1080 — screens and projectors">Landscape</button></div>'
    . '<button class="btn btn-success btn-sm" id="btnPng" onclick="downloadPoster(&quot;png&quot;)" ' . $__dis . '><i class="bi bi-image"></i> PNG</button>'
    . '<button class="btn btn-outline-success btn-sm" onclick="downloadPoster(&quot;jpg&quot;)" ' . $__dis . '><i class="bi bi-file-earmark-image"></i> JPG</button>'
    . '<button class="btn btn-outline-primary btn-sm" id="btnShare" onclick="sharePoster()" ' . $__dis . '><i class="bi bi-share"></i> Share</button>';
require __DIR__ . '/../includes/results_nav.php';
?>

<?php if (!$election): ?>
    <div class="empty-state card rounded-4"><i class="bi bi-trophy"></i>No elections have been created yet.</div>
<?php elseif (!$winners): ?>
    <div class="empty-state card rounded-4"><i class="bi bi-trophy"></i>No winner can be shown yet<?= $pending ? ' (' . e(implode(' · ', array_map(fn($p) => $p['position'] . ': ' . $p['reason'], $pending))) . ')' : '' ?>. The poster appears once votes are counted.</div>
<?php else: ?>

<div class="row g-3">
<div class="col-12 col-xl-9">
<div id="posterStage" class="poster-stage">
<div id="poster" class="poster" data-format="portrait" data-count="<?= count($winners) ?>">
    <div class="pz-bg"></div>

    <header class="pz-head">
        <?php if ($schoolLogoUrl): ?><div class="pz-logo" style="background-image:url('<?= e($schoolLogoUrl) ?>')"></div><?php endif; ?>
        <div class="pz-uni">
            <div class="pz-uni-name">Somali National University</div>
            <div class="pz-uni-sub">Galmudug Branch · Jaamacadda Ummadda Soomaaliyeed – Faraca Galmudug</div>
        </div>
    </header>

    <section class="pz-hero">
        <div class="pz-kicker"><span>OFFICIAL RESULTS · NATIIJADA RASMIGA AH</span></div>
        <h1 class="pz-title">Election Winners <span><?= e((string) $election['election_year']) ?></span></h1>
        <div class="pz-election"><?= e($election['election_name']) ?></div>
    </section>

    <section class="pz-winners">
        <?php foreach ($winners as $w): ?>
        <article class="pz-card">
            <div class="pz-pos"><?= e(strtoupper($w['position_name'])) ?></div>
            <div class="pz-photo-wrap">
                <div class="pz-ring"><img class="pz-img" src="<?= e($w['photo_url']) ?>" alt=""></div>
                <div class="pz-seal"><i class="bi bi-trophy-fill"></i></div>
            </div>
            <div class="pz-elected">ELECTED</div>
            <div class="pz-name"><span><?= e($w['candidate_name']) ?></span></div>
            <div class="pz-meta"><?= e($w['class_code'] ?: $w['class_name']) ?> · <?= e($w['student_code']) ?></div>
            <div class="pz-score">
                <div class="pz-votes"><b><?= (int) $w['votes'] ?></b><small>votes</small></div>
                <div class="pz-pct"><b><?= e(number_format($w['pct'], 1)) ?>%</b><small>of valid votes</small></div>
            </div>
            <div class="pz-bar"><i style="width: <?= min(100, (float) $w['pct']) ?>%"></i></div>
            <?php if ($w['others']): ?>
            <div class="pz-others"><?= e(implode(' · ', array_map(fn($o) => $o['name'] . ' ' . $o['votes'], $w['others']))) ?></div>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </section>

    <section class="pz-stats">
        <div><b><?= $stats['voted'] ?></b><span>students voted</span></div>
        <div><b><?= e(number_format($stats['turnout'], 1)) ?>%</b><span>turnout</span></div>
        <div><b><?= $stats['positions'] ?></b><span>positions</span></div>
        <div><b><?= $stats['candidates'] ?></b><span>candidates</span></div>
    </section>

    <footer class="pz-foot">
        <div class="pz-thanks">
            <div class="pz-thanks-main">Hambalyo guuleystayaasha!</div>
            <div class="pz-thanks-sub">Congratulations to the winners — and thank you to every candidate and voter.</div>
        </div>
        <div class="pz-auth">
            <div class="pz-stamp"><span>OFFICIAL</span><i class="bi bi-patch-check-fill"></i><span>NAJUS</span></div>
            <div class="pz-auth-text">Certified by the<br><b>NAJUS Election Committee</b><br>Office of Social Affairs<br><small><?= e($certified) ?></small></div>
        </div>
    </footer>
</div>
</div>
</div>

<div class="col-12 col-xl-3 no-print">
    <div class="card rounded-4 mb-3">
        <div class="card-body">
            <h6 class="fw-bold mb-2"><i class="bi bi-aspect-ratio"></i> Poster size</h6>
            <ul class="small text-muted mb-0 ps-3">
                <li><b>Portrait</b> 1080×1350 — Facebook / Instagram</li>
                <li><b>Square</b> 1080×1080 — WhatsApp status / posts</li>
                <li><b>Landscape</b> 1920×1080 — screens / projector</li>
            </ul>
            <?php if ($pending): ?>
                <div class="alert alert-warning py-2 small mt-3 mb-0"><i class="bi bi-exclamation-triangle"></i> Not on the poster: <?= e(implode(' · ', array_map(fn($p) => $p['position'] . ' (' . $p['reason'] . ')', $pending))) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="card rounded-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0"><i class="bi bi-chat-left-text"></i> Caption</h6>
                <button class="btn btn-outline-secondary btn-sm" onclick="copyCaption()"><i class="bi bi-clipboard"></i> Copy</button>
            </div>
            <textarea id="caption" class="form-control small" rows="10" readonly><?= e($caption) ?></textarea>
        </div>
    </div>
</div>
</div>

<style>
.poster-stage { width: 100%; overflow: hidden; border-radius: 18px; }
.fmt-btn.active { background: var(--sjs-green); color: #fff; border-color: var(--sjs-green); }
/* ---------- poster canvas (fixed pixel sizes; scaled on screen, exported 1:1) ---------- */
.poster { --g: #0b6b3a; --g2: #0f8a4a; --gd: #0a3d24; --gold: #e2a414; --gold2: #f7d46b; --cream: #fffaf0; --ink: #12261b; --mut: #5b6e63;
    position: relative; width: 1080px; height: 1350px; overflow: hidden; display: flex; flex-direction: column; box-sizing: border-box;
    padding: 56px 64px 48px; background: #ffffff; color: var(--ink); font-family: 'Poppins', 'Segoe UI', sans-serif; transform-origin: top left; }
.poster * { box-sizing: border-box; }
.pz-bg { position: absolute; inset: 0; z-index: 0;
    background:
        radial-gradient(circle at 100% 0%, rgba(226,164,20,.22) 0, rgba(226,164,20,0) 380px),
        radial-gradient(circle at 0% 100%, rgba(11,107,58,.18) 0, rgba(11,107,58,0) 460px),
        radial-gradient(rgba(11,107,58,.10) 1.6px, transparent 1.7px) 0 0 / 26px 26px,
        linear-gradient(180deg, #ffffff 0%, #f4faf6 100%); }
.poster > *:not(.pz-bg) { position: relative; z-index: 1; }
.pz-head { display: flex; align-items: center; gap: 22px; }
.pz-logo { width: 96px; height: 96px; flex: 0 0 96px; border-radius: 50%; background: #fff center/70% no-repeat; border: 3px solid var(--gold2); }
.pz-uni-name { font-family: 'Playfair Display', serif; font-weight: 800; font-size: 40px; line-height: 1.05; color: var(--gd); }
.pz-uni-sub { font-size: 17px; color: var(--mut); margin-top: 6px; font-weight: 500; }
.pz-hero { text-align: center; margin: 46px 0 34px; }
.pz-kicker span { display: inline-block; background: var(--gd); color: var(--gold2); font-weight: 700; letter-spacing: .18em; font-size: 17px; padding: 10px 26px; border-radius: 40px; }
.pz-title { margin: 20px 0 8px; font-family: 'Playfair Display', serif; font-weight: 900; font-size: 76px; white-space: nowrap; line-height: 1; color: var(--gd); letter-spacing: -.01em; }
.pz-title span { color: var(--gold); }
.pz-election { font-size: 22px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--g); }
.pz-winners { flex: 1; display: grid; grid-template-columns: repeat(2, 1fr); gap: 32px; align-content: stretch; min-height: 0; }
.poster[data-count="1"] .pz-winners { grid-template-columns: 1fr; padding: 0 160px; }
.poster[data-count="3"] .pz-winners, .poster[data-count="4"] .pz-winners { grid-template-columns: repeat(2, 1fr); }
.pz-card { position: relative; display: flex; flex-direction: column; align-items: center; text-align: center; background: #fff; border-radius: 30px; padding: 0 30px 30px;
    border: 3px solid var(--gold); min-height: 0; overflow: hidden; }
.pz-card > * { flex-shrink: 0; }
.pz-pos { margin-top: -1px; background: linear-gradient(90deg, var(--g), var(--g2)); color: #fff; font-weight: 700; letter-spacing: .12em; font-size: 18px; padding: 12px 26px; border-radius: 0 0 18px 18px; }
.pz-photo-wrap { position: relative; margin: 22px 0 10px; }
.pz-ring { width: 184px; height: 184px; border-radius: 50%; padding: 6px; background: linear-gradient(135deg, var(--gold2), var(--gold)); }
.pz-img { display: block; width: 100%; height: 100%; border-radius: 50%; border: 6px solid #fff; background: #eef5f0; }
.pz-seal { position: absolute; right: -6px; bottom: 8px; width: 74px; height: 74px; border-radius: 50%; background: radial-gradient(circle at 35% 30%, #ffe49a, #d99a10); color: #fff; font-size: 34px; display: flex; align-items: center; justify-content: center; border: 5px solid #fff; }
.pz-elected { color: var(--g2); font-weight: 800; letter-spacing: .3em; font-size: 16px; }
.pz-name { height: 96px; display: flex; align-items: center; justify-content: center; margin: 4px 0 2px; }
.pz-name span { display: block; font-family: 'Playfair Display', serif; font-weight: 800; font-size: 40px; line-height: 1.08; color: var(--gd); overflow-wrap: anywhere; }
.pz-meta { font-size: 17px; color: var(--mut); font-weight: 500; }
.pz-score { margin-top: auto; padding-top: 14px; width: 100%; display: flex; justify-content: center; gap: 46px; }
.pz-score b { display: block; font-family: 'Playfair Display', serif; font-weight: 900; font-size: 54px; line-height: 1; }
.pz-score small { display: block; font-size: 15px; color: var(--mut); letter-spacing: .06em; text-transform: uppercase; margin-top: 6px; }
.pz-votes b { color: var(--gold); }
.pz-pct b { color: var(--g); }
.pz-bar { width: 100%; height: 12px; border-radius: 12px; background: #edf3ef; margin-top: 18px; overflow: hidden; }
.pz-bar i { display: block; height: 100%; border-radius: 12px; background: linear-gradient(90deg, var(--gold), var(--gold2)); }
.pz-others { margin-top: 10px; font-size: 14.5px; color: var(--mut); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
.pz-stats { margin-top: 32px; display: grid; grid-template-columns: repeat(4, 1fr); background: var(--gd); color: #fff; border-radius: 22px; padding: 18px 10px; }
.pz-stats > div { text-align: center; }
.pz-stats > div + div { border-left: 1px solid rgba(255,255,255,.18); }
.pz-stats b { display: block; font-family: 'Playfair Display', serif; font-size: 40px; line-height: 1.05; color: var(--gold2); }
.pz-stats span { font-size: 14px; letter-spacing: .1em; text-transform: uppercase; opacity: .9; }
.pz-foot { margin-top: 28px; display: flex; align-items: center; justify-content: space-between; gap: 24px; }
.pz-thanks-main { font-family: 'Playfair Display', serif; font-weight: 800; font-size: 38px; color: var(--g); line-height: 1.1; }
.pz-thanks-sub { font-size: 17px; color: var(--mut); margin-top: 6px; max-width: 560px; }
.pz-auth { display: flex; align-items: center; gap: 16px; text-align: left; }
.pz-auth-text { font-size: 15px; line-height: 1.4; color: var(--mut); }
.pz-auth-text b { color: var(--gd); }
.pz-stamp { width: 120px; height: 120px; flex: 0 0 120px; border-radius: 50%; border: 5px double var(--g); color: var(--g); display: flex; flex-direction: column; align-items: center; justify-content: center; font-weight: 800; font-size: 13px; letter-spacing: .08em; background: #fff; }
.pz-stamp i { font-size: 34px; color: var(--gold); margin: 2px 0; }

/* Square 1080×1080: tighter */
.poster[data-format="square"] { height: 1080px; padding: 40px 54px 36px; }
.poster[data-format="square"] .pz-logo { width: 78px; height: 78px; flex-basis: 78px; }
.poster[data-format="square"] .pz-uni-name { font-size: 34px; }
.poster[data-format="square"] .pz-uni-sub { font-size: 15px; }
.poster[data-format="square"] .pz-hero { margin: 22px 0 22px; }
.poster[data-format="square"] .pz-kicker span { font-size: 14px; padding: 8px 20px; }
.poster[data-format="square"] .pz-title { font-size: 66px; margin: 14px 0 4px; }
.poster[data-format="square"] .pz-election { font-size: 18px; }
.poster[data-format="square"] .pz-ring { width: 156px; height: 156px; padding: 5px; }
.poster[data-format="square"] .pz-photo-wrap { margin: 18px 0 8px; }
.poster[data-format="square"] .pz-seal { width: 56px; height: 56px; font-size: 26px; }
.poster[data-format="square"] .pz-name { height: 80px; }
.poster[data-format="square"] .pz-name span { font-size: 34px; }
.poster[data-format="square"] .pz-score b { font-size: 44px; }
.poster[data-format="square"] .pz-pos { font-size: 15px; padding: 9px 20px; }
.poster[data-format="square"] .pz-card { padding: 0 24px 22px; }
.poster[data-format="square"] .pz-others { display: none; }
.poster[data-format="square"] .pz-stats { margin-top: 22px; padding: 12px 8px; }
.poster[data-format="square"] .pz-stats b { font-size: 30px; }
.poster[data-format="square"] .pz-stats span { font-size: 12px; }
.poster[data-format="square"] .pz-foot { margin-top: 18px; }
.poster[data-format="square"] .pz-thanks-main { font-size: 28px; }
.poster[data-format="square"] .pz-thanks-sub { font-size: 14px; }
.poster[data-format="square"] .pz-stamp { width: 92px; height: 92px; flex-basis: 92px; font-size: 11px; }
.poster[data-format="square"] .pz-stamp i { font-size: 26px; }
.poster[data-format="square"] .pz-auth-text { font-size: 13px; }

/* Landscape 1920×1080: winners in one row, hero on the left */
.poster[data-format="landscape"] { width: 1920px; height: 1080px; padding: 52px 70px 44px; display: grid; grid-template-columns: 560px 1fr; grid-template-rows: auto 1fr auto auto; column-gap: 56px; }
.poster[data-format="landscape"] .pz-head { grid-column: 1 / -1; }
.poster[data-format="landscape"] .pz-hero { grid-column: 1; grid-row: 2; text-align: left; margin: 30px 0 0; align-self: center; }
.poster[data-format="landscape"] .pz-title { font-size: 96px; white-space: normal; }
.poster[data-format="landscape"] .pz-ring { width: 170px; height: 170px; }
.poster[data-format="landscape"] .pz-election { letter-spacing: .04em; }
.poster[data-format="landscape"] .pz-title span { display: block; }
.poster[data-format="landscape"] .pz-winners { grid-column: 2; grid-row: 2; margin-top: 30px; grid-template-columns: repeat(var(--cols, 2), 1fr); padding: 0; }
.poster[data-format="landscape"] .pz-stats { grid-column: 1 / -1; grid-row: 3; }
.poster[data-format="landscape"] .pz-foot { grid-column: 1 / -1; grid-row: 4; }
</style>

<?php endif; ?>

<?php
$posterFile = $election ? 'result_poster_' . $election['election_id'] : 'result_poster';
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
<script>
const POSTER_FILE = ' . json_encode($posterFile) . ';
const SIZES = { portrait: [1080, 1350], square: [1080, 1080], landscape: [1920, 1080] };
const poster = document.getElementById("poster"), stage = document.getElementById("posterStage");

// Long names shrink until they fit their fixed box, so every card keeps the same size.
function fitNames(root) {
    root.querySelectorAll(".pz-name").forEach(box => {
        const span = box.firstElementChild; span.style.fontSize = "";
        let size = parseFloat(getComputedStyle(span).fontSize);
        while (size > 18 && span.scrollHeight > box.clientHeight + 1) { size -= 1; span.style.fontSize = size + "px"; }
    });
}
function squarePhotos() {
    return Promise.all([...document.querySelectorAll(".pz-img")].map(img => new Promise(done => {
        const src = new Image(); src.crossOrigin = "anonymous";
        src.onload = () => {
            const s = Math.min(src.naturalWidth, src.naturalHeight), c = document.createElement("canvas"); c.width = c.height = 480;
            c.getContext("2d").drawImage(src, (src.naturalWidth - s) / 2, (src.naturalHeight - s) / 2, s, s, 0, 0, 480, 480);
            img.src = c.toDataURL("image/jpeg", 0.92); done();
        };
        src.onerror = done; src.src = img.src;
    })));
}
function setFormat(fmt) {
    if (!poster) return;
    poster.dataset.format = fmt;
    poster.style.setProperty("--cols", Math.min(4, Number(poster.dataset.count)));
    document.querySelectorAll(".fmt-btn").forEach(b => b.classList.toggle("active", b.dataset.fmt === fmt));
    try { localStorage.setItem("posterFormat", fmt); } catch (e) {}
    fitPoster();
}
function fitPoster() {
    if (!poster) return;
    fitNames(poster);
    const [w, h] = SIZES[poster.dataset.format];
    const k = Math.min(1, stage.clientWidth / w);
    poster.style.transform = "scale(" + k + ")";
    stage.style.height = (h * k) + "px";
}
document.querySelectorAll(".fmt-btn").forEach(b => b.addEventListener("click", () => setFormat(b.dataset.fmt)));
window.addEventListener("resize", fitPoster);
let saved = "portrait"; try { saved = localStorage.getItem("posterFormat") || "portrait"; } catch (e) {}
Promise.all([document.fonts ? document.fonts.ready : null, squarePhotos()]).then(() => setFormat(SIZES[saved] ? saved : "portrait"));

async function renderPoster() {
    await (document.fonts ? document.fonts.ready : Promise.resolve());
    const [w, h] = SIZES[poster.dataset.format];
    // Capture an unscaled clone so the file has the exact pixel size of the chosen format.
    const holder = document.createElement("div");
    holder.style.cssText = "position:fixed;left:-30000px;top:0;width:" + w + "px;height:" + h + "px;";
    const clone = poster.cloneNode(true); clone.style.transform = "none";
    holder.appendChild(clone); document.body.appendChild(holder);
    fitNames(clone);
    try {
        return await html2canvas(clone, { scale: 1, useCORS: true, backgroundColor: "#ffffff", width: w, height: h, windowWidth: w, windowHeight: h });
    } finally { holder.remove(); }
}
const toBlob = (canvas, type) => new Promise(res => canvas.toBlob(res, type, 0.95));

async function downloadPoster(kind) {
    if (!window.html2canvas) { SJS.toast("Image library could not be loaded. Check your internet connection.", "error"); return; }
    try {
        const canvas = await renderPoster();
        const blob = await toBlob(canvas, kind === "jpg" ? "image/jpeg" : "image/png");
        const a = document.createElement("a");
        a.href = URL.createObjectURL(blob); a.download = POSTER_FILE + "_" + poster.dataset.format + "." + kind;
        document.body.appendChild(a); a.click(); a.remove();
    } catch (e) { console.error(e); SJS.toast("Could not create the poster image.", "error"); }
}

async function sharePoster() {
    try {
        const canvas = await renderPoster();
        const blob = await toBlob(canvas, "image/png");
        const file = new File([blob], POSTER_FILE + "_" + poster.dataset.format + ".png", { type: "image/png" });
        if (navigator.canShare && navigator.canShare({ files: [file] })) {
            await navigator.share({ files: [file], text: document.getElementById("caption").value });
        } else {
            SJS.toast("Sharing is not supported on this device. Use PNG, then post it.", "info");
        }
    } catch (e) { if (e.name !== "AbortError") { console.error(e); SJS.toast("Could not share the poster.", "error"); } }
}

function copyCaption() {
    const t = document.getElementById("caption");
    navigator.clipboard.writeText(t.value).then(() => SJS.toast("Caption copied.", "success"), () => { t.select(); document.execCommand("copy"); SJS.toast("Caption copied.", "success"); });
}
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
