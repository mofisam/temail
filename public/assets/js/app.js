(function () {
    'use strict';

    // <form data-confirm="Are you sure?"> asks before submitting
    document.addEventListener('submit', function (ev) {
        var msg = ev.target && ev.target.getAttribute && ev.target.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            ev.preventDefault();
        }
    });

    // <button data-copy-target="#id"> copies that element's text
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-copy-target]');
        if (!btn) { return; }
        var el = document.querySelector(btn.getAttribute('data-copy-target'));
        if (!el) { return; }
        var text = el.innerText;
        var done = function () {
            var old = btn.innerHTML;
            btn.innerHTML = '<i class="bi bi-check2"></i> Copied';
            setTimeout(function () { btn.innerHTML = old; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            var ta = document.createElement('textarea');
            ta.value = text; document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            document.body.removeChild(ta);
        }
    });

    // <select data-preset> with option values "host|port|encryption" fills the server fields
    document.querySelectorAll('select[data-preset]').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var p = sel.value.split('|');
            if (p.length !== 3) { return; }
            ['host', 'port', 'encryption'].forEach(function (name, i) {
                var f = document.querySelector('[name="' + name + '"]');
                if (f) { f.value = p[i]; }
            });
        });
    });

    // Bulk selection on list pages: #check-all, .row-check, #sel-count, buttons marked data-needs-selection
    (function () {
        var all = document.getElementById('check-all');
        var rows = document.querySelectorAll('.row-check');
        if (!rows.length) { return; }
        var count = document.getElementById('sel-count');
        var buttons = document.querySelectorAll('[data-needs-selection]');
        function refresh() {
            var n = document.querySelectorAll('.row-check:checked').length;
            if (count) { count.textContent = n; }
            buttons.forEach(function (b) { b.disabled = n === 0; });
            if (all) { all.checked = n > 0 && n === rows.length; all.indeterminate = n > 0 && n < rows.length; }
        }
        if (all) {
            all.addEventListener('change', function () {
                rows.forEach(function (r) { r.checked = all.checked; });
                refresh();
            });
        }
        rows.forEach(function (r) { r.addEventListener('change', refresh); });
        refresh();
    })();

    // <button data-confirm-click="Sure?"> asks before the click goes through
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-confirm-click]');
        if (b && !window.confirm(b.getAttribute('data-confirm-click'))) { ev.preventDefault(); }
    });

    // Email editor: [data-editor] with textarea[data-editor-html], iframe[data-editor-preview], buttons [data-insert]
    document.querySelectorAll('[data-editor]').forEach(function (box) {
        var ta = box.querySelector('[data-editor-html]');
        var frame = box.querySelector('[data-editor-preview]');
        var sample = {};
        try { sample = JSON.parse(box.getAttribute('data-sample') || '{}'); } catch (e) {}
        var timer = null;

        function esc(s) {
            return String(s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }
        function merge(src) {
            return src.replace(/\{\{\s*([a-z][a-z0-9_]*)\s*(?:\|([^}]*))?\}\}/gi, function (m, key, dflt) {
                var v = sample[key.toLowerCase()];
                if (!v && dflt) { v = dflt.trim(); }
                return v ? esc(v) : '';
            });
        }
        function render() { if (frame && ta) { frame.srcdoc = merge(ta.value); } }

        if (ta) {
            ta.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(render, 250); });
        }
        box.querySelectorAll('[data-insert]').forEach(function (b) {
            b.addEventListener('click', function () {
                if (!ta) { return; }
                var text = b.getAttribute('data-insert');
                var s = ta.selectionStart, e = ta.selectionEnd;
                ta.value = ta.value.slice(0, s) + text + ta.value.slice(e);
                ta.focus();
                ta.selectionStart = ta.selectionEnd = s + text.length;
                render();
            });
        });
        box.querySelectorAll('[data-preview-width]').forEach(function (b) {
            b.addEventListener('click', function () {
                box.querySelectorAll('[data-preview-width]').forEach(function (x) { x.classList.remove('active'); });
                b.classList.add('active');
                if (frame) { frame.style.width = b.getAttribute('data-preview-width'); }
            });
        });

        // "Check before sending": posts the form's subject and body, shows the advice
        var checkBox = box.querySelector('[data-check-box]');
        if (checkBox) {
            var out = checkBox.querySelector('[data-check-result]');
            var colors = { good: 'success', fair: 'warning', risky: 'danger' };
            checkBox.querySelector('[data-check-run]').addEventListener('click', function () {
                var form = box.closest('form');
                if (!form) { return; }
                var fd = new FormData(form);
                fetch(checkBox.getAttribute('data-check-url'), { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        var h = '<div class="alert alert-' + (colors[d.level] || 'secondary') + ' py-2 mb-2"><strong>' + esc(d.label) + '</strong> &middot; ' + d.score + '/100</div>';
                        if (!d.issues.length) { h += '<p class="small mb-0">' + esc(d.empty) + '</p>'; }
                        else {
                            h += '<ul class="small ps-3 mb-0">';
                            d.issues.forEach(function (i) { h += '<li class="mb-1">' + esc(i.text) + '</li>'; });
                            h += '</ul>';
                        }
                        out.innerHTML = h;
                    })
                    .catch(function () { out.textContent = '!'; });
            });
        }

        // Visual builder: blocks are edited here, the HTML is always made by the server (/builder/render)
        var bld = box.querySelector('[data-builder]');
        if (bld && ta) {
            var T = {};
            try { T = JSON.parse(box.getAttribute('data-builder-text') || '{}'); } catch (e) {}
            var base = box.getAttribute('data-builder-url');
            var list = bld.querySelector('[data-builder-list]');
            var errBox = bld.querySelector('[data-builder-error]');
            var htmlPane = box.querySelector('[data-html-pane]');
            var htmlTip = box.querySelector('[data-html-tip]');
            var modeBtns = box.querySelectorAll('[data-mode]');
            var csrfInput = box.closest('form') ? box.closest('form').querySelector('input[name="_csrf"]') : null;
            var blocks = [], theme = { accent: '#2f5bea', background: '#f3f4f6' };
            var mode = 'html', last = '', dirty = false, bTimer = null, dragFrom = null;

            function body(obj) {
                var fd = new FormData();
                if (csrfInput) { fd.append('_csrf', csrfInput.value); }
                Object.keys(obj).forEach(function (k) { fd.append(k, obj[k]); });
                return fd;
            }
            function post(path, obj) {
                return fetch(base + '/' + path, { method: 'POST', body: body(obj), credentials: 'same-origin' }).then(function (r) { return r.json(); });
            }
            function apply(d) {
                if (d.ok) { ta.value = d.html; last = d.html; dirty = false; errBox.textContent = ''; ta.dispatchEvent(new Event('input')); }
                else { errBox.textContent = d.message || ''; }
            }
            function generate() {
                return post('render', { blocks: JSON.stringify(blocks), theme: JSON.stringify(theme) }).then(apply).catch(function () { errBox.textContent = '!'; });
            }
            function later() { dirty = true; clearTimeout(bTimer); bTimer = setTimeout(generate, 300); }

            // a form submitted while a change is still waiting gets the finished HTML first
            var form = box.closest('form');
            if (form) {
                form.addEventListener('submit', function () {
                    if (mode !== 'builder' || !dirty) { return; }
                    clearTimeout(bTimer);
                    var x = new XMLHttpRequest();
                    x.open('POST', base + '/render', false);
                    x.send(body({ blocks: JSON.stringify(blocks), theme: JSON.stringify(theme) }));
                    try { var d = JSON.parse(x.responseText); if (d.ok) { ta.value = d.html; dirty = false; } } catch (e) {}
                }, true);
            }

            function el(tag, cls, text) {
                var n = document.createElement(tag);
                if (cls) { n.className = cls; }
                if (text !== undefined) { n.textContent = text; }
                return n;
            }
            function field(label, input) {
                var w = el('div', 'mb-2');
                var l = el('label', 'form-label small mb-0', label);
                w.appendChild(l); w.appendChild(input);
                return w;
            }
            function textInput(b, key, multiline, type) {
                var i = multiline ? el('textarea', 'form-control form-control-sm') : el('input', 'form-control form-control-sm');
                if (multiline) { i.rows = 4; } else { i.type = type || 'text'; }
                i.value = b[key] === undefined ? '' : b[key];
                i.addEventListener('input', function () { b[key] = type === 'number' ? parseInt(i.value, 10) || 0 : i.value; later(); });
                return i;
            }
            function alignSelect(b) {
                var sel = el('select', 'form-select form-select-sm');
                ['left', 'center', 'right'].forEach(function (a) {
                    var o = el('option', '', T[a] || a); o.value = a; if ((b.align || 'left') === a) { o.selected = true; } sel.appendChild(o);
                });
                sel.addEventListener('change', function () { b.align = sel.value; later(); });
                return sel;
            }
            function move(i, to) {
                if (to < 0 || to >= blocks.length || i === to) { return; }
                var b = blocks.splice(i, 1)[0];
                blocks.splice(to, 0, b);
                draw(); later();
            }
            function draw() {
                list.innerHTML = '';
                blocks.forEach(function (b, i) {
                    var card = el('div', 'card card-body p-2');
                    var head = el('div', 'd-flex align-items-center gap-1 mb-2');
                    var grip = el('span', 'text-body-secondary px-1'); grip.style.cursor = 'grab'; grip.innerHTML = '<i class="bi bi-grip-vertical"></i>';
                    grip.addEventListener('mousedown', function () { card.draggable = true; });
                    grip.addEventListener('touchstart', function () { card.draggable = true; }, { passive: true });
                    head.appendChild(grip);
                    head.appendChild(el('strong', 'small me-auto', T[b.type] || b.type));
                    [['up', 'bi-arrow-up', function () { move(i, i - 1); }], ['down', 'bi-arrow-down', function () { move(i, i + 1); }], ['remove', 'bi-x-lg', function () { blocks.splice(i, 1); draw(); later(); }]].forEach(function (x) {
                        var btn = el('button', 'btn btn-sm btn-outline-secondary py-0'); btn.type = 'button';
                        btn.title = T[x[0]] || x[0]; btn.setAttribute('aria-label', T[x[0]] || x[0]);
                        btn.innerHTML = '<i class="bi ' + x[1] + '"></i>';
                        btn.addEventListener('click', x[2]);
                        head.appendChild(btn);
                    });
                    card.appendChild(head);
                    if (b.type === 'heading') { card.appendChild(field(T.text, textInput(b, 'text'))); card.appendChild(field(T.align, alignSelect(b))); }
                    else if (b.type === 'text') { card.appendChild(field(T.text, textInput(b, 'text', true))); card.appendChild(field(T.align, alignSelect(b))); }
                    else if (b.type === 'image') { card.appendChild(field(T.src, textInput(b, 'src', false, 'url'))); card.appendChild(field(T.alt, textInput(b, 'alt'))); card.appendChild(field(T.link, textInput(b, 'link'))); }
                    else if (b.type === 'button') {
                        card.appendChild(field(T.label, textInput(b, 'label'))); card.appendChild(field(T.url, textInput(b, 'url')));
                        var c = el('input', 'form-control form-control-color'); c.type = 'color'; c.value = b.color || theme.accent;
                        c.addEventListener('input', function () { b.color = c.value; later(); });
                        card.appendChild(field(T.color, c)); card.appendChild(field(T.align, alignSelect(b)));
                    }
                    else if (b.type === 'spacer') { card.appendChild(field(T.height, textInput(b, 'height', false, 'number'))); }
                    else if (b.type === 'footer') { card.appendChild(field(T.note, textInput(b, 'text', true))); card.appendChild(field(T.unsub, textInput(b, 'label'))); }
                    // drag and drop between cards
                    card.addEventListener('dragstart', function (ev) { dragFrom = i; ev.dataTransfer.effectAllowed = 'move'; try { ev.dataTransfer.setData('text/plain', String(i)); } catch (e) {} });
                    card.addEventListener('dragend', function () { card.draggable = false; dragFrom = null; list.querySelectorAll('.border-primary').forEach(function (n) { n.classList.remove('border-primary'); }); });
                    card.addEventListener('dragover', function (ev) { if (dragFrom !== null) { ev.preventDefault(); card.classList.add('border-primary'); } });
                    card.addEventListener('dragleave', function () { card.classList.remove('border-primary'); });
                    card.addEventListener('drop', function (ev) { ev.preventDefault(); if (dragFrom !== null) { var f = dragFrom; dragFrom = null; move(f, i); } });
                    list.appendChild(card);
                });
            }
            var fresh = {
                heading: function () { return { type: 'heading', text: '', align: 'left' }; },
                text: function () { return { type: 'text', text: '', align: 'left' }; },
                image: function () { return { type: 'image', src: '', alt: '', link: '' }; },
                button: function () { return { type: 'button', label: '', url: '', color: '', align: 'left' }; },
                divider: function () { return { type: 'divider' }; },
                spacer: function () { return { type: 'spacer', height: 24 }; },
                footer: function () { return { type: 'footer', text: '', label: T.unsubscribe || 'Unsubscribe' }; }
            };
            bld.querySelectorAll('[data-add]').forEach(function (btn) {
                btn.addEventListener('click', function () { blocks.push(fresh[btn.getAttribute('data-add')]()); draw(); later(); });
            });
            bld.querySelectorAll('[data-theme]').forEach(function (inp) {
                inp.addEventListener('input', function () { theme[inp.getAttribute('data-theme')] = inp.value; later(); });
            });

            function show(m) {
                mode = m;
                bld.hidden = m !== 'builder';
                if (htmlPane) { htmlPane.hidden = m === 'builder'; }
                if (htmlTip) { htmlTip.hidden = m === 'builder'; }
                modeBtns.forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-mode') === m); });
            }
            function load(d) {
                blocks = d.blocks; theme = d.theme;
                bld.querySelector('[data-theme="accent"]').value = theme.accent;
                bld.querySelector('[data-theme="background"]').value = theme.background;
                draw(); show('builder'); return generate();
            }
            function enter() {
                var html = ta.value;
                post('import', { html: html }).then(function (d) {
                    if (d.ok) {
                        if (last !== '' && html !== last && !window.confirm(T.discard)) { return; }
                        return load(d);
                    }
                    if (!window.confirm(T.replace)) { return; }
                    return post('import', { html: '' }).then(load);
                }).catch(function () { errBox.textContent = '!'; });
            }
            modeBtns.forEach(function (b) {
                b.addEventListener('click', function () {
                    if (b.getAttribute('data-mode') === 'builder') { if (mode !== 'builder') { enter(); } }
                    else { show('html'); }
                });
            });
        }
        render();
        // Other scripts (campaign template picker) can ask for a refresh after changing the textarea
        box.addEventListener('editor:refresh', render);
    });

    // Campaign form: picking a template copies its subject and body into the fields
    document.querySelectorAll('select[data-template-picker]').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var opt = sel.options[sel.selectedIndex];
            if (!opt || !opt.value) { return; }
            if (!window.confirm('Replace the subject and body with this template?')) { sel.value = sel.getAttribute('data-current') || ''; return; }
            sel.setAttribute('data-current', opt.value);
            var form = sel.form;
            form.querySelector('[name="subject"]').value = opt.getAttribute('data-subject') || '';
            var html = form.querySelector('[name="html_body"]');
            html.value = opt.getAttribute('data-html') || '';
            var text = form.querySelector('[name="text_body"]');
            if (text) { text.value = opt.getAttribute('data-text') || ''; }
            var box = form.querySelector('[data-editor]');
            if (box) { box.dispatchEvent(new Event('editor:refresh')); }
        });
    });

    // Campaign form: schedule mode shows/hides the date picker

    // Campaign form: live summary, button label by delivery mode, step highlight
    document.querySelectorAll('form[data-cp-form]').forEach(function (f) {
        var q = function (n) { return f.querySelector('[data-sum="' + n + '"]'); };
        var subj = f.querySelector('#subject');
        var smtp = f.querySelector('#smtp_account_id');
        var when = f.querySelector('#scheduled_local');
        function update() {
            var n = 0, names = [];
            f.querySelectorAll('input[name="groups[]"]').forEach(function (i) {
                if (i.checked) { n += parseInt(i.getAttribute('data-sub') || '0', 10); var l = i.closest('label'); var s = l && l.querySelector('.fw-semibold'); if (s) { names.push(s.textContent); } }
            });
            q('subject').textContent = subj && subj.value.trim() ? subj.value.trim() : '\u2014';
            q('count').textContent = names.length ? (f.getAttribute('data-up-to') || ':n').replace(':n', n.toLocaleString()) : '\u2014';
            q('groups').textContent = names.join(', ');
            q('smtp').textContent = smtp && smtp.selectedOptions.length ? smtp.selectedOptions[0].textContent : '\u2014';
            var m = f.querySelector('input[name="mode"]:checked');
            var mode = m ? m.value : 'draft';
            var label = f.getAttribute('data-mode-' + mode) || '';
            q('when').textContent = label + (mode === 'later' && when && when.value ? ' \u00b7 ' + when.value.replace('T', ' ') : '');
            q('button').textContent = label;
        }
        f.addEventListener('input', update);
        f.addEventListener('change', update);
        update();
        var links = f.querySelectorAll('[data-step-link]');
        if ('IntersectionObserver' in window && links.length) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (en.isIntersecting) {
                        links.forEach(function (a) { a.classList.toggle('on', a.getAttribute('data-step-link') === en.target.id); });
                    }
                });
            }, { rootMargin: '-20% 0px -65% 0px' });
            f.querySelectorAll('.cp-section').forEach(function (sec) { io.observe(sec); });
        }
    });

    document.querySelectorAll('[data-schedule-mode]').forEach(function (grp) {
        var target = document.querySelector(grp.getAttribute('data-schedule-mode'));
        function sync() {
            var v = (grp.querySelector('input:checked') || {}).value;
            if (target) { target.classList.toggle('d-none', v !== 'later'); }
            var inp = target && target.querySelector('input[type="datetime-local"]');
            if (inp) { inp.required = (v === 'later'); }
        }
        grp.addEventListener('change', sync);
        sync();
    });

    // Report page: refresh every 15s while a campaign is sending
    var live = document.querySelector('[data-autorefresh]');
    if (live) {
        setTimeout(function () { window.location.reload(); }, parseInt(live.getAttribute('data-autorefresh'), 10) || 15000);
    }

    // Autoresponder form: add / remove emails in the sequence
    document.querySelectorAll('[data-steps]').forEach(function (box) {
        var list = box.querySelector('[data-step-list]');
        var tpl = box.querySelector('template[data-step-template]');
        var max = parseInt(box.getAttribute('data-max'), 10) || 10;
        var waitFirst = box.getAttribute('data-wait-first') || 'Send after joining (hours)';
        var waitNext = box.getAttribute('data-wait-next') || 'Send after the previous email (hours)';
        function renumber() {
            var rows = list.querySelectorAll('[data-step]');
            rows.forEach(function (row, i) {
                row.querySelector('[data-step-n]').textContent = String(i + 1);
                row.querySelector('[data-step-wait-label]').textContent = i === 0 ? waitFirst : waitNext;
            });
            box.querySelector('[data-step-add]').disabled = rows.length >= max;
        }
        box.addEventListener('click', function (ev) {
            if (ev.target.closest('[data-step-add]')) {
                if (list.querySelectorAll('[data-step]').length < max) { list.appendChild(tpl.content.cloneNode(true)); renumber(); }
            }
            var rm = ev.target.closest('[data-step-remove]');
            if (rm) {
                if (list.querySelectorAll('[data-step]').length > 1) { rm.closest('[data-step]').remove(); renumber(); }
            }
        });
        renumber();
    });

    // Tokens: auto-uppercase as typed
    document.querySelectorAll('input[name="token"]').forEach(function (i) {
        i.addEventListener('input', function () { i.value = i.value.toUpperCase(); });
    });
})();


