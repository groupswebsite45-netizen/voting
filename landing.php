<?php
/**
 * Public landing page — Somali National University Galmudug Branch · Students Voting Management System.
 * Every number below comes from the database; nothing is hard-coded.
 */
require_once __DIR__ . '/config/config.php';

$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
$schoolAddress = getSetting($pdo, 'school_address', '');
$schoolPhone = getSetting($pdo, 'school_phone', '');
$schoolEmail = getSetting($pdo, 'school_email', '');
$logo = getSetting($pdo, 'school_logo', '');
$logoUrl = $logo ? UPLOAD_URL_SCHOOL . '/' . $logo : BASE_URL . '/uploads/school/snugm_logo.png';
$loginUrl = BASE_URL . '/auth/login.php';
$homeUrl = isLoggedIn() ? roleHomePath(currentRole()) : $loginUrl;
$year = date('Y');

$statStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$statTakers = (int) $pdo->query("SELECT COUNT(*) FROM attendance_takers WHERE status = 'Active'")->fetchColumn();
$statCandidates = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE status = 'Active'")->fetchColumn();

$election = getCurrentElection($pdo);
$statVotes = 0;
$turnout = 0;
$positions = [];
if ($election) {
    $q = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = ?');
    $q->execute([$election['id']]);
    $statVotes = (int) $q->fetchColumn();
    $q = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM votes WHERE election_id = ?');
    $q->execute([$election['id']]);
    $voted = (int) $q->fetchColumn();
    $turnout = $statStudents > 0 ? round($voted / $statStudents * 100, 1) : 0;

    $q = $pdo->prepare(
        "SELECT p.name, (SELECT COUNT(*) FROM candidates c WHERE c.position_id = p.id AND c.election_id = ep.election_id AND c.status = 'Active') AS candidates
         FROM election_positions ep JOIN positions p ON p.id = ep.position_id
         WHERE ep.election_id = ? AND p.status = 'Active' ORDER BY p.priority, p.name"
    );
    $q->execute([$election['id']]);
    $positions = $q->fetchAll();
}
$fmt = fn(string $d) => date('d M Y', strtotime($d));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/img/logo/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= BASE_URL ?>/img/logo/favicon-192.png">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/img/logo/apple-touch-icon.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($schoolName) ?> | Students Voting Management System</title>
    <meta name="description" content="Secure, attendance-based Student Union elections for <?= e($schoolName) ?> — President, Vice President, Secretary General and more.">
    <?php $__canon = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE_URL . '/'; ?>
    <meta name="robots" content="index, follow">
    <meta name="keywords" content="Somali National University, SNU Galmudug, student union election, student voting, Galmudug, Somalia">
    <link rel="canonical" href="<?= e($__canon) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e($schoolName) ?>">
    <meta property="og:title" content="<?= e($schoolName) ?> | Students Voting Management System">
    <meta property="og:description" content="Secure, attendance-based Student Union elections: President, Vice President, Secretary General and more.">
    <meta property="og:url" content="<?= e($__canon) ?>">
    <meta property="og:image" content="<?= e($logoUrl) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/landing.css?v=<?= filemtime(__DIR__ . '/assets/css/landing.css') ?>">
</head>
<body>

<nav class="landing-nav">
    <div class="landing-nav-inner" id="navInner">
        <a href="#home" class="nav-brand">
            <img src="<?= e($logoUrl) ?>" alt="University logo">
            <span>SNU GALMUDUG <span class="sub">Students Voting System</span></span>
        </a>
        <ul class="nav-links" id="navLinks">
            <li><a href="#home">Home</a></li>
            <li><a href="#about">About</a></li>
            <li><a href="#services">Services</a></li>
            <li><a href="#election">Election</a></li>
            <li><a href="#how-it-works">How It Works</a></li>
            <li><a href="#contact">Contact</a></li>
        </ul>
        <div class="nav-actions">
            <a href="<?= e($homeUrl) ?>" class="btn-login-nav"><i class="bi bi-box-arrow-in-right"></i> <?= isLoggedIn() ? 'My Portal' : 'Login' ?></a>
            <button class="nav-toggle" id="navToggle" aria-label="Toggle menu" aria-expanded="false"><i class="bi bi-list"></i></button>
        </div>
    </div>
