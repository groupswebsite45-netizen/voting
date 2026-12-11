<?php
/**
 * Send SMS (Social Affairs Officer and Chairperson): choose who gets it (all students, faculties,
 * batches), write it, check exactly what goes out, then send. History of every notice below.
 */
require_once __DIR__ . '/../config/config.php';
requireStaff();

// Active students per faculty and per batch (shown in the selects).
$facRows = $pdo->query("SELECT c.id, c.code, c.name, COUNT(s.id) AS n
                        FROM classes c LEFT JOIN students s ON s.class_id = c.id AND s.status = 'Active'
                        WHERE c.status = 'Active' GROUP BY c.id ORDER BY c.code")->fetchAll();
$batRows = $pdo->query("SELECT b.id, b.class_id, b.name, COUNT(s.id) AS n
                        FROM batches b LEFT JOIN students s ON s.batch_id = b.id AND s.status = 'Active'
                        GROUP BY b.id ORDER BY b.batch_number")->fetchAll();
$allCount = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'")->fetchColumn();
$batchesByFac = [];
foreach ($batRows as $b) $batchesByFac[$b['class_id']][] = $b;

// Active candidates of the current election (audience "Musharaxiinta").
$curElection = getCurrentElection($pdo);
$candList = [];
if ($curElection) {
    $cq = $pdo->prepare("SELECT cd.id, cd.candidate_name AS name, cd.position_id AS pid, cd.position, u.phone
                         FROM candidates cd JOIN students s ON s.id = cd.student_id LEFT JOIN users u ON u.id = s.user_id
                         LEFT JOIN positions p ON p.id = cd.position_id
                         WHERE cd.election_id = ? AND cd.status = 'Active'
                         ORDER BY p.priority, cd.position, cd.candidate_name");
    $cq->execute([(int) $curElection['id']]);
    foreach ($cq as $c) {
        $ph = normalizePhone((string) $c['phone']);
        $candList[] = ['id' => (int) $c['id'], 'name' => $c['name'], 'pid' => (int) $c['pid'], 'position' => $c['position'],
                       'phone' => $ph ? formatPhone($ph) : ''];
    }
}

// Audience "Aan codeyn": the current election must still be open (or not started) and have candidates.
$nvBlock = null;
if (!$curElection) $nvBlock = 'Doorasho hadda ma jirto.';
elseif (in_array($curElection['status'], ['Closed', 'Cancelled'], true) || date('Y-m-d H:i:s') >= electionEndAt($curElection)) $nvBlock = 'Doorashada "' . $curElection['election_name'] . '" waa xirantahay.';
elseif (!electionBallotSize($pdo, (int) $curElection['id'])) $nvBlock = 'Doorashada "' . $curElection['election_name'] . '" weli musharax firfircoon kuma jiro.';

$pageTitle = 'Send SMS';
$activeMenu = 'sms';
require_once __DIR__ . '/../includes/layout_start.php';
?>
<style>
.sms-step { border: 1px solid var(--sjs-border); border-radius: 16px; background: var(--sjs-surface); position: relative; overflow: hidden; }
.sms-step::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 3px; background: linear-gradient(90deg, var(--sjs-green), rgba(30,126,52,.08)); }
.sms-step h6 { font-weight: 800; display: flex; align-items: center; gap: .5rem; margin-bottom: .9rem; }
.sms-step h6 .badge { font-weight: 600; }
.sms-step .form-select { height: 48px; border-radius: 12px; font-weight: 600; }
.aud-summary { display: flex; align-items: center; gap: .75rem; padding: .75rem 1rem; border-radius: 12px; background: rgba(30,126,52,.06); border: 1px solid rgba(30,126,52,.18); }
.aud-summary .ic { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; background: var(--sjs-green); color: #fff; flex-shrink: 0; }
.aud-summary .t { font-size: .78rem; color: var(--sjs-text-muted); }
.aud-summary .v { font-weight: 800; }
.test-row { border: 1px dashed var(--sjs-border); border-radius: 12px; padding: .75rem 1rem; }
.ph-chip { border: 1px solid var(--sjs-border); background: var(--sjs-surface); border-radius: 999px; padding: .15rem .6rem; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: .8rem; cursor: pointer; }
.ph-chip:hover { border-color: var(--sjs-green); color: var(--sjs-green); }
.sms-count { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: .85rem; color: var(--sjs-text-muted); }
.sms-count.over { color: #dc3545; font-weight: 700; }
.chk-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem 1.5rem; }
@media (min-width: 992px) { .chk-grid { grid-template-columns: repeat(4, 1fr); } }
.chk-grid .k { font-size: .7rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--sjs-text-muted); }
.chk-grid .v { font-size: 1.5rem; font-weight: 800; line-height: 1.2; }
.chk-grid .s { font-size: .78rem; color: var(--sjs-text-muted); }
.out-msg { border: 1px solid var(--sjs-border); border-radius: 12px; padding: .7rem .9rem; background: var(--sjs-gray-bg); }
.out-msg + .out-msg { margin-top: .5rem; }
.out-msg .who { font-size: .78rem; color: var(--sjs-text-muted); display: flex; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
.out-msg .txt { white-space: pre-wrap; margin-top: .3rem; }
.sending-card { border: 1px solid var(--sjs-green); border-radius: 16px; background: rgba(30,126,52,.05); }
.bal-card { border: 1px solid rgba(30,126,52,.25); border-radius: 16px; background: rgba(30,126,52,.06); }
.bal-card .ic { width: 46px; height: 46px; border-radius: 12px; display: grid; place-items: center; background: var(--sjs-green); color: #fff; font-size: 1.3rem; flex-shrink: 0; }
.bal-card .t { font-size: .78rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--sjs-text-muted); }
.bal-card .v { font-size: 1.7rem; font-weight: 800; line-height: 1.2; }
.bal-card .s { font-size: .78rem; color: var(--sjs-text-muted); }
.bal-card.low { border-color: rgba(220,53,69,.45); background: rgba(220,53,69,.06); }
.bal-card.low .ic { background: #dc3545; }
.cand-list { max-height: 320px; overflow-y: auto; border: 1px solid var(--sjs-border); border-radius: 12px; }
.cand-list label { display: flex; align-items: center; gap: .6rem; padding: .55rem .9rem; margin: 0; cursor: pointer; border-bottom: 1px solid var(--sjs-border); }
.cand-list label:last-child { border-bottom: 0; }
.cand-list label:hover { background: rgba(30,126,52,.05); }
.cand-list .nm { font-weight: 700; }
.cand-list .ps { font-size: .78rem; color: var(--sjs-text-muted); }
.cand-list .ph { margin-left: auto; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: .78rem; white-space: nowrap; }
.hist-msg { max-width: 340px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
</style>

<div class="bal-card p-3 mb-3 d-flex align-items-center gap-3 flex-wrap" id="balCard">
    <div class="ic"><i class="bi bi-wallet2"></i></div>
    <div class="flex-grow-1">
        <div class="t">SMS Package (Hormuud) — SMS-ka kuu haray</div>
        <div class="v" id="balValue"><span class="spinner-border spinner-border-sm text-success"></span></div>
        <div class="s" id="balNote"></div>
    </div>
    <button type="button" class="btn btn-sm btn-outline-success" id="btnBal" title="Cusboonaysii"><i class="bi bi-arrow-clockwise"></i> Cusboonaysii</button>
</div>

<p class="text-muted mb-3">Dooro cidda loo dirayo, qor fariinta, kadibna hubi sida ay u baxayso <strong>kahor intaan la dirin</strong>.</p>

<!-- Sending now (shown while a notice is going out) -->
<div class="sending-card p-3 mb-3 d-none" id="sendingCard">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div class="fw-bold"><span class="spinner-border spinner-border-sm text-success me-1" id="sendSpin"></span> <span id="sendTitle">Hadda la dirayo</span>
            <span class="text-muted fw-normal small ms-1" id="sendLabel"></span></div>
        <button class="btn btn-sm btn-outline-danger" id="btnStop"><i class="bi bi-stop-circle"></i> Jooji</button>
    </div>
    <div class="progress" style="height:10px"><div class="progress-bar bg-success" id="sendBar" style="width:0%"></div></div>
    <div class="small mt-2" id="sendStats"></div>
</div>

<div class="row g-3">
    <div class="col-12">
        <!-- 1. Who gets it -->
        <div class="sms-step p-3 p-md-4 mb-3">
            <h6><i class="bi bi-people"></i> 1. Cidda loo dirayo</h6>
            <div class="btn-group w-100 mb-3 aud-mode" role="group">
                <input type="radio" class="btn-check" name="audMode" id="modeStudents" value="students" checked>
                <label class="btn btn-outline-success" for="modeStudents"><i class="bi bi-mortarboard"></i> Ardayda</label>
                <input type="radio" class="btn-check" name="audMode" id="modeCands" value="candidates">
                <label class="btn btn-outline-success" for="modeCands"><i class="bi bi-person-badge"></i> Musharaxiinta <span class="badge text-bg-light border ms-1"><?= count($candList) ?></span></label>
                <input type="radio" class="btn-check" name="audMode" id="modeNotVoted" value="notvoted">
                <label class="btn btn-outline-success" for="modeNotVoted"><i class="bi bi-hourglass-split"></i> Aan codeyn</label>
                <input type="radio" class="btn-check" name="audMode" id="modeOne" value="one">
                <label class="btn btn-outline-success" for="modeOne"><i class="bi bi-person"></i> Hal arday</label>
            </div>
            <div id="audOne" class="d-none">
                <label class="form-label fw-semibold small text-uppercase text-muted mb-1" for="oneId">Student ID</label>
                <input type="text" class="form-control" id="oneId" placeholder="Tusaale: B00017802" maxlength="30" autocomplete="off" style="max-width:320px;text-transform:uppercase">
                <div class="form-text">Geli Student ID-ga, ardaygu hoos ayuu ka soo muuqanayaa.</div>
                <div class="cand-list mt-2 d-none" id="oneList"></div>
            </div>
            <div id="audCands" class="d-none">
                <?php if (!$candList): ?>
                    <div class="alert alert-warning py-2 mb-0"><i class="bi bi-info-circle"></i> Doorashada hadda<?= $curElection ? ' (' . e($curElection['election_name']) . ')' : '' ?> musharax firfircoon kuma jiro.</div>
                <?php else: ?>
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small text-uppercase text-muted mb-1" for="audPos">Jagada</label>
                            <select class="form-select" id="audPos"><option value="all">Dhammaan jagooyinka</option></select>
                        </div>
                        <div class="col-12 col-md-6 d-flex gap-2 justify-content-md-end small">
                            <button type="button" class="btn btn-link btn-sm text-decoration-none" id="candAll"><i class="bi bi-check2-square"></i> Dooro dhammaan</button>
                            <button type="button" class="btn btn-link btn-sm text-decoration-none" id="candNone"><i class="bi bi-square"></i> Ka saar dhammaan</button>
                        </div>
                    </div>
                    <div class="cand-list mt-2" id="candList"></div>
                <?php endif; ?>
            </div>
            <div id="audNotVoted" class="d-none mb-3">
                <?php if ($nvBlock): ?>
                    <div class="alert alert-warning py-2 mb-0"><i class="bi bi-info-circle"></i> <?= e($nvBlock) ?> Fariinta "aan codeyn" waxaa la diri karaa marka doorasho furan tahay.</div>
                <?php else: ?>
                    <div class="small text-muted mb-2"><i class="bi bi-box2-heart"></i> Doorashada: <strong><?= e($curElection['election_name']) ?></strong> — ardayda firfircoon ee aan weli codeyn. Hoos ka dooro kulliyad / batch haddii aad rabto.</div>
                    <div class="d-flex flex-wrap gap-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="nvPresent" checked>
                            <label class="form-check-label" for="nvPresent">Kaliya kuwa <strong>Present</strong> ah maanta (kuwa codeyn kara)</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="nvPartial" checked>
                            <label class="form-check-label" for="nvPartial">Ku dar kuwa qayb ka codeeyay (jagooyin qaar ka haray)</label>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="row g-3" id="audStudents">
                <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold small text-uppercase text-muted mb-1" for="audFac">Kulliyadda</label>
                    <select class="form-select" id="audFac">
                        <option value="all">Dhammaan kulliyadaha — <?= $allCount ?> arday</option>
                        <?php foreach ($facRows as $f): ?>
                            <option value="<?= (int) $f['id'] ?>" data-n="<?= (int) $f['n'] ?>" data-label="<?= e($f['code']) ?>" <?= $f['n'] ? '' : 'disabled' ?>><?= e($f['code'] . ' — ' . $f['name']) ?> (<?= (int) $f['n'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold small text-uppercase text-muted mb-1" for="audBat">Batch-ka</label>
                    <select class="form-select" id="audBat" disabled>
                        <option value="all">Dhammaan batch-yada</option>
                    </select>
                </div>
            </div>
            <div class="aud-summary mt-3" id="audSummary"></div>
        </div>

        <!-- 2. What it says -->
        <div class="sms-step p-3 p-md-4 mb-3">
            <h6><i class="bi bi-chat-left-text"></i> 2. Fariinta
                <select class="form-select form-select-sm ms-auto" id="tpl" style="max-width:230px">
                    <option value="">Tusaalooyin…</option>
                    <option value="Guddiga Doorashada NAJUSGM: Doorashadu waa [taariikh], 08:00-20:00. Ardayga Present ah ayaa codeyn kara.">Ogeysiis doorasho</option>
                    <option value="Guddiga Doorashada NAJUSGM: {first_name}, codbixintu waxay xirmaysaa maanta [20:00]. Gal system-ka oo codee.">Xasuusin codbixin</option>
                    <option value="Guddiga Doorashada NAJUSGM: {first_name}, hawlgeli account-kaaga: Sign Up geli Student ID-gaaga {student_id}.">Hawlgeli account-ka</option>
                    <option value="Guddiga Doorashada NAJUSGM: Natiijada doorashada waa la shaaciyay. Mahadsanidin ardaydii codeysay.">Natiijada doorashada</option>
                    <option value="Guddiga Doorashada NAJUSGM: Kulan muhiim ah [taariikh] saacadda [10:00], goobta [meesha]. Fadlan imow.">Kulan</option>
                    <optgroup label="Musharaxiinta">
                        <option value="Guddiga Doorashada NAJUSGM: {first_name}, kulanka musharaxiinta waa [taariikh] saacadda [10:00], goobta [meesha].">Kulanka musharaxiinta</option>
                        <option value="Guddiga Doorashada NAJUSGM: {first_name}, ololuhu wuxuu xirmayaa [taariikh] saacadda [18:00]. Ilaali xeerarka.">Xiritaanka ololaha</option>
                        <option value="Guddiga Doorashada NAJUSGM: {first_name}, musharaxnimadaada jagada {position} waa la ansixiyay. Guul!">Ansixinta musharaxnimada</option>
                    </optgroup>
                </select>
            </h6>
            <textarea class="form-control" id="msg" rows="4" maxlength="459" placeholder="Tusaale: Guddiga Doorashada NAJUSGM: Doorashadu waxay dhacaysaa berri 08:00 subaxnimo."></textarea>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <span class="sms-count" id="msgCount">0/459</span>
                <?php foreach (['{student_name}' => 'magaca ardayga oo dhan', '{first_name}' => 'magaca hore', '{student_id}' => 'Student ID', '{faculty}' => 'kulliyadda', '{date}' => 'taariikhda maanta'] as $ph => $t): ?>
                    <button type="button" class="ph-chip" data-ph="<?= $ph ?>" title="<?= e($t) ?>"><?= $ph ?></button>
                <?php endforeach; ?>
                <button type="button" class="ph-chip cand-only d-none" data-ph="{position}" title="jagada musharaxa">{position}</button>
            </div>
            <div class="form-text">Fariin magaca ardayga ku jiro waxaa loo diraa arday kasta gooni, sidaas darteed arday lambar wadaaga mid walba fariintiisa ayuu helaa (SMS kasta waa la xisaabiyaa). Fariin aan magac lahayn hal mar ayaa loo diraa lambar kasta.</div>
            <div id="prevAlert" class="mt-3"></div>
            <button class="btn btn-outline-success w-100 mt-2" id="btnPreview"><i class="bi bi-eye"></i> Eeg fariinta ka hor intaanad dirin</button>
            <div class="form-text text-center mt-1"><i class="bi bi-info-circle"></i> Badhankan <strong>SMS ma dirayo</strong>. Wuxuu kaliya ku tusayaa inta qof iyo inta SMS ah, iyo sida fariintu ugu muuqanayso ardayga. Dirista dhabta ah waa badhanka cagaaran ee soo baxaya kadib.</div>
        </div>

        <!-- 3. Check it -->
        <div class="d-none" id="checkWrap">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0"><i class="bi bi-clipboard-check"></i> 3. Fariinta sida ay u baxayso (weli lama dirin)</h6>
                <button class="btn btn-sm btn-link text-decoration-none" id="btnEdit"><i class="bi bi-arrow-left"></i> Dib u noqo oo wax ka beddel</button>
            </div>
            <div class="sms-step p-3 p-md-4 mb-3">
                <div class="chk-grid" id="chkGrid"></div>
                <div class="alert alert-warning py-2 small mt-3 mb-0 d-none" id="noPhoneWarn"></div>
            </div>
            <div class="sms-step p-3 p-md-4 mb-3">
                <h6><i class="bi bi-send-check"></i> Sida ay u baxayso <span class="text-muted small fw-normal ms-1" id="encInfo"></span></h6>
                <div id="samples"></div>
            </div>
            <div class="test-row mb-3">
                <div class="fw-semibold small mb-2"><i class="bi bi-phone"></i> Tijaabi kahor: u dir hal fariin lambar adiga kuu gaar ah</div>
                <div class="form-text mt-0 mb-2">Tijaabada magac tusaale ah ayaa la isticmaalayaa (<strong>Axmed Maxamed Cali</strong>, B00000000), ee ma aha xogta arday dhab ah. 1 SMS ayaa laga jarayaa package-ka.</div>
                <div class="d-flex gap-2">
                    <input type="tel" class="form-control" id="testPhone" placeholder="Telephone number" maxlength="16" inputmode="tel" style="max-width:260px">
                    <button class="btn btn-outline-success" id="btnTest"><i class="bi bi-send"></i> U dir tijaabo</button>
                </div>
                <div class="small mt-2" id="testResult"></div>
            </div>
            <div class="test-row mb-3" id="pinWrap">
                <label class="fw-semibold small mb-2 d-block" for="sendPin"><i class="bi bi-shield-lock"></i> Password-ka dirista SMS-ka</label>
                <input type="password" class="form-control" id="sendPin" inputmode="numeric" maxlength="8" autocomplete="off" placeholder="••••" style="max-width:260px">
                <div class="form-text">Fariin kasta oo la dirayo password ayay u baahan tahay. Waxaa lagu beddelaa General Settings.</div>
                <div class="small text-danger mt-1" id="pinError"></div>
            </div>
            <button class="btn btn-success btn-lg w-100 mb-3" id="btnSend"><i class="bi bi-send"></i> <span id="sendBtnText">U dir</span></button>
        </div>
    </div>

</div>

<!-- History -->
<div class="card rounded-4 mt-1">
    <div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-clock-history"></i> Fariimihii la diray</h6>
        <div class="table-responsive">
            <table class="table table-hover align-middle small mb-0">
                <thead><tr><th>Taariikh</th><th>Cidda</th><th>Fariinta</th><th class="text-end">Tirada</th><th class="text-end">La diray</th><th class="text-end">Fashil</th><th>Xaalad</th><th>Qofka diray</th><th></th></tr></thead>
                <tbody id="histBody"><tr><td colspan="9" class="text-center text-muted py-3">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Detail -->
<div class="modal fade" id="detailModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="detTitle">Faahfaahin</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="out-msg mb-3"><div class="txt" id="detMsg"></div></div>
                <table class="table table-sm small align-middle mb-0">
                    <thead><tr><th>Telephone</th><th>Ardayga</th><th>Xaalad</th><th>Waqti</th></tr></thead>
                    <tbody id="detBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>const SMS_BATCHES = ' . json_encode($batchesByFac) . '; const SMS_ALL = ' . $allCount
    . '; const NV_BLOCKED = ' . ($nvBlock ? 'true' : 'false')
    . '; const SMS_CANDS = ' . json_encode($candList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . <<<'JS'
<script>
(() => {
const API = SJS.baseUrl + "/api/sms_broadcast.php";
const $ = id => document.getElementById(id);
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const msg = $("msg");
let preview = null;

// ---------- SMS package balance (Hormuud, free to check) ----------
let balance = null;
async function loadBalance() {
    const btn = $("btnBal"); btn.disabled = true;
    $("balValue").innerHTML = `<span class="spinner-border spinner-border-sm text-success"></span>`;
    const res = await SJS.api(API + "?action=balance");
    btn.disabled = false;
    $("balCard").classList.remove("low");
    if (res.success && res.mode !== "hormuud") {
        balance = null;
        $("balValue").textContent = "Test mode";
        $("balNote").textContent = "SMS dhab ah lama dirayo, sidaas darteed package lama isticmaalayo.";
    } else if (res.success) {
        balance = +res.balance;
        $("balValue").textContent = balance.toLocaleString("en-US") + " SMS";
        $("balNote").textContent = "La hubiyay " + res.checked_at + (balance < 100 ? " — package-ku wuu dhammaanayaa, ku shubo." : "");
        $("balCard").classList.toggle("low", balance < 100);
    } else {
        balance = null;
        $("balValue").textContent = "—";
        $("balNote").textContent = res.message || "Lama heli karo tirada SMS-ka.";
    }
}
$("btnBal").addEventListener("click", loadBalance);
loadBalance();

// ---------- 1. audience: faculty -> batch ----------
const fac = $("audFac"), bat = $("audBat");
function fillBatches() {
    const list = SMS_BATCHES[fac.value] || [];
    const facOpt = fac.selectedOptions[0];
    bat.innerHTML = `<option value="all">Dhammaan batch-yada${fac.value === "all" ? "" : " — " + facOpt.dataset.n + " arday"}</option>`
        + list.map(b => `<option value="${b.id}" ${+b.n ? "" : "disabled"}>${esc(b.name)} (${b.n})</option>`).join("");
    bat.disabled = fac.value === "all";
}
// ---------- 1b. audience: candidates of the current election ----------
const mode = () => document.querySelector('input[name="audMode"]:checked').value;
const posSel = $("audPos"), candBox = $("candList");
if (posSel) {
    const seen = new Map();
    SMS_CANDS.forEach(c => { if (!seen.has(c.pid)) seen.set(c.pid, { name: c.position, n: 0 }); seen.get(c.pid).n++; });
    posSel.innerHTML = `<option value="all">Dhammaan jagooyinka — ${SMS_CANDS.length} musharax</option>`
        + [...seen].map(([id, p]) => `<option value="${id}">${esc(p.name)} (${p.n})</option>`).join("");
}
function fillCands() {
    if (!candBox) return;
    const list = SMS_CANDS.filter(c => posSel.value === "all" || String(c.pid) === posSel.value);
    candBox.innerHTML = list.map(c => `<label><input type="checkbox" class="form-check-input mt-0 cand-chk" value="${c.id}" ${c.phone ? "checked" : "disabled"}>
        <span><span class="nm">${esc(c.name)}</span><br><span class="ps">${esc(c.position)}</span></span>
        <span class="ph ${c.phone ? "" : "text-warning"}">${c.phone ? esc(c.phone) : "telephone ma leh"}</span></label>`).join("");
}
const chosenCands = () => candBox ? [...candBox.querySelectorAll(".cand-chk:checked")].map(x => x.value) : [];
function setMode() {
    const c = mode() === "candidates", one = mode() === "one", nv = mode() === "notvoted";
    $("audStudents").classList.toggle("d-none", c || one || (nv && NV_BLOCKED));
    $("audNotVoted").classList.toggle("d-none", !nv);
    $("audCands").classList.toggle("d-none", !c);
    $("audOne").classList.toggle("d-none", !one);
    if (one) $("oneId").focus();
    document.querySelectorAll(".cand-only").forEach(x => x.classList.toggle("d-none", !c));
    summary(); invalidate();
}
document.querySelectorAll('input[name="audMode"]').forEach(r => r.addEventListener("change", setMode));
if (posSel) {
    posSel.addEventListener("change", () => { fillCands(); summary(); invalidate(); });
    candBox.addEventListener("change", () => { summary(); invalidate(); });
    $("candAll").addEventListener("click", () => { candBox.querySelectorAll(".cand-chk:not(:disabled)").forEach(x => x.checked = true); summary(); invalidate(); });
    $("candNone").addEventListener("click", () => { candBox.querySelectorAll(".cand-chk").forEach(x => x.checked = false); summary(); invalidate(); });
    fillCands();
}

// ---------- 1c. audience: one student by Student ID ----------
let oneStudent = null, oneTimer = null;
function renderOne(list) {
    const box = $("oneList");
    box.classList.toggle("d-none", !list);
    if (!list) return;
    if (!list.length) { box.innerHTML = `<div class="p-3 text-muted small"><i class="bi bi-search"></i> Arday Student ID-gan leh lama helin.</div>`; return; }
    box.innerHTML = list.map((r, i) => `<label><input type="radio" name="oneStu" class="form-check-input mt-0" value="${i}" ${r.phone && r.active ? "" : "disabled"} ${list.length === 1 && r.phone && r.active ? "checked" : ""}>
        <span><span class="nm">${esc(r.name)}</span><br><span class="ps">${esc(r.student_id)} · ${esc(r.faculty)}${r.batch ? " · " + esc(r.batch) : ""}${r.active ? "" : " · <span class=\"text-danger\">Inactive</span>"}</span></span>
        <span class="ph ${r.phone ? "" : "text-warning"}">${r.phone ? esc(r.phone) : "telephone ma leh"}</span></label>`).join("");
    box.querySelectorAll('input[name="oneStu"]').forEach(x => x.addEventListener("change", () => { oneStudent = list[+x.value]; summary(); invalidate(); }));
    oneStudent = list.length === 1 && list[0].phone && list[0].active ? list[0] : null;
}
$("oneId").addEventListener("input", function () {
    oneStudent = null; summary(); invalidate();
    clearTimeout(oneTimer);
    const q = this.value.trim();
    if (q.length < 2) { renderOne(null); return; }
    oneTimer = setTimeout(async () => {
        const res = await SJS.api(API + "?action=find_student&q=" + encodeURIComponent(q));
        if (this.value.trim() !== q) return;          // typed on meanwhile
        renderOne(res.success ? res.data : []); summary();
    }, 300);
});

function selection() {
    if (mode() === "one") return { one: oneStudent ? oneStudent.student_id : "", all: false, fac: [], bat: [] };
    if (mode() === "candidates") return { cands: chosenCands(), all: false, fac: [], bat: [] };
    const s = fac.value === "all" ? { all: true, fac: [], bat: [] }
        : bat.value === "all" ? { all: false, fac: [fac.value], bat: [] } : { all: false, fac: [], bat: [bat.value] };
    if (mode() === "notvoted") Object.assign(s, { notvoted: true, present: !!$("nvPresent")?.checked, partial: !!$("nvPartial")?.checked });
    return s;
}
// "Aan codeyn": the live number of students who have not voted (asks the server, sends nothing).
let nvTimer = null, nvSeq = 0;
function notVotedSummary() {
    const box = $("audSummary");
    const where = fac.value === "all" ? "Dhammaan kulliyadaha" : (bat.value === "all" ? fac.selectedOptions[0].dataset.label + " — dhammaan batch-yada"
        : fac.selectedOptions[0].dataset.label + " — " + bat.selectedOptions[0].textContent.replace(/ \(\d+\)$/, ""));
    const head = `<div class="ic"><i class="bi bi-hourglass-split"></i></div><div><div class="t">Fariintu waxay gaaraysaa ardayda aan weli codeyn</div><div class="v">`;
    if (NV_BLOCKED) { box.innerHTML = head + `—</div></div>`; return; }
    box.innerHTML = head + `${esc(where)} · <span class="spinner-border spinner-border-sm text-success"></span></div></div>`;
    clearTimeout(nvTimer);
    const seq = ++nvSeq;
    nvTimer = setTimeout(async () => {
        const res = await SJS.api(API, { method: "POST", body: formData("count") });
        if (seq !== nvSeq || mode() !== "notvoted") return;
        box.innerHTML = head + esc(where) + (res.success
            ? ` · ${res.students} arday` + ($("nvPresent").checked ? " (Present maanta)" : "") + `</div><div class="t">${res.with_phone} ka mid ah ayaa leh lambar telephone sax ah</div></div>`
            : `</div><div class="t text-danger">${esc(res.message)}</div></div>`);
    }, 250);
}
function summary() {
    let label, n;
    if (mode() === "notvoted") return notVotedSummary();
    if (mode() === "one") {
        $("audSummary").innerHTML = `<div class="ic"><i class="bi bi-person-fill"></i></div><div><div class="t">Fariintu waxay gaaraysaa</div><div class="v">${oneStudent ? esc(oneStudent.name) + " · " + esc(oneStudent.student_id) + " · " + esc(oneStudent.phone) : "Weli arday lama dooran"}</div></div>`;
        return;
    }
    if (mode() === "candidates") {
        const k = chosenCands().length;
        const pos = posSel && posSel.value !== "all" ? posSel.selectedOptions[0].textContent.replace(/ \(\d+\)$/, "") : "Dhammaan jagooyinka";
        $("audSummary").innerHTML = `<div class="ic"><i class="bi bi-person-badge-fill"></i></div><div><div class="t">Fariintu waxay gaaraysaa</div><div class="v">Musharaxiinta · ${esc(pos)} · ${k} musharax</div></div>`;
        return;
    }
    if (fac.value === "all") { label = "Dhammaan ardayda (kulliyad iyo batch walba)"; n = SMS_ALL; }
    else {
        const o = fac.selectedOptions[0];
        if (bat.value === "all") { label = o.textContent.replace(/ \(\d+\)$/, "") + " — dhammaan batch-yada"; n = o.dataset.n; }
        else { const b = (SMS_BATCHES[fac.value] || []).find(x => String(x.id) === bat.value); label = o.dataset.label + " — " + b.name; n = b.n; }
    }
    $("audSummary").innerHTML = `<div class="ic"><i class="bi bi-people-fill"></i></div><div><div class="t">Fariintu waxay gaaraysaa</div><div class="v">${esc(label)} · ${n} arday</div></div>`;
}
["nvPresent", "nvPartial"].forEach(id => $(id)?.addEventListener("change", () => { summary(); invalidate(); }));
fac.addEventListener("change", () => { fillBatches(); summary(); invalidate(); });
bat.addEventListener("change", () => { summary(); invalidate(); });
fillBatches(); summary();

// ---------- 2. message ----------
const GSM = /^[A-Za-z0-9 \r\n@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ!"#¤%&'()*+,\-.\/:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\\[~\]|€]*$/;
function parts(t) {
    const gsm = GSM.test(t); let len = [...t].length;
    if (gsm) len += (t.match(/[\^{}\\\[~\]|€]/g) || []).length;
    const one = gsm ? 160 : 70, multi = gsm ? 153 : 67;
    return { len, gsm, parts: len === 0 ? 0 : (len <= one ? 1 : Math.ceil(len / multi)) };
}
// Placeholders are counted as a typical value (the braces are gone in the sent text).
const TYPICAL = { "{student_name}": "Cabdiraxmaan Maxamed Cali Xasan", "{first_name}": "Cabdiraxmaan", "{student_id}": "B00012345", "{faculty}": "SC", "{position}": "Guddoomiye", "{date}": "04/12/2026" };
const filled = t => t.replace(/\{(student_name|first_name|student_id|faculty|position|date)\}/g, m => TYPICAL[m]);
function counter() {
    const p = parts(filled(msg.value)), c = $("msgCount");
    c.textContent = [...msg.value].length + "/459 · " + p.parts + " SMS" + (p.gsm ? "" : " (Unicode)")
        + (p.parts > 1 ? " — fariintan waxay qaadanaysaa " + p.parts + " SMS qof kasta (" + (p.gsm ? 160 : 70) + " xaraf = 1 SMS). Gaabi si ay hal SMS u noqoto." : "");
    c.classList.toggle("over", p.parts > 1);
}
msg.addEventListener("input", () => { counter(); invalidate(); });
document.querySelectorAll(".ph-chip").forEach(b => b.addEventListener("click", () => {
    const s = msg.selectionStart ?? msg.value.length, e = msg.selectionEnd ?? s;
    msg.value = msg.value.slice(0, s) + b.dataset.ph + msg.value.slice(e);
    msg.focus(); msg.selectionStart = msg.selectionEnd = s + b.dataset.ph.length;
    counter(); invalidate();
}));
$("tpl").addEventListener("change", function () { if (this.value) { msg.value = this.value; counter(); invalidate(); msg.focus(); } this.value = ""; });

function formData(action) {
    const s = selection(), fd = new FormData();
    fd.append("action", action); fd.append("message", msg.value);
    if (s.cands) { fd.append("candidates_mode", "1"); s.cands.forEach(id => fd.append("candidates[]", id)); }
    if (s.all) fd.append("all", "1");
    if (s.notvoted) { fd.append("notvoted", "1"); if (s.present) fd.append("present_only", "1"); if (s.partial) fd.append("include_partial", "1"); }
    if (s.one !== undefined) fd.append("student_code", s.one);
    if (action === "create") fd.append("send_pin", $("sendPin").value);
    s.fac.forEach(id => fd.append("faculties[]", id)); s.bat.forEach(id => fd.append("batches[]", id));
    return fd;
}
function invalidate() { preview = null; $("checkWrap").classList.add("d-none"); $("prevAlert").innerHTML = ""; }

// ---------- 3. check ----------
$("btnPreview").addEventListener("click", async () => {
    const btn = $("btnPreview"); btn.disabled = true;
    const res = await SJS.api(API, { method: "POST", body: formData("preview") });
    btn.disabled = false;
    if (!res.success) { $("prevAlert").innerHTML = `<div class="alert alert-danger py-2 mb-0">${esc(res.message)}</div>`; return; }
    preview = res;
    const k = (key, v, sub) => `<div><div class="k">${key}</div><div class="v">${v}</div><div class="s">${sub}</div></div>`;
    $("chkGrid").innerHTML =
        k("Inta qof", res.students, esc(res.label)) +
        k("Inta fariin", res.recipients, "loo dirayo " + res.phones + " lambar") +
        k("SMS laga jarayo", res.sms, balance !== null ? "package-ka (kuu haray " + balance.toLocaleString("en-US") + ")" : "package-ka") +
        k("Nooca", res.mode === "test" ? "Tijaabo" : "Dhab ah", res.mode === "test" ? "SMS dhab ah lama dirayo" : "SMS-ku wuxuu gaarayaa ardayda");
    const notEnough = balance !== null && res.mode !== "test" && res.sms > balance;
    const warns = [];
    if (res.no_phone) warns.push(`<i class="bi bi-exclamation-triangle"></i> ${res.no_phone} arday lambar telephone sax ah ma laha, looma diri doono.`);
    if (res.sms > res.recipients) warns.push(`<i class="bi bi-exclamation-octagon"></i> <strong>Fariintu waa dheer tahay (ka badan 160 xaraf):</strong> qof kasta wuxuu qaadanayaa ${Math.round(res.sms / res.recipients * 10) / 10} SMS, wadar ${res.sms} SMS. Gaabi fariinta si ay hal SMS u noqoto.`);
    if (notEnough) warns.push(`<i class="bi bi-wallet2"></i> <strong>Package-ku kuma filna:</strong> fariintan waxay u baahan tahay ${res.sms} SMS, adigu waxaa kuu haray ${balance}. Package-ka ku shubo, ama cidda yaree.`);
    $("noPhoneWarn").classList.toggle("d-none", !warns.length);
    $("noPhoneWarn").innerHTML = warns.join("<br>");
    $("btnSend").disabled = notEnough;
    $("pinWrap").classList.remove("d-none"); $("sendPin").value = ""; $("pinError").textContent = "";
    const first = res.samples[0];
    $("encInfo").textContent = (first.encoding === "GSM" ? "GSM — 160 xaraf hal SMS" : "Unicode — 70 xaraf hal SMS");
    $("samples").innerHTML = res.samples.map(x => `<div class="out-msg"><div class="who"><span><strong>${esc(x.phone)}</strong> · ${esc(x.names)}</span><span>${x.chars} xaraf · ${x.parts} SMS</span></div><div class="txt">${esc(x.text)}</div></div>`).join("")
        + (res.recipients > res.samples.length ? `<div class="small text-muted mt-2">… iyo ${res.recipients - res.samples.length} kale.</div>` : "");
    $("sendBtnText").textContent = "U dir " + res.recipients + (res.recipients === 1 ? " qof" : " qof") + " (" + res.sms + " SMS)";
    $("checkWrap").classList.remove("d-none");
    $("checkWrap").scrollIntoView({ behavior: "smooth", block: "start" });
});
$("btnEdit").addEventListener("click", () => { invalidate(); msg.focus(); });

// ---------- send ----------
let running = null;
$("btnSend").addEventListener("click", () => {
    if (!preview) return;
    if (!/^\d{4,8}$/.test($("sendPin").value)) { $("pinError").textContent = "Geli password-ka dirista SMS-ka."; $("sendPin").focus(); return; }
    SJS.confirmAction(`Ma hubtaa inaad u dirto ${preview.recipients} fariin (${preview.sms} SMS) — ${preview.label}? Marka la diro dib looma soo celin karo.`, async () => {
        $("btnSend").disabled = true;
        const res = await SJS.api(API, { method: "POST", body: formData("create") });
        $("btnSend").disabled = false;
        if (!res.success) { if (res.pin) { $("pinError").textContent = res.message; $("sendPin").select(); } SJS.toast(res.message, "danger"); return; }
        msg.value = ""; counter(); fac.value = "all"; fillBatches(); fillCands(); summary(); invalidate();
        run(res.progress);
    });
});
function showProgress(p) {
    $("sendingCard").classList.remove("d-none");
    const pct = p.total ? Math.round(100 * p.done / p.total) : 0;
    $("sendBar").style.width = pct + "%";
    $("sendLabel").textContent = "· " + (p.label || "");
    $("sendStats").innerHTML = `<strong>${p.done}</strong> / ${p.total} · <span class="text-success">${p.sent} la diray</span>` + (p.failed ? ` · <span class="text-danger">${p.failed} fashilmay</span>` : "");
    const live = p.status === "Sending";
    $("sendSpin").classList.toggle("d-none", !live); $("btnStop").classList.toggle("d-none", !live);
    $("sendTitle").textContent = live ? "Hadda la dirayo" : (p.status === "Done" ? "Waa la diray ✔" : "Waa la joojiyay");
}
async function run(p) {
    running = p.id; showProgress(p);
    while (running === p.id && p.status === "Sending") {
        const fd = new FormData(); fd.append("action", "send_chunk"); fd.append("id", p.id);
        const res = await SJS.api(API, { method: "POST", body: fd });
        if (!res.success) { SJS.toast(res.message, "danger"); break; }
        p = res.progress; showProgress(p);
        if (res.busy) await new Promise(r => setTimeout(r, 1500));
    }
    if (running === p.id) running = null;
    loadHistory(); loadBalance();
    if (p.status === "Done") SJS.toast(`Waa la diray: ${p.sent} fariin` + (p.failed ? `, ${p.failed} fashilmay` : ""), p.failed ? "warning" : "success");
}
$("btnStop").addEventListener("click", async () => {
    if (!running) return;
    const fd = new FormData(); fd.append("action", "stop"); fd.append("id", running);
    const res = await SJS.api(API, { method: "POST", body: fd });
    if (res.success) { const id = running; running = null; showProgress(res.progress); loadHistory(); }
});

// ---------- one test SMS to a number of your own ----------
$("btnTest").addEventListener("click", async () => {
    const fd = formData("test_send"); fd.append("phone", $("testPhone").value);
    const btn = $("btnTest"); btn.disabled = true; btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> Waa la dirayaa…`;
    const res = await SJS.api(API, { method: "POST", body: fd });
    btn.disabled = false; btn.innerHTML = `<i class="bi bi-send"></i> U dir tijaabo`;
    $("testResult").innerHTML = `<span class="${res.success ? "text-success" : "text-danger"}"><i class="bi ${res.success ? "bi-check-circle" : "bi-x-circle"}"></i> ${esc(res.message)}</span>`;
});

// ---------- history ----------
const badge = s => ({ Done: "bg-success", Sending: "bg-primary", Stopped: "bg-secondary" }[s] || "bg-secondary");
const statusSo = s => ({ Done: "La diray", Sending: "Socda", Stopped: "La joojiyay" }[s] || s);
async function loadHistory() {
    const res = await SJS.api(API + "?action=list");
    const rows = res.data || [];
    $("histBody").innerHTML = rows.length ? rows.map(r => `<tr>
        <td class="text-nowrap">${esc(r.created_at.slice(0, 16))}</td>
        <td>${esc(r.target_label)}</td>
        <td><div class="hist-msg" title="${esc(r.message)}">${esc(r.message)}</div></td>
        <td class="text-end">${r.total}</td><td class="text-end text-success">${r.sent}</td>
        <td class="text-end ${+r.failed ? "text-danger fw-bold" : "text-muted"}">${r.failed}</td>
        <td><span class="badge ${badge(r.status)}">${statusSo(r.status)}</span></td>
        <td>${esc(r.sender || "")}</td>
        <td class="text-nowrap text-end">
            <button class="btn btn-sm btn-outline-secondary" onclick="smsDetail(${r.id})" title="Eeg"><i class="bi bi-eye"></i></button>
            ${r.status === "Stopped" && +r.sent + +r.failed < +r.total ? `<button class="btn btn-sm btn-outline-primary" onclick="smsAgain(${r.id}, 'resume')" title="Sii wad"><i class="bi bi-play"></i></button>` : ""}
            ${+r.failed && r.status !== "Sending" ? `<button class="btn btn-sm btn-outline-danger" onclick="smsAgain(${r.id}, 'retry_failed')" title="Dib u dir kuwii fashilmay"><i class="bi bi-arrow-repeat"></i></button>` : ""}
        </td></tr>`).join("") : `<tr><td colspan="9" class="text-center text-muted py-3">Weli fariin lama dirin.</td></tr>`;
}
window.smsDetail = async id => {
    const res = await SJS.api(API + "?action=detail&id=" + id);
    if (!res.success) return SJS.toast(res.message, "danger");
    const b = res.broadcast;
    $("detTitle").textContent = b.target_label + " · " + b.created_at.slice(0, 16);
    $("detMsg").textContent = b.message;
    const st = { Sent: "bg-success", Test: "bg-warning text-dark", Failed: "bg-danger", Pending: "bg-secondary" };
    $("detBody").innerHTML = res.recipients.map(r => `<tr><td class="text-nowrap">${esc(r.phone_fmt)}</td><td>${esc(r.student_names)}</td>
        <td><span class="badge ${st[r.status]}">${r.status}</span>${r.error ? `<div class="text-danger" style="font-size:11px">${esc(r.error)}</div>` : ""}</td>
        <td class="text-nowrap">${esc((r.sent_at || "").slice(11, 19))}</td></tr>`).join("");
    bootstrap.Modal.getOrCreateInstance($("detailModal")).show();
};
window.smsAgain = (id, action) => {
    const q = action === "resume" ? "Sii wad dirista fariintan (kuwii aan weli loo dirin)?" : "Dib ugu dir kuwii fashilmay?";
    SJS.confirmAction(q, async () => {
        const fd = new FormData(); fd.append("action", action); fd.append("id", id);
        const res = await SJS.api(API, { method: "POST", body: fd });
        if (!res.success) return SJS.toast(res.message, "danger");
        run(res.progress);
    });
};

counter(); loadHistory();
// A notice still going out (e.g. the page was reloaded while sending): carry on.
SJS.api(API + "?action=active").then(r => { if (r.progress && !running) run(r.progress); });
})();
</script>
JS;
require_once __DIR__ . '/../includes/layout_end.php';
