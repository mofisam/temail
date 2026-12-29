/* TEmailBox visual builder: a full-screen editor (live email in the middle, block list and settings on the left).
 * The browser only edits a list of blocks. The server (/builder/render) always makes the HTML, so nothing unsafe is built here. */
(function () {
    'use strict';

    var TYPES = ['heading', 'text', 'image', 'button', 'divider', 'spacer', 'footer', 'quote', 'list', 'columns', 'social', 'coupon', 'video', 'menu'];
    var NETS = [['facebook', 'Facebook'], ['x', 'X'], ['instagram', 'Instagram'], ['linkedin', 'LinkedIn'], ['youtube', 'YouTube'], ['tiktok', 'TikTok'], ['whatsapp', 'WhatsApp'], ['website', 'Website']];
    var FONTS = [['arial', 'Arial'], ['verdana', 'Verdana'], ['tahoma', 'Tahoma'], ['trebuchet', 'Trebuchet MS'], ['georgia', 'Georgia'], ['times', 'Times New Roman'], ['courier', 'Courier New']];
    var ICONS = { heading: 'bi-type-h1', text: 'bi-text-paragraph', image: 'bi-image', button: 'bi-cursor', divider: 'bi-dash-lg', spacer: 'bi-arrows-expand', footer: 'bi-layout-text-window', quote: 'bi-quote', list: 'bi-list-ul', columns: 'bi-layout-three-columns', social: 'bi-share', coupon: 'bi-ticket-perforated', video: 'bi-play-btn', menu: 'bi-link-45deg' };
    var PAD = { heading: [0, 0, 16, 0], text: [0, 0, 16, 0], image: [0, 0, 16, 0], button: [0, 0, 16, 0], divider: [12, 0, 12, 0], spacer: [0, 0, 0, 0], footer: [24, 0, 0, 0], quote: [0, 0, 16, 0], list: [0, 0, 16, 0], columns: [0, 0, 16, 0], social: [0, 0, 16, 0], coupon: [0, 0, 16, 0], video: [0, 0, 16, 0], menu: [0, 0, 16, 0] };
    var HISTORY = 50;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined) { n.textContent = text; }
        return n;
    }
    function icon(name) { var i = el('i', 'bi ' + name); i.setAttribute('aria-hidden', 'true'); return i; }
    function btn(cls, iconName, label, onClick) {
        var b = el('button', cls); b.type = 'button';
        if (iconName) { b.appendChild(icon(iconName)); }
        if (label) { b.setAttribute('title', label); b.setAttribute('aria-label', label); }
        if (onClick) { b.addEventListener('click', onClick); }
        return b;
    }

    document.querySelectorAll('[data-editor]').forEach(function (box) {
        var openBtn = box.querySelector('[data-builder-open]');
        var ta = box.querySelector('[data-editor-html]');
        if (!openBtn || !ta) { return; }

        var T = {};
        try { T = JSON.parse(box.getAttribute('data-builder-text') || '{}'); } catch (e) {}
        var base = box.getAttribute('data-builder-url');
        var sample = {};
        try { sample = JSON.parse(box.getAttribute('data-sample') || '{}'); } catch (e) {}
        var form = box.closest('form');
        var csrfInput = form ? form.querySelector('input[name="_csrf"]') : null;

        var tags = [];
        try { tags = JSON.parse(box.getAttribute('data-merge-tags') || '[]'); } catch (e) {}
        var blocks = [], theme = { accent: '#2f5bea', background: '#f3f4f6', content: '#ffffff', font: 'arial', width: 600, radius: 8 };
        var sel = -1, tab = 'blocks', sub = 'content', device = 'desktop', linked = true;
        var last = '';               // the HTML this builder produced last (to notice hand edits)
        var hist = [], hi = -1;
        var drag = null;             // {kind:'new', type} or {kind:'move', from}
        var ov = null, ui = {};
        var renderTimer = null, snapTimer = null, reqId = 0, dirty = false;

        function t(k) { return T[k] !== undefined ? T[k] : k; }
        function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function merge(src) {
            return src.replace(/\{\{\s*([a-z][a-z0-9_]*)\s*(?:\|([^}]*))?\}\}/gi, function (m, key, dflt) {
                var v = sample[key.toLowerCase()];
                if (!v && dflt) { v = dflt.trim(); }
                return v ? esc(v) : '';
            });
        }
        function formBody(obj) {
            var fd = new FormData();
            if (csrfInput) { fd.append('_csrf', csrfInput.value); }
            Object.keys(obj).forEach(function (k) { fd.append(k, obj[k]); });
            return fd;
        }
        function post(path, obj) {
            return fetch(base + '/' + path, { method: 'POST', body: formBody(obj), credentials: 'same-origin' }).then(function (r) { return r.json(); });
        }

        /* ---------- state, history ---------- */
        function snapshot() { return JSON.stringify({ b: blocks, t: theme }); }
        function pushHistory() {
            var s = snapshot();
            if (hist[hi] === s) { return; }
            hist = hist.slice(0, hi + 1);
            hist.push(s);
            if (hist.length > HISTORY) { hist.shift(); }
            hi = hist.length - 1;
            updateHistoryButtons();
        }
        function restore(i) {
            if (i < 0 || i >= hist.length) { return; }
            clearTimeout(snapTimer);
            hi = i;
            var o = JSON.parse(hist[i]);
            blocks = o.b; theme = o.t;
            if (sel >= blocks.length) { sel = blocks.length - 1; }
            drawSide(); queueRender(0); updateHistoryButtons();
        }
        function updateHistoryButtons() {
            if (!ui.undo) { return; }
            ui.undo.disabled = hi <= 0;
            ui.redo.disabled = hi >= hist.length - 1;
        }
        /** call after every change; typing is grouped into one history step */
        function changed(structural) {
            dirty = true;
            clearTimeout(snapTimer);
            if (structural) { pushHistory(); } else { snapTimer = setTimeout(pushHistory, 500); }
            queueRender(structural ? 0 : 250);
        }

        /* ---------- talking to the server ---------- */
        function queueRender(delay) {
            dirty = true;
            clearTimeout(renderTimer);
            renderTimer = setTimeout(doRender, delay);
        }
        function setError(msg) { if (ui.error) { ui.error.textContent = msg || ''; ui.error.hidden = !msg; } }
        function doRender() {
            var id = ++reqId;
            return post('render', { blocks: JSON.stringify(blocks), theme: JSON.stringify(theme) }).then(function (d) {
                if (id !== reqId) { return; }
                if (!d.ok) { setError(d.message); return; }
                setError('');
                ta.value = d.html; last = d.html; dirty = false;
                ta.dispatchEvent(new Event('input'));
                showCanvas(d.preview);
            }).catch(function () { if (id === reqId) { setError('!'); } });
        }

        /* ---------- canvas (an iframe the page can reach, but with scripts off) ---------- */
        var CANVAS_CSS = 'body{margin:0}[data-bid]{cursor:pointer}[data-bid]:hover{outline:2px dashed rgba(47,91,234,.55);outline-offset:-2px}' +
            '[data-bid].tm-sel{outline:2px solid #2f5bea;outline-offset:-2px}.tm-drop{position:absolute;left:0;right:0;height:4px;background:#2f5bea;border-radius:2px;pointer-events:none;z-index:9}';
        function showCanvas(html) {
            var f = ui.frame;
            f.onload = function () { afterLoad(); };
            f.srcdoc = merge(html);
        }
        function frameDoc() { try { return ui.frame.contentDocument; } catch (e) { return null; } }
        function afterLoad() {
            var d = frameDoc();
            if (!d || !d.body) { return; }
            var st = d.createElement('style'); st.textContent = CANVAS_CSS; d.head.appendChild(st);
            d.body.style.position = 'relative';
            d.querySelectorAll('[data-bid]').forEach(function (n) {
                var i = parseInt(n.getAttribute('data-bid'), 10);
                n.draggable = true;
                n.addEventListener('click', function (ev) { ev.preventDefault(); select(i, 'settings'); });
                n.addEventListener('dragstart', function (ev) {
                    drag = { kind: 'move', from: i };
                    ev.dataTransfer.effectAllowed = 'move';
                    try { ev.dataTransfer.setData('text/plain', String(i)); } catch (e) {}
                });
                n.addEventListener('dragend', function () { drag = null; clearDrop(); });
            });
            d.addEventListener('click', function (ev) { if (ev.target.closest && ev.target.closest('a')) { ev.preventDefault(); } });
            d.addEventListener('dragover', function (ev) {
                if (!drag) { return; }
                ev.preventDefault();
                var pos = dropPos(d, ev.clientY);
                showDrop(d, pos);
            });
            d.addEventListener('drop', function (ev) {
                if (!drag) { return; }
                ev.preventDefault();
                var pos = dropPos(d, ev.clientY);
                dropAt(pos.index);
            });
            markSelected();
            fit();
        }
        function fit() {
            var d = frameDoc();
            if (!d || !d.documentElement) { return; }
            var h = Math.max(d.documentElement.scrollHeight, d.body.scrollHeight);
            ui.frame.style.height = Math.max(h, 320) + 'px';
            placeToolbar();
        }
        function dropPos(d, y) {
            var nodes = d.querySelectorAll('[data-bid]');
            var idx = nodes.length, top = 0;
            for (var k = 0; k < nodes.length; k++) {
                var r = nodes[k].getBoundingClientRect();
                if (y < r.top + r.height / 2) { idx = k; break; }
            }
            if (nodes.length) {
                if (idx < nodes.length) { top = nodes[idx].getBoundingClientRect().top; }
                else { top = nodes[nodes.length - 1].getBoundingClientRect().bottom; }
            }
            return { index: idx, top: top + (d.defaultView.pageYOffset || 0) };
        }
        function showDrop(d, pos) {
            var m = d.querySelector('.tm-drop');
            if (!m) { m = d.createElement('div'); m.className = 'tm-drop'; d.body.appendChild(m); }
            m.style.top = Math.max(0, pos.top - 2) + 'px';
        }
        function clearDrop() {
            var d = frameDoc(); if (!d) { return; }
            var m = d.querySelector('.tm-drop'); if (m) { m.remove(); }
        }
        function dropAt(index) {
            var dr = drag; drag = null; clearDrop();
            if (!dr) { return; }
            if (dr.kind === 'new') { insertBlock(dr.type, index); return; }
            var from = dr.from, to = index > from ? index - 1 : index;
            if (to === from) { return; }
            var b = blocks.splice(from, 1)[0];
            blocks.splice(to, 0, b);
            sel = to;
            drawSide(); changed(true);
        }
        function markSelected() {
            var d = frameDoc(); if (!d) { return; }
            d.querySelectorAll('.tm-sel').forEach(function (n) { n.classList.remove('tm-sel'); });
            var n = sel >= 0 ? d.querySelector('[data-bid="' + sel + '"]') : null;
            if (n) { n.classList.add('tm-sel'); }
            placeToolbar();
        }
        function placeToolbar() {
            var tb = ui.toolbar; if (!tb) { return; }
            var d = frameDoc();
            var n = d && sel >= 0 ? d.querySelector('[data-bid="' + sel + '"]') : null;
            if (!n) { tb.hidden = true; return; }
            var r = n.getBoundingClientRect();
            tb.hidden = false;
            tb.style.top = Math.max(2, r.top + (d.defaultView.pageYOffset || 0) - 34) + 'px';
            tb.querySelector('[data-act="up"]').disabled = sel <= 0;
            tb.querySelector('[data-act="down"]').disabled = sel >= blocks.length - 1;
        }

        /* ---------- block operations ---------- */
        function fresh(type) {
            var p = PAD[type];
            var b = { type: type, pt: p[0], pr: p[1], pb: p[2], pl: p[3], bg: '' };
            if (type === 'heading') { b.text = ''; b.align = 'left'; b.size = 26; b.color = ''; }
            if (type === 'text') { b.text = ''; b.align = 'left'; b.size = 16; b.color = ''; }
            if (type === 'image') { b.src = ''; b.alt = ''; b.link = ''; b.width = 100; b.radius = 0; b.align = 'left'; }
            if (type === 'button') { b.label = ''; b.url = ''; b.color = ''; b.align = 'left'; b.radius = 6; b.full = false; }
            if (type === 'spacer') { b.height = 24; }
            if (type === 'footer') { b.text = ''; b.label = t('unsubscribe'); b.size = 12; }
            if (type === 'divider') { b.color = ''; }
            if (type === 'quote') { b.text = ''; b.author = ''; b.size = 18; b.color = ''; b.align = 'left'; }
            if (type === 'list') { b.text = ''; b.numbered = false; b.size = 16; b.color = ''; }
            if (type === 'columns') { b.image1 = ''; b.title1 = ''; b.text1 = ''; b.image2 = ''; b.title2 = ''; b.text2 = ''; b.gap = 20; b.size = 15; b.color = ''; b.align = 'left'; }
            if (type === 'social') { b.links = {}; NETS.forEach(function (n) { b.links[n[0]] = ''; }); b.mono = false; b.radius = 6; b.align = 'center'; }
            if (type === 'coupon') { b.code = ''; b.note = ''; b.color = ''; b.align = 'center'; }
            if (type === 'video') { b.src = ''; b.url = ''; b.label = ''; b.radius = 8; b.align = 'center'; }
            if (type === 'menu') { b.text = ''; b.size = 14; b.color = ''; b.align = 'center'; }
            return b;
        }
        function insertBlock(type, at) {
            if (at === undefined) { at = sel >= 0 ? sel + 1 : blocks.length; }
            blocks.splice(at, 0, fresh(type));
            sel = at;
            tab = 'settings'; sub = 'content';
            drawSide(); changed(true);
        }
        function select(i, goTab) {
            sel = i;
            if (goTab) { tab = goTab; }
            drawSide(); markSelected();
        }
        function moveSel(delta) {
            var to = sel + delta;
            if (sel < 0 || to < 0 || to >= blocks.length) { return; }
            var b = blocks.splice(sel, 1)[0];
            blocks.splice(to, 0, b);
            sel = to; drawSide(); changed(true);
        }
        function duplicateSel() {
            if (sel < 0 || blocks.length >= 60) { return; }
            blocks.splice(sel + 1, 0, JSON.parse(JSON.stringify(blocks[sel])));
            sel = sel + 1; drawSide(); changed(true);
        }
        function removeSel() {
            if (sel < 0) { return; }
            blocks.splice(sel, 1);
            if (sel >= blocks.length) { sel = blocks.length - 1; }
            drawSide(); changed(true);
        }

        /* ---------- left panel ---------- */
        function drawSide() {
            if (!ui.side) { return; }
            ui.tabs.querySelectorAll('[data-tab]').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-tab') === tab); });
            var p = ui.panel; p.innerHTML = '';
            if (tab === 'blocks') { drawPalette(p); }
            else if (tab === 'design') { drawDesign(p); }
            else { drawSettings(p); }
            markSelected();
        }
        function drawPalette(p) {
            p.appendChild(el('p', 'small text-body-secondary mb-2', t('palette_hint')));
            var g = el('div', 'vb-palette');
            TYPES.forEach(function (type) {
                var tile = el('button', 'vb-tile'); tile.type = 'button'; tile.draggable = true;
                tile.appendChild(icon(ICONS[type]));
                tile.appendChild(el('span', '', t(type)));
                tile.addEventListener('click', function () { insertBlock(type); });
                tile.addEventListener('dragstart', function (ev) {
                    drag = { kind: 'new', type: type };
                    ev.dataTransfer.effectAllowed = 'copy';
                    try { ev.dataTransfer.setData('text/plain', type); } catch (e) {}
                });
                tile.addEventListener('dragend', function () { drag = null; clearDrop(); });
                g.appendChild(tile);
            });
            p.appendChild(g);
            drawLayers(p);
        }
        /** the block list: click to select, drag to re-order */
        function snippet(b) {
            var v = b.text || b.title1 || b.label || b.code || b.author || (b.src ? b.src.replace(/^https?:\/\//, '') : '') || '';
            v = String(v).replace(/\s+/g, ' ').trim();
            return v.length > 28 ? v.slice(0, 28) + '\u2026' : v;
        }
        function drawLayers(p) {
            if (!blocks.length) { return; }
            p.appendChild(el('div', 'vb-head mt-3', t('layers')));
            var ul = el('div', 'vb-layers');
            var from = null;
            blocks.forEach(function (b, i) {
                var r = el('button', 'vb-layer' + (i === sel ? ' active' : '')); r.type = 'button'; r.draggable = true;
                r.appendChild(icon(ICONS[b.type]));
                r.appendChild(el('span', 'vb-layer-name', t(b.type)));
                r.appendChild(el('span', 'vb-layer-snip', snippet(b)));
                r.addEventListener('click', function () { select(i, 'blocks'); scrollTo(i); });
                r.addEventListener('dragstart', function (ev) { from = i; ev.dataTransfer.effectAllowed = 'move'; try { ev.dataTransfer.setData('text/plain', String(i)); } catch (e) {} });
                r.addEventListener('dragover', function (ev) { if (from !== null) { ev.preventDefault(); r.classList.add('over'); } });
                r.addEventListener('dragleave', function () { r.classList.remove('over'); });
                r.addEventListener('drop', function (ev) {
                    ev.preventDefault();
                    if (from === null || from === i) { from = null; return; }
                    var m = blocks.splice(from, 1)[0]; blocks.splice(i, 0, m); sel = i; from = null;
                    drawSide(); changed(true);
                });
                ul.appendChild(r);
            });
            p.appendChild(ul);
        }
        function scrollTo(i) {
            var d = frameDoc(); var n = d && d.querySelector('[data-bid="' + i + '"]');
            if (n && ui.stage) { ui.stage.scrollTop = Math.max(0, n.getBoundingClientRect().top - 60); }
        }
        function drawDesign(p) {
            [['accent', 'accent'], ['background', 'background'], ['content', 'content_bg']].forEach(function (x) {
                var c = el('input', 'form-control form-control-color w-100'); c.type = 'color'; c.value = theme[x[0]];
                c.addEventListener('input', function () { theme[x[0]] = c.value; changed(false); });
                p.appendChild(row(t(x[1]), c));
            });
            var f = el('select', 'form-select form-select-sm');
            FONTS.forEach(function (x) { var o = el('option', '', x[1]); o.value = x[0]; if (theme.font === x[0]) { o.selected = true; } f.appendChild(o); });
            f.addEventListener('change', function () { theme.font = f.value; changed(true); });
            p.appendChild(row(t('font'), f));
            p.appendChild(row(t('email_width'), rangeField(theme, 'width', 480, 700, 'px')));
            p.appendChild(row(t('radius'), rangeField(theme, 'radius', 0, 24, 'px')));
        }
        function row(label, input, extraCls) {
            var w = el('div', extraCls || 'mb-3');
            w.appendChild(el('label', 'form-label small mb-1', label));
            w.appendChild(input);
            return w;
        }
        function bind(input, b, key, kind) {
            var ev = input.tagName === 'SELECT' ? 'change' : 'input';
            input.addEventListener(ev, function () {
                var v = input.value;
                if (kind === 'int') { v = parseInt(v, 10); if (isNaN(v)) { v = 0; } }
                b[key] = v; changed(false);
            });
        }
        function textField(b, key, multi, type) {
            var i = el(multi ? 'textarea' : 'input', 'form-control form-control-sm');
            if (multi) { i.rows = 5; } else { i.type = type || 'text'; }
            i.value = b[key] === undefined ? '' : b[key];
            bind(i, b, key);
            return i;
        }
        function rangeField(b, key, min, max, unit) {
            var w = el('div', 'd-flex align-items-center gap-2');
            var r = el('input', 'form-range flex-grow-1'); r.type = 'range'; r.min = min; r.max = max; r.value = b[key];
            var n = el('input', 'form-control form-control-sm vb-num'); n.type = 'number'; n.min = min; n.max = max; n.value = b[key];
            function set(v) { v = Math.max(min, Math.min(max, parseInt(v, 10) || 0)); b[key] = v; changed(false); return v; }
            r.addEventListener('input', function () { n.value = set(r.value); });
            n.addEventListener('input', function () { if (n.value !== '') { r.value = set(n.value); } });
            w.appendChild(r); w.appendChild(n);
            if (unit) { w.appendChild(el('span', 'small text-body-secondary', unit)); }
            return w;
        }
        function colorField(b, key, fallback) {
            var w = el('div', 'd-flex align-items-center gap-2');
            var c = el('input', 'form-control form-control-color'); c.type = 'color'; c.value = b[key] || fallback;
            c.addEventListener('input', function () { b[key] = c.value; changed(false); });
            var r = btn('btn btn-sm btn-outline-secondary', 'bi-arrow-counterclockwise', t('reset'), function () { b[key] = ''; c.value = fallback; changed(true); });
            w.appendChild(c); w.appendChild(r);
            return w;
        }
        function alignField(b) {
            var g = el('div', 'btn-group btn-group-sm w-100'); g.setAttribute('role', 'group');
            [['left', 'bi-text-left'], ['center', 'bi-text-center'], ['right', 'bi-text-right']].forEach(function (a) {
                var x = btn('btn btn-outline-secondary' + ((b.align || 'left') === a[0] ? ' active' : ''), a[1], t(a[0]), function () {
                    b.align = a[0];
                    g.querySelectorAll('button').forEach(function (z) { z.classList.remove('active'); });
                    x.classList.add('active'); changed(true);
                });
                g.appendChild(x);
            });
            return g;
        }
        function switchField(b, key, label) {
            var w = el('div', 'form-check form-switch');
            var i = el('input', 'form-check-input'); i.type = 'checkbox'; i.role = 'switch'; i.id = 'vb-sw-' + key; i.checked = !!b[key];
            i.addEventListener('change', function () { b[key] = i.checked; changed(true); });
            var l = el('label', 'form-check-label small', label); l.setAttribute('for', i.id);
            w.appendChild(i); w.appendChild(l);
            return w;
        }
        function drawSettings(p) {
            var b = blocks[sel];
            if (!b) { p.appendChild(el('p', 'text-body-secondary small', t('pick'))); return; }
            var head = el('div', 'd-flex align-items-center gap-2 mb-3');
            head.appendChild(icon(ICONS[b.type]));
            head.appendChild(el('strong', 'me-auto', t(b.type)));
            p.appendChild(head);
            var st = el('div', 'vb-subtabs mb-3');
            [['content', 'content'], ['style', 'style'], ['spacing', 'spacing']].forEach(function (x) {
                var s = el('button', 'vb-subtab' + (sub === x[0] ? ' active' : ''), t(x[1])); s.type = 'button';
                s.addEventListener('click', function () { sub = x[0]; drawSide(); });
                st.appendChild(s);
            });
            p.appendChild(st);
            if (sub === 'content') { contentTab(p, b); }
            else if (sub === 'style') { styleTab(p, b); }
            else { spacingTab(p, b); }
        }
        /** what each block offers: [kind, key, label key, options] */
        var SPEC = {
            heading: { content: [['text', 'text', 'text', { tags: 1 }]], style: [['align'], ['range', 'size', 'size', { min: 14, max: 56, unit: 'px' }], ['color', 'color', 'tcolor', { fb: 'accent' }]] },
            text: { content: [['area', 'text', 'text', { tags: 1 }]], style: [['align'], ['range', 'size', 'size', { min: 11, max: 28, unit: 'px' }], ['color', 'color', 'tcolor', { fb: '#222222' }]] },
            image: { content: [['url', 'src', 'src'], ['text', 'alt', 'alt'], ['text', 'link', 'link']], style: [['align'], ['range', 'width', 'width', { min: 10, max: 100, unit: '%' }], ['range', 'radius', 'radius', { min: 0, max: 40, unit: 'px' }]] },
            button: { content: [['text', 'label', 'label', { tags: 1 }], ['text', 'url', 'url']], style: [['align'], ['color', 'color', 'color', { fb: 'accent' }], ['range', 'radius', 'radius', { min: 0, max: 40, unit: 'px' }], ['switch', 'full', 'full']] },
            divider: { content: [['hint', 'divider_hint']], style: [['color', 'color', 'color', { fb: '#dddddd' }]] },
            spacer: { content: [['range', 'height', 'height', { min: 8, max: 120, unit: 'px' }]], style: [] },
            footer: { content: [['area', 'text', 'note'], ['text', 'label', 'unsub']], style: [['range', 'size', 'size', { min: 10, max: 18, unit: 'px' }]] },
            quote: { content: [['area', 'text', 'text', { tags: 1 }], ['text', 'author', 'author']], style: [['align'], ['range', 'size', 'size', { min: 12, max: 32, unit: 'px' }], ['color', 'color', 'color', { fb: 'accent' }]] },
            list: { content: [['area', 'text', 'items'], ['switch', 'numbered', 'numbered']], style: [['range', 'size', 'size', { min: 11, max: 28, unit: 'px' }], ['color', 'color', 'tcolor', { fb: '#222222' }]] },
            columns: { content: [['head', 'col1'], ['url', 'image1', 'src'], ['text', 'title1', 'title'], ['area', 'text1', 'text'], ['head', 'col2'], ['url', 'image2', 'src'], ['text', 'title2', 'title'], ['area', 'text2', 'text']],
                style: [['align'], ['range', 'size', 'size', { min: 11, max: 24, unit: 'px' }], ['range', 'gap', 'gap', { min: 0, max: 48, unit: 'px' }], ['color', 'color', 'tcolor', { fb: '#222222' }]] },
            social: { content: [['links']], style: [['align'], ['switch', 'mono', 'mono'], ['range', 'radius', 'radius', { min: 0, max: 40, unit: 'px' }]] },
            coupon: { content: [['text', 'code', 'code'], ['text', 'note', 'short_note']], style: [['align'], ['color', 'color', 'color', { fb: 'accent' }]] },
            video: { content: [['url', 'src', 'video_src'], ['text', 'url', 'video_link'], ['text', 'label', 'caption']], style: [['range', 'radius', 'radius', { min: 0, max: 40, unit: 'px' }]] },
            menu: { content: [['area', 'text', 'menu_items']], style: [['align'], ['range', 'size', 'size', { min: 11, max: 20, unit: 'px' }], ['color', 'color', 'color', { fb: 'accent' }]] }
        };
        function insertAtCursor(input, text) {
            var st = input.selectionStart === undefined ? input.value.length : input.selectionStart, en = input.selectionEnd === undefined ? st : input.selectionEnd;
            input.value = input.value.slice(0, st) + text + input.value.slice(en);
            input.focus();
            input.selectionStart = input.selectionEnd = st + text.length;
            input.dispatchEvent(new Event('input'));
        }
        function tagChips(input) {
            var w = el('div', 'vb-tags');
            tags.forEach(function (x) {
                var c = el('button', 'btn btn-sm btn-outline-secondary py-0', x[1]); c.type = 'button';
                c.addEventListener('click', function () { insertAtCursor(input, '{{' + x[0] + '}}'); });
                w.appendChild(c);
            });
            return w;
        }
        function renderField(p, b, f) {
            var kind = f[0], key = f[1], lab = f[2], o = f[3] || {};
            if (kind === 'head') { p.appendChild(el('div', 'vb-head', t(key))); return; }
            if (kind === 'hint') { p.appendChild(el('p', 'small text-body-secondary', t(key))); return; }
            if (kind === 'align') { p.appendChild(row(t('align'), alignField(b))); return; }
            if (kind === 'links') {
                if (!b.links) { b.links = {}; }
                NETS.forEach(function (n) {
                    var i = el('input', 'form-control form-control-sm'); i.type = 'url'; i.placeholder = 'https://'; i.value = b.links[n[0]] || '';
                    i.addEventListener('input', function () { b.links[n[0]] = i.value; changed(false); });
                    p.appendChild(row(n[1], i, 'mb-2'));
                });
                return;
            }
            if (kind === 'text' || kind === 'url' || kind === 'area') {
                var inp = textField(b, key, kind === 'area', kind === 'url' ? 'url' : 'text');
                var w = row(t(lab), inp);
                if (o.tags && tags.length) { w.appendChild(tagChips(inp)); }
                p.appendChild(w);
                return;
            }
            if (kind === 'range') { p.appendChild(row(t(lab), rangeField(b, key, o.min, o.max, o.unit))); return; }
            if (kind === 'color') { p.appendChild(row(t(lab), colorField(b, key, o.fb === 'accent' ? theme.accent : o.fb))); return; }
            if (kind === 'switch') { p.appendChild(row('', switchField(b, key, t(lab)))); return; }
        }
        function contentTab(p, b) { (SPEC[b.type].content || []).forEach(function (f) { renderField(p, b, f); }); }
        function styleTab(p, b) {
            (SPEC[b.type].style || []).forEach(function (f) { renderField(p, b, f); });
            p.appendChild(row(t('bg'), colorField(b, 'bg', '#ffffff')));
        }
        function spacingTab(p, b) {
            p.appendChild(el('p', 'small text-body-secondary mb-2', t('pad_hint')));
            var grid = el('div', 'vb-pad');
            var inputs = {};
            [['pt', 'top_'], ['pr', 'right'], ['pb', 'bottom_'], ['pl', 'left']].forEach(function (x) {
                var w = el('div', 'vb-pad-' + x[0]);
                var i = el('input', 'form-control form-control-sm'); i.type = 'number'; i.min = 0; i.max = 96; i.value = b[x[0]];
                i.setAttribute('aria-label', t(x[1]));
                i.addEventListener('input', function () {
                    var v = Math.max(0, Math.min(96, parseInt(i.value, 10) || 0));
                    if (linked) { ['pt', 'pr', 'pb', 'pl'].forEach(function (k) { b[k] = v; inputs[k].value = v; }); }
                    else { b[x[0]] = v; }
                    changed(false);
                });
                inputs[x[0]] = i;
                w.appendChild(i); w.appendChild(el('span', 'vb-pad-label', t(x[1])));
                grid.appendChild(w);
            });
            var lk = btn('btn btn-sm vb-pad-link ' + (linked ? 'btn-primary' : 'btn-outline-secondary'), linked ? 'bi-link-45deg' : 'bi-link', t('link_sides'), function () {
                linked = !linked;
                lk.className = 'btn btn-sm vb-pad-link ' + (linked ? 'btn-primary' : 'btn-outline-secondary');
                lk.firstChild.className = 'bi ' + (linked ? 'bi-link-45deg' : 'bi-link');
                lk.setAttribute('aria-pressed', linked ? 'true' : 'false');
            });
            lk.setAttribute('aria-pressed', linked ? 'true' : 'false');
            grid.appendChild(lk);
            p.appendChild(grid);
        }

        /* ---------- the overlay ---------- */
        function build() {
            ov = el('div', 'vb'); ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true'); ov.setAttribute('aria-label', t('title'));
            ov.hidden = true;

            var top = el('div', 'vb-top');
            top.appendChild(el('strong', 'vb-title', t('title')));
            var tools = el('div', 'vb-tools');
            ui.undo = btn('btn btn-sm btn-outline-secondary', 'bi-arrow-counterclockwise', t('undo'), function () { restore(hi - 1); });
            ui.redo = btn('btn btn-sm btn-outline-secondary', 'bi-arrow-clockwise', t('redo'), function () { restore(hi + 1); });
            tools.appendChild(ui.undo); tools.appendChild(ui.redo);
            var dv = el('div', 'btn-group btn-group-sm ms-2'); dv.setAttribute('role', 'group');
            [['desktop', 'bi-display'], ['mobile', 'bi-phone']].forEach(function (x) {
                var b = btn('btn btn-outline-secondary' + (device === x[0] ? ' active' : ''), x[1], t(x[0]), function () {
                    device = x[0];
                    dv.querySelectorAll('button').forEach(function (z) { z.classList.remove('active'); });
                    b.classList.add('active');
                    ui.device.classList.toggle('is-mobile', device === 'mobile');
                    setTimeout(fit, 60);
                });
                b.setAttribute('data-device', x[0]);
                dv.appendChild(b);
            });
            tools.appendChild(dv);
            top.appendChild(tools);
            ui.error = el('div', 'vb-error'); ui.error.hidden = true; ui.error.setAttribute('aria-live', 'polite');
            top.appendChild(ui.error);
            var done = el('button', 'btn btn-primary btn-sm ms-auto'); done.type = 'button';
            done.appendChild(icon('bi-check-lg')); done.appendChild(document.createTextNode(' ' + t('done')));
            done.setAttribute('data-vb-done', '');
            done.addEventListener('click', close);
            top.appendChild(done);
            ov.appendChild(top);

            var body = el('div', 'vb-body');
            ui.side = el('div', 'vb-side');
            ui.tabs = el('div', 'vb-tabs');
            [['blocks', 'bi-plus-square'], ['settings', 'bi-sliders'], ['design', 'bi-palette']].forEach(function (x) {
                var b = el('button', 'vb-tab'); b.type = 'button'; b.setAttribute('data-tab', x[0]);
                b.appendChild(icon(x[1])); b.appendChild(el('span', '', t(x[0])));
                b.addEventListener('click', function () { tab = x[0]; drawSide(); });
                ui.tabs.appendChild(b);
            });
            ui.side.appendChild(ui.tabs);
            ui.panel = el('div', 'vb-panel');
            ui.side.appendChild(ui.panel);
            body.appendChild(ui.side);

            ui.stage = el('div', 'vb-stage');
            ui.device = el('div', 'vb-device');
            ui.frame = el('iframe', 'vb-frame');
            ui.frame.setAttribute('sandbox', 'allow-same-origin');
            ui.frame.setAttribute('title', t('title'));
            ui.device.appendChild(ui.frame);
            ui.toolbar = el('div', 'vb-float'); ui.toolbar.hidden = true;
            [['up', 'bi-arrow-up', 'up', function () { moveSel(-1); }], ['down', 'bi-arrow-down', 'down', function () { moveSel(1); }],
                ['dup', 'bi-copy', 'duplicate', duplicateSel], ['del', 'bi-trash', 'remove', removeSel]].forEach(function (x) {
                var b = btn('btn btn-sm', x[1], t(x[2]), x[3]); b.setAttribute('data-act', x[0] === 'dup' ? 'dup' : x[0] === 'del' ? 'del' : x[0]);
                ui.toolbar.appendChild(b);
            });
            ui.device.appendChild(ui.toolbar);
            ui.stage.appendChild(ui.device);
            // clicking the grey area deselects
            ui.stage.addEventListener('click', function (ev) { if (ev.target === ui.stage) { sel = -1; drawSide(); } });
            // dropping into the grey area (below the email) appends
            ui.stage.addEventListener('dragover', function (ev) { if (drag) { ev.preventDefault(); } });
            ui.stage.addEventListener('drop', function (ev) { if (drag && ev.target === ui.stage) { ev.preventDefault(); dropAt(blocks.length); } });
            body.appendChild(ui.stage);
            ov.appendChild(body);

            document.body.appendChild(ov);
            document.addEventListener('keydown', onKey);
            window.addEventListener('resize', function () { if (ov && !ov.hidden) { fit(); } });
        }
        function onKey(ev) {
            if (!ov || ov.hidden) { return; }
            var tag = ev.target && ev.target.tagName;
            var typing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';
            if (ev.key === 'Escape') { ev.preventDefault(); close(); return; }
            if ((ev.ctrlKey || ev.metaKey) && !typing) {
                var k = ev.key.toLowerCase();
                if (k === 'z' && !ev.shiftKey) { ev.preventDefault(); restore(hi - 1); }
                else if (k === 'y' || (k === 'z' && ev.shiftKey)) { ev.preventDefault(); restore(hi + 1); }
                else if (k === 'd') { ev.preventDefault(); duplicateSel(); }
            }
            if (!typing && (ev.key === 'Delete') && sel >= 0) { ev.preventDefault(); removeSel(); }
        }
        function load(d) {
            blocks = d.blocks; theme = d.theme; sel = -1; tab = 'blocks'; sub = 'content';
            hist = []; hi = -1; pushHistory();
            ov.hidden = false;
            document.body.classList.add('vb-open');
            drawSide();
            ui.device.classList.toggle('is-mobile', device === 'mobile');
            return doRender().then(function () { var b = ui.tabs.querySelector('button'); if (b) { b.focus(); } });
        }
        function open() {
            if (!ov) { build(); }
            var html = ta.value;
            post('import', { html: html }).then(function (d) {
                if (d.ok) {
                    if (last !== '' && html !== last && !window.confirm(t('discard'))) { return; }
                    return load(d);
                }
                if (!window.confirm(t('replace'))) { return; }
                return post('import', { html: '' }).then(load);
            }).catch(function () { window.alert('!'); });
        }
        function close() {
            clearTimeout(snapTimer); pushHistory();
            var finish = function () {
                ov.hidden = true;
                document.body.classList.remove('vb-open');
                ta.dispatchEvent(new Event('input'));
                openBtn.focus();
            };
            if (dirty) { clearTimeout(renderTimer); doRender().then(function () { if (ui.error.hidden) { finish(); } }); } else { finish(); }
        }
        openBtn.addEventListener('click', open);
        // template picker or other scripts replaced the HTML: the builder forgets its last output
        box.addEventListener('editor:refresh', function () { last = ''; });
    });
})();