</nav>

<!-- ============== HOME ============== -->
<section id="home">
    <div class="container hero-grid">
        <div>
            <span class="eyebrow-badge"><i class="bi bi-patch-check-fill"></i> Students Voting Management System</span>
            <h1 class="hero-heading">Your Voice.<br><span class="accent">Your Future. Our University.</span></h1>
            <p class="hero-desc">A secure, transparent and attendance-based election platform for <?= e($schoolName) ?> — elect your Student Union leaders with confidence, from any device.</p>
            <div class="hero-ctas">
                <a href="<?= e($homeUrl) ?>" class="btn-primary"><i class="bi bi-box-arrow-in-right"></i> <?= isLoggedIn() ? 'Open My Portal' : 'Login to Vote' ?></a>
                <a href="#how-it-works" class="btn-secondary"><i class="bi bi-arrow-down-circle"></i> See How It Works</a>
            </div>
            <div class="hero-highlights">
                <div class="hero-highlight"><span class="hh-icon"><i class="bi bi-grid-1x2-fill"></i></span><div><div class="num">3</div><div class="label">Role-Based Portals</div></div></div>
                <div class="hero-highlight"><span class="hh-icon"><i class="bi bi-calendar-check-fill"></i></span><div><div class="num">Live</div><div class="label">Attendance Check</div></div></div>
                <div class="hero-highlight"><span class="hh-icon"><i class="bi bi-shield-lock-fill"></i></span><div><div class="num">1</div><div class="label">Vote Per Position</div></div></div>
            </div>
        </div>
        <div class="hero-visual">
            <div class="hero-photo"><img src="<?= e(BASE_URL) ?>/assets/images/campus.jpg?v=<?= @filemtime(BASE_PATH . '/assets/images/campus.jpg') ?>" alt="<?= e($schoolName) ?> campus" loading="eager"></div>
            <div class="hero-chip"><i class="bi bi-trophy-fill"></i> Student Union Election</div>
            <?php if ($election): ?>
            <div class="hero-badge">
                <span class="ico"><i class="bi bi-check2-square"></i></span>
                <div><strong><?= e($election['election_name']) ?> <span class="status-pill status-<?= e($election['status']) ?>"><?= e($election['status']) ?></span></strong>
                <span><?= e($fmt($election['start_date'])) ?><?= $election['end_date'] !== $election['start_date'] ? ' – ' . e($fmt($election['end_date'])) : '' ?></span></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- ============== LIVE STATISTICS ============== -->
<div class="stats-band">
    <div class="container stats-grid">
        <div class="stat-item"><i class="bi bi-people-fill"></i><div class="num"><?= number_format($statStudents) ?></div><div class="label">Students</div></div>
        <div class="stat-item"><i class="bi bi-clipboard-check"></i><div class="num"><?= number_format($statTakers) ?></div><div class="label">Attendance Takers</div></div>
        <div class="stat-item"><i class="bi bi-person-badge-fill"></i><div class="num"><?= number_format($statCandidates) ?></div><div class="label">Candidates</div></div>
        <div class="stat-item"><i class="bi bi-check2-square"></i><div class="num"><?= number_format($statVotes) ?></div><div class="label">Votes Cast</div></div>
        <div class="stat-item"><i class="bi bi-graph-up-arrow"></i><div class="num"><?= $turnout ?>%</div><div class="label">Voter Turnout</div></div>
    </div>
</div>

