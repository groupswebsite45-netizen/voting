<?php
require_once __DIR__ . '/../config/config.php';
requireStaff();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT cd.*, st.student_id AS student_code, c.name AS class_name, COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label, pos.name AS position_name,
            e.election_name, e.election_year
     FROM candidates cd
     JOIN students st ON st.id = cd.student_id
     JOIN classes c ON c.id = cd.class_id
     LEFT JOIN batches b ON b.id = st.batch_id
     JOIN positions pos ON pos.id = cd.position_id
     JOIN elections e ON e.id = cd.election_id
     WHERE cd.id = ?"
);
$stmt->execute([$id]);
$cand = $stmt->fetch();
if (!$cand) {
    flash('danger', 'Candidate not found.');
    redirect(BASE_URL . '/admin/candidates.php');
}

$positionLabel = $cand['position'] ?: $cand['position_name'];
$photoUrl = candidateImageUrl($cand);
$platform = trim((string) $cand['platform']);

$pageTitle = 'Candidate ID Card';
$activeMenu = 'candidates';
require_once __DIR__ . '/../includes/layout_start.php';

// Logo: the dedicated card logo if present, otherwise the school's existing logo, otherwise a placeholder.
$cardLogoUrl = is_file(BASE_PATH . '/img/school_logo.png') ? BASE_URL . '/img/school_logo.png' : $schoolLogoUrl;
?>

