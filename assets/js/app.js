/**
 * Shared front-end helpers: AJAX wrapper, toasts, delete confirmation,
 * DataTables defaults. Reused by every portal.
 */

const SJS = (() => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const baseUrl = document.querySelector('meta[name="base-url"]')?.content || '';

    function toast(message, type = 'success') {
        const wrap = document.getElementById('toastStack') || (() => {
            const el = document.createElement('div');
            el.id = 'toastStack';
            el.className = 'toast-container position-fixed top-0 end-0 p-3';
            el.style.zIndex = 2000;
            document.body.appendChild(el);
            return el;
        })();

        const id = 't' + Date.now();
        const bg = { success: 'bg-success', error: 'bg-danger', warning: 'bg-warning', info: 'bg-info' }[type] || 'bg-success';
        wrap.insertAdjacentHTML('beforeend', `
            <div id="${id}" class="toast align-items-center text-white ${bg} border-0" role="alert">
                <div class="d-flex">
                    <div class="toast-body">${message}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>`);
        const toastEl = document.getElementById(id);
        const t = new bootstrap.Toast(toastEl, { delay: 4000 });
        t.show();
        toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    }

    // The form being submitted, so a server reply with "errors" can be shown under its fields.
    let lastForm = null;
    document.addEventListener('submit', e => { lastForm = e.target; }, true);

    function clearFieldErrors(form) {
        if (!form) return;
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.sjs-field-error').forEach(el => el.remove());
    }

    /** errors = { fieldName: "message" } -> red text under each matching input (like "This Student ID is already in use."). */
    function showFieldErrors(form, errors) {
        clearFieldErrors(form);
        let first = null;
        Object.entries(errors || {}).forEach(([name, msg]) => {
            const input = form.querySelector('[name="' + name + '"]') || form.querySelector('[name="' + name + '[]"]');
            if (!input) return;
            input.classList.add('is-invalid');
            const box = document.createElement('div');
            box.className = 'sjs-field-error invalid-feedback d-block fw-semibold';
            box.textContent = msg;
            const anchor = input.closest('.input-group, .lp-input-group') || input;
            anchor.insertAdjacentElement('afterend', box);
            const clear = () => { input.classList.remove('is-invalid'); box.remove(); };
            input.addEventListener('input', clear, { once: true });
            input.addEventListener('change', clear, { once: true });
            if (!first) first = input;
        });
        if (first) { first.focus({ preventScroll: true }); first.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    }

    async function api(url, options = {}) {
        const opts = Object.assign({ headers: {} }, options);
        opts.headers = Object.assign({ 'X-Requested-With': 'XMLHttpRequest' }, opts.headers);

        if (opts.body instanceof FormData) {
            if (!opts.body.has('csrf_token')) opts.body.append('csrf_token', csrfToken);
        } else if (opts.method && opts.method.toUpperCase() !== 'GET') {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = csrfToken;
            if (typeof opts.body === 'object') opts.body = JSON.stringify(opts.body);
        }

        const res = await fetch(url, opts);
        let data;
        try { data = await res.json(); } catch (e) { data = { success: false, message: 'Unexpected server response.' }; }
        if (!res.ok && !data.message) data.message = 'Request failed (' + res.status + ').';
        const method = (opts.method || 'GET').toUpperCase();
        if (method !== 'GET' && lastForm && document.body.contains(lastForm)) {
            if (data.errors) showFieldErrors(lastForm, data.errors);
            else clearFieldErrors(lastForm);
        }
        return data;
    }

    function confirmAction(message, onConfirm) {
        const modalEl = document.getElementById('confirmModal');
        if (!modalEl) { if (confirm(message)) onConfirm(); return; }
        document.getElementById('confirmModalBody').textContent = message;
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const btn = document.getElementById('confirmModalBtn');
        const clone = btn.cloneNode(true);
        btn.parentNode.replaceChild(clone, btn);
        clone.addEventListener('click', () => { modal.hide(); onConfirm(); });
        modal.show();
    }

    /**
     * Keeps the "#" column counting 1, 2, 3... in the order rows are actually shown
     * (after search, filters and sorting), so a filtered list, print-out or export
     * always starts at 1 instead of showing the original record positions.
     */
    function renumber() {
        const api = this.api();
        const idx = api.columns().header().toArray().findIndex(h => h.textContent.trim() === '#');
        if (idx < 0) return;
        const start = api.page.info().start;
        const nodes = api.column(idx, { page: 'current' }).nodes().toArray();
        const pad = nodes.length && /^0\d/.test(nodes[0].textContent.trim());
        nodes.forEach((cell, i) => { const n = String(start + i + 1); cell.textContent = pad ? n.padStart(2, '0') : n; });
    }

    function dataTableDefaults(extra = {}) {
        const userDraw = extra.drawCallback;
        if (userDraw) extra = Object.assign({}, extra, { drawCallback: function (s) { userDraw.call(this, s); renumber.call(this); } });
        return Object.assign({
            drawCallback: renumber,
            responsive: true,
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: {
                search: '',
                searchPlaceholder: 'Search...',
                emptyTable: 'No records found.',
                zeroRecords: 'No matching records found.',
            },
        }, extra);
    }

    /**
     * Faculty -> Department dependent dropdowns. streamMap is {classId: [{id, name}, ...]}.
     * Changing the class rebuilds the stream list (and resets the selection) instantly.
     * Returns { set(classId, streamId) } for filling the pair programmatically.
     */
    function bindClassStream(classSel, streamSel, streamMap, labels = {}) {
        const pick = labels.pick || 'Select Department', first = labels.first || 'Select Faculty first';
        const fill = (classId, selectedId) => {
            const streams = streamMap[classId] || [];
            streamSel.innerHTML = '<option value="">' + (classId ? pick : first) + '</option>' +
                streams.map(s => '<option value="' + s.id + '">' + s.name + '</option>').join('');
            streamSel.disabled = !classId;
            streamSel.value = selectedId && streams.some(s => String(s.id) === String(selectedId)) ? String(selectedId) : '';
        };
        classSel.addEventListener('change', () => fill(classSel.value));
        classSel.form?.addEventListener('reset', () => setTimeout(() => fill(classSel.value, streamSel.value), 0));
        fill(classSel.value);
        return { set(classId, streamId) { classSel.value = classId || ''; fill(classSel.value, streamId); } };
    }

    /**
     * Filter bars: choosing a class limits the stream dropdown to the streams that class
     * really has (its own departments), and "All Faculties" shows every stream again.
     */
    function bindStreamFilter(classSel, streamSel, byClassName) {
        const all = [...streamSel.options].map(o => o.value).filter(Boolean);
        classSel.addEventListener('change', () => {
            const allowed = classSel.value ? (byClassName[classSel.value] || []) : all;
            const keep = streamSel.value;
            streamSel.innerHTML = '<option value="">All Departments</option>' + allowed.map(n => '<option value="' + n + '">' + n + '</option>').join('');
            if (allowed.includes(keep)) streamSel.value = keep;
            else if (keep) { streamSel.value = ''; streamSel.dispatchEvent(new Event('change')); }
        });
    }

    /** Credit line printed at the foot of every downloaded / printed file. */
    const CREDIT = 'Developed by Najiib and Farah';
    function pdfCredit(doc, W, H) {
        doc.setFont('helvetica', 'italic'); doc.setFontSize(8); doc.setTextColor(110);
        doc.text(CREDIT, W / 2, H - 4.5, { align: 'center' });
        doc.setFont('helvetica', 'normal');
    }
    function excelCredit(ws, cols) {
        ws.addRow([]);
        const r = ws.addRow([CREDIT]);
        ws.mergeCells(r.number, 1, r.number, cols);
        r.getCell(1).font = { italic: true, size: 9, color: { argb: 'FF555555' } };
        r.getCell(1).alignment = { horizontal: 'center' };
        ws.headerFooter = { oddFooter: '&C' + CREDIT };
    }

    /**
     * Batch dropdown that follows the Faculty/Department choice.
     * opts.all = label of the "every batch" option, opts.none = add a "Students without batch" option (-1).
     */
    function fillBatchSelect(sel, batches, classId, sectionId, opts = {}) {
        const keep = sel.value;
        const list = batches.filter(b => (!classId || String(b.class_id) === String(classId)) && (!sectionId || String(b.section_id) === String(sectionId)));
        sel.innerHTML = '<option value="">' + (opts.all || 'All Batches') + '</option>' +
            list.map(b => '<option value="' + b.id + '">' + b.code + ' - ' + b.name + ' (' + b.semester + ')' + (b.status !== 'Active' ? ' [' + b.status + ']' : '') + '</option>').join('') +
            (opts.none ? '<option value="-1">Students without batch</option>' : '');
        if ([...sel.options].some(o => o.value === keep)) sel.value = keep;
        return list;
    }

    /** Stored Hormuud number 615837586 -> "061 583 7586" for display. */
    function fmtPhone(p) {
        p = String(p || '');
        return p.length === 9 ? '0' + p.slice(0, 2) + ' ' + p.slice(2, 5) + ' ' + p.slice(5) : p;
    }

    return { fmtPhone, toast, api, showFieldErrors, clearFieldErrors, confirmAction, dataTableDefaults, bindClassStream, bindStreamFilter, fillBatchSelect, csrfToken, baseUrl, CREDIT, pdfCredit, excelCredit };
})();

