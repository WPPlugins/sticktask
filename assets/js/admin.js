/**
 * StickTask widget.
 *
 * All dynamic values are escaped before insertion into HTML (see esc()/md()).
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const app = document.getElementById('sticktask-app');
    if (!app) return;
    if (typeof sticktaskData === 'undefined') { return; }

    const cfg = sticktaskData;
    const $ = (sel) => document.querySelector(sel);
    const i18n = cfg.i18n || {};
    const t = (k, fb) => (i18n[k] != null ? i18n[k] : fb);
    /** Replace %s / %1$s / %2$s placeholders. */
    const sprintf = (str, ...args) => { let i = 0; return String(str).replace(/%(\d+)\$s|%s/g, (m, n) => { const v = n ? args[parseInt(n, 10) - 1] : args[i++]; return v == null ? '' : String(v); }); };

    const notesList = $('#nf-notes-list');
    const searchInput = $('#nf-search-input');
    const statusFilters = $('#nf-status-filters');
    const dropdown = $('#nf-global-dropdown');
    const newNoteBtn = $('#nf-new-note-btn');
    const minimizeBtn = $('#nf-minimize-btn');
    const settingsBtn = $('.nf-settings-btn');
    const pill = $('#nf-minimized-pill');
    const unreadBadge = $('#nf-unread-badge');

    const modalRoot = $('#sticktask-modal-root');
    const mTitle = $('#nf-m-title');
    const mContent = $('#nf-m-content');
    const mAssignee = $('#nf-m-assignee');
    const mStatus = $('#nf-m-status');
    const mPriority = $('#nf-m-priority');
    const mDue = $('#nf-m-due');
    const mSave = $('#nf-m-save');
    const mHeading = $('#nf-modal-title');

    const settingsRoot = $('#sticktask-settings-root');
    const soundToggle = $('#nf-set-sound');
    const markReadBtn = $('#nf-mark-read-btn');
    const resetPosBtn = $('#nf-reset-pos-btn');
    const toastContainer = $('#sticktask-toast-container');

    /* ---------- Storage (scoped by site and user) ---------- */
    const storeKey = (name) => (cfg.storageKey || ('sticktask_' + cfg.userId)) + '_' + name;
    const legacyKey = (name) => 'sticktask_' + name + '_' + cfg.userId;
    function storeGet(name) {
        try {
            let v = localStorage.getItem(storeKey(name));
            if (v === null) { v = localStorage.getItem(legacyKey(name)); if (v !== null) localStorage.setItem(storeKey(name), v); }
            return v;
        } catch (e) { return null; }
    }
    function storeSet(name, v) { try { localStorage.setItem(storeKey(name), v); } catch (e) { /* storage unavailable */ } }
    function storeDel(name) { try { localStorage.removeItem(storeKey(name)); localStorage.removeItem(legacyKey(name)); } catch (e) { /* storage unavailable */ } }

    /* ---------- Static labels ---------- */
    const setTxt = (sel, val) => { const el = $(sel); if (el && val != null) el.textContent = val; };
    setTxt('#sticktask-modal-root .nf-label-title', t('title', 'Title'));
    setTxt('#sticktask-modal-root .nf-label-desc', t('description', 'Description'));
    setTxt('#sticktask-modal-root .nf-label-assignee', t('assignee', 'Assignee'));
    setTxt('#sticktask-modal-root .nf-label-status', t('status', 'Status'));
    setTxt('#sticktask-modal-root .nf-label-priority', t('priority', 'Priority'));
    setTxt('#sticktask-modal-root .nf-label-due', t('due_date', 'Due date'));
    setTxt('#sticktask-modal-root .nf-label-page', t('attach_page', 'Attach to this page'));
    setTxt('#sticktask-modal-root .nf-btn-ghost', t('cancel', 'Cancel'));
    setTxt('#sticktask-modal-root .nf-btn-primary', t('save_note', 'Save note'));
    setTxt('#nf-settings-title', t('settings', 'Settings'));
    setTxt('#sticktask-settings-root .nf-set-sound-title', t('sound_effects', 'Sound effects'));
    setTxt('#sticktask-settings-root .nf-set-sound-desc', t('sound_desc', 'Play a sound after you update a note or send a reply.'));
    setTxt('#sticktask-settings-root .nf-set-notif-title', t('notifications', 'Notifications'));
    setTxt('#sticktask-settings-root .nf-set-notif-desc', t('notif_desc', 'Mark all notes as read to clear the badge.'));
    setTxt('#nf-mark-read-btn', t('mark_all_read', 'Mark all read'));
    setTxt('#sticktask-settings-root .nf-set-pos-title', t('position_title', 'Widget position'));
    setTxt('#sticktask-settings-root .nf-set-pos-desc', t('position_desc', 'Move the widget back to the bottom-right corner.'));
    setTxt('#nf-reset-pos-btn', t('reset_position', 'Reset'));
    setTxt('#sticktask-settings-root .nf-set-about', t('built_for', 'Built for WordPress teams.'));
    if (searchInput) searchInput.placeholder = t('search_notes', 'Search notes...');

    const headers = { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce };
    const statusLabels = { todo: t('to_do', 'To Do'), in_progress: t('in_progress', 'In Progress'), completed: t('completed', 'Completed') };
    const statusClass = { todo: 'nf-status-todo', in_progress: 'nf-status-progress', completed: 'nf-status-completed' };
    const priorityLabels = { low: t('low', 'Low'), medium: t('medium', 'Medium'), high: t('high', 'High'), urgent: t('urgent', 'Urgent') };
    const state = { notes: [], users: [], filterStatus: 'all', filterPage: null, search: '', expanded: new Set(), activeSections: new Set(), editingId: null };

    /** Escape for HTML text and attribute contexts. */
    const esc = (s) => String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

    /** Return the URL if it uses an allowed scheme, otherwise null. */
    function safeUrl(url) {
        try {
            const u = new URL(url);
            return (u.protocol === 'http:' || u.protocol === 'https:' || u.protocol === 'mailto:') ? url : null;
        } catch (e) { return null; }
    }

    /** Inline Markdown on already-escaped text: bold, italic, code, mentions. */
    function inline(s, mentions) {
        s = s.replace(/`([^`]+)`/g, '<code>$1</code>');
        s = s.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        s = s.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
        if (mentions) s = s.replace(/(^|[\s(>])@([A-Za-z0-9_]+)/g, '$1<span class="nf-mention">@$2</span>');
        return s;
    }

    /**
     * Minimal, safe Markdown renderer. Links are extracted before escaping so
     * that URLs are never touched by other rules; every value is escaped.
     */
    function md(raw) {
        const links = [];
        let src = String(raw == null ? '' : raw).replace(/\u0000/g, '');
        src = src.replace(/\[([^\]\n]+)\]\(([^)\s]+)\)/g, (m, text, url) => {
            const ok = safeUrl(url);
            if (!ok) return m;
            links.push({ text: text, url: ok });
            return '\u0000' + (links.length - 1) + '\u0000';
        });
        let s = inline(esc(src), true);
        s = s.replace(/\u0000(\d+)\u0000/g, (m, i) => {
            const l = links[parseInt(i, 10)];
            return '<a href="' + esc(l.url) + '" target="_blank" rel="noopener noreferrer">' + inline(esc(l.text), false) + '</a>';
        });
        return s;
    }

    function fmt(d) { if (!d) return ''; const x = new Date(String(d).replace(' ', 'T')); if (isNaN(x)) return d; return x.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) + ' · ' + x.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }); }
    function fmtDay(d) { if (!d) return ''; const x = new Date(d + 'T00:00:00'); if (isNaN(x)) return d; return x.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }); }
    function todayStr() { const n = new Date(); return n.getFullYear() + '-' + String(n.getMonth() + 1).padStart(2, '0') + '-' + String(n.getDate()).padStart(2, '0'); }
    const clamp = (v, a, b) => Math.max(a, Math.min(b, v));

    function showToast(msg, type) {
        if (!toastContainer) return;
        const el = document.createElement('div');
        el.className = 'nf-toast ' + (type || 'default'); el.textContent = msg;
        toastContainer.appendChild(el);
        setTimeout(() => { el.style.animation = 'nfToastOut .3s forwards'; setTimeout(() => el.remove(), 300); }, 3000);
    }

    /** fetch wrapper: JSON in/out, throws on non-2xx with the server message. */
    async function api(path, opts) {
        const res = await fetch(cfg.apiBase + path, Object.assign({ headers: headers, credentials: 'same-origin' }, opts || {}));
        let data = null;
        try { data = await res.json(); } catch (e) { data = null; }
        if (!res.ok) { throw new Error((data && data.message) ? data.message : t('request_failed', 'Something went wrong. Please try again.')); }
        return data;
    }

    /* ===== Notification sound (one shared AudioContext, only after user actions) ===== */
    let audioCtx = null;
    function playNotificationSound() {
        if (soundToggle && !soundToggle.checked) return;
        try {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return;
            if (!audioCtx) audioCtx = new AC();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            const ctx = audioCtx;
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.type = 'sine';
            osc.frequency.setValueAtTime(880, ctx.currentTime);
            osc.frequency.exponentialRampToValueAtTime(440, ctx.currentTime + 0.15);
            gain.gain.setValueAtTime(0.05, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.15);
            osc.start(ctx.currentTime);
            osc.stop(ctx.currentTime + 0.15);
        } catch (e) { /* audio unavailable */ }
    }

    /* ---------- Drag (pointer events: mouse, touch, pen) ---------- */
    let drag = null, didMove = false;
    function applyPos(left, top) {
        const w = app.offsetWidth, h = app.offsetHeight;
        app.style.left = clamp(left, 4, Math.max(4, innerWidth - w - 4)) + 'px';
        app.style.top = clamp(top, 4, Math.max(4, innerHeight - h - 4)) + 'px';
        app.style.right = 'auto'; app.style.bottom = 'auto';
    }
    function restorePos() {
        const saved = storeGet('pos');
        if (!saved) return;
        try { const p = JSON.parse(saved); if (typeof p.left === 'number' && typeof p.top === 'number') applyPos(p.left, p.top); } catch (e) { storeDel('pos'); }
    }
    function resetPos() { storeDel('pos'); app.style.left = ''; app.style.top = ''; app.style.right = ''; app.style.bottom = ''; }
    if (storeGet('min') === '1') app.classList.add('minimized');
    restorePos();
    function reclamp() { if (app.style.left && !drag) { const r = app.getBoundingClientRect(); applyPos(r.left, r.top); } }
    window.addEventListener('resize', reclamp);
    // The panel grows once notes load or sections expand: keep it inside the viewport.
    if (window.ResizeObserver) new ResizeObserver(reclamp).observe(app);

    function isHandle(x) { if (app.classList.contains('minimized')) return !!x.closest('#nf-minimized-pill') && !x.closest('button'); return !!x.closest('#nf-drag-handle') && !x.closest('button'); }
    app.addEventListener('pointerdown', (e) => {
        if (e.button !== 0 || !isHandle(e.target)) return;
        const r = app.getBoundingClientRect();
        drag = { sx: e.clientX, sy: e.clientY, ox: r.left, oy: r.top, id: e.pointerId };
        didMove = false;
        app.classList.add('nf-dragging');
    });
    document.addEventListener('pointermove', (e) => {
        if (!drag || e.pointerId !== drag.id) return;
        const dx = e.clientX - drag.sx, dy = e.clientY - drag.sy;
        if (!didMove && Math.abs(dx) <= 3 && Math.abs(dy) <= 3) return;
        didMove = true;
        e.preventDefault();
        applyPos(drag.ox + dx, drag.oy + dy);
    });
    function endDrag(e) {
        if (!drag || (e && e.pointerId !== drag.id)) return;
        drag = null; app.classList.remove('nf-dragging');
        if (didMove) { const r = app.getBoundingClientRect(); storeSet('pos', JSON.stringify({ left: r.left, top: r.top })); }
    }
    document.addEventListener('pointerup', endDrag);
    document.addEventListener('pointercancel', endDrag);

    function setMin(on) {
        app.classList.toggle('minimized', on);
        storeSet('min', on ? '1' : '0');
        reclamp();
        if (on && pill) pill.focus(); else if (!on && minimizeBtn) minimizeBtn.focus();
    }
    if (minimizeBtn) minimizeBtn.addEventListener('click', (e) => { e.stopPropagation(); setMin(true); });
    if (pill) {
        pill.addEventListener('click', () => { if (didMove) { didMove = false; return; } setMin(false); });
        pill.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setMin(false); } });
    }

    /* ---------- Data ---------- */
    async function load() {
        try {
            const [n, u, s, unread] = await Promise.all([api('/notes'), api('/users'), api('/settings'), api('/unread')]);
            state.notes = Array.isArray(n) ? n : []; state.users = Array.isArray(u) ? u : [];
            if (soundToggle && s) soundToggle.checked = (s.sound === '1');
            const count = parseInt(unread, 10) || 0;
            if (unreadBadge) { unreadBadge.textContent = String(count); unreadBadge.style.display = count > 0 ? 'flex' : 'none'; }
            counts(); render();
        } catch (e) { if (notesList) notesList.innerHTML = '<div class="nf-empty-state">' + esc(t('failed_load', 'Could not load notes. Please reload the page.')) + '</div>'; }
    }
    function counts() {
        const c = { all: state.notes.length, todo: 0, in_progress: 0, completed: 0 };
        state.notes.forEach((n) => { if (c[n.status] !== undefined) c[n.status]++; });
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        set('count-all', c.all); set('count-todo', c.todo); set('count-progress', c.in_progress); set('count-completed', c.completed);
    }
    function filtered() {
        return state.notes.filter((n) => {
            const s = state.filterStatus === 'all' || String(n.status || 'todo') === String(state.filterStatus);
            const pid = parseInt(n.page_id || 0, 10);
            const p = (state.filterPage === null) || pid === 0 || pid === parseInt(state.filterPage, 10);
            const q = !state.search || ((n.title || '') + ' ' + (n.content || '')).toLowerCase().includes(state.search.toLowerCase());
            return s && p && q;
        });
    }
    function render() {
        if (!notesList) return;
        const list = filtered();
        if (!list.length) { notesList.innerHTML = '<div class="nf-empty-state"><svg aria-hidden="true" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg><br>' + esc(t('no_notes', 'No notes found')) + '</div>'; reclamp(); return; }
        notesList.innerHTML = list.map(cardHtml).join('');
        reclamp();
    }
    function cardHtml(n) {
        const id = parseInt(n.id, 10);
        const long = (n.content || '').length > 140; const open = state.expanded.has(id);
        const cClass = long && !open ? 'collapsed' : 'expanded';
        const toggle = long ? `<button type="button" class="nf-expand-toggle" data-action="expand" data-id="${id}" aria-expanded="${open ? 'true' : 'false'}">${esc(open ? t('show_less', 'Show less') : t('show_more', 'Show more'))}</button>` : '';
        const assignee = n.assignee_id ? `<span class="nf-arrow" aria-hidden="true">→</span><img src="${esc(n.assignee_avatar)}" class="nf-avatar" alt="${esc(n.assignee || '')}" title="${esc(n.assignee || '')}">` : '';
        const st = statusClass[n.status] ? n.status : 'todo';
        const statusInner = `<span class="nf-dot" aria-hidden="true"></span>${esc(statusLabels[st])}`;
        const statusEl = n.can_update
            ? `<button type="button" class="nf-status-pill ${statusClass[st]}" data-action="status" data-id="${id}" aria-haspopup="menu" aria-label="${esc(t('change_status', 'Change status') + ': ' + statusLabels[st])}">${statusInner}</button>`
            : `<span class="nf-status-pill nf-static ${statusClass[st]}">${statusInner}</span>`;
        const prio = priorityLabels[n.priority] ? n.priority : 'medium';
        const overdue = n.due_date && n.status !== 'completed' && n.due_date < todayStr();
        const due = n.due_date ? `<span class="nf-due${overdue ? ' nf-overdue' : ''}" title="${esc(overdue ? t('overdue', 'Overdue') : t('due_date', 'Due date'))}">${esc(sprintf(t('due', 'Due %s'), fmtDay(n.due_date)))}</span>` : '';
        const tags = `<div class="nf-card-tags"><span class="nf-priority nf-priority-${prio}">${esc(priorityLabels[prio])}</span>${due}${n.pinned ? `<span class="nf-pinned-tag">${esc(t('pinned', 'Pinned'))}</span>` : ''}</div>`;
        const menuBtn = n.can_edit ? `<button type="button" class="nf-card-menu" data-action="menu" data-id="${id}" aria-haspopup="menu" aria-label="${esc(t('actions', 'Note actions'))}"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg></button>` : '';
        return `<div class="nf-note-card ${n.pinned ? 'pinned' : ''}" data-id="${id}">
            <div class="nf-card-header"><div class="nf-card-title">${esc(n.title || t('untitled', 'Untitled'))}</div>
                ${menuBtn}</div>
            ${tags}
            <div class="nf-card-content ${cClass}">${md(n.content)}</div>${toggle}
            <div class="nf-card-meta"><div class="nf-meta-left"><img src="${esc(n.author_avatar)}" class="nf-avatar" alt=""><span>${esc(n.author)}</span>${assignee}</div>
                <div class="nf-meta-right">${statusEl}
                    <button type="button" class="nf-meta-btn ${state.activeSections.has('r' + id) ? 'active' : ''}" data-action="replies" data-id="${id}" aria-expanded="${state.activeSections.has('r' + id) ? 'true' : 'false'}" aria-label="${esc(t('replies', 'Replies'))}"><svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>${parseInt(n.reply_count, 10) || 0}</button>
                    <button type="button" class="nf-meta-btn ${state.activeSections.has('h' + id) ? 'active' : ''}" data-action="history" data-id="${id}" aria-expanded="${state.activeSections.has('h' + id) ? 'true' : 'false'}" aria-label="${esc(t('history', 'History'))}"><svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg></button></div></div>
            <div class="nf-expandable ${state.activeSections.has('r' + id) ? 'show' : ''}" id="nf-replies-${id}"></div>
            <div class="nf-expandable ${state.activeSections.has('h' + id) ? 'show' : ''}" id="nf-history-${id}"></div></div>`;
    }

    if (searchInput) searchInput.addEventListener('input', (e) => { state.search = e.target.value; render(); });
    if (statusFilters) statusFilters.addEventListener('click', (e) => {
        const chip = e.target.closest('.nf-filter-chip'); if (!chip) return;
        if (chip.classList.contains('nf-page-chip')) {
            const on = chip.classList.toggle('active');
            chip.setAttribute('aria-pressed', on ? 'true' : 'false');
            state.filterPage = on ? (parseInt(chip.dataset.page, 10) || 0) : null;
            render(); return;
        }
        statusFilters.querySelectorAll('.nf-filter-chip:not(.nf-page-chip)').forEach((c) => { c.classList.remove('active'); c.setAttribute('aria-pressed', 'false'); });
        chip.classList.add('active'); chip.setAttribute('aria-pressed', 'true');
        state.filterStatus = chip.dataset.status || 'all';
        render();
    });

    document.addEventListener('click', async (e) => {
        if (modalRoot && e.target.closest('#sticktask-modal-root')) { if (e.target.closest('[data-action="modal-close"]')) closeModal(); if (e.target.closest('#nf-m-save')) await saveModal(); return; }
        if (settingsRoot && e.target.closest('#sticktask-settings-root')) { if (e.target.closest('[data-action="settings-close"]')) closeSettings(); return; }
        if (!e.target.closest('#sticktask-app')) { closeDropdown(); return; }
        const el = e.target.closest('[data-action]'); if (!el) { if (!e.target.closest('.nf-dropdown')) closeDropdown(); return; }
        const a = el.dataset.action, id = parseInt(el.dataset.id, 10);
        if (a === 'menu') openNoteMenu(id, el); else if (a === 'status') openStatusMenu(id, el);
        else if (a === 'expand') { state.expanded.has(id) ? state.expanded.delete(id) : state.expanded.add(id); render(); }
        else if (a === 'replies') toggleSection(id, 'r'); else if (a === 'history') toggleSection(id, 'h');
        else if (a === 'send-reply') await sendReply(id, el); else if (a === 'dd') await handleMenu(el.dataset.sub, id); else if (a === 'st') await changeStatus(id, el.dataset.sub);
    });

    /* ---------- Dropdown menu ---------- */
    let menuAnchor = null;
    function closeDropdown(restoreFocus) {
        if (!dropdown || !dropdown.classList.contains('show')) return;
        dropdown.classList.remove('show');
        if (menuAnchor) menuAnchor.setAttribute('aria-expanded', 'false');
        if (restoreFocus && menuAnchor) menuAnchor.focus();
    }
    function place(anchor) {
        if (!dropdown) return;
        menuAnchor = anchor; anchor.setAttribute('aria-expanded', 'true');
        const r = anchor.getBoundingClientRect(), ar = app.getBoundingClientRect(); const spaceBelow = ar.bottom - r.bottom; const h = 140;
        dropdown.style.top = (spaceBelow < h ? (r.top - ar.top - h - 4) : (r.bottom - ar.top + 4)) + 'px';
        dropdown.style.left = clamp(r.left - ar.left - 140, 8, ar.width - 180) + 'px';
        dropdown.classList.add('show');
        const first = dropdown.querySelector('button'); if (first) first.focus();
    }
    const ddItem = (sub, id, icon, label, extra) => `<button type="button" role="menuitem" class="nf-dd-item${extra || ''}" data-action="dd" data-sub="${sub}" data-id="${id}">${icon}${esc(label)}</button>`;
    function openNoteMenu(id, anchor) {
        const n = state.notes.find((x) => x.id === id); if (!n) return;
        let h = '';
        if (n.can_edit) {
            h += ddItem('edit', id, '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.1 2.1 0 0 1 3 3L12 15l-4 1 1-4z"/></svg>', t('edit_note', 'Edit note'));
            h += ddItem(n.pinned ? 'unpin' : 'pin', id, '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.9 21l1.2-6.8-5-4.9 6.9-1z"/></svg>', n.pinned ? t('unpin', 'Unpin') : t('pin', 'Pin'));
            h += ddItem('copy', id, '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>', t('copy_link', 'Copy link'));
            h += '<div class="nf-dd-sep" role="separator"></div>' + ddItem('delete', id, '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>', t('delete', 'Delete'), ' danger');
        }
        if (!h) return;
        dropdown.innerHTML = h; place(anchor);
    }
    function openStatusMenu(id, anchor) {
        dropdown.innerHTML = Object.keys(statusLabels).map((s) => `<button type="button" role="menuitem" class="nf-dd-item" data-action="st" data-sub="${s}" data-id="${id}"><span class="nf-status-pill ${statusClass[s]}"><span class="nf-dot" aria-hidden="true"></span>${esc(statusLabels[s])}</span></button>`).join('');
        place(anchor);
    }
    if (dropdown) dropdown.addEventListener('keydown', (e) => {
        const items = Array.from(dropdown.querySelectorAll('button'));
        const i = items.indexOf(document.activeElement);
        if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) items[(i + 1) % items.length].focus(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) items[(i - 1 + items.length) % items.length].focus(); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeDropdown(true); }
        else if (e.key === 'Tab') { closeDropdown(false); }
    });

    async function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(text); return; }
        const ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.left = '-9999px';
        document.body.appendChild(ta); ta.select();
        const ok = document.execCommand('copy'); document.body.removeChild(ta);
        if (!ok) throw new Error('copy');
    }

    async function handleMenu(sub, id) {
        closeDropdown(sub !== 'edit');
        try {
            if (sub === 'copy') {
                const url = cfg.editBase + '?post=' + encodeURIComponent(id) + '&action=edit';
                try { await copyText(url); showToast(t('link_copied', 'Link copied'), 'success'); } catch (e) { showToast(t('copy_failed', 'Copy failed'), 'error'); }
                return;
            }
            if (sub === 'edit') { const n = state.notes.find((x) => x.id === id); if (n) openModal('edit', n); return; }
            if (sub === 'delete') {
                if (!window.confirm(t('delete_confirm', 'Move this note to the trash?'))) return;
                await api('/notes/' + id, { method: 'DELETE' });
                showToast(t('note_deleted', 'Note deleted'), 'success');
            } else if (sub === 'pin' || sub === 'unpin') {
                await api('/notes/' + id, { method: 'PUT', body: JSON.stringify({ pinned: sub === 'pin' }) });
                showToast(sub === 'pin' ? t('note_pinned', 'Note pinned') : t('note_unpinned', 'Note unpinned'), 'success');
            }
            await load();
        } catch (e) { showToast(e.message, 'error'); await load(); }
    }
    async function changeStatus(id, status) {
        closeDropdown(true);
        try {
            await api('/notes/' + id, { method: 'PUT', body: JSON.stringify({ status: status }) });
            showToast(t('status_updated', 'Status updated'), 'success');
            playNotificationSound();
            await load();
        } catch (e) { showToast(e.message, 'error'); await load(); }
    }

    /* ---------- Replies & history ---------- */
    async function toggleSection(id, type) {
        const key = type + id; const sec = document.getElementById('nf-' + (type === 'r' ? 'replies' : 'history') + '-' + id); if (!sec) return;
        state.activeSections.has(key) ? state.activeSections.delete(key) : state.activeSections.add(key);
        sec.classList.toggle('show');
        const btn = document.querySelector(`[data-action="${type === 'r' ? 'replies' : 'history'}"][data-id="${id}"]`);
        if (btn) { btn.classList.toggle('active', sec.classList.contains('show')); btn.setAttribute('aria-expanded', sec.classList.contains('show') ? 'true' : 'false'); }
        if (sec.classList.contains('show')) { type === 'r' ? await loadReplies(id, sec) : await loadHistory(id, sec); }
    }
    async function loadReplies(id, sec) {
        sec.innerHTML = '<div class="nf-loading">' + esc(t('loading', 'Loading...')) + '</div>';
        let c;
        try { c = await api('/notes/' + id + '/comments'); } catch (e) { sec.innerHTML = '<div class="nf-empty-state">' + esc(e.message) + '</div>'; return; }
        let h = '<div class="nf-section-title">' + esc(t('replies', 'Replies')) + '</div>';
        (Array.isArray(c) ? c : []).forEach((x) => { h += `<div class="nf-reply-item"><img src="${esc(x.avatar)}" class="nf-avatar" alt=""><div class="nf-reply-body"><div class="nf-reply-head"><span class="nf-reply-author">${esc(x.author)}</span><span class="nf-reply-date">${esc(fmt(x.date))}</span></div><div class="nf-reply-text">${md(x.content)}</div></div></div>`; });
        h += `<div class="nf-reply-composer"><textarea class="nf-reply-input" id="nf-ri-${id}" maxlength="5000" aria-label="${esc(t('reply_placeholder', 'Write a reply…'))}" placeholder="${esc(t('reply_placeholder', 'Write a reply…'))}"></textarea><button type="button" class="nf-send-btn" data-action="send-reply" data-id="${id}" aria-label="${esc(t('send', 'Send reply'))}"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg></button></div>`;
        sec.innerHTML = h;
    }
    async function sendReply(id, btn) {
        const inp = document.getElementById('nf-ri-' + id); if (!inp) return;
        const v = inp.value.trim(); if (!v) { inp.focus(); return; }
        btn.disabled = true;
        try {
            await api('/notes/' + id + '/comments', { method: 'POST', body: JSON.stringify({ content: v }) });
            showToast(t('reply_sent', 'Reply sent'), 'success');
            playNotificationSound();
            await load();
            const sec = document.getElementById('nf-replies-' + id); if (sec) await loadReplies(id, sec);
        } catch (e) { showToast(e.message, 'error'); btn.disabled = false; }
    }
    async function loadHistory(id, sec) {
        sec.innerHTML = '<div class="nf-loading">' + esc(t('loading', 'Loading...')) + '</div>';
        let h;
        try { h = await api('/notes/' + id + '/history'); } catch (e) { sec.innerHTML = '<div class="nf-empty-state">' + esc(e.message) + '</div>'; return; }
        const b = (v) => '<strong>' + esc(v) + '</strong>';
        const sLabel = (v) => statusLabels[v] || v;
        const pLabel = (v) => priorityLabels[v] || v;
        let out = '<div class="nf-section-title">' + esc(t('activity', 'Activity')) + '</div><div class="nf-timeline">';
        (Array.isArray(h) ? h : []).slice().reverse().forEach((x) => {
            const m = x.meta || {}; let txt;
            if (x.action === 'status_changed') txt = sprintf(esc(t('tl_status', 'changed status %1$s → %2$s')), b(sLabel(m.from)), b(sLabel(m.to)));
            else if (x.action === 'priority_changed') txt = sprintf(esc(t('tl_priority', 'changed priority %1$s → %2$s')), b(pLabel(m.from)), b(pLabel(m.to)));
            else if (x.action === 'due_date_changed') txt = m.to ? sprintf(esc(t('tl_due', 'set the due date to %s')), b(fmtDay(m.to))) : esc(t('tl_due_cleared', 'removed the due date'));
            else if (x.action === 'reassigned_note') txt = sprintf(esc(t('tl_reassigned', 'reassigned to %s')), b(m.to));
            else if (x.action === 'mentioned_user') txt = sprintf(esc(t('tl_mentioned', 'mentioned %s')), b(m.name));
            else txt = esc(t('tl_' + x.action, String(x.action || '').replace(/_/g, ' ')));
            out += `<div class="nf-tl-item"><div class="nf-tl-text">${b(x.user)} ${txt}</div><span class="nf-tl-date">${esc(fmt(x.date))}</span></div>`;
        });
        out += '</div>'; sec.innerHTML = out;
    }

    /* ---------- Note modal ---------- */
    function buildAssigneeOptions(selected, selectedName) {
        if (!mAssignee) return;
        let opts = `<option value="0">${esc(t('unassigned', 'Unassigned'))}</option>`;
        let found = false;
        state.users.forEach((u) => { const sel = String(u.id) === String(selected); if (sel) found = true; opts += `<option value="${parseInt(u.id, 10)}"${sel ? ' selected' : ''}>${esc(u.name)}</option>`; });
        // Keep an existing assignee who no longer has StickTask access, so editing does not silently unassign.
        if (!found && parseInt(selected, 10) > 0 && selectedName) opts += `<option value="${parseInt(selected, 10)}" selected>${esc(selectedName + ' ' + t('no_access', '(no StickTask access)'))}</option>`;
        mAssignee.innerHTML = opts;
    }
    function buildOptions(el, labels, selected) { if (!el) return; el.innerHTML = Object.keys(labels).map((s) => `<option value="${s}"${s === selected ? ' selected' : ''}>${esc(labels[s])}</option>`).join(''); }

    let lastFocus = null;
    function trapFocus(root, e) {
        if (e.key !== 'Tab') return;
        const f = Array.from(root.querySelectorAll('button, input, select, textarea, a[href], [tabindex]:not([tabindex="-1"])')).filter((x) => !x.disabled && x.offsetParent !== null);
        if (!f.length) return;
        const first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
    if (modalRoot) modalRoot.addEventListener('keydown', (e) => trapFocus(modalRoot, e));
    if (settingsRoot) settingsRoot.addEventListener('keydown', (e) => trapFocus(settingsRoot, e));

    function openModal(mode, note) {
        if (!modalRoot) return;
        lastFocus = document.activeElement;
        state.editingId = mode === 'edit' ? note.id : null;
        if (mHeading) mHeading.textContent = mode === 'edit' ? t('edit_note', 'Edit note') : t('new_note', 'New note');
        if (mTitle) mTitle.value = note ? note.title : '';
        if (mContent) mContent.value = note ? note.content : '';
        buildAssigneeOptions(note ? note.assignee_id : cfg.userId, note ? note.assignee : '');
        buildOptions(mStatus, statusLabels, note ? note.status : 'todo');
        buildOptions(mPriority, priorityLabels, note ? note.priority : 'medium');
        if (mDue) mDue.value = note && note.due_date ? note.due_date : '';
        const pageEl = document.getElementById('nf-m-page');
        if (pageEl) {
            pageEl.checked = note
                ? (parseInt(note.page_id || 0, 10) === parseInt(cfg.currentPage || 0, 10) && cfg.currentPage > 0)
                : !!(cfg.isFrontend && cfg.currentPage);
        }
        modalRoot.classList.add('open'); modalRoot.setAttribute('aria-hidden', 'false');
        setTimeout(() => { if (mTitle) mTitle.focus(); }, 50);
    }
    function closeModal() {
        if (!modalRoot || !modalRoot.classList.contains('open')) return;
        modalRoot.classList.remove('open'); modalRoot.setAttribute('aria-hidden', 'true');
        if (mSave) { mSave.disabled = false; mSave.textContent = t('save_note', 'Save note'); }
        if (lastFocus && document.contains(lastFocus)) lastFocus.focus();
    }
    async function saveModal() {
        if (!mTitle) return;
        const title = mTitle.value.trim(); if (!title) { mTitle.focus(); return; }
        const note = state.editingId ? state.notes.find((x) => x.id === state.editingId) : null;
        const pageEl = document.getElementById('nf-m-page');
        const current = parseInt(cfg.currentPage || 0, 10);
        let pageId;
        if (pageEl) pageId = pageEl.checked ? current : ((note && parseInt(note.page_id, 10) !== current) ? parseInt(note.page_id, 10) : 0);
        else pageId = note ? parseInt(note.page_id || 0, 10) : (cfg.isFrontend && current ? current : 0);
        const assignee = mAssignee ? parseInt(mAssignee.value, 10) || 0 : 0;

        const payload = { title: title, content: mContent ? mContent.value : '', status: mStatus ? mStatus.value : 'todo', priority: mPriority ? mPriority.value : 'medium', due_date: mDue ? mDue.value : '' };
        // Send assignee/page only when they change, so stored values stay valid.
        if (!note || assignee !== parseInt(note.assignee_id || 0, 10)) payload.assignee = assignee;
        if (!note || pageId !== parseInt(note.page_id || 0, 10)) payload.page_id = pageId;

        if (mSave) { mSave.disabled = true; mSave.textContent = t('saving', 'Saving…'); }
        try {
            if (note) {
                await api('/notes/' + note.id, { method: 'PUT', body: JSON.stringify(payload) });
                showToast(t('note_updated', 'Note updated'), 'success');
            } else {
                await api('/notes', { method: 'POST', body: JSON.stringify(payload) });
                showToast(t('note_created', 'Note created'), 'success');
            }
            playNotificationSound();
            closeModal();
            await load();
        } catch (e) {
            showToast(e.message, 'error');
            if (mSave) { mSave.disabled = false; mSave.textContent = t('save_note', 'Save note'); }
        }
    }

    /* ---------- Settings ---------- */
    function openSettings() { if (!settingsRoot) return; lastFocus = document.activeElement; settingsRoot.classList.add('open'); settingsRoot.setAttribute('aria-hidden', 'false'); const c = settingsRoot.querySelector('[data-action="settings-close"].nf-icon-btn'); if (c) setTimeout(() => c.focus(), 50); }
    function closeSettings() { if (!settingsRoot || !settingsRoot.classList.contains('open')) return; settingsRoot.classList.remove('open'); settingsRoot.setAttribute('aria-hidden', 'true'); if (lastFocus && document.contains(lastFocus)) lastFocus.focus(); }

    if (newNoteBtn) newNoteBtn.addEventListener('click', () => openModal('create'));
    if (settingsBtn) settingsBtn.addEventListener('click', openSettings);
    if (soundToggle) soundToggle.addEventListener('change', async (e) => {
        try { await api('/settings', { method: 'POST', body: JSON.stringify({ sound: e.target.checked ? '1' : '0' }) }); showToast(t('settings_saved', 'Settings saved'), 'success'); }
        catch (err) { e.target.checked = !e.target.checked; showToast(err.message, 'error'); }
    });
    if (markReadBtn) markReadBtn.addEventListener('click', async () => {
        try {
            await api('/settings', { method: 'POST', body: JSON.stringify({ last_read: Math.floor(Date.now() / 1000) }) });
            if (unreadBadge) { unreadBadge.style.display = 'none'; unreadBadge.textContent = '0'; }
            showToast(t('marked_read', 'All notes marked as read'), 'success');
        } catch (e) { showToast(e.message, 'error'); }
    });
    if (resetPosBtn) resetPosBtn.addEventListener('click', () => { resetPos(); showToast(t('position_reset', 'Widget position reset'), 'success'); });

    /* ---------- Keyboard shortcuts ---------- */
    function isTypingTarget(el) {
        if (!el || !el.tagName) return false;
        const tag = el.tagName.toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select') return true;
        if (el.isContentEditable) return true;
        return !!(el.closest && el.closest('[contenteditable=""],[contenteditable="true"],[role="textbox"],.mce-content-body,.CodeMirror'));
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (mentionState.active) return;
            if (modalRoot && modalRoot.classList.contains('open')) { closeModal(); return; }
            if (settingsRoot && settingsRoot.classList.contains('open')) { closeSettings(); return; }
            return;
        }
        if (e.defaultPrevented || e.isComposing || e.ctrlKey || e.metaKey || e.altKey) return;
        if (isTypingTarget(e.target)) return;
        if (modalRoot && modalRoot.classList.contains('open')) return;
        if (settingsRoot && settingsRoot.classList.contains('open')) return;
        if (e.key === 'n' || e.key === 'N') { e.preventDefault(); if (app.classList.contains('minimized')) setMin(false); openModal('create'); }
        else if (e.key === '/') { if (app.classList.contains('minimized')) return; e.preventDefault(); if (searchInput) searchInput.focus(); }
    });

    /* ===== @Mention autocomplete ===== */
    const mentionState = { active: false, query: '', textarea: null, popup: null, selectedIndex: 0, filtered: [] };

    function createMentionPopup(container) {
        if (mentionState.popup) mentionState.popup.remove();
        const popup = document.createElement('div');
        popup.className = 'nf-mention-popup';
        popup.setAttribute('role', 'listbox');
        container.appendChild(popup);
        mentionState.popup = popup;
    }
    function renderMentionPopup() {
        if (!mentionState.popup) return;
        if (mentionState.filtered.length === 0) {
            mentionState.popup.innerHTML = '<div class="nf-mention-empty">' + esc(t('no_users', 'No users found')) + '</div>';
            mentionState.popup.classList.add('show');
            return;
        }
        mentionState.popup.innerHTML = mentionState.filtered.map((u, i) => `
            <div class="nf-mention-item ${i === mentionState.selectedIndex ? 'active' : ''}" role="option" aria-selected="${i === mentionState.selectedIndex ? 'true' : 'false'}" data-id="${parseInt(u.id, 10)}">
                <img src="${esc(u.avatar)}" alt="">
                <span class="nf-mention-name">${esc(u.name)}</span>
            </div>`).join('');
        mentionState.popup.classList.add('show');
    }
    function closeMentionPopup() {
        mentionState.active = false; mentionState.query = ''; mentionState.selectedIndex = 0; mentionState.filtered = [];
        if (mentionState.popup) { mentionState.popup.classList.remove('show'); mentionState.popup.innerHTML = ''; }
    }
    function insertMention(user) {
        if (!mentionState.textarea) return;
        const ta = mentionState.textarea;
        const text = ta.value, pos = ta.selectionStart;
        const textBefore = text.substring(0, pos), textAfter = text.substring(pos);
        const words = textBefore.split(/\s+/);
        const lastWord = words[words.length - 1];
        const queryStart = pos - lastWord.length;
        const newName = String(user.name).replace(/\s+/g, '');
        ta.value = textBefore.substring(0, queryStart) + '@' + newName + ' ' + textAfter;
        const newPos = queryStart + newName.length + 2;
        ta.setSelectionRange(newPos, newPos);
        ta.focus();
        closeMentionPopup();
    }
    function checkForMention(ta) {
        const textBefore = ta.value.substring(0, ta.selectionStart);
        const words = textBefore.split(/\s+/);
        const lastWord = words[words.length - 1];
        if (lastWord && lastWord.startsWith('@')) {
            const query = lastWord.substring(1).toLowerCase();
            if (mentionState.query !== query || mentionState.textarea !== ta || !mentionState.active) {
                mentionState.query = query; mentionState.textarea = ta; mentionState.selectedIndex = 0;
                mentionState.filtered = state.users.filter((u) => String(u.name).toLowerCase().includes(query) || String(u.name).replace(/\s+/g, '').toLowerCase().includes(query));
                const composer = ta.closest('.nf-reply-composer');
                if (composer) createMentionPopup(composer);
                renderMentionPopup();
                mentionState.active = true;
            }
        } else if (mentionState.active) closeMentionPopup();
    }
    app.addEventListener('input', (e) => { if (e.target.classList.contains('nf-reply-input')) checkForMention(e.target); });
    app.addEventListener('keydown', (e) => {
        if (!mentionState.active || !e.target.classList.contains('nf-reply-input')) return;
        const len = mentionState.filtered.length;
        if (e.key === 'ArrowDown' && len) { e.preventDefault(); mentionState.selectedIndex = (mentionState.selectedIndex + 1) % len; renderMentionPopup(); }
        else if (e.key === 'ArrowUp' && len) { e.preventDefault(); mentionState.selectedIndex = (mentionState.selectedIndex - 1 + len) % len; renderMentionPopup(); }
        else if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (mentionState.filtered[mentionState.selectedIndex]) insertMention(mentionState.filtered[mentionState.selectedIndex]); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeMentionPopup(); }
    });
    app.addEventListener('click', (e) => {
        const item = e.target.closest('.nf-mention-item');
        if (item && mentionState.active) {
            const user = state.users.find((u) => u.id === parseInt(item.dataset.id, 10));
            if (user) insertMention(user);
        }
    });

    /* ===== Dark mode ===== */
    (function () {
        const darkToggle = document.getElementById('nf-set-dark');
        setTxt('#sticktask-settings-root .nf-set-dark-title', t('dark_mode', 'Dark mode'));
        setTxt('#sticktask-settings-root .nf-set-dark-desc', t('dark_desc', 'Switch to a dark theme for low-light work.'));
        function applyDark(on) {
            app.classList.toggle('nf-dark', !!on);
            document.body.classList.toggle('nf-sticktask-dark', !!on);
            if (darkToggle) darkToggle.checked = !!on;
            storeSet('dark', on ? '1' : '0');
        }
        applyDark(storeGet('dark') === '1');
        if (darkToggle) darkToggle.addEventListener('change', (e) => {
            applyDark(e.target.checked);
            showToast(e.target.checked ? t('dark_on', 'Dark mode on') : t('dark_off', 'Dark mode off'), 'success');
        });
    })();

    load();
});
