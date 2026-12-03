/**
 * Official Election Report (.pptx) generated in the browser with PptxGenJS.
 * Data comes from api/election_report.php. Design = the approved sample (v2):
 * cover photo, navy/blue/gold, light cards, results = table -> charts -> light winner card.
 * Usage: SJSElectionReport.download(electionId, buttonElement)
 */
window.SJSElectionReport = (function () {
    const NAVY = "0E2A5C", BLUE = "1E55B3", SKY = "8CB4EB", ICE = "EAF1FC", ICE2 = "F5F8FE";
    const GOLD = "E9A81A", GOLD_D = "B97F06", CREAM = "FFF6E0", GREEN = "129A5A", GREEN_L = "E3F6EC";
    const INK = "141D2E", MUTED = "5B677A", LINE = "DAE4F3", WHITE = "FFFFFF", SOFTW = "C9D8F2";
    const HEAD = "Cambria", BODY = "Calibri";
    const W = 13.333, H = 7.5;
    const pct = (a, b) => (b ? (a / b) * 100 : 0);
    const f1 = n => n.toFixed(1) + "%";
    const votes = n => n + (n === 1 ? " vote" : " votes");

    // ---------- images (prepared on a canvas: circles for photos/logo, 16:9 crop for the cover) ----------
    function loadImg(url) {
        return new Promise(ok => { const i = new Image(); i.crossOrigin = "anonymous"; i.onload = () => ok(i); i.onerror = () => ok(null); i.src = url; });
    }
    async function circleImage(url, size = 420, pad = 0, bg = null) {
        const img = await loadImg(url); if (!img) return null;
        const c = document.createElement("canvas"); c.width = c.height = size; const x = c.getContext("2d");
        x.beginPath(); x.arc(size / 2, size / 2, size / 2, 0, Math.PI * 2); x.closePath(); x.clip();
        if (bg) { x.fillStyle = bg; x.fillRect(0, 0, size, size); }
        const s = Math.min(img.naturalWidth, img.naturalHeight);
        if (pad) { const inner = size * (1 - pad), r = img.naturalHeight / img.naturalWidth; let w = inner, h = inner * r; if (h > inner) { h = inner; w = inner / r; } x.drawImage(img, (size - w) / 2, (size - h) / 2, w, h); }
        else x.drawImage(img, (img.naturalWidth - s) / 2, (img.naturalHeight - s) / 2, s, s, 0, 0, size, size);
        return c.toDataURL("image/png");
    }
    async function coverImage(url) {
        const img = await loadImg(url); if (!img) return null;
        const tw = 1600, th = 900, c = document.createElement("canvas"); c.width = tw; c.height = th; const x = c.getContext("2d");
        const r = Math.max(tw / img.naturalWidth, th / img.naturalHeight), w = img.naturalWidth * r, h = img.naturalHeight * r;
        x.drawImage(img, (tw - w) / 2, (th - h) / 2, w, h);
        return c.toDataURL("image/jpeg", 0.88);
    }

    // ---------- drawing helpers ----------
    const shadow = () => ({ type: "outer", blur: 14, offset: 3, angle: 90, color: NAVY, opacity: 0.16 });
    function box(sl, x, y, w, h, fill, o = {}) {
        sl.addShape("roundRect", { x, y, w, h, rectRadius: o.radius ?? 0.16, fill: { color: fill, transparency: o.transparency || 0 },
            line: o.line ? { color: o.line, width: o.lw || 1 } : { type: "none" }, shadow: o.shadow ? shadow() : undefined });
    }
    function rect(sl, x, y, w, h, fill, transparency = 0) { sl.addShape("rect", { x, y, w, h, fill: { color: fill, transparency }, line: { type: "none" } }); }
    function txt(sl, x, y, w, h, runs, o = {}) {
        sl.addText(runs, Object.assign({ x, y, w, h, margin: 0, fontFace: BODY, fontSize: 14, color: INK, valign: "top", isTextBox: true, fit: "none" }, o));
    }
    function circle(sl, x, y, d, fill, label, o = {}) {
        sl.addText(label == null ? "" : String(label), { shape: "ellipse", x, y, w: d, h: d, fill: { color: fill }, line: o.outline ? { color: o.outline, width: 3 } : { type: "none" },
            align: "center", valign: "middle", margin: 0, fontFace: BODY, fontSize: o.size || 14, bold: true, color: o.color || WHITE });
    }
    function pill(sl, x, y, w, h, fill, label, size = 11, color = WHITE) {
        sl.addText(label, { shape: "roundRect", rectRadius: h / 2, x, y, w, h, fill: { color: fill }, line: { type: "none" }, align: "center", valign: "middle", margin: 0, fontFace: BODY, fontSize: size, bold: true, color });
    }
    function bar(sl, x, y, w, h, frac, fill, track = ICE) {
        box(sl, x, y, w, h, track, { radius: h / 2 });
        if (frac > 0) box(sl, x, y, Math.max(h, w * frac), h, fill, { radius: h / 2 });
    }
    function table(sl, x, y, rows, colW, o = {}) {
        const rh = o.rh || 0.4, size = o.size || 12, hi = o.highlight || [], total = o.total !== false;
        const data = rows.map((row, i) => row.map((v, j) => {
            const head = i === 0, tot = total && i === rows.length - 1, h = hi.includes(i);
            return { text: String(v), options: {
                bold: head || tot || h, color: head ? WHITE : (h && j === row.length - 1 ? GOLD_D : INK), fontSize: head ? size - 1 : size,
                fill: { color: head ? (o.headFill || NAVY) : tot ? ICE : h ? CREAM : (i % 2 ? WHITE : ICE2) }, align: j === 0 ? "left" : "center" } };
        }));
        sl.addTable(data, { x, y, w: colW.reduce((a, b) => a + b, 0), colW, rowH: rh, fontFace: BODY, valign: "middle", margin: [0, 0.1, 0, 0.1], border: { type: "solid", pt: 0.75, color: WHITE } });
        return rh * rows.length;
    }

    // ---------- the deck ----------
    async function build(R) {
        const pptx = new PptxGenJS(); pptx.layout = "LAYOUT_WIDE";
        pptx.title = R.election.name + " – Official Election Report"; pptx.company = "Somali National University"; pptx.author = "SNU-GM Voting System";
        const logo = await circleImage(R.logo, 420, 0.38, "#FFFFFF");
        const cover = await coverImage(R.campus);
        const photos = {};
        for (const p of R.positions) for (const c of p.candidates) photos[c.student_id] = await circleImage(c.photo, 420);

        const F = R.faculties.filter(f => f.registered > 0);
        const REG = F.reduce((a, f) => a + f.registered, 0), PRE = F.reduce((a, f) => a + f.present, 0), VOT = F.reduce((a, f) => a + f.voted, 0), ABS = REG - PRE;
        const total = 5 + R.positions.length + 1;
        const electionDay = (R.stages.find(s => /election day/i.test(s.name)) || {}).date || R.election.election_day;
        const school = "SOMALI NATIONAL UNIVERSITY";

        const header = (sl, no, title, sub) => {
            txt(sl, 0.6, 0.42, 8, 0.3, `SECTION ${String(no).padStart(2, "0")}  ·  STUDENT UNION ELECTION ${R.election.year}`, { fontSize: 11, bold: true, color: GOLD_D });
            txt(sl, 0.6, 0.72, 10.6, 0.7, title, { fontSize: title.length > 40 ? 28 : 32, bold: true, color: NAVY, fontFace: HEAD });
            txt(sl, 0.6, 1.38, 10.6, 0.4, sub, { fontSize: 15, color: MUTED });
            if (logo) sl.addImage({ data: logo, x: W - 1.35, y: 0.45, w: 0.75, h: 0.75 });
        };
        const footer = (sl, no) => {
            txt(sl, 0.6, 7.02, 9, 0.28, "Somali National University – Galmudug Branch  ·  Official Election Report  ·  Generated " + R.generated_at, { fontSize: 9.5, color: MUTED });
            txt(sl, W - 1.6, 7.02, 1.0, 0.28, `${no} / ${total}`, { fontSize: 9.5, bold: true, color: BLUE, align: "right" });
        };

        // 1. Cover
        let s = pptx.addSlide(); s.background = { color: NAVY };
        if (cover) s.addImage({ data: cover, x: 0, y: 0, w: W, h: H });
        rect(s, 0, 0, 7.6, H, NAVY, 10); rect(s, 7.6, 0, W - 7.6, H, NAVY, 82);
        if (logo) s.addImage({ data: logo, x: 0.75, y: 0.65, w: 1.15, h: 1.15 });
        txt(s, 2.1, 0.7, 5.2, 1.05, [{ text: school, options: { bold: true, fontSize: 16, color: WHITE, breakLine: true } }, { text: "Galmudug Branch", options: { fontSize: 14, color: SOFTW } }], { valign: "middle" });
        pill(s, 0.75, 2.35, 3.3, 0.42, GOLD, `STUDENT UNION ELECTION ${R.election.year}`, 11.5, NAVY);
        txt(s, 0.75, 2.95, 6.6, 1.9, [{ text: "Official", options: { breakLine: true } }, { text: "Election Report" }], { fontSize: 52, bold: true, color: WHITE, fontFace: HEAD, lineSpacingMultiple: 0.92 });
        txt(s, 0.75, 4.85, 6.4, 0.45, `Results, attendance and participation — Academic Year ${R.election.academic_year}`, { fontSize: 15, color: SOFTW });
        [["ELECTION DAY", electionDay], ["PREPARED BY", "Office of Social Affairs"], ["ADMINISTERED BY", "NAJUS Election Committee"]].forEach(([k, v], i) => {
            txt(s, 0.75 + i * 2.2, 5.85, 2.1, 0.28, k, { fontSize: 9.5, bold: true, color: GOLD });
            txt(s, 0.75 + i * 2.2, 6.13, 2.1, 0.6, v, { fontSize: 13, bold: true, color: WHITE });
        });
        txt(s, 0.75, 7.05, 6.4, 0.25, R.election.name + " · " + R.election.id, { fontSize: 9, color: SOFTW });

        // 2. Executive summary
        s = pptx.addSlide(); s.background = { color: WHITE };
        header(s, 2, "Executive Summary", `The ${R.election.year} election at a glance`);
        box(s, 0.6, 2.05, 4.75, 4.7, NAVY, { shadow: true });
        txt(s, 0.95, 2.35, 4.1, 0.3, "IN BRIEF", { fontSize: 11, bold: true, color: GOLD });
        txt(s, 0.95, 2.7, 4.1, 1.3, [{ text: `${VOT} students`, options: { color: GOLD } }, { text: ` voted to choose ${R.positions.length === 2 ? "two" : R.positions.length} Union leader${R.positions.length === 1 ? "" : "s"}` }],
            { fontSize: 22, bold: true, color: WHITE, fontFace: HEAD });
        txt(s, 0.95, 4.15, 4.1, 2.5, [
            { text: `${R.stages.length} official stages took the election from ${R.stages[0].name.toLowerCase()} (${R.stages[0].date}) to ${R.stages[R.stages.length - 1].name.toLowerCase()} (${R.stages[R.stages.length - 1].date}).`, options: { breakLine: true, paraSpaceAfter: 8 } },
            { text: `${PRE} of ${REG} registered students attended and every result is based on valid votes recorded by the voting system.` }], { fontSize: 13, color: SOFTW });
        const xs = 5.65, wt = W - 0.6 - xs, sw3 = (wt - 0.5) / 3, sw2 = (wt - 0.25) / 2;
        [[F.length, "Participating\nfaculties"], [R.positions.length, "Contested\npositions"], [R.candidate_count, "Registered\ncandidates"]].forEach(([v, l], i) => {
            const x = xs + i * (sw3 + 0.25); box(s, x, 2.05, sw3, 2.15, ICE, { shadow: true });
            txt(s, x + 0.3, 2.3, sw3 - 0.5, 0.95, String(v), { fontSize: 46, bold: true, color: NAVY, fontFace: HEAD });
            txt(s, x + 0.3, 3.3, sw3 - 0.5, 0.75, l, { fontSize: 13, color: MUTED });
        });
        [[f1(pct(PRE, REG)), "Attendance rate", CREAM, GOLD_D, PRE / (REG || 1)], [String(VOT), "Students who voted", GREEN_L, GREEN, VOT / (REG || 1)]].forEach(([v, l, fill, c, frac], i) => {
            const x = xs + i * (sw2 + 0.25); box(s, x, 4.45, sw2, 2.3, fill, { shadow: true });
            txt(s, x + 0.35, 4.7, sw2 - 0.6, 1.0, v, { fontSize: 54, bold: true, color: c, fontFace: HEAD });
            txt(s, x + 0.35, 5.8, sw2 - 0.6, 0.4, l, { fontSize: 14, bold: true });
            bar(s, x + 0.35, 6.3, sw2 - 0.7, 0.14, frac, c, WHITE);
        });
        footer(s, 2);

        // 3. Stages
        s = pptx.addSlide(); s.background = { color: WHITE };
        header(s, 3, "Election Administration and Stages", "Official election schedule");
        const n = R.stages.length, ly = 4.25, x0 = 0.95, x1 = W - 0.95, step = n > 1 ? (x1 - x0) / (n - 1) : 0, cw = Math.min(2.35, (W - 1.2) / Math.ceil(n / 2) - 0.2);
        box(s, x0, ly - 0.04, x1 - x0, 0.08, SKY, { radius: 0.04 });
        R.stages.forEach((st, i) => {
            const cx = x0 + i * step, last = i === n - 1, up = i % 2 === 0;
            circle(s, cx - 0.32, ly - 0.32, 0.64, last ? GOLD : BLUE, i + 1, { size: 18, color: last ? NAVY : WHITE, outline: WHITE });
            const cxl = Math.min(Math.max(cx - cw / 2, 0.6), W - 0.6 - cw), cy = up ? 1.95 : 4.9;
            box(s, cxl, cy, cw, 1.85, last ? CREAM : ICE2, { line: last ? GOLD : LINE, shadow: true });
            txt(s, cxl + 0.2, cy + 0.15, cw - 0.4, 0.3, st.date, { fontSize: 12, bold: true, color: last ? GOLD_D : BLUE });
            txt(s, cxl + 0.2, cy + 0.45, cw - 0.4, 0.42, st.name, { fontSize: st.name.length > 18 ? 13 : 15, bold: true, color: NAVY, fontFace: HEAD });
            txt(s, cxl + 0.2, cy + 1.02, cw - 0.4, 0.78, st.desc || "", { fontSize: 11, color: MUTED });
        });
        footer(s, 3);

        // 4. Attendance
        s = pptx.addSlide(); s.background = { color: WHITE };
        header(s, 4, "Faculty Attendance Analysis", `${PRE} of ${REG} registered students attended — an overall attendance rate of ${f1(pct(PRE, REG))}`);
        const aRows = [["Faculty", "Registered", "Present", "Absent", "Rate"]].concat(F.map(f => [f.name, f.registered, f.present, f.registered - f.present, f1(pct(f.present, f.registered))]), [["Total", REG, PRE, ABS, f1(pct(PRE, REG))]]);
        const aRh = Math.min(0.44, 2.75 / aRows.length);
        table(s, 0.6, 2.05, aRows, [2.55, 1.05, 0.9, 0.85, 0.95], { size: 12.5, rh: aRh });
        const best = F.slice().sort((a, b) => pct(b.present, b.registered) - pct(a.present, a.registered))[0];
        if (best) {
            box(s, 0.6, 4.95, 6.3, 1.8, GREEN_L);
            circle(s, 0.85, 5.3, 1.1, GREEN, f1(pct(best.present, best.registered)).replace(".0%", "%"), { size: 17 });
            txt(s, 2.2, 5.2, 4.5, 1.4, [{ text: best.name, options: { bold: true, color: GREEN, breakLine: true } },
                { text: `recorded the highest attendance: ${best.present} of ${best.registered} registered students were present.` }], { fontSize: 13.5, valign: "middle" });
        }
        box(s, 7.2, 2.05, W - 0.6 - 7.2, 4.7, WHITE, { line: LINE, shadow: true });
        txt(s, 7.5, 2.25, 4, 0.3, "PRESENT VS. ABSENT", { fontSize: 11, bold: true, color: BLUE });
        s.addChart(pptx.ChartType.bar, [
            { name: "Present", labels: F.map(f => f.code), values: F.map(f => f.present) },
            { name: "Absent", labels: F.map(f => f.code), values: F.map(f => f.registered - f.present) }],
            { x: 7.4, y: 2.6, w: 5.1, h: 4.0, barDir: "col", barGrouping: "stacked", barGapWidthPct: 55, chartColors: [BLUE, GOLD],
              showLegend: true, legendPos: "t", legendFontSize: 11, legendColor: MUTED, legendFontFace: BODY,
              showValue: true, dataLabelPosition: "ctr", dataLabelColor: WHITE, dataLabelFontSize: 12, dataLabelFontBold: true, dataLabelFormatCode: "0;;;",
              catAxisLabelColor: NAVY, catAxisLabelFontSize: 12, catAxisLabelFontBold: true, catAxisLineColor: LINE, valAxisHidden: true, valGridLine: { style: "none" } });
        footer(s, 4);

        // 5. Voting participation
        s = pptx.addSlide(); s.background = { color: WHITE };
        header(s, 5, "Faculty Voting Participation", `${VOT} students voted — each faculty's share of all voters`);
        box(s, 0.6, 2.05, 4.6, 4.7, WHITE, { line: LINE, shadow: true });
        const cols = [NAVY, BLUE, SKY, GOLD, GREEN, "7E57C2", "26A69A"];
        s.addChart(pptx.ChartType.doughnut, [{ name: "Voters", labels: F.map(f => f.code), values: F.map(f => f.voted) }],
            { x: 0.75, y: 2.2, w: 4.3, h: 4.4, holeSize: 62, chartColors: cols.slice(0, F.length), showLegend: false, showValue: false, showPercent: false, dataBorder: { pt: 1, color: WHITE } });
        txt(s, 1.9, 3.85, 2.0, 0.8, String(VOT), { fontSize: 48, bold: true, color: NAVY, fontFace: HEAD, align: "center" });
        txt(s, 1.9, 4.65, 2.0, 0.3, "students voted", { fontSize: 12, color: MUTED, align: "center" });
        const mx = Math.max(1, ...F.map(f => f.voted)), rowH = Math.min(1.2, 4.7 / Math.max(1, F.length));
        F.forEach((f, i) => {
            const y = 2.05 + i * rowH, h = rowH - 0.18;
            box(s, 5.55, y, W - 0.6 - 5.55, h, i % 2 ? ICE2 : WHITE, { line: LINE });
            circle(s, 5.8, y + (h - 0.5) / 2, 0.5, cols[i % cols.length], f.code.slice(0, 4), { size: f.code.length > 3 ? 9 : 11 });
            txt(s, 6.5, y + h * 0.14, 3.6, 0.35, f.name, { fontSize: 14.5, bold: true, color: NAVY });
            bar(s, 6.5, y + h * 0.6, 3.6, 0.16, (f.voted / mx) * 0.95, cols[i % cols.length]);
            txt(s, 10.35, y, 1.0, h, String(f.voted), { fontSize: 26, bold: true, color: NAVY, fontFace: HEAD, align: "right", valign: "middle" });
            txt(s, 11.45, y, 1.15, h, [{ text: f1(pct(f.voted, VOT)), options: { bold: true, color: GOLD_D, fontSize: 15, breakLine: true } }, { text: "of voters", options: { fontSize: 10, color: MUTED } }], { align: "right", valign: "middle" });
        });
        footer(s, 5);

        // 6.. Results per position (lowest office first, highest last)
        const winners = [];
        R.positions.forEach((p, pi) => {
            const no = 6 + pi, cands = p.candidates.slice().sort((a, b) => b.votes - a.votes), tv = cands.reduce((a, c) => a + c.votes, 0);
            const top = cands[0], second = cands[1] || { votes: 0 }, tie = cands.length > 1 && top.votes === second.votes, decided = tv > 0 && !tie;
            if (decided) winners.push({ pos: p.name, c: top, tv });
            s = pptx.addSlide(); s.background = { color: WHITE };
            header(s, no, `Election Results: ${p.name}`, `${tv} valid votes · ${cands.length} candidate${cands.length === 1 ? "" : "s"}` + (decided ? ` · winning margin ${votes(top.votes - second.votes)}` : tv ? " · tie for first place" : " · no votes recorded"));
            const rows = [["Student ID", "Candidate Name", "Faculty", "Votes Received", "Votes Not Received", "Percentage"]]
                .concat(cands.map(c => [c.student_id, c.name, c.faculty, c.votes, tv - c.votes, f1(pct(c.votes, tv))]), [["Total", "", "", tv, "—", tv ? "100%" : "0%"]]);
            const rh = Math.min(0.36, 2.0 / rows.length);
            const th = table(s, 0.6, 1.95, rows, [1.6, 2.75, 2.6, 1.6, 1.85, 1.73], { size: 12, rh, highlight: decided ? [1] : [], headFill: BLUE });
            const y = 1.95 + th + 0.3, hh = 6.85 - y;
            const pal = [GOLD, BLUE, SKY, "7FA8E0", "B7C9E8"];
            box(s, 0.6, y, 4.35, hh, WHITE, { line: LINE, shadow: true });
            txt(s, 0.85, y + 0.15, 3.9, 0.3, "VOTES RECEIVED", { fontSize: 11, bold: true, color: BLUE });
            const rev = cands.slice().reverse();
            s.addChart(pptx.ChartType.bar, [{ name: "Votes", labels: rev.map(c => c.name), values: rev.map(c => c.votes) }],
                { x: 0.7, y: y + 0.45, w: 4.15, h: hh - 0.55, barDir: "bar", barGapWidthPct: 45, chartColors: rev.map((c, i) => pal[rev.length - 1 - i] || SKY),
                  showLegend: false, showValue: true, dataLabelPosition: "outEnd", dataLabelColor: INK, dataLabelFontSize: 13, dataLabelFontBold: true,
                  catAxisLabelColor: INK, catAxisLabelFontSize: 10.5, catAxisLineColor: LINE, valAxisHidden: true, valAxisMinVal: 0, valAxisMaxVal: Math.max(1, top.votes) + 3, valGridLine: { style: "none" } });
            box(s, 5.15, y, 3.55, hh, WHITE, { line: LINE, shadow: true });
            txt(s, 5.4, y + 0.15, 3.1, 0.3, "SHARE OF VALID VOTES", { fontSize: 11, bold: true, color: BLUE });
            if (tv) s.addChart(pptx.ChartType.doughnut, [{ name: "Share", labels: cands.map(c => c.name.split(" ")[0]), values: cands.map(c => c.votes) }],
                { x: 5.25, y: y + 0.45, w: 3.35, h: hh - 0.55, holeSize: 50, chartColors: pal.slice(0, cands.length), showLegend: true, legendPos: "b", legendFontSize: 10, legendColor: MUTED,
                  showPercent: true, showValue: false, dataLabelColor: WHITE, dataLabelFontSize: 10, dataLabelFontBold: true, dataBorder: { pt: 1, color: WHITE } });
            else txt(s, 5.4, y + hh / 2 - 0.2, 3.1, 0.4, "No votes recorded yet", { fontSize: 13, color: MUTED, align: "center" });
            const wx = 8.9, ww = W - 0.6 - wx;
            box(s, wx, y, ww, hh, CREAM, { line: GOLD, lw: 2, shadow: true });
            if (decided) {
                pill(s, wx + 0.25, y + 0.2, 1.45, 0.34, GREEN, "✓ ELECTED", 10.5);
                txt(s, wx + 1.85, y + 0.2, ww - 2.05, 0.34, p.name.toUpperCase(), { fontSize: 10, bold: true, color: BLUE, valign: "middle" });
                if (photos[top.student_id]) s.addImage({ data: photos[top.student_id], x: wx + 0.25, y: y + 0.7, w: 1.15, h: 1.15 });
                txt(s, wx + 1.55, y + 0.72, ww - 1.75, 0.65, top.name, { fontSize: 16.5, bold: true, fontFace: HEAD });
                txt(s, wx + 1.55, y + 1.4, ww - 1.75, 0.45, [{ text: top.student_id, options: { breakLine: true } }, { text: top.faculty }], { fontSize: 10.5, color: MUTED });
                txt(s, wx + 0.25, y + hh - 0.95, 1.9, 0.7, [{ text: String(top.votes), options: { fontSize: 32, bold: true, color: GOLD_D, fontFace: HEAD } }, { text: "  votes", options: { fontSize: 12, color: MUTED } }], { valign: "bottom" });
                txt(s, wx + 1.9, y + hh - 0.95, ww - 2.15, 0.7, [{ text: f1(pct(top.votes, tv)), options: { fontSize: 22, bold: true, color: BLUE, fontFace: HEAD, breakLine: true } }, { text: `margin ${votes(top.votes - second.votes)}`, options: { fontSize: 10.5, color: MUTED } }], { align: "right", valign: "bottom" });
            } else {
                txt(s, wx + 0.3, y + 0.3, ww - 0.6, hh - 0.6, [{ text: tv ? "TIE FOR FIRST PLACE" : "NO VOTES YET", options: { bold: true, color: GOLD_D, fontSize: 14, breakLine: true } },
                    { text: tv ? "The winner will be decided according to the election rules." : "The winner appears here once votes are recorded.", options: { fontSize: 12, color: MUTED } }], { valign: "middle", align: "center" });
            }
            footer(s, no);
        });

        // Last: overall winners
        s = pptx.addSlide(); s.background = { color: ICE };
        if (logo) s.addImage({ data: logo, x: (W - 0.9) / 2, y: 0.4, w: 0.9, h: 0.9 });
        txt(s, 0.6, 1.4, W - 1.2, 0.35, `SECTION ${String(total).padStart(2, "0")}  ·  SOMALI NATIONAL UNIVERSITY – GALMUDUG BRANCH`, { fontSize: 11, bold: true, color: GOLD_D, align: "center" });
        txt(s, 0.6, 1.72, W - 1.2, 0.75, `Official Election Winners ${R.election.year}`, { fontSize: 36, bold: true, color: NAVY, fontFace: HEAD, align: "center" });
        const list = winners.slice().reverse(); // highest office first on this page
        if (!list.length) txt(s, 0.6, 3.6, W - 1.2, 0.6, "No winners can be declared yet — no decisive votes have been recorded.", { fontSize: 16, color: MUTED, align: "center" });
        const nW = list.length, gap = 0.5, cw2 = Math.min(5.7, (W - 1.2 - gap * (nW - 1)) / Math.max(1, nW)), sx = (W - nW * cw2 - gap * (nW - 1)) / 2;
        list.forEach((wn, i) => {
            const x = sx + i * (cw2 + gap), y = 2.75, c = wn.c, ph = Math.min(1.85, cw2 * 0.33);
            box(s, x, y, cw2, 3.95, WHITE, { line: GOLD, lw: 2, shadow: true });
            if (photos[c.student_id]) s.addImage({ data: photos[c.student_id], x: x + 0.35, y: y + 0.45, w: ph, h: ph });
            circle(s, x + 0.35 + ph - 0.45, y + 0.35, 0.55, GOLD, "★", { size: 16 });
            const tx = x + 0.55 + ph, tw = cw2 - (tx - x) - 0.25;
            const small = nW >= 3;
            pill(s, tx, y + 0.5, Math.min(2.4, tw), small ? 0.5 : 0.36, NAVY, wn.pos.toUpperCase(), small ? 9 : 10);
            txt(s, tx, y + 1.1, tw, 0.85, c.name, { fontSize: small ? 15 : 21, bold: true, color: NAVY, fontFace: HEAD });
            txt(s, tx, y + 2.0, tw, 0.5, [{ text: "ID  ", options: { color: MUTED } }, { text: c.student_id, options: { bold: true, breakLine: true } }, { text: "Faculty  ", options: { color: MUTED } }, { text: c.faculty, options: { bold: true } }], { fontSize: small ? 10.5 : 12 });
            const bw = (cw2 - 1.0) / 2;
            [[String(c.votes), "votes received", GOLD_D], [f1(pct(c.votes, wn.tv)), "of valid votes", BLUE]].forEach(([v, l, col], k) => {
                const bx = x + 0.4 + k * (bw + 0.2);
                box(s, bx, y + 2.65, bw, 1.0, ICE2, { line: LINE });
                txt(s, bx, y + 2.7, bw, 0.6, v, { fontSize: 28, bold: true, color: col, fontFace: HEAD, align: "center" });
                txt(s, bx, y + 3.3, bw, 0.3, l, { fontSize: 11, color: MUTED, align: "center" });
            });
        });
        txt(s, 0.6, 6.95, W - 1.2, 0.3, `${R.election.name} · status ${R.election.status} · generated ${R.generated_at}`, { fontSize: 10, color: MUTED, align: "center" });

        const file = ("SNUGM_Election_Report_" + R.election.id).replace(/[^\w-]+/g, "_") + ".pptx";
        await pptx.writeFile({ fileName: file });
        return file;
    }

    async function download(electionId, btn) {
        if (!window.PptxGenJS) { SJS.toast("PowerPoint library could not be loaded. Check your internet connection.", "error"); return; }
        const old = btn ? btn.innerHTML : null;
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Building...'; }
        try {
            const res = await fetch(SJS.baseUrl + "/api/election_report.php?election_id=" + encodeURIComponent(electionId), { cache: "no-store" }).then(r => r.json());
            if (!res.success) throw new Error(res.message || "Could not load the report data.");
            if (!res.report.positions.length) throw new Error("This election has no candidates yet.");
            const file = await build(res.report);
            SJS.toast("PowerPoint downloaded: " + file, "success");
        } catch (e) { console.error(e); SJS.toast(e.message || "Could not create the PowerPoint.", "error"); }
        finally { if (btn) { btn.disabled = false; btn.innerHTML = old; } }
    }
    return { download, build };
})();