// Collapse / expand the desktop sidebar (remembered per browser)
(function () {
    var btn = document.getElementById('sidebarToggle');
    if (!btn) { return; }
    var root = document.documentElement;
    function sync() {
        var collapsed = root.getAttribute('data-sidebar') === 'collapsed';
        btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        btn.setAttribute('aria-label', collapsed ? 'Expand menu' : 'Collapse menu');
    }
    btn.addEventListener('click', function () {
        var collapsed = root.getAttribute('data-sidebar') === 'collapsed';
        if (collapsed) { root.removeAttribute('data-sidebar'); } else { root.setAttribute('data-sidebar', 'collapsed'); }
        try { localStorage.setItem('tm_sidebar', collapsed ? 'open' : 'collapsed'); } catch (e) {}
        sync();
    });
    sync();
})();


// Repeating rows: [data-repeat] holds [data-repeat-rows], a <template>, and an add button [data-repeat-add]
(function () {
    document.addEventListener('click', function (ev) {
        var t = ev.target.closest ? ev.target.closest('[data-repeat-add],[data-repeat-remove]') : null;
        if (!t) { return; }
        if (t.hasAttribute('data-repeat-remove')) {
            var row = t.closest('[data-repeat-row]');
            if (row) { row.parentNode.removeChild(row); }
            return;
        }
        var box = document.querySelector(t.getAttribute('data-repeat-add'));
        if (!box) { return; }
        var rows = box.querySelector('[data-repeat-rows]');
        var tpl = box.querySelector('template');
        var max = parseInt(box.getAttribute('data-max') || '0', 10);
        if (!rows || !tpl) { return; }
        if (max && rows.querySelectorAll('[data-repeat-row]').length >= max) { return; }
        var n = parseInt(box.getAttribute('data-next') || String(rows.querySelectorAll('[data-repeat-row]').length), 10);
        box.setAttribute('data-next', String(n + 1));
        var holder = document.createElement('div');
        holder.innerHTML = tpl.innerHTML.replace(/__i__/g, String(n));
        var el = holder.firstElementChild;
        rows.appendChild(el);
        var first = el.querySelector('input,select');
        if (first) { first.focus(); }
    });
})();