<style>
    .idcard-stage { display: flex; justify-content: center; padding: .5rem 0 1.5rem; }
    .idcard {
        position: relative; width: 340px; height: 586px; overflow: hidden;
        background: #fff; border-radius: 22px; border: 1px solid #cfe8d5;
        box-shadow: 0 18px 40px rgba(20, 83, 45, .16), 0 3px 8px rgba(20, 83, 45, .08);
        font-family: 'Inter', 'Segoe UI', sans-serif; color: #14532d;
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    .idc-watermark {
        position: absolute; inset: 0; background-repeat: no-repeat; background-position: center 62%;
        background-size: 230px; opacity: .06; pointer-events: none;
    }
    .idc-header {
        position: relative; height: 116px; padding: 16px 18px 0; display: flex; gap: 12px; align-items: flex-start;
        background: linear-gradient(135deg, #dcf3e2 0%, #b8e6c4 100%); border-bottom: 3px solid #1e7e34;
    }
    .idc-logo {
        width: 54px; height: 54px; flex-shrink: 0; border-radius: 50%; background: #fff; object-fit: contain;
        border: 2px solid #fff; box-shadow: 0 2px 6px rgba(20, 83, 45, .2); display: flex; align-items: center; justify-content: center; color: #1e7e34; font-size: 1.5rem;
    }
    .idc-school { font-weight: 800; font-size: 13.5px; line-height: 1.2; letter-spacing: .02em; text-transform: uppercase; padding-top: 3px; }
    .idc-sub { margin-top: 5px; display: inline-block; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #fff; background: #1e7e34; padding: 2px 9px; border-radius: 999px; }
    .idc-photo { position: relative; width: 112px; height: 112px; margin: -30px auto 0; border-radius: 50%; padding: 4px; background: #fff; box-shadow: 0 0 0 3px #1e7e34, 0 8px 18px rgba(20, 83, 45, .25); }
    .idc-photo img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; display: block; background: #e8f5e9; }
    .idc-name { text-align: center; margin: 10px 14px 0; font-size: 19px; font-weight: 800; line-height: 1.2; color: #0f3d22; max-height: 46px; overflow: hidden; }
    .idc-position { display: table; margin: 7px auto 0; padding: 4px 16px; background: #1e7e34; color: #fff; border-radius: 999px; font-size: 12.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    .idc-info { position: relative; margin: 10px 20px 0; border: 1px solid #d6ecdb; border-radius: 12px; background: rgba(240, 250, 243, .85); overflow: hidden; }
    .idc-row { display: flex; justify-content: space-between; align-items: center; padding: 4px 12px; font-size: 12.5px; border-bottom: 1px solid #e3f2e7; }
    .idc-row:last-child { border-bottom: 0; }
    .idc-row span { color: #5b7f66; font-weight: 600; }
    .idc-row strong { color: #0f3d22; font-weight: 700; }
    .idc-row.idc-id strong { font-size: 14px; letter-spacing: .06em; color: #1e7e34; }
    .idc-platform { position: relative; margin: 10px 20px 0; }
    .idc-platform .lbl { font-size: 10px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #1e7e34; margin-bottom: 3px; }
    .idc-platform .txt {
        font-size: 11px; line-height: 1.4; color: #2f4f3b; background: #f5fbf6; border-left: 3px solid #1e7e34; border-radius: 6px; padding: 6px 9px;
        height: 58px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; white-space: pre-line;
    }
    .idc-footer {
        position: absolute; left: 0; right: 0; bottom: 0; height: 74px; padding: 0 18px; display: flex; align-items: center; gap: 12px;
        background: linear-gradient(135deg, #dcf3e2 0%, #b8e6c4 100%); border-top: 3px solid #1e7e34;
    }
    .idc-qr { width: 54px; height: 54px; background: #fff; border-radius: 8px; padding: 3px; flex-shrink: 0; }
    .idc-footer .official { font-size: 11.5px; font-weight: 800; letter-spacing: .03em; line-height: 1.25; text-transform: uppercase; }
    .idc-footer small { display: block; margin-top: 3px; font-size: 9.5px; font-weight: 600; color: #3d6b4b; text-transform: none; letter-spacing: 0; }

    @media print {
        @page { size: A4 portrait; margin: 15mm; }
        .print-header { display: none !important; }
        body { background: #fff !important; }
        .idcard-stage { padding: 0; }
        .idcard { box-shadow: none !important; margin: 0 auto; break-inside: avoid; }
    }
</style>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <a href="<?= e(BASE_URL) ?>/admin/candidates.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back to Candidates</a>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print ID Card</button>
            <button class="btn btn-success btn-sm" id="btnCardPdf" onclick="downloadCardPdf()"><i class="bi bi-file-earmark-pdf"></i> Download PDF</button>
        </div>
    </div>
</div>

<div class="idcard-stage">
    <div class="idcard" id="idCard">
        <?php if ($cardLogoUrl): ?><div class="idc-watermark" style="background-image:url('<?= e($cardLogoUrl) ?>')"></div><?php endif; ?>

        <div class="idc-header">
            <?php if ($cardLogoUrl): ?>
                <img class="idc-logo" src="<?= e($cardLogoUrl) ?>" alt="School logo">
            <?php else: ?>
                <div class="idc-logo"><i class="bi bi-mortarboard-fill"></i></div>
            <?php endif; ?>
            <div>
                <div class="idc-school"><?= e($schoolName) ?></div>
                <div class="idc-sub">Student Election Candidate</div>
            </div>
        </div>

        <div class="idc-photo"><img src="<?= e($photoUrl) ?>" alt="Candidate photo"></div>
        <div class="idc-name"><?= e($cand['candidate_name']) ?></div>
        <div class="idc-position"><?= e($positionLabel) ?></div>

        <div class="idc-info">
            <div class="idc-row idc-id"><span>Candidate ID</span><strong><?= e($cand['candidate_id']) ?></strong></div>
            <div class="idc-row"><span>Student ID</span><strong><?= e($cand['student_code']) ?></strong></div>
            <div class="idc-row"><span>Faculty</span><strong><?= e($cand['class_name']) ?></strong></div>
            <div class="idc-row"><span>Batch</span><strong><?= e($cand['batch_label']) ?></strong></div>
            <div class="idc-row"><span>Gender</span><strong><?= e($cand['gender']) ?></strong></div>
        </div>

        <div class="idc-platform">
            <div class="lbl">Candidate Platform</div>
            <div class="txt" title="<?= e($platform) ?>"><?= e($platform !== '' ? $platform : 'No platform provided.') ?></div>
        </div>

        <div class="idc-footer">
            <img class="idc-qr" id="cardQr" alt="QR code">
            <div class="official">Official Election<br>Candidate Card<small><?= e($cand['election_name']) ?></small></div>
        </div>
    </div>
</div>

<?php
$qrText = "Candidate ID: {$cand['candidate_id']}\nStudent ID: {$cand['student_code']}\nCandidate Name: {$cand['candidate_name']}\nPosition: {$positionLabel}";
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/qrcode@1.4.4/build/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script>
const QR_TEXT = ' . json_encode($qrText) . ';
const CARD_FILE = ' . json_encode('candidate_id_card_' . $cand['candidate_id']) . ';
let qrReady = window.QRCode
    ? QRCode.toDataURL(QR_TEXT, { margin: 1, width: 240, errorCorrectionLevel: "M" }).then(u => { document.getElementById("cardQr").src = u; }).catch(() => {})
    : Promise.resolve();

async function downloadCardPdf() {
    if (!window.html2canvas || !window.jspdf) { SJS.toast("PDF libraries could not be loaded. Check your internet connection.", "error"); return; }
    const btn = document.getElementById("btnCardPdf"); btn.disabled = true;
    try {
        await qrReady;
        const card = document.getElementById("idCard");
        const shadow = card.style.boxShadow; card.style.boxShadow = "none";
        const canvas = await html2canvas(card, { scale: 3, useCORS: true, backgroundColor: "#ffffff" });
        card.style.boxShadow = shadow;
        const w = 90, h = w * canvas.height / canvas.width;
        const doc = new window.jspdf.jsPDF({ unit: "mm", format: [w, h], orientation: h >= w ? "portrait" : "landscape" });
        doc.addImage(canvas.toDataURL("image/jpeg", 0.95), "JPEG", 0, 0, w, h);
        doc.save(CARD_FILE + ".pdf");
    } catch (e) {
        console.error(e); SJS.toast("Could not create the PDF.", "error");
    } finally { btn.disabled = false; }
}
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
