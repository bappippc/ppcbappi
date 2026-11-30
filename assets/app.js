/* GrowthUper CRM front-end helpers (no build step). */
(function () {
    'use strict';
    var CSRF = (document.querySelector('meta[name="csrf"]') || {}).content || '';
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    function icons(root) {
        var set = window.CRM_ICONS || {};
        $$('i[data-lucide]', root).forEach(function (i) {
            var body = set[i.getAttribute('data-lucide')];
            if (!body) return;
            var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor');
            svg.setAttribute('stroke-width', '2'); svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round');
            svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('class', i.getAttribute('class') || 'ic');
            svg.innerHTML = body;
            i.replaceWith(svg);
        });
    }

    function post(url, data) {
        var fd = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
        fd.append('_csrf', CSRF);
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': CSRF, 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || 'Request failed'); return j; }); });
    }
    function getJSON(url) {
        return fetch(url, { credentials: 'same-origin', headers: { 'X-CSRF': CSRF, 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || 'Request failed'); return j; }); });
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    // ---- Sidebar & dropdowns ----
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-toggle-sidebar]');
        if (t) { document.body.classList.toggle('nav-open'); return; }
        if (e.target.closest('[data-close-sidebar]')) { document.body.classList.remove('nav-open'); return; }
        var dd = e.target.closest('[data-dropdown]');
        $$('.dropdown.open').forEach(function (d) { if (!dd || d !== dd.parentElement) d.classList.remove('open'); });
        if (dd) { dd.parentElement.classList.toggle('open'); e.preventDefault(); }

        var cc = e.target.closest('[data-confirm-click]');
        if (cc && !confirm(cc.getAttribute('data-confirm-click'))) { e.preventDefault(); return; }

        var cp = e.target.closest('[data-copy]');
        if (cp) {
            e.preventDefault();
            copyText(cp.getAttribute('data-copy'), cp);
        }
    });

    function copyText(text, el) {
        var done = function () { var o = el.innerHTML; el.innerHTML = '✓'; setTimeout(function () { el.innerHTML = o; icons(); }, 1200); };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done);
        else { var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); done(); }
    }

    // ---- Forms ----
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (f.hasAttribute('data-confirm') && !confirm(f.getAttribute('data-confirm'))) e.preventDefault();
    });
    $$('[data-autosubmit]').forEach(function (el) { el.addEventListener('change', function () { el.form.submit(); }); });
    $$('[data-autosubmit-file]').forEach(function (el) { el.addEventListener('change', function () { if (el.files.length) el.form.submit(); }); });
    $$('[data-custom-toggle]').forEach(function (sel) {
        var inp = sel.parentElement.querySelector('input[name="custom_service"]');
        sel.addEventListener('change', function () { if (inp) { inp.hidden = sel.value !== '__custom'; if (!inp.hidden) inp.focus(); } });
    });

    // ---- Vault reveal ----
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-reveal]');
        if (!b) return;
        e.preventDefault();
        var id = b.getAttribute('data-reveal');
        var out = $('[data-secret-for="' + id + '"]');
        var notes = $('[data-notes-for="' + id + '"]');
        if (b.dataset.shown) {
            out.textContent = '••••••••'; if (notes) notes.textContent = '';
            var cpy = out.nextElementSibling;
            if (cpy && cpy.hasAttribute('data-copy')) cpy.parentNode.removeChild(cpy);
            delete b.dataset.shown; b.innerHTML = 'Show'; return;
        }
        post('index.php?p=api&a=reveal', { id: id }).then(function (j) {
            out.textContent = j.secret || '(empty)';
            if (notes) notes.textContent = j.notes || '';
            b.dataset.shown = '1';
            b.innerHTML = 'Hide';
            if (j.secret) {
                var c = document.createElement('button');
                c.className = 'icon-btn'; c.title = 'Copy password'; c.setAttribute('data-copy', j.secret); c.innerHTML = '⧉';
                out.after(c);
            }
            setTimeout(function () { if (b.dataset.shown) b.click(); }, 60000);
        }).catch(function (err) { alert(err.message); });
    });

    // ---- Kanban boards ----
    $$('[data-board]').forEach(function (board) {
        var endpoint = board.getAttribute('data-endpoint');
        var action = board.getAttribute('data-action') || 'status';
        var dragged = null;
        board.addEventListener('dragstart', function (e) {
            var card = e.target.closest('.board-card');
            if (!card) return;
            dragged = card; card.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.dataset.id);
        });
        board.addEventListener('dragend', function () {
            if (dragged) dragged.classList.remove('dragging');
            $$('.board-col', board).forEach(function (c) { c.classList.remove('drag-over'); });
        });
        $$('.board-col', board).forEach(function (col) {
            col.addEventListener('dragover', function (e) { e.preventDefault(); col.classList.add('drag-over'); });
            col.addEventListener('dragleave', function (e) { if (!col.contains(e.relatedTarget)) col.classList.remove('drag-over'); });
            col.addEventListener('drop', function (e) {
                e.preventDefault();
                col.classList.remove('drag-over');
                if (!dragged) return;
                var from = dragged.closest('.board-col');
                if (from === col) return;
                var items = col.querySelector('.board-items');
                var add = items.querySelector('.board-add');
                items.insertBefore(dragged, add || null);
                updateCounts();
                post(endpoint, { action: action, id: dragged.dataset.id, status: col.dataset.status })
                    .catch(function (err) { alert(err.message); location.reload(); });
            });
        });
        function updateCounts() {
            $$('.board-col', board).forEach(function (c) {
                var em = c.querySelector('.board-head em');
                var n = c.querySelectorAll('.board-card').length;
                if (em) em.textContent = em.textContent.replace(/^\d+/, String(n));
            });
        }
    });

    // ---- Notification / unread polling ----
    function pollUnread() {
        getJSON('index.php?p=api&a=unread').then(function (j) {
            var dot = $('[data-notif-count]');
            if (dot) { dot.textContent = j.notifications; dot.hidden = !j.notifications; }
            $$('[data-unread-msgs]').forEach(function (el) { el.textContent = j.messages; el.hidden = !j.messages; });
            if (j.messages && !$('[data-unread-msgs]')) {
                var link = $('.sidebar a[href*="p=messages"]');
                if (link) { var em = document.createElement('em'); em.className = 'count'; em.setAttribute('data-unread-msgs', ''); em.textContent = j.messages; link.appendChild(em); }
            }
        }).catch(function () {});
    }
    if ($('.topbar')) setInterval(function () { if (!document.hidden) pollUnread(); }, 45000);

    // ---- Chat ----
    var box = $('#chatMessages');
    if (box) {
        var channel = box.getAttribute('data-channel');
        var lastId = 0, lastUser = null, lastDate = null, loading = false;
        var form = $('#chatCompose');
        var ta = form.querySelector('textarea');
        var fileInput = form.querySelector('[data-chat-file]');
        var fileName = form.querySelector('[data-chat-file-name]');

        function render(m) {
            if (box.querySelector('[data-msg="' + m.id + '"]')) return;
            if (m.date !== lastDate) {
                var sep = document.createElement('div'); sep.className = 'day-sep'; sep.textContent = m.date; box.appendChild(sep);
                lastDate = m.date; lastUser = null;
            }
            var el = document.createElement('div');
            el.className = 'msg' + (m.mine ? ' mine' : '') + (lastUser === m.user_id ? ' cont' : '');
            el.setAttribute('data-msg', m.id);
            var file = '';
            if (m.file) {
                file = m.file.image
                    ? '<a class="msg-file" href="' + esc(m.file.url) + '"><img src="' + esc(m.file.inline) + '" alt="' + esc(m.file.name) + '" loading="lazy"></a>'
                    : '<a class="msg-file" href="' + esc(m.file.url) + '">📎 ' + esc(m.file.name) + ' <small>(' + esc(m.file.size) + ')</small></a>';
            }
            el.innerHTML = m.avatar + '<div><div class="msg-meta">' + (lastUser === m.user_id ? '' : '<b>' + esc(m.name) + '</b> ') + esc(m.time) + '</div>' +
                '<div class="msg-bubble">' + (m.html || '') + (m.html && file ? '<br>' : '') + file + '</div></div>';
            box.appendChild(el);
            lastUser = m.user_id;
            lastId = Math.max(lastId, m.id);
        }
        function nearBottom() { return box.scrollHeight - box.scrollTop - box.clientHeight < 120; }
        function load() {
            if (loading) return;
            loading = true;
            var stick = nearBottom() || lastId === 0;
            getJSON('index.php?p=api&a=messages&channel=' + channel + '&after=' + lastId).then(function (j) {
                var ph = box.querySelector('[data-loading]');
                if (ph) { ph.remove(); if (!j.messages.length) box.innerHTML = '<div class="empty small" data-empty>No messages yet. Say hello 👋</div>'; }
                if (j.messages.length) { var em = box.querySelector('[data-empty]'); if (em) em.remove(); }
                j.messages.forEach(render);
                if (stick && j.messages.length) box.scrollTop = box.scrollHeight;
            }).catch(function () {}).then(function () { loading = false; });
        }
        load();
        setInterval(function () { if (!document.hidden) load(); }, 3500);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) load(); });

        function send() {
            var body = ta.value.trim();
            if (!body && !(fileInput.files && fileInput.files.length)) return;
            var fd = new FormData();
            fd.append('channel', channel);
            fd.append('body', body);
            if (fileInput.files && fileInput.files.length) fd.append('file', fileInput.files[0]);
            ta.disabled = true;
            post('index.php?p=api&a=send', fd).then(function (j) {
                ta.value = ''; fileInput.value = ''; fileName.textContent = '';
                var em = box.querySelector('[data-empty]'); if (em) em.remove();
                render(j.message);
                box.scrollTop = box.scrollHeight;
            }).catch(function (err) { alert(err.message); }).then(function () { ta.disabled = false; ta.focus(); autosize(); });
        }
        function autosize() { ta.style.height = 'auto'; ta.style.height = Math.min(160, ta.scrollHeight + 2) + 'px'; }
        form.addEventListener('submit', function (e) { e.preventDefault(); send(); });
        ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });
        ta.addEventListener('input', autosize);
        fileInput.addEventListener('change', function () { fileName.textContent = fileInput.files.length ? '📎 ' + fileInput.files[0].name + ' — press Enter or ➤ to send' : ''; });

        var meet = $('[data-instant-meet]');
        if (meet) meet.addEventListener('click', function () {
            var win = window.open('about:blank', '_blank');
            post('index.php?p=api&a=meet', { channel: channel }).then(function (j) {
                render(j.message); box.scrollTop = box.scrollHeight;
                if (win) win.location.href = j.url; else location.href = j.url;
            }).catch(function (err) { if (win) win.close(); alert(err.message); });
        });
    }

    icons();
})();