// Table filter: <input data-table-filter="#tableId"> hides rows that do not contain the typed text
(function () {
    document.querySelectorAll('[data-table-filter]').forEach(function (inp) {
        var tbl = document.querySelector(inp.getAttribute('data-table-filter'));
        if (!tbl) { return; }
        inp.addEventListener('input', function () {
            var q = inp.value.trim().toLowerCase();
            tbl.querySelectorAll('tbody tr').forEach(function (tr) {
                tr.style.display = (q === '' || tr.textContent.toLowerCase().indexOf(q) !== -1) ? '' : 'none';
            });
        });
    });
})();


// Buy page: plans that are "hosted only" cannot be picked while "On my own domain" is chosen
(function () {
    var radios = document.querySelectorAll('input[name="edition"]');
    var plans = document.querySelectorAll('input[name="plan_id"][data-selfhost]');
    if (!radios.length || !plans.length) { return; }
    function apply() {
        var self = document.querySelector('input[name="edition"][value="selfhosted"]');
        var on = self && self.checked;
        plans.forEach(function (p) {
            var no = on && p.getAttribute('data-selfhost') === '0';
            p.disabled = no;
            if (no && p.checked) { p.checked = false; }
            var lab = p.closest('label'); if (lab) { lab.style.opacity = no ? '.5' : ''; }
        });
    }
    radios.forEach(function (r) { r.addEventListener('change', apply); });
    apply();
})();