/**
 * Every link click reloads the whole page, which would otherwise reset the
 * sidebar's own scroll to the top each time. Remember its scroll position
 * across navigations (and default to keeping the active item in view) so
 * the sidebar stays put instead of jumping when a menu item is clicked.
 */
(function () {
    const nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    const key = 'sjsSidebarScroll';
    const saved = sessionStorage.getItem(key);
    if (saved !== null) {
        nav.scrollTop = parseInt(saved, 10) || 0;
    } else {
        nav.querySelector('.nav-link.active')?.scrollIntoView({ block: 'nearest' });
    }
    nav.addEventListener('scroll', () => {
        sessionStorage.setItem(key, nav.scrollTop);
    }, { passive: true });
})();

/**
 * Shell behaviour: Lucide icons, sidebar collapse/drawer, collapsible menu
 * groups, light/dark theme, fullscreen, and the header quick search.
 */
(function () {
    const root = document.documentElement;
    const safe = (fn) => { try { return fn(); } catch (e) { return null; } };

    window.lucide?.createIcons();

    document.getElementById('sidebarToggle')?.addEventListener('click', () => {
        if (window.innerWidth >= 992) {
            const collapsed = root.classList.toggle('sidebar-collapsed');
            safe(() => localStorage.setItem('sjsSidebarCollapsed', collapsed ? '1' : '0'));
        } else {
            bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('appSidebar')).toggle();
        }
    });

    document.querySelectorAll('.nav-group-toggle').forEach(btn => {
        btn.addEventListener('click', () => {
            const group = btn.closest('.nav-group');
            if (window.innerWidth >= 992 && root.classList.contains('sidebar-collapsed')) {
                root.classList.remove('sidebar-collapsed');
                safe(() => localStorage.setItem('sjsSidebarCollapsed', '0'));
                group.classList.add('open');
                return;
            }
            group.classList.toggle('open');
        });
    });

    document.getElementById('themeToggle')?.addEventListener('click', () => {
        const dark = root.getAttribute('data-bs-theme') !== 'dark';
        if (dark) root.setAttribute('data-bs-theme', 'dark'); else root.removeAttribute('data-bs-theme');
        safe(() => localStorage.setItem('sjsTheme', dark ? 'dark' : 'light'));
    });

    document.getElementById('fullscreenToggle')?.addEventListener('click', () => {
        if (document.fullscreenElement) document.exitFullscreen(); else root.requestFullscreen?.();
    });

    // Header search: filter the current page's table, or jump to Students with the query.
    const q = new URLSearchParams(location.search).get('q');
    if (q && window.jQuery) {
        let applied = false;
        $(document).on('init.dt', (e, settings) => {
            if (applied) return;
            applied = true;
            new $.fn.dataTable.Api(settings).search(q).draw();
        });
        const box = document.getElementById('globalSearch');
        if (box) box.value = q;
    }
    document.getElementById('globalSearchForm')?.addEventListener('submit', (ev) => {
        ev.preventDefault();
        const term = document.getElementById('globalSearch').value.trim();
        if (!term) return;
        const tbl = window.jQuery && $('table.dataTable').first();
        if (tbl && tbl.length) {
            tbl.DataTable().search(term).draw();
        } else {
            location.href = SJS.baseUrl + '/admin/students.php?q=' + encodeURIComponent(term);
        }
    });
})();

/**
 * DataTables only keeps the current page's rows in the DOM, so any page
 * with both a DataTable and a Print button would otherwise print just the
 * visible page instead of the full list. Expand every table to show all
 * rows right before printing, and restore its normal paging after.
 */
(function () {
    const priorLengths = {};
    window.addEventListener('beforeprint', () => {
        if (!window.jQuery || !$.fn.dataTable) return;
        $('table.dataTable').each(function () {
            const table = $(this).DataTable();
            priorLengths[this.id] = table.page.len();
            table.page.len(-1).draw(false);
        });
    });
    window.addEventListener('afterprint', () => {
        if (!window.jQuery || !$.fn.dataTable) return;
        $('table.dataTable').each(function () {
            const table = $(this).DataTable();
            if (priorLengths[this.id] !== undefined) table.page.len(priorLengths[this.id]).draw(false);
        });
    });
})();