<!-- ============== ABOUT ============== -->
<section id="about">
    <div class="container about-grid">
        <div class="about-card reveal">
            <img class="seal" src="<?= e($logoUrl) ?>" alt="University seal">
            <div class="school"><?= e($schoolName) ?></div>
            <div class="sub"><?= e($schoolAddress ?: 'Somalia') ?></div>
            <div class="motto">&ldquo;Your Voice &bull; Your Union &bull; Your Future&rdquo;</div>
        </div>
        <div class="reveal">
            <span class="eyebrow-badge">About the Project</span>
            <h2 class="section-title">Leadership elections, done the right way</h2>
            <p class="section-lead" style="margin-bottom:24px;">Choosing student leaders should be fair, simple and secure. This system replaces paper ballots with a digital process where only students who are present on election day can vote &mdash; once for each position.</p>
            <ul class="about-points">
                <li><span class="ico"><i class="bi bi-mortarboard-fill"></i></span><div><strong>Built for our university</strong><span class="desc">Made around our Faculties, Departments, Election Committee and Student Union positions &mdash; not a generic off-the-shelf tool.</span></div></li>
                <li><span class="ico"><i class="bi bi-calendar2-check-fill"></i></span><div><strong>Attendance decides who can vote</strong><span class="desc">Attendance Takers from the Election Committee record attendance, and only Present students are eligible &mdash; so every vote is from a student who is actually on campus.</span></div></li>
                <li><span class="ico"><i class="bi bi-eye-fill"></i></span><div><strong>Open, auditable results</strong><span class="desc">Results, result papers and posters are generated straight from the recorded votes, with no manual counting.</span></div></li>
            </ul>
        </div>
    </div>
</section>

<!-- ============== SERVICES ============== -->
<section id="services">
    <div class="container">
        <div class="section-header reveal">
            <span class="eyebrow-badge"><i class="bi bi-grid-fill"></i> Our Services</span>
            <h2 class="section-title">Everything an election needs, in one place</h2>
            <p class="section-lead">Six features that cover the full journey from registration to the winners&rsquo; poster.</p>
        </div>
        <div class="services-grid">
            <div class="service-card reveal"><div class="service-icon"><i class="bi bi-shield-lock-fill"></i></div><h3>Secure Voting</h3><p>One vote per position per student, enforced by the server and the database &mdash; no double voting, ever.</p></div>
            <div class="service-card reveal"><div class="service-icon"><i class="bi bi-calendar-check-fill"></i></div><h3>Attendance-Based Eligibility</h3><p>Present students can vote; absent students are clearly marked as not eligible for that day.</p></div>
            <div class="service-card reveal"><div class="service-icon"><i class="bi bi-people-fill"></i></div><h3>Role-Based Portals</h3><p>Separate Social Affairs Officer and Student portals, with an Election Committee section for Attendance Takers, each showing only what that person needs.</p></div>
            <div class="service-card reveal"><div class="service-icon"><i class="bi bi-broadcast"></i></div><h3>Live Results</h3><p>Watch vote counts and percentages update automatically as students vote, position by position.</p></div>
            <div class="service-card reveal"><div class="service-icon"><i class="bi bi-file-earmark-text-fill"></i></div><h3>Result Paper &amp; Poster</h3><p>Print the official result paper or download a ready-to-share winners&rsquo; poster for the whole university.</p></div>
            <div class="service-card reveal"><div class="service-icon"><i class="bi bi-diagram-3-fill"></i></div><h3>Faculties &amp; Departments</h3><p>Faculties with their departments, Attendance Takers assigned to each, and students organised department by department.</p></div>
        </div>
    </div>
</section>

<!-- ============== CURRENT ELECTION ============== -->
<section id="election">
    <div class="container election-box">
        <div class="reveal">
            <span class="eyebrow-badge" style="background:rgba(255,255,255,.14);color:#fff;"><i class="bi bi-trophy-fill"></i> Current Election</span>
            <?php if ($election): ?>
                <h2><?= e($election['election_name']) ?></h2>
                <p><?= e($election['description'] ?: 'Student Union election for ' . $schoolName . '.') ?></p>
                <div class="election-meta">
                    <span><i class="bi bi-flag-fill"></i> Status: <strong><?= e($election['status']) ?></strong></span>
                    <span><i class="bi bi-calendar-event"></i> <?= e($fmt($election['start_date'])) ?><?= $election['end_date'] !== $election['start_date'] ? ' &rarr; ' . e($fmt($election['end_date'])) : '' ?></span>
                    <span><i class="bi bi-mortarboard"></i> Academic year <?= e($election['academic_year']) ?></span>
                </div>
            <?php else: ?>
                <h2>No election is running right now</h2>
                <p>The next student election will appear here as soon as the Social Affairs Officer creates it.</p>
            <?php endif; ?>
        </div>
        <div class="positions-grid reveal">
            <?php foreach ($positions as $p): ?>
                <div class="position-tile"><i class="bi bi-award-fill"></i><div><strong><?= e($p['name']) ?></strong><span><?= (int) $p['candidates'] ?> candidate<?= (int) $p['candidates'] === 1 ? '' : 's' ?></span></div></div>
            <?php endforeach; ?>
            <?php if (!$positions): ?>
                <div class="position-tile"><i class="bi bi-hourglass-split"></i><div><strong>Positions coming soon</strong><span>President, Vice President and more</span></div></div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- ============== ACTIVITIES ============== -->
<section id="activities">
    <div class="container">
        <div class="section-header reveal">
            <span class="eyebrow-badge"><i class="bi bi-lightning-charge-fill"></i> Our Activities</span>
            <h2 class="section-title">What happens during an election</h2>
            <p class="section-lead">The real workflow that carries a student from registration to a finished result report.</p>
        </div>
        <div class="activity-grid">
            <div class="activity-card reveal"><div class="activity-visual"><i class="bi bi-person-plus-fill"></i></div><div class="activity-body"><h3>Voter Registration</h3><p>Every student is registered with a unique Student ID and Voter ID, placed in their Faculty and Department.</p></div></div>
            <div class="activity-card reveal"><div class="activity-visual"><i class="bi bi-person-badge-fill"></i></div><div class="activity-body"><h3>Candidate Registration</h3><p>Eligible students are registered as candidates for one Student Union position each, with an optional platform statement.</p></div></div>
            <div class="activity-card reveal"><div class="activity-visual"><i class="bi bi-check2-square"></i></div><div class="activity-body"><h3>Voting Day</h3><p>Present students log in, review every candidate and submit their choice for each position in one go.</p></div></div>
            <div class="activity-card reveal"><div class="activity-visual"><i class="bi bi-bar-chart-line-fill"></i></div><div class="activity-body"><h3>Results &amp; Reports</h3><p>Votes, percentages and winners appear instantly, ready to print or share as an official result paper and poster.</p></div></div>
        </div>
    </div>
</section>

<!-- ============== HOW IT WORKS ============== -->
<section id="how-it-works">
    <div class="container">
        <div class="section-header reveal">
            <span class="eyebrow-badge"><i class="bi bi-diagram-2-fill"></i> How It Works</span>
            <h2 class="section-title">From login to winner in four steps</h2>
            <p class="section-lead">The same four steps behind every vote counted by the system.</p>
        </div>
        <div class="hiw-track">
            <div class="hiw-step reveal"><div class="hiw-icon"><i class="bi bi-box-arrow-in-right"></i></div><div class="hiw-number">STEP 01</div><h3>Log In</h3><p>Use your Student ID and the password you were given. The system opens your own portal.</p></div>
            <div class="hiw-step reveal"><div class="hiw-icon"><i class="bi bi-calendar-check"></i></div><div class="hiw-number">STEP 02</div><h3>Attendance Check</h3><p>An Attendance Taker marks you present. Only present students are eligible to vote that day.</p></div>
            <div class="hiw-step reveal"><div class="hiw-icon"><i class="bi bi-hand-index-thumb-fill"></i></div><div class="hiw-number">STEP 03</div><h3>Cast Your Vote</h3><p>Pick one candidate for every position and confirm. Your vote is locked in securely.</p></div>
            <div class="hiw-step reveal"><div class="hiw-icon"><i class="bi bi-trophy-fill"></i></div><div class="hiw-number">STEP 04</div><h3>See the Results</h3><p>Results are counted automatically and published as an official paper and winners&rsquo; poster.</p></div>
        </div>
    </div>
</section>

<!-- ============== CONTACT ============== -->
<section id="contact">
    <div class="container contact-split">
        <div class="reveal">
            <span class="eyebrow-badge"><i class="bi bi-envelope-fill"></i> Contact Us</span>
            <h2 class="section-title">Get in touch</h2>
            <p class="section-lead" style="margin-bottom:26px;">Questions about your login, your attendance or the election? Speak to an Attendance Taker or the Social Affairs Office.</p>
            <div class="contact-info-item"><span class="ico"><i class="bi bi-geo-alt-fill"></i></span><div><h4>University</h4><p><?= e($schoolName) ?><?= $schoolAddress ? '<br>' . e($schoolAddress) : '' ?></p></div></div>
            <?php if ($schoolPhone): ?><div class="contact-info-item"><span class="ico"><i class="bi bi-telephone-fill"></i></span><div><h4>Phone</h4><a href="tel:<?= e(preg_replace('/\s+/', '', $schoolPhone)) ?>"><?= e($schoolPhone) ?></a></div></div><?php endif; ?>
            <?php if ($schoolEmail): ?><div class="contact-info-item"><span class="ico"><i class="bi bi-envelope-fill"></i></span><div><h4>Email</h4><a href="mailto:<?= e($schoolEmail) ?>"><?= e($schoolEmail) ?></a></div></div><?php endif; ?>
            <div class="contact-info-item"><span class="ico"><i class="bi bi-clock-fill"></i></span><div><h4>Support</h4><p>Ask the Social Affairs Office for password help, or an Attendance Taker for attendance corrections.</p></div></div>
        </div>
        <div class="login-panel reveal">
            <h3>Ready to vote?</h3>
            <p>Sign in to your own portal. Every role sees only what it needs.</p>
            <ul class="portal-list">
                <li><i class="bi bi-person-fill"></i> Student</li>
                <li><i class="bi bi-clipboard-check"></i> Attendance Taker</li>
                <li><i class="bi bi-gear-fill"></i> Social Affairs Officer</li>
            </ul>
            <a href="<?= e($homeUrl) ?>" class="btn-primary"><i class="bi bi-box-arrow-in-right"></i> <?= isLoggedIn() ? 'Open My Portal' : 'Login Now' ?></a>
        </div>
    </div>
</section>

<footer class="landing-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <img src="<?= e($logoUrl) ?>" alt="University logo">
            <div>
                <h4><?= e($schoolName) ?></h4>
                <p class="sub">Students Voting Management System</p>
                <p>Secure, attendance-based Student Union elections for Somali National University, Galmudug Branch.</p>
            </div>
        </div>
        <div class="footer-links">
            <h5>Quick Links</h5>
            <ul>
                <li><a href="#home">Home</a></li>
                <li><a href="#about">About</a></li>
                <li><a href="#services">Services</a></li>
                <li><a href="#election">Election</a></li>
                <li><a href="#how-it-works">How It Works</a></li>
                <li><a href="<?= e($loginUrl) ?>">Login</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <span>&copy; <?= e($year) ?> <?= e($schoolName) ?>. All Rights Reserved.</span>
        <span>Developed by <strong>Najiib and Farah</strong></span>
    </div>
</footer>

<script>
document.getElementById('navToggle').addEventListener('click', function () {
    var open = document.getElementById('navInner').classList.toggle('open');
    this.setAttribute('aria-expanded', open ? 'true' : 'false');
});
document.querySelectorAll('.nav-links a').forEach(function (link) {
    link.addEventListener('click', function () {
        document.getElementById('navInner').classList.remove('open');
        document.getElementById('navToggle').setAttribute('aria-expanded', 'false');
    });
});

// Scrollspy: highlight the nav link for the section currently in view.
var sections = document.querySelectorAll('section[id]');
var navAnchors = document.querySelectorAll('.nav-links a');
var spy = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        navAnchors.forEach(function (a) { a.classList.toggle('active', a.getAttribute('href') === '#' + entry.target.id); });
    });
}, { rootMargin: '-45% 0px -50% 0px' });
sections.forEach(function (s) { spy.observe(s); });

// Gentle reveal-on-scroll (content is visible straight away if the observer is unavailable).
var reveals = document.querySelectorAll('.reveal');
if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
    }, { threshold: 0.12 });
    reveals.forEach(function (r) { io.observe(r); });
} else {
    reveals.forEach(function (r) { r.classList.add('in'); });
}
</script>
</body>
</html>
