/* Catlyn Data Quality — admin app. Plain JS, no build step, safe under a strict CSP. */
(function () {
    'use strict';

    var bootEl = document.getElementById('dq-boot');
    var root = document.getElementById('dq-app');
    if (!bootEl || !root) {
        return;
    }
    var BOOT = JSON.parse(bootEl.textContent || '{}');
    var CAN_MANAGE = !!(BOOT.user && BOOT.user.canManage);

    /* ------------------------------------------------------------------ DOM helpers */

    // Small hyperscript helper. Text always goes in as text nodes, never as HTML.
    function h(tag, attrs) {
        var el = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (key) {
                var val = attrs[key];
                if (val === null || val === undefined || val === false) {
                    return;
                }
                if (key === 'class') {
                    el.className = val;
                } else if (key === 'text') {
                    el.textContent = val;
                } else if (key.indexOf('on') === 0 && typeof val === 'function') {
                    el.addEventListener(key.slice(2).toLowerCase(), val);
                } else if (key === 'dataset') {
                    Object.keys(val).forEach(function (d) { el.dataset[d] = val[d]; });
                } else if (key === 'style' && typeof val === 'object') {
                    Object.keys(val).forEach(function (s) { el.style.setProperty(s, val[s]); });
                } else if (key === 'value') {
                    el.value = val;
                } else if (key === 'checked' || key === 'selected' || key === 'disabled' || key === 'open' || key === 'hidden' || key === 'required' || key === 'multiple') {
                    el[key] = !!val;
                    if (val) { el.setAttribute(key, ''); }
                } else {
                    el.setAttribute(key, val === true ? '' : String(val));
                }
            });
        }
        for (var i = 2; i < arguments.length; i++) {
            append(el, arguments[i]);
        }
        return el;
    }

    function append(el, child) {
        if (child === null || child === undefined || child === false) {
            return;
        }
        if (Array.isArray(child)) {
            child.forEach(function (c) { append(el, c); });
        } else if (child instanceof Node) {
            el.appendChild(child);
        } else {
            el.appendChild(document.createTextNode(String(child)));
        }
    }

    function clear(el) {
        while (el.firstChild) {
            el.removeChild(el.firstChild);
        }
        return el;
    }

    var SVG_NS = 'http://www.w3.org/2000/svg';
    function svg(tag, attrs) {
        var el = document.createElementNS(SVG_NS, tag);
        Object.keys(attrs || {}).forEach(function (k) { el.setAttribute(k, attrs[k]); });
        for (var i = 2; i < arguments.length; i++) {
            if (arguments[i]) { el.appendChild(arguments[i]); }
        }
        return el;
    }

    // Lucide icons v1.90.0 (ISC), see THIRD-PARTY-NOTICES.md
    var ICONS = {
        gauge: [["path",{"d":"m12 14 4-4"}],["path",{"d":"M3.34 19a10 10 0 1 1 17.32 0"}]],
        list: [["path",{"d":"M13 5h8"}],["path",{"d":"M13 12h8"}],["path",{"d":"M13 19h8"}],["path",{"d":"m3 17 2 2 4-4"}],["path",{"d":"m3 7 2 2 4-4"}]],
        box: [["path",{"d":"M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"}],["path",{"d":"m3.3 7 8.7 5 8.7-5"}],["path",{"d":"M12 22V12"}]],
        history: [["path",{"d":"M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"}],["path",{"d":"M3 3v5h5"}],["path",{"d":"M12 7v5l4 2"}]],
        swap: [["path",{"d":"m21 16-4 4-4-4"}],["path",{"d":"M17 20V4"}],["path",{"d":"m3 8 4-4 4 4"}],["path",{"d":"M7 4v16"}]],
        plus: [["path",{"d":"M5 12h14"}],["path",{"d":"M12 5v14"}]],
        edit: [["path",{"d":"M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"}],["path",{"d":"m15 5 4 4"}]],
        trash: [["path",{"d":"M10 11v6"}],["path",{"d":"M14 11v6"}],["path",{"d":"M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"}],["path",{"d":"M3 6h18"}],["path",{"d":"M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"}]],
        copy: [["rect",{"width":"14","height":"14","x":"8","y":"8","rx":"2","ry":"2"}],["path",{"d":"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"}]],
        check: [["path",{"d":"M20 6 9 17l-5-5"}]],
        x: [["path",{"d":"M18 6 6 18"}],["path",{"d":"m6 6 12 12"}]],
        alert: [["path",{"d":"m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"}],["path",{"d":"M12 9v4"}],["path",{"d":"M12 17h.01"}]],
        info: [["circle",{"cx":"12","cy":"12","r":"10"}],["path",{"d":"M12 16v-4"}],["path",{"d":"M12 8h.01"}]],
        lock: [["rect",{"width":"18","height":"11","x":"3","y":"11","rx":"2","ry":"2"}],["path",{"d":"M7 11V7a5 5 0 0 1 10 0v4"}]],
        up: [["path",{"d":"m5 12 7-7 7 7"}],["path",{"d":"M12 19V5"}]],
        down: [["path",{"d":"M12 5v14"}],["path",{"d":"m19 12-7 7-7-7"}]],
        grip: [["circle",{"cx":"9","cy":"12","r":"1"}],["circle",{"cx":"9","cy":"5","r":"1"}],["circle",{"cx":"9","cy":"19","r":"1"}],["circle",{"cx":"15","cy":"12","r":"1"}],["circle",{"cx":"15","cy":"5","r":"1"}],["circle",{"cx":"15","cy":"19","r":"1"}]],
        search: [["path",{"d":"m21 21-4.34-4.34"}],["circle",{"cx":"11","cy":"11","r":"8"}]],
        refresh: [["path",{"d":"M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"}],["path",{"d":"M21 3v5h-5"}],["path",{"d":"M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"}],["path",{"d":"M8 16H3v5"}]],
        download: [["path",{"d":"M12 15V3"}],["path",{"d":"M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"}],["path",{"d":"m7 10 5 5 5-5"}]],
        upload: [["path",{"d":"M12 3v12"}],["path",{"d":"m17 8-5-5-5 5"}],["path",{"d":"M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"}]],
        external: [["path",{"d":"M15 3h6v6"}],["path",{"d":"M10 14 21 3"}],["path",{"d":"M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"}]],
        play: [["path",{"d":"M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z"}]],
        dots: [["circle",{"cx":"12","cy":"12","r":"1"}],["circle",{"cx":"19","cy":"12","r":"1"}],["circle",{"cx":"5","cy":"12","r":"1"}]],
        sliders: [["path",{"d":"M10 5H3"}],["path",{"d":"M12 19H3"}],["path",{"d":"M14 3v4"}],["path",{"d":"M16 17v4"}],["path",{"d":"M21 12h-9"}],["path",{"d":"M21 19h-5"}],["path",{"d":"M21 5h-7"}],["path",{"d":"M8 10v4"}],["path",{"d":"M8 12H3"}]],
        idea: [["path",{"d":"M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"}],["path",{"d":"M9 18h6"}],["path",{"d":"M10 22h4"}]],
        inbox: [["polyline",{"points":"22 12 16 12 14 15 10 15 8 12 2 12"}],["path",{"d":"M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11"}]],
        chevron: [["path",{"d":"m9 18 6-6-6-6"}]],
        back: [["path",{"d":"m15 18-6-6 6-6"}]],
    };

    function icon(name, cls) {
        var el = svg('svg', { viewBox: '0 0 24 24', 'aria-hidden': 'true', focusable: 'false', class: 'dq-icon' + (cls ? ' ' + cls : ''),
            fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' });
        (ICONS[name] || ICONS.info).forEach(function (n) { el.appendChild(svg(n[0], n[1])); });
        return el;
    }

    var uid = 0;
    function nextId(prefix) {
        uid += 1;
        return (prefix || 'dq') + '-' + uid;
    }

    /* ------------------------------------------------------------------ formatting */

    function fmtScore(v) {
        if (v === null || v === undefined || isNaN(v)) {
            return '–';
        }
        var n = Math.round(Number(v) * 10) / 10;
        return (n % 1 === 0 ? n.toFixed(0) : n.toFixed(1));
    }

    function fmtNumber(v) {
        return Number(v || 0).toLocaleString();
    }

    function fmtWeight(v) {
        var n = Math.round(Number(v) * 100) / 100;
        return String(n);
    }

    function fmtDate(ts) {
        if (!ts) {
            return 'never';
        }
        var d = new Date(ts * 1000);
        var diff = (Date.now() - d.getTime()) / 1000;
        if (diff < 60) { return 'just now'; }
        if (diff < 3600) { return Math.floor(diff / 60) + ' min ago'; }
        if (diff < 86400) { return Math.floor(diff / 3600) + ' h ago'; }
        if (diff < 86400 * 7) { return Math.floor(diff / 86400) + ' d ago'; }
        return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
    }

    function fmtDateTime(ts) {
        return ts ? new Date(ts * 1000).toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : '–';
    }

    // Score bands are always shown with a word next to the colour.
    function band(score, threshold) {
        if (score === null || score === undefined) {
            return { key: 'none', label: 'Not scored' };
        }
        if (score >= 100) { return { key: 'complete', label: 'Complete' }; }
        if (score >= (threshold || 80)) { return { key: 'good', label: 'Good' }; }
        if (score >= 50) { return { key: 'fair', label: 'Fair' }; }
        return { key: 'poor', label: 'Poor' };
    }

    function plural(n, one, many) {
        return fmtNumber(n) + ' ' + (Number(n) === 1 ? one : (many || one + 's'));
    }

    /* ------------------------------------------------------------------ API */

    function ApiError(status, message, errors) {
        this.status = status;
        this.message = message;
        this.errors = errors || {};
    }

    function url(path, query) {
        var u = BOOT.base.replace(/\/$/, '') + path;
        if (query) {
            var parts = [];
            Object.keys(query).forEach(function (k) {
                var v = query[k];
                if (v !== null && v !== undefined && v !== '') {
                    parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
                }
            });
            if (parts.length) {
                u += (u.indexOf('?') === -1 ? '?' : '&') + parts.join('&');
            }
        }
        return u;
    }

    function api(method, path, body, query) {
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-Catlyn-DQ-Token'] = BOOT.csrf;
            if (BOOT.adminCsrf) {
                headers['X-Catlyn-Csrf-Token'] = BOOT.adminCsrf;
            }
        }
        return fetch(url('/api' + path, query), {
            method: method,
            headers: headers,
            credentials: 'same-origin',
            body: body === undefined ? undefined : JSON.stringify(body)
        }).then(function (res) {
            return res.text().then(function (text) {
                var data = null;
                try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
                // a redirect to the login form arrives as a 200 with HTML in it
                if (res.ok && data === null && text && (res.redirected || /^\s*</.test(text))) {
                    throw new ApiError(401, messageForStatus(401));
                }
                if (!res.ok) {
                    var msg = data && data.error ? data.error : messageForStatus(res.status);
                    throw new ApiError(res.status, msg, data && data.errors);
                }
                return data;
            });
        }, function () {
            throw new ApiError(0, 'Could not reach the server. Check your connection and try again.');
        });
    }

    function messageForStatus(status) {
        if (status === 401) { return 'Your session ended. Log in again and reload this page.'; }
        if (status === 403) { return 'You don\'t have permission to do this.'; }
        if (status === 404) { return 'This item no longer exists. Reload the page.'; }
        return 'Something went wrong on the server. Try again in a moment.';
    }

    var metaPromise = null;
    function meta() {
        if (!metaPromise) {
            metaPromise = api('GET', '/meta').catch(function (e) { metaPromise = null; throw e; });
        }
        return metaPromise;
    }

    var fieldCache = {};
    function classFields(classId) {
        if (!fieldCache[classId]) {
            fieldCache[classId] = api('GET', '/classes/' + encodeURIComponent(classId) + '/fields').then(function (r) { return r.fields; })
                .catch(function (e) { delete fieldCache[classId]; throw e; });
        }
        return fieldCache[classId];
    }

    /* ------------------------------------------------------------------ feedback */

    var toastHost = document.getElementById('dq-toasts');
    function toast(message, kind) {
        if (!toastHost) { return; }
        var el = h('div', { class: 'dq-toast dq-toast--' + (kind || 'success') },
            icon(kind === 'error' ? 'alert' : (kind === 'info' ? 'info' : 'check')),
            h('span', { text: message }),
            h('button', { type: 'button', class: 'dq-toast__close', 'aria-label': 'Dismiss', onclick: function () { el.remove(); } }, icon('x')));
        toastHost.appendChild(el);
        setTimeout(function () { el.classList.add('is-leaving'); setTimeout(function () { el.remove(); }, 250); }, kind === 'error' ? 8000 : 4000);
    }

    function errorBox(err, retry) {
        return h('div', { class: 'dq-alert dq-alert--danger', role: 'alert' },
            icon('alert'),
            h('div', { class: 'dq-alert__body' },
                h('strong', { text: 'This didn\'t load' }),
                h('p', { text: err && err.message ? err.message : String(err) })),
            retry ? h('button', { type: 'button', class: 'dq-btn dq-btn--sm', onclick: retry }, 'Try again') : null);
    }

    function loading(label) {
        return h('div', { class: 'dq-loading', role: 'status' }, h('span', { class: 'dq-spinner', 'aria-hidden': 'true' }), h('span', { text: label || 'Loading…' }));
    }

    function emptyState(opts) {
        return h('div', { class: 'dq-empty' + (opts.compact ? ' dq-empty--compact' : '') },
            h('div', { class: 'dq-empty__art', 'aria-hidden': 'true' }, icon(opts.icon || 'inbox')),
            h('h2', { text: opts.title }),
            opts.text ? h('p', { text: opts.text }) : null,
            opts.actions ? h('div', { class: 'dq-empty__actions' }, opts.actions) : null);
    }

    // Busy state on a button while a request runs.
    function withBusy(btn, promise) {
        var label = btn.getAttribute('data-label') || btn.textContent;
        btn.setAttribute('data-label', label);
        btn.disabled = true;
        btn.classList.add('is-busy');
        btn.setAttribute('aria-busy', 'true');
        return promise.then(function (r) {
            btn.disabled = false;
            btn.classList.remove('is-busy');
            btn.removeAttribute('aria-busy');
            return r;
        }, function (e) {
            btn.disabled = false;
            btn.classList.remove('is-busy');
            btn.removeAttribute('aria-busy');
            throw e;
        });
    }

    /* ------------------------------------------------------------------ dialogs */

    function modal(opts) {
        var dlg = h('dialog', { class: 'dq-dialog' + (opts.size ? ' dq-dialog--' + opts.size : ''), 'aria-labelledby': nextId('dlg') });
        var titleId = dlg.getAttribute('aria-labelledby');
        var close = function (value) {
            if (dlg.open) { dlg.close(); }
            dlg.remove();
            if (opts.onClose) { opts.onClose(value); }
        };
        dlg.addEventListener('cancel', function (e) { e.preventDefault(); close(false); });
        dlg.appendChild(h('div', { class: 'dq-dialog__head' },
            h('h2', { id: titleId, text: opts.title }),
            h('button', { type: 'button', class: 'dq-iconbtn', 'aria-label': 'Close', onclick: function () { close(false); } }, icon('x'))));
        var body = h('div', { class: 'dq-dialog__body' });
        var foot = h('div', { class: 'dq-dialog__foot' });
        dlg.appendChild(body);
        dlg.appendChild(foot);
        document.body.appendChild(dlg);
        if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
        return { el: dlg, body: body, foot: foot, close: close };
    }

    // Confirmation for destructive actions. With typeToConfirm the user must type the name.
    function confirmAction(opts) {
        return new Promise(function (resolve) {
            var m = modal({ title: opts.title, onClose: resolve });
            append(m.body, h('p', { class: 'dq-dialog__text', text: opts.text }));
            var input = null;
            var ok = h('button', { type: 'button', class: 'dq-btn ' + (opts.danger ? 'dq-btn--danger' : 'dq-btn--primary'), text: opts.confirmLabel || 'Confirm' });
            if (opts.typeToConfirm) {
                var id = nextId('confirm');
                input = h('input', { id: id, class: 'dq-input', type: 'text', autocomplete: 'off', spellcheck: 'false' });
                append(m.body, h('div', { class: 'dq-field' },
                    h('label', { for: id, class: 'dq-label' }, 'Type ', h('strong', { text: opts.typeToConfirm }), ' to confirm'),
                    input));
                ok.disabled = true;
                input.addEventListener('input', function () { ok.disabled = input.value.trim() !== opts.typeToConfirm; });
            }
            ok.addEventListener('click', function () { m.close(true); });
            append(m.foot, [h('button', { type: 'button', class: 'dq-btn', text: 'Cancel', onclick: function () { m.close(false); } }), ok]);
            (input || ok).focus();
        });
    }

    // Side panel used for editors.
    function drawer(opts) {
        var dlg = h('dialog', { class: 'dq-drawer', 'aria-labelledby': nextId('drw') });
        var titleId = dlg.getAttribute('aria-labelledby');
        var api = {};
        api.close = function () {
            if (opts.beforeClose && !opts.beforeClose()) { return; }
            if (dlg.open) { dlg.close(); }
            dlg.remove();
            if (opts.onClose) { opts.onClose(); }
        };
        dlg.addEventListener('cancel', function (e) { e.preventDefault(); api.close(); });
        dlg.addEventListener('click', function (e) { if (e.target === dlg) { api.close(); } });
        var panel = h('div', { class: 'dq-drawer__panel' });
        api.title = h('h2', { id: titleId, text: opts.title });
        api.subtitle = h('p', { class: 'dq-drawer__sub', text: opts.subtitle || '' });
        panel.appendChild(h('div', { class: 'dq-drawer__head' },
            h('div', null, api.title, api.subtitle),
            h('button', { type: 'button', class: 'dq-iconbtn', 'aria-label': 'Close', onclick: api.close }, icon('x'))));
        api.body = h('div', { class: 'dq-drawer__body' });
        api.foot = h('div', { class: 'dq-drawer__foot' });
        panel.appendChild(api.body);
        panel.appendChild(api.foot);
        dlg.appendChild(panel);
        document.body.appendChild(dlg);
        if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
        api.el = dlg;
        return api;
    }

    /* ------------------------------------------------------------------ form helpers */

    // A labelled form row with help text and an inline error slot.
    function field(opts, control) {
        var id = control.id || nextId('f');
        control.id = id;
        var errId = id + '-err';
        var helpId = id + '-help';
        var describedBy = [];
        if (opts.help) { describedBy.push(helpId); }
        describedBy.push(errId);
        control.setAttribute('aria-describedby', describedBy.join(' '));
        var err = h('p', { id: errId, class: 'dq-error', hidden: true });
        var wrap = h('div', { class: 'dq-field' + (opts.inline ? ' dq-field--inline' : ''), dataset: { field: opts.name || '' } },
            opts.label ? h('label', { for: id, class: 'dq-label' }, opts.label, opts.required ? h('span', { class: 'dq-req', 'aria-hidden': 'true', text: ' *' }) : (opts.optional ? h('span', { class: 'dq-optional', text: ' (optional)' }) : null)) : null,
            control,
            opts.help ? h('p', { id: helpId, class: 'dq-help', text: opts.help }) : null,
            err);
        wrap.setError = function (msg) {
            err.textContent = msg || '';
            err.hidden = !msg;
            control.setAttribute('aria-invalid', msg ? 'true' : 'false');
            wrap.classList.toggle('has-error', !!msg);
        };
        return wrap;
    }

    function input(attrs) {
        return h('input', Object.assign({ class: 'dq-input', type: 'text' }, attrs || {}));
    }

    function select(options, value, attrs) {
        var el = h('select', Object.assign({ class: 'dq-select' }, attrs || {}));
        options.forEach(function (o) {
            if (o.group) {
                var g = h('optgroup', { label: o.group });
                o.options.forEach(function (oo) { g.appendChild(h('option', { value: oo.value, selected: String(oo.value) === String(value), text: oo.label })); });
                el.appendChild(g);
            } else {
                el.appendChild(h('option', { value: o.value, selected: String(o.value) === String(value), text: o.label }));
            }
        });
        return el;
    }

    function toggle(label, checked, attrs) {
        var id = nextId('t');
        var box = h('input', Object.assign({ id: id, type: 'checkbox', role: 'switch', class: 'dq-switch__input', checked: checked }, attrs || {}));
        var wrap = h('label', { class: 'dq-switch', for: id }, box, h('span', { class: 'dq-switch__track', 'aria-hidden': 'true' }), h('span', { class: 'dq-switch__label', text: label }));
        wrap.input = box;
        return wrap;
    }

    function checkbox(label, checked, attrs) {
        var id = nextId('c');
        var box = h('input', Object.assign({ id: id, type: 'checkbox', class: 'dq-check__input', checked: checked }, attrs || {}));
        var wrap = h('label', { class: 'dq-check', for: id }, box, h('span', { class: 'dq-check__label' }, label));
        wrap.input = box;
        return wrap;
    }

    // Shows server validation errors next to the matching fields; returns errors it could not place.
    function applyErrors(container, errors) {
        container.querySelectorAll('.dq-field.has-error').forEach(function (f) { if (f.setError) { f.setError(''); } });
        var rest = [];
        var first = null;
        Object.keys(errors || {}).forEach(function (key) {
            var target = container.querySelector('.dq-field[data-field="' + cssEscape(key) + '"]');
            if (target && target.setError) {
                target.setError(errors[key]);
                first = first || target;
            } else {
                rest.push(errors[key]);
            }
        });
        if (first) {
            var ctl = first.querySelector('input, select, textarea');
            if (ctl) { ctl.focus(); }
        }
        return rest;
    }

    function cssEscape(s) {
        return window.CSS && CSS.escape ? CSS.escape(s) : String(s).replace(/["\\]/g, '\\$&');
    }

    function debounce(fn, ms) {
        var t = null;
        return function () {
            var args = arguments;
            var self = this;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(self, args); }, ms);
        };
    }

    /* ------------------------------------------------------------------ routing */

    var STORE_KEY = 'catlyn-dq-profile';
    var renderToken = 0;

    function parseHash() {
        var raw = (location.hash || '').replace(/^#/, '') || '/overview';
        var qIndex = raw.indexOf('?');
        var path = qIndex === -1 ? raw : raw.slice(0, qIndex);
        var query = {};
        if (qIndex !== -1) {
            raw.slice(qIndex + 1).split('&').forEach(function (pair) {
                if (!pair) { return; }
                var kv = pair.split('=');
                query[decodeURIComponent(kv[0])] = decodeURIComponent((kv[1] || '').replace(/\+/g, ' '));
            });
        }
        return { path: path, parts: path.split('/').filter(Boolean), query: query };
    }

    function href(path, query) {
        var q = [];
        Object.keys(query || {}).forEach(function (k) {
            if (query[k] !== null && query[k] !== undefined && query[k] !== '') {
                q.push(encodeURIComponent(k) + '=' + encodeURIComponent(query[k]));
            }
        });
        return '#' + path + (q.length ? '?' + q.join('&') : '');
    }

    function go(path, query) {
        var target = href(path, query);
        if (location.hash === target) {
            render();
        } else {
            location.hash = target;
        }
    }

    function rememberProfile(id) {
        try { localStorage.setItem(STORE_KEY, String(id)); } catch (e) { /* private mode */ }
    }

    function rememberedProfile() {
        try { return parseInt(localStorage.getItem(STORE_KEY) || '0', 10) || null; } catch (e) { return null; }
    }

    function pickProfile(profiles, wanted) {
        var id = parseInt(wanted || '0', 10) || rememberedProfile();
        var found = profiles.filter(function (p) { return p.id === id; })[0];
        return found || profiles.filter(function (p) { return p.active; })[0] || profiles[0] || null;
    }

    // Opens an object in the classic admin when we run inside it, otherwise uses the configured URL.
    function objectLink(id, label) {
        var a = h('a', { href: objectUrl(id), class: 'dq-link', text: label });
        a.addEventListener('click', function (e) {
            if (openInClassicAdmin(id)) {
                e.preventDefault();
            }
        });
        return a;
    }

    function openInClassicAdmin(id) {
        try {
            var p = window.parent;
            if (p && p !== window && p.catlyn && p.catlyn.helpers && typeof p.catlyn.helpers.openObject === 'function') {
                p.catlyn.helpers.openObject(id, 'object');
                return true;
            }
        } catch (e) { /* cross-origin parent */ }
        return false;
    }

    function objectUrl(id) {
        if (BOOT.objectUrlTemplate) {
            return BOOT.objectUrlTemplate.replace('{id}', encodeURIComponent(id));
        }
        return href('/objects', { open: id });
    }

    /* ------------------------------------------------------------------ shell */

    var NAV = [
        { path: '/overview', label: 'Overview', icon: 'gauge' },
        { path: '/profiles', label: 'Profiles & rules', icon: 'list' },
        { path: '/objects', label: 'Objects', icon: 'box' },
        { path: '/history', label: 'Change history', icon: 'history' },
        { path: '/transfer', label: 'Import & export', icon: 'swap' }
    ];

    var mainEl = null;

    function renderShell() {
        clear(root);
        var nav = h('nav', { class: 'dq-tabs', 'aria-label': 'Data Quality sections' });
        NAV.forEach(function (item) {
            nav.appendChild(h('a', { href: '#' + item.path, dataset: { path: item.path } }, icon(item.icon), h('span', { text: item.label })));
        });
        var top = h('header', { class: 'dq-topbar' },
            h('div', { class: 'dq-brand' }, logo(), h('span', { text: 'Data Quality' })),
            nav,
            h('div', { class: 'dq-topbar__user', text: BOOT.user ? BOOT.user.name : '' }));
        mainEl = h('main', { id: 'dq-main', class: 'dq-page', tabindex: '-1' });
        root.appendChild(top);
        root.appendChild(mainEl);
    }

    // Catlyn mark, from branding/dist/catlyn-mark.svg in catlynmdm/catlyn
    function logo() {
        var g = svg('defs'), m = svg('svg', { viewBox: '0 0 644 744', class: 'dq-logo', 'aria-hidden': 'true' }, g);
        [['dq-mo', '0', '1', '1', '0', '#0090F0', '#00D4FF'], ['dq-mi', '0', '1', '1', '0', '#14E0FC', '#3FF3FF'], ['dq-md', '0', '0', '1', '0', '#00A6F4', '#00C9F8']].forEach(function (d) {
            g.appendChild(svg('linearGradient', { id: d[0], x1: d[1], y1: d[2], x2: d[3], y2: d[4] },
                svg('stop', { offset: '0', 'stop-color': d[5] }), svg('stop', { offset: '1', 'stop-color': d[6] })));
        });
        m.appendChild(svg('path', { d: 'M322 0 L644 186 L604 209 L322 46 L40 209 L40 535 L322 697 L604 535 L644 558 L322 744 L0 558 L0 186 Z', fill: 'url(#dq-mo)' }));
        m.appendChild(svg('path', { d: 'M322 94 L562 233 L520 257 L322 143 L124 257 L124 486 L322 600 L520 486 L562 510 L322 650 L81 510 L81 233 Z', fill: 'url(#dq-mi)' }));
        m.appendChild(svg('circle', { cx: '322', cy: '380', r: '65', fill: 'url(#dq-md)' }));
        m.appendChild(svg('rect', { x: '322', y: '358', width: '198', height: '44', fill: 'url(#dq-md)' }));
        return m;
    }

    function markNav(path) {
        root.querySelectorAll('.dq-tabs a').forEach(function (a) {
            var active = path.indexOf(a.dataset.path) === 0;
            if (active) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
        });
    }

    function pageHead(title, subtitle, actions) {
        var h1 = h('h1', { tabindex: '-1', text: title });
        return h('div', { class: 'dq-pagehead' },
            h('div', { class: 'dq-pagehead__text' }, h1, subtitle ? h('p', null, subtitle) : null),
            actions ? h('div', { class: 'dq-pagehead__actions' }, actions) : null);
    }

    function card(title, body, opts) {
        opts = opts || {};
        return h('section', { class: 'dq-card' + (opts.class ? ' ' + opts.class : ''), 'aria-label': title },
            title ? h('div', { class: 'dq-card__head' }, h('h2', { text: title }), opts.action || null) : null,
            h('div', { class: 'dq-card__body' }, body));
    }

    function render() {
        var route = parseHash();
        renderToken += 1;
        var token = renderToken;
        var ctx = {
            alive: function () { return token === renderToken; },
            query: route.query,
            parts: route.parts
        };
        if (!mainEl) {
            renderShell();
        }
        markNav(route.path);
        clear(mainEl);
        mainEl.appendChild(loading());

        var page;
        var p = route.parts;
        if (p[0] === 'profiles' && p[1] === 'new') {
            page = pageWizard;
        } else if (p[0] === 'profiles' && p[1]) {
            page = pageProfile;
        } else if (p[0] === 'profiles') {
            page = pageProfiles;
        } else if (p[0] === 'objects') {
            page = pageObjects;
        } else if (p[0] === 'history') {
            page = pageHistory;
        } else if (p[0] === 'transfer') {
            page = pageTransfer;
        } else {
            page = pageOverview;
        }

        Promise.resolve().then(function () { return page(ctx); }).then(function (content) {
            if (!ctx.alive()) { return; }
            clear(mainEl);
            append(mainEl, content);
            var h1 = mainEl.querySelector('h1');
            if (h1 && document.activeElement && document.activeElement !== document.body && !mainEl.contains(document.activeElement)) {
                h1.focus({ preventScroll: true });
            }
        }).catch(function (err) {
            if (!ctx.alive()) { return; }
            clear(mainEl);
            mainEl.appendChild(errorBox(err, render));
            if (window.console) { console.error(err); }
        });
    }

    function loadProfiles() {
        return api('GET', '/profiles').then(function (r) { return r.profiles; });
    }

    function profilePicker(profiles, current, onChange) {
        var sel = select(profiles.map(function (p) {
            return { value: p.id, label: p.name + (p.className ? ' · ' + p.className : '') + (p.active ? '' : ' (off)') };
        }), current ? current.id : '', { 'aria-label': 'Quality profile' });
        sel.addEventListener('change', function () { onChange(parseInt(sel.value, 10)); });
        return h('div', { class: 'dq-picker' }, h('span', { class: 'dq-picker__label', 'aria-hidden': 'true', text: 'Profile' }), sel);
    }

    function noProfiles() {
        return [
            pageHead('Data Quality', 'Score every product against weighted rules, find gaps fast and stop incomplete data from going live.'),
            emptyState({
                icon: 'inbox',
                title: 'Create your first quality profile',
                text: CAN_MANAGE
                    ? 'A profile says what "good data" means for one class, for example your web shop or a marketplace. We suggest starter rules from your class setup, and you can fine-tune them later.'
                    : 'Nobody has set up a quality profile yet. Ask a user with the "Data Quality: manage rules" permission to create one.',
                actions: CAN_MANAGE ? h('a', { href: '#/profiles/new', class: 'dq-btn dq-btn--primary' }, icon('plus'), 'Create profile') : null
            })
        ];
    }

    function runRecalculate(btn, profile, onlyStale) {
        return withBusy(btn, api('POST', '/profiles/' + profile.id + '/recalculate', { onlyStale: !!onlyStale })).then(function (r) {
            if (r.mode === 'queued') {
                toast('Queued ' + plural(r.queued, 'object') + '. Scores update in the background while the worker runs.', 'info');
            } else if (r.failed) {
                toast('Scored ' + plural(r.processed, 'object') + '. ' + plural(r.failed, 'object') + ' could not be scored; see the server log.', 'error');
            } else {
                toast('Scored ' + plural(r.processed, 'object') + '.');
            }
            return r;
        }).catch(function (e) { toast(e.message, 'error'); throw e; });
    }

    /* ------------------------------------------------------------------ charts */

    function scoreRing(score, threshold, size) {
        size = size || 96;
        var b = band(score, threshold);
        var r = (size / 2) - 7;
        var c = 2 * Math.PI * r;
        var pct = score === null || score === undefined ? 0 : Math.max(0, Math.min(100, score));
        var ring = svg('svg', { viewBox: '0 0 ' + size + ' ' + size, width: size, height: size, class: 'dq-ring dq-band--' + b.key, 'aria-hidden': 'true' },
            svg('circle', { cx: size / 2, cy: size / 2, r: r, class: 'dq-ring__track' }),
            svg('circle', { cx: size / 2, cy: size / 2, r: r, class: 'dq-ring__value', 'stroke-dasharray': (c * pct / 100) + ' ' + c, transform: 'rotate(-90 ' + size / 2 + ' ' + size / 2 + ')' }));
        return h('div', { class: 'dq-ringwrap', style: { '--size': size + 'px' } }, ring,
            h('div', { class: 'dq-ring__label' }, h('strong', { text: fmtScore(score) }), h('span', { text: b.label })));
    }

    function bandBadge(score, threshold) {
        var b = band(score, threshold);
        return h('span', { class: 'dq-badge dq-band--' + b.key }, h('span', { class: 'dq-dot', 'aria-hidden': 'true' }), b.label);
    }

    function scoreCell(score, threshold) {
        var b = band(score, threshold);
        return h('div', { class: 'dq-scorecell dq-band--' + b.key },
            h('span', { class: 'dq-scorecell__num', text: fmtScore(score) }),
            h('span', { class: 'dq-meter', 'aria-hidden': 'true' }, h('span', { style: { width: Math.max(0, Math.min(100, score || 0)) + '%' } })),
            h('span', { class: 'dq-sr', text: b.label }));
    }

    function sparkline(points, width, height) {
        if (!points.length) {
            return h('p', { class: 'dq-muted', text: 'The trend appears after the first daily snapshot. Snapshots are taken by the maintenance job and after every full calculation.' });
        }
        width = width || 520;
        height = height || 120;
        var pad = 6;
        var xs = points.map(function (p, i) { return points.length === 1 ? width / 2 : pad + i * (width - pad * 2) / (points.length - 1); });
        var ys = points.map(function (p) { return height - pad - (p.avgScore / 100) * (height - pad * 2); });
        var line = xs.map(function (x, i) { return (i ? 'L' : 'M') + x.toFixed(1) + ' ' + ys[i].toFixed(1); }).join(' ');
        var area = line + ' L' + xs[xs.length - 1].toFixed(1) + ' ' + (height - pad) + ' L' + xs[0].toFixed(1) + ' ' + (height - pad) + ' Z';
        var first = points[0].avgScore;
        var last = points[points.length - 1].avgScore;
        var delta = Math.round((last - first) * 10) / 10;
        var summary = points.length === 1
            ? 'Average score ' + fmtScore(last) + ' on ' + points[0].day + '.'
            : 'Average score went from ' + fmtScore(first) + ' on ' + points[0].day + ' to ' + fmtScore(last) + ' on ' + points[points.length - 1].day + '.';
        var chart = svg('svg', { viewBox: '0 0 ' + width + ' ' + height, class: 'dq-spark', preserveAspectRatio: 'none', role: 'img', 'aria-label': summary },
            svg('line', { x1: 0, x2: width, y1: height - pad - 0.8 * (height - pad * 2), y2: height - pad - 0.8 * (height - pad * 2), class: 'dq-spark__goal' }),
            svg('path', { d: area, class: 'dq-spark__area' }),
            svg('path', { d: line, class: 'dq-spark__line' }),
            svg('circle', { cx: xs[xs.length - 1], cy: ys[ys.length - 1], r: 4, class: 'dq-spark__dot' }));
        return h('div', { class: 'dq-trend' },
            h('div', { class: 'dq-trend__head' },
                h('strong', { class: 'dq-trend__value', text: fmtScore(last) }),
                points.length > 1 ? h('span', { class: 'dq-delta ' + (delta > 0 ? 'is-up' : (delta < 0 ? 'is-down' : '')) },
                    icon(delta >= 0 ? 'up' : 'down'), (delta > 0 ? '+' : '') + delta + ' since ' + points[0].day) : null),
            chart,
            h('p', { class: 'dq-sr', text: summary }));
    }

    function distributionBar(dist, total, onPick) {
        var ranges = { poor: [0, 49.999], fair: [50, 79.999], good: [80, 99.999], complete: [100, 100] };
        var bar = h('div', { class: 'dq-stack', 'aria-hidden': 'true' });
        var legend = h('ul', { class: 'dq-legend' });
        dist.forEach(function (d) {
            var pct = total ? d.count / total * 100 : 0;
            if (pct > 0) {
                bar.appendChild(h('span', { class: 'dq-stack__seg dq-band--' + d.key, style: { width: pct + '%' }, title: d.label + ': ' + fmtNumber(d.count) }));
            }
            var btn = h('button', { type: 'button', class: 'dq-legend__item', onclick: function () { onPick(ranges[d.key]); } },
                h('span', { class: 'dq-swatch dq-band--' + d.key, 'aria-hidden': 'true' }),
                h('span', { class: 'dq-legend__label', text: d.label }),
                h('span', { class: 'dq-legend__value', text: fmtNumber(d.count) + ' · ' + (total ? Math.round(pct) : 0) + '%' }));
            legend.appendChild(h('li', null, btn));
        });
        return h('div', null, total ? bar : h('div', { class: 'dq-stack dq-stack--empty', 'aria-hidden': 'true' }), legend);
    }

    function kpi(label, value, sub, opts) {
        opts = opts || {};
        return h('div', { class: 'dq-kpi' + (opts.tone ? ' dq-kpi--' + opts.tone : '') },
            h('div', { class: 'dq-kpi__label' }, opts.icon ? icon(opts.icon) : null, h('span', { text: label })),
            h('div', { class: 'dq-kpi__value', text: value }),
            sub ? h('div', { class: 'dq-kpi__sub' }, sub) : null,
            opts.action || null);
    }

    /* ------------------------------------------------------------------ overview */

    function pageOverview(ctx) {
        return loadProfiles().then(function (profiles) {
            if (!profiles.length) {
                return noProfiles();
            }
            var profile = pickProfile(profiles, ctx.query.profile);
            rememberProfile(profile.id);
            return api('GET', '/profiles/' + profile.id + '/dashboard').then(function (d) {
                return renderOverview(profiles, profile, d);
            });
        });
    }

    function renderOverview(profiles, profile, d) {
        var s = d.summary;
        var needsCheck = s.unscored + s.stale;
        var calcBtn = CAN_MANAGE ? h('button', { type: 'button', class: 'dq-btn dq-btn--primary' }, icon('refresh'), needsCheck ? 'Calculate scores' : 'Recalculate all') : null;
        if (calcBtn) {
            calcBtn.addEventListener('click', function () {
                runRecalculate(calcBtn, profile, needsCheck > 0 && s.objects > 0).then(function () { render(); }, function () {});
            });
        }

        var head = pageHead('Overview',
            ['How complete and correct ', h('strong', { text: profile.className || 'your' }), ' data is for the ', h('strong', { text: profile.name }), ' profile.'],
            [profilePicker(profiles, profile, function (id) { go('/overview', { profile: id }); }), calcBtn]);

        var notices = [];
        if (!profile.active) {
            notices.push(h('div', { class: 'dq-alert dq-alert--warning' }, icon('info'),
                h('div', { class: 'dq-alert__body' }, h('strong', { text: 'This profile is turned off' }),
                    h('p', { text: 'Objects are not scored or checked on save until you turn it on in the profile settings.' }))));
        }
        if (s.objects === 0) {
            notices.push(h('div', { class: 'dq-alert dq-alert--info' }, icon('info'),
                h('div', { class: 'dq-alert__body' }, h('strong', { text: 'No scores yet' }),
                    h('p', { text: s.unscored
                        ? plural(s.unscored, 'object') + ' are waiting to be scored. ' + (CAN_MANAGE ? 'Select "Calculate scores" to run the rules now.' : 'Ask an administrator to calculate scores.')
                        : 'There are no objects of this class yet. Scores appear as soon as objects are saved.' }))));
        }

        var passPct = s.objects ? Math.round(s.passing / s.objects * 100) : 0;
        var tiles = h('div', { class: 'dq-kpis' },
            h('div', { class: 'dq-kpi dq-kpi--hero' },
                scoreRing(s.objects ? s.avgScore : null, profile.passThreshold, 104),
                h('div', null,
                    h('div', { class: 'dq-kpi__label', text: 'Average score' }),
                    h('div', { class: 'dq-kpi__sub', text: 'Across ' + plural(s.objects, 'scored object') + '. Passing is ' + fmtScore(profile.passThreshold) + ' or more.' }))),
            kpi('Passing', fmtNumber(s.passing), [h('span', { class: 'dq-meter dq-meter--inline', 'aria-hidden': 'true' }, h('span', { style: { width: passPct + '%' } })), ' ' + passPct + '% of scored objects'], { icon: 'check', tone: 'good' }),
            kpi('Blocked from publishing', fmtNumber(s.blocked), 'At least one blocking rule fails', { icon: 'lock', tone: s.blocked ? 'bad' : null,
                action: s.blocked ? h('a', { class: 'dq-kpi__link', href: href('/objects', { profile: profile.id, status: 'blocked' }) }, 'Show objects', icon('chevron')) : null }),
            kpi('Needs a check', fmtNumber(needsCheck), plural(s.unscored, 'object') + ' not scored, ' + fmtNumber(s.stale) + ' outdated after rule changes', { icon: 'refresh', tone: needsCheck ? 'warn' : null }));

        var distCard = card('Score distribution', distributionBar(d.distribution, s.objects, function (range) {
            go('/objects', { profile: profile.id, min: range[0], max: range[1] });
        }));

        var trendCard = card('Trend, last 90 days', sparkline(d.trend));

        var topBody;
        if (!d.topFailing.length) {
            topBody = h('p', { class: 'dq-muted', text: s.objects ? 'No rule is failing right now. Nice work.' : 'Failing rules show up here once objects are scored.' });
        } else {
            var maxObjects = Math.max.apply(null, d.topFailing.map(function (r) { return r.objects; }));
            topBody = h('ol', { class: 'dq-ranklist' }, d.topFailing.map(function (r) {
                var pct = s.objects ? Math.round(r.objects / s.objects * 100) : 0;
                return h('li', null, h('a', { href: href('/objects', { profile: profile.id, ruleId: r.ruleId, status: '' }), class: 'dq-rank' },
                    h('span', { class: 'dq-rank__main' },
                        h('span', { class: 'dq-rank__title' }, r.name, r.blocking ? h('span', { class: 'dq-tag dq-tag--danger' }, icon('lock'), 'Blocking') : null),
                        h('span', { class: 'dq-rank__meta', text: [r.fieldLabel, r.typeLabel].filter(Boolean).join(' · ') })),
                    h('span', { class: 'dq-rank__bar', 'aria-hidden': 'true' }, h('span', { style: { width: (r.objects / maxObjects * 100) + '%' } })),
                    h('span', { class: 'dq-rank__value', text: plural(r.objects, 'object') + ' (' + pct + '%)' })));
            }));
        }
        var topCard = card('Rules that fail most often', topBody, { action: h('a', { href: href('/profiles/' + profile.id), class: 'dq-link' }, 'Edit rules') });

        var localeCard = null;
        if (d.locales.length) {
            localeCard = card('By language', h('ul', { class: 'dq-barlist' }, d.locales.map(function (l) {
                var b = band(l.avgScore, profile.passThreshold);
                return h('li', null,
                    h('span', { class: 'dq-barlist__label', text: l.locale.toUpperCase() }),
                    h('span', { class: 'dq-meter dq-band--' + b.key, 'aria-hidden': 'true' }, h('span', { style: { width: l.avgScore + '%' } })),
                    h('span', { class: 'dq-barlist__value', text: fmtScore(l.avgScore) + ' · ' + b.label }));
            })));
        }

        var lowestCard = card('Lowest scores', d.lowest.length ? objectTable(d.lowest, profile, { compact: true }) : h('p', { class: 'dq-muted', text: 'Every scored object passes. Nothing to fix here.' }), {
            action: h('a', { href: href('/objects', { profile: profile.id, status: 'failing' }), class: 'dq-link' }, 'All failing objects')
        });

        var lastRun = h('p', { class: 'dq-footnote' }, 'Last calculated ' + fmtDate(s.lastRun) + '. ',
            CAN_MANAGE ? 'Scores update automatically when objects are saved.' : '');

        return [head, notices, tiles,
            h('div', { class: 'dq-grid dq-grid--2' }, distCard, trendCard),
            h('div', { class: 'dq-grid dq-grid--2-1' }, topCard, localeCard || card('Languages', h('p', { class: 'dq-muted', text: 'This profile has no language-specific rules yet. Rules on localized fields are scored per language.' }))),
            lowestCard, lastRun];
    }

    function objectTable(items, profile, opts) {
        opts = opts || {};
        var table = h('table', { class: 'dq-table' + (opts.compact ? ' dq-table--compact' : '') },
            h('thead', null, h('tr', null,
                h('th', { scope: 'col', text: 'Object' }),
                h('th', { scope: 'col', class: 'dq-col-score', text: 'Score' }),
                h('th', { scope: 'col', class: 'dq-num', text: 'Failed rules' }),
                opts.compact ? null : h('th', { scope: 'col', text: 'Status' }),
                h('th', { scope: 'col', text: 'Calculated' }))),
            h('tbody', null, items.map(function (o) {
                return h('tr', null,
                    h('td', null, h('div', { class: 'dq-objcell' },
                        objectLink(o.id, o.key || ('#' + o.id)),
                        h('span', { class: 'dq-objcell__path', text: o.path }),
                        o.published ? null : h('span', { class: 'dq-tag', text: 'Unpublished' }))),
                    h('td', { class: 'dq-col-score' }, scoreCell(o.score, profile.passThreshold)),
                    h('td', { class: 'dq-num' }, o.failedRules ? String(o.failedRules) : '0',
                        o.blockingFailures ? h('span', { class: 'dq-tag dq-tag--danger', title: 'Blocking rules failing' }, icon('lock'), String(o.blockingFailures)) : null),
                    opts.compact ? null : h('td', null, statusChips(o, profile.passThreshold)),
                    h('td', { class: 'dq-nowrap' }, fmtDate(o.calculatedAt)));
            })));
        return h('div', { class: 'dq-tablewrap' }, table);
    }

    function statusChips(o, threshold) {
        var blockedOnly = !o.passed && o.blockingFailures && o.score >= threshold;
        return h('div', { class: 'dq-chips' },
            o.passed ? h('span', { class: 'dq-badge dq-badge--good' }, icon('check'), 'Passes')
                : h('span', { class: 'dq-badge dq-badge--bad' }, icon(blockedOnly ? 'lock' : 'x'), blockedOnly ? 'Blocking rule fails' : 'Below target'),
            o.stale ? h('span', { class: 'dq-badge dq-badge--warn', title: 'Rules changed after this score was calculated' }, icon('refresh'), 'Outdated') : null);
    }

    /* ------------------------------------------------------------------ profiles list */

    function pageProfiles() {
        return Promise.all([loadProfiles(), meta()]).then(function (res) {
            var profiles = res[0];
            if (!profiles.length) {
                return noProfiles();
            }
            var head = pageHead('Profiles & rules', 'Each profile sets the rules and weights for one class. Use several profiles for different channels, for example web shop and print.',
                CAN_MANAGE ? h('a', { href: '#/profiles/new', class: 'dq-btn dq-btn--primary' }, icon('plus'), 'New profile') : null);

            var list = h('div', { class: 'dq-profilegrid' }, profiles.map(function (p) {
                var st = p.stats || {};
                return h('article', { class: 'dq-profilecard' + (p.active ? '' : ' is-off') },
                    h('div', { class: 'dq-profilecard__head' },
                        h('div', null,
                            h('h2', null, h('a', { href: '#/profiles/' + p.id, class: 'dq-profilecard__name', text: p.name })),
                            h('p', { class: 'dq-profilecard__class' }, p.classMissing ? h('span', { class: 'dq-tag dq-tag--danger', text: 'Class deleted' }) : (p.className || p.classId))),
                        p.active ? h('span', { class: 'dq-badge dq-badge--good' }, icon('check'), 'Active') : h('span', { class: 'dq-badge', text: 'Off' })),
                    p.description ? h('p', { class: 'dq-profilecard__desc', text: p.description }) : null,
                    h('dl', { class: 'dq-stats' },
                        h('div', null, h('dt', { text: 'Average' }), h('dd', null, st.objects ? bandBadge(st.avgScore, p.passThreshold) : h('span', { class: 'dq-muted', text: 'Not scored' }), st.objects ? ' ' + fmtScore(st.avgScore) : '')),
                        h('div', null, h('dt', { text: 'Rules' }), h('dd', { text: p.activeRuleCount + (p.ruleCount !== p.activeRuleCount ? ' of ' + p.ruleCount : '') })),
                        h('div', null, h('dt', { text: 'Passing' }), h('dd', { text: st.objects ? fmtNumber(st.passing) + ' of ' + fmtNumber(st.objects) : '–' })),
                        h('div', null, h('dt', { text: 'Publishing' }), h('dd', { text: p.blockPublish ? (p.publishThreshold !== null ? 'Needs ' + fmtScore(p.publishThreshold) : 'Blocking rules') : 'Not checked' }))),
                    h('div', { class: 'dq-profilecard__foot' },
                        h('a', { href: '#/profiles/' + p.id, class: 'dq-btn dq-btn--sm' }, CAN_MANAGE ? icon('edit') : null, CAN_MANAGE ? 'Edit rules' : 'View rules'),
                        h('a', { href: href('/overview', { profile: p.id }), class: 'dq-btn dq-btn--sm dq-btn--ghost' }, icon('gauge'), 'Overview')));
            }));
            return [head, list];
        });
    }

    /* ------------------------------------------------------------------ profile form (shared by wizard and settings) */

    function profileForm(m, values, opts) {
        opts = opts || {};
        var f = {};
        f.name = input({ value: values.name || '', maxlength: 190, autocomplete: 'off', placeholder: 'e.g. Web shop' });
        f.description = h('textarea', { class: 'dq-input', rows: 2, maxlength: 1000, placeholder: 'What this profile is for' });
        f.description.value = values.description || '';
        var classOptions = [{ value: '', label: 'Choose a class…' }].concat(m.classes.map(function (c) { return { value: c.id, label: c.title + (c.title !== c.name ? ' (' + c.name + ')' : '') }; }));
        f.classId = select(classOptions, values.classId || '', { disabled: opts.lockClass });

        var langs = h('div', { class: 'dq-checkgrid', role: 'group' });
        var chosen = values.locales || [];
        f.locales = m.languages.map(function (l) {
            var c = checkbox(h('span', null, l.name, ' ', h('span', { class: 'dq-muted', text: l.code })), chosen.indexOf(l.code) !== -1, { value: l.code });
            langs.appendChild(c);
            return c.input;
        });

        f.pass = input({ type: 'number', min: 0, max: 100, step: 1, value: values.passThreshold !== undefined ? values.passThreshold : 80, inputmode: 'numeric', class: 'dq-input dq-input--short' });
        f.blockPublish = toggle('Stop publishing when quality is too low', !!values.blockPublish);
        f.publish = input({ type: 'number', min: 0, max: 100, step: 1, value: values.publishThreshold === null || values.publishThreshold === undefined ? '' : values.publishThreshold, placeholder: 'None', inputmode: 'numeric', class: 'dq-input dq-input--short' });
        f.fallback = toggle('Count values inherited from fallback languages', values.useFallbackLanguages !== false);
        f.active = toggle('Profile is active', values.active !== false);

        var publishRow = field({ name: 'publishThreshold', label: 'Minimum score to publish', optional: true, help: 'Leave empty to block only when a rule marked "blocking" fails.' }, f.publish);
        var syncPublish = function () { publishRow.hidden = !f.blockPublish.input.checked; };
        f.blockPublish.input.addEventListener('change', syncPublish);
        syncPublish();

        f.sections = {
            basics: [
                field({ name: 'name', label: 'Profile name', required: true, help: 'Name it after the channel or purpose, for example "Web shop" or "Amazon".' }, f.name),
                field({ name: 'classId', label: 'Class to check', required: true, help: opts.lockClass ? 'The class can\'t change once rules exist.' : 'Rules can use every field of this class, including bricks, collections and classification store.' }, f.classId),
                field({ name: 'description', label: 'Description', optional: true }, f.description)
            ],
            languages: [
                h('fieldset', { class: 'dq-fieldset dq-field', dataset: { field: 'locales' } },
                    h('legend', { class: 'dq-label', text: 'Languages to check' }),
                    h('p', { class: 'dq-help', text: 'Rules on localized fields run once for every language you pick. Pick none to use all languages of the system.' }),
                    h('div', { class: 'dq-inline-actions' },
                        h('button', { type: 'button', class: 'dq-btn dq-btn--sm dq-btn--ghost', onclick: function () { f.locales.forEach(function (c) { c.checked = true; }); } }, 'Select all'),
                        h('button', { type: 'button', class: 'dq-btn dq-btn--sm dq-btn--ghost', onclick: function () { f.locales.forEach(function (c) { c.checked = false; }); } }, 'Clear')),
                    langs)
            ],
            thresholds: [
                field({ name: 'passThreshold', label: 'Passing score', help: 'Objects at or above this score count as passing. 80 is a good start.' }, f.pass),
                h('div', { class: 'dq-field' }, f.blockPublish, h('p', { class: 'dq-help', text: 'When on, saving a published object is refused if a blocking rule fails or the score is below the minimum below. Drafts can always be saved.' })),
                publishRow
            ],
            advanced: [
                h('div', { class: 'dq-field' }, f.fallback, h('p', { class: 'dq-help', text: 'When on, an empty German text that falls back to English counts as filled.' })),
                opts.showActive ? h('div', { class: 'dq-field' }, f.active, h('p', { class: 'dq-help', text: 'Turn off to pause scoring and publish checks without deleting rules.' })) : null
            ]
        };

        f.values = function () {
            return {
                name: f.name.value.trim(),
                classId: f.classId.value,
                description: f.description.value.trim(),
                locales: f.locales.filter(function (c) { return c.checked; }).map(function (c) { return c.value; }),
                passThreshold: f.pass.value === '' ? 80 : Number(f.pass.value),
                blockPublish: f.blockPublish.input.checked,
                publishThreshold: f.blockPublish.input.checked && f.publish.value !== '' ? Number(f.publish.value) : null,
                useFallbackLanguages: f.fallback.input.checked,
                active: f.active.input.checked
            };
        };

        f.check = function (step) {
            var v = f.values();
            var errors = {};
            if (!step || step === 'basics') {
                if (!v.name) { errors.name = 'Give the profile a name, for example "Web shop".'; }
                if (!v.classId) { errors.classId = 'Choose the class this profile checks.'; }
            }
            if (!step || step === 'thresholds') {
                if (isNaN(v.passThreshold) || v.passThreshold < 0 || v.passThreshold > 100) { errors.passThreshold = 'Enter a number from 0 to 100.'; }
                if (v.publishThreshold !== null && (isNaN(v.publishThreshold) || v.publishThreshold < 0 || v.publishThreshold > 100)) { errors.publishThreshold = 'Enter a number from 0 to 100, or leave it empty.'; }
            }
            return errors;
        };
        return f;
    }

    /* ------------------------------------------------------------------ new profile wizard */

    function pageWizard() {
        if (!CAN_MANAGE) {
            return [pageHead('New profile'), emptyState({ icon: 'lock', title: 'You can\'t create profiles', text: 'Ask an administrator for the "Data Quality: manage rules" permission.' })];
        }
        return meta().then(function (m) {
            var f = profileForm(m, { locales: m.languages.map(function (l) { return l.code; }), passThreshold: 80 }, { showActive: false });
            var steps = [
                { key: 'basics', title: 'Basics', hint: 'Name the profile and pick the class it checks.' },
                { key: 'quality', title: 'Languages & targets', hint: 'Set which languages count and what score is good enough.' },
                { key: 'rules', title: 'Starter rules', hint: 'Pick suggested rules. You can change or add rules later.' }
            ];
            var current = 0;
            var suggestions = null;
            var suggestionClass = null;
            var picked = {};

            var progress = h('ol', { class: 'dq-steps', 'aria-label': 'Progress' });
            var body = h('div', { class: 'dq-wizard__body' });
            var errorSlot = h('div');
            var back = h('button', { type: 'button', class: 'dq-btn', text: 'Back' });
            var next = h('button', { type: 'button', class: 'dq-btn dq-btn--primary' });
            var cancel = h('a', { href: '#/profiles', class: 'dq-btn dq-btn--ghost', text: 'Cancel' });
            var form = h('form', { class: 'dq-wizard', novalidate: true },
                progress,
                h('div', { class: 'dq-card dq-wizard__card' }, errorSlot, body,
                    h('div', { class: 'dq-wizard__foot' }, cancel, h('span', { class: 'dq-spacer' }), back, next)));

            function drawProgress() {
                clear(progress);
                steps.forEach(function (s, i) {
                    var state = i < current ? 'done' : (i === current ? 'current' : 'todo');
                    progress.appendChild(h('li', { class: 'dq-step is-' + state, 'aria-current': i === current ? 'step' : null },
                        h('span', { class: 'dq-step__num', 'aria-hidden': 'true' }, i < current ? icon('check') : String(i + 1)),
                        h('span', { class: 'dq-step__text' },
                            h('span', { class: 'dq-sr', text: 'Step ' + (i + 1) + ' of ' + steps.length + ': ' }),
                            h('strong', { text: s.title }),
                            h('span', { class: 'dq-step__hint', text: s.hint }),
                            state === 'done' ? h('span', { class: 'dq-sr', text: ' (done)' }) : null)));
                });
            }

            function drawStep() {
                drawProgress();
                clear(body);
                clear(errorSlot);
                var step = steps[current];
                body.appendChild(h('h2', { class: 'dq-wizard__title', tabindex: '-1', text: 'Step ' + (current + 1) + ' of ' + steps.length + ': ' + step.title }));
                if (step.key === 'basics') {
                    append(body, f.sections.basics);
                } else if (step.key === 'quality') {
                    append(body, f.sections.languages);
                    append(body, f.sections.thresholds);
                    append(body, h('details', { class: 'dq-advanced' }, h('summary', null, 'Advanced options'), f.sections.advanced));
                } else {
                    body.appendChild(suggestionStep());
                }
                back.hidden = current === 0;
                next.textContent = current === steps.length - 1 ? 'Create profile' : 'Continue';
                body.querySelector('h2').focus();
            }

            function suggestionStep() {
                var wrap = h('div', { class: 'dq-suggest' });
                var classId = f.classId.value;
                if (suggestions && suggestionClass === classId) {
                    fillSuggestions(wrap);
                    return wrap;
                }
                wrap.appendChild(loading('Looking at the class to suggest rules…'));
                api('GET', '/classes/' + encodeURIComponent(classId) + '/suggestions').then(function (r) {
                    suggestions = r.suggestions;
                    suggestionClass = classId;
                    picked = {};
                    suggestions.forEach(function (s, i) { picked[i] = s.weight >= 8 || !!s.blocking; });
                    clear(wrap);
                    fillSuggestions(wrap);
                }).catch(function (e) { clear(wrap); wrap.appendChild(errorBox(e)); });
                return wrap;
            }

            function fillSuggestions(wrap) {
                if (!suggestions.length) {
                    wrap.appendChild(h('div', { class: 'dq-alert dq-alert--info' }, icon('info'), h('div', { class: 'dq-alert__body' },
                        h('p', { text: 'We found no obvious rules for this class. Create the profile and add rules yourself; it only takes a minute.' }))));
                    return;
                }
                var count = h('span', { class: 'dq-muted' });
                var updateCount = function () {
                    var n = Object.keys(picked).filter(function (k) { return picked[k]; }).length;
                    count.textContent = n + ' of ' + suggestions.length + ' selected';
                };
                var boxes = [];
                var list = h('ul', { class: 'dq-suggestlist' }, suggestions.map(function (s, i) {
                    var c = checkbox(h('span', { class: 'dq-suggest__text' },
                        h('strong', { text: s.name }),
                        h('span', { class: 'dq-suggest__meta', text: typeLabel(m, s.type) + ' · weight ' + fmtWeight(s.weight) + (s.blocking ? ' · blocking' : '') }),
                        s.reason ? h('span', { class: 'dq-suggest__reason', text: s.reason }) : null), !!picked[i]);
                    c.input.addEventListener('change', function () { picked[i] = c.input.checked; updateCount(); });
                    boxes.push(c.input);
                    return h('li', null, c);
                }));
                updateCount();
                append(wrap, [
                    h('div', { class: 'dq-suggest__bar' }, count, h('span', { class: 'dq-spacer' }),
                        h('button', { type: 'button', class: 'dq-btn dq-btn--sm dq-btn--ghost', onclick: function () { boxes.forEach(function (b, i) { b.checked = true; picked[i] = true; }); updateCount(); } }, 'Select all'),
                        h('button', { type: 'button', class: 'dq-btn dq-btn--sm dq-btn--ghost', onclick: function () { boxes.forEach(function (b, i) { b.checked = false; picked[i] = false; }); updateCount(); } }, 'Clear')),
                    list]);
            }

            back.addEventListener('click', function () { current = Math.max(0, current - 1); drawStep(); });
            form.addEventListener('submit', function (e) { e.preventDefault(); next.click(); });
            next.addEventListener('click', function () {
                var key = steps[current].key;
                var errors = f.check(key === 'basics' ? 'basics' : (key === 'quality' ? 'thresholds' : null));
                if (Object.keys(errors).length) {
                    applyErrors(body, errors);
                    return;
                }
                applyErrors(body, {});
                if (current < steps.length - 1) {
                    current += 1;
                    drawStep();
                    return;
                }
                var payload = f.values();
                payload.active = true;
                payload.rules = (suggestions || []).filter(function (s, i) { return picked[i]; }).map(function (s) {
                    return { type: s.type, fieldPath: s.fieldPath, name: s.name, weight: s.weight, blocking: !!s.blocking, options: s.options || {} };
                });
                withBusy(next, api('POST', '/profiles', payload)).then(function (r) {
                    toast('Profile "' + r.profile.name + '" created with ' + plural(r.profile.rules.length, 'rule') + '.');
                    rememberProfile(r.profile.id);
                    go('/profiles/' + r.profile.id, { created: 1 });
                }).catch(function (e) {
                    var rest = e.errors ? Object.keys(e.errors) : [];
                    var stepFor = { name: 0, classId: 0, description: 0, locales: 1, passThreshold: 1, publishThreshold: 1 };
                    var firstStep = rest.reduce(function (acc, k) { return stepFor[k] !== undefined ? Math.min(acc, stepFor[k]) : acc; }, 99);
                    if (firstStep !== 99) {
                        current = firstStep;
                        drawStep();
                        applyErrors(body, e.errors);
                    } else {
                        clear(errorSlot);
                        errorSlot.appendChild(h('div', { class: 'dq-alert dq-alert--danger', role: 'alert' }, icon('alert'), h('div', { class: 'dq-alert__body' },
                            h('strong', { text: 'The profile was not created' }), h('p', { text: e.message }),
                            rest.length ? h('ul', null, rest.map(function (k) { return h('li', { text: e.errors[k] }); })) : null)));
                    }
                });
            });

            drawStep();
            return [pageHead('New quality profile', 'Three short steps. Nothing is saved until you select "Create profile".'), form];
        });
    }

    function typeLabel(m, type) {
        var t = m.ruleTypes.filter(function (x) { return x.type === type; })[0];
        return t ? t.label : type;
    }

    /* ------------------------------------------------------------------ field picker */

    function fieldPicker(fields, value, opts) {
        opts = opts || {};
        var usable = fields.filter(function (f) { return !f.container; });
        var filter = input({ type: 'search', placeholder: 'Filter ' + usable.length + ' fields…', 'aria-label': 'Filter fields', class: 'dq-input dq-input--filter' });
        var sel = h('select', { class: 'dq-select', size: opts.size || 1 });

        function fill() {
            var q = filter.value.trim().toLowerCase();
            var keep = sel.value || value || '';
            clear(sel);
            sel.appendChild(h('option', { value: '', text: opts.emptyLabel || 'Choose a field…' }));
            var groups = {};
            var order = [];
            usable.forEach(function (f) {
                var hay = (f.label + ' ' + f.path + ' ' + f.group).toLowerCase();
                if (q && hay.indexOf(q) === -1 && f.path !== keep) { return; }
                if (!groups[f.group]) { groups[f.group] = []; order.push(f.group); }
                groups[f.group].push(f);
            });
            order.forEach(function (g) {
                var og = h('optgroup', { label: g });
                groups[g].forEach(function (f) {
                    og.appendChild(h('option', { value: f.path, selected: f.path === keep,
                        text: f.label + ' · ' + f.fieldtype + (f.localized ? ' · per language' : '') + (f.mandatory ? ' · mandatory' : '') }));
                });
                sel.appendChild(og);
            });
            if (keep && !usable.some(function (f) { return f.path === keep; })) {
                sel.appendChild(h('option', { value: keep, selected: true, text: keep + ' (not in the class any more)' }));
            }
        }
        filter.addEventListener('input', fill);
        fill();
        sel.value = value || '';
        var wrap = h('div', { class: 'dq-fieldpicker' }, usable.length > 12 ? filter : null, sel);
        wrap.select = sel;
        wrap.getValue = function () { return sel.value; };
        wrap.info = function () { var v = sel.value; return usable.filter(function (f) { return f.path === v; })[0] || null; };
        return wrap;
    }

    /* ------------------------------------------------------------------ profile editor */

    function pageProfile(ctx) {
        var id = parseInt(ctx.parts[1], 10);
        return Promise.all([api('GET', '/profiles/' + id), meta()]).then(function (res) {
            var profile = res[0].profile;
            var m = res[1];
            rememberProfile(profile.id);
            return classFields(profile.classId).catch(function () { return []; }).then(function (fields) {
                return renderProfile(ctx, profile, m, fields);
            });
        });
    }

    function renderProfile(ctx, profile, m, fields) {
        var container = h('div', { class: 'dq-page__body' });
        var state = { profile: profile };

        function refresh(p) {
            state.profile = p;
            clear(container);
            append(container, build());
        }

        function reload() {
            return api('GET', '/profiles/' + state.profile.id).then(function (r) { refresh(r.profile); });
        }

        function build() {
            var p = state.profile;
            var actions = [];
            if (CAN_MANAGE) {
                var calc = h('button', { type: 'button', class: 'dq-btn' }, icon('refresh'), 'Calculate scores');
                calc.addEventListener('click', function () { runRecalculate(calc, p, false).then(reload, function () {}); });
                actions.push(h('button', { type: 'button', class: 'dq-btn', onclick: function () { openProfileSettings(p, m, refresh); } }, icon('sliders'), 'Settings'));
                actions.push(calc);
                actions.push(moreMenu([
                    { label: 'Duplicate profile', icon: 'copy', run: function () { duplicateProfile(p); } },
                    { label: 'Export configuration', icon: 'download', href: url('/api/config/export', { profiles: p.id }) },
                    { label: 'Delete profile', icon: 'trash', danger: true, run: function () { deleteProfile(p); } }
                ]));
                actions.push(h('button', { type: 'button', class: 'dq-btn dq-btn--primary', onclick: function () { openRuleEditor(p, m, fields, null, refresh); } }, icon('plus'), 'Add rule'));
            }

            var crumbs = h('nav', { class: 'dq-crumbs', 'aria-label': 'Breadcrumb' }, h('a', { href: '#/profiles', text: 'Profiles & rules' }), icon('chevron'), h('span', { text: p.name }));
            var subtitle = [
                h('span', { class: 'dq-tag' }, p.className || p.classId),
                ' ',
                p.active ? h('span', { class: 'dq-badge dq-badge--good' }, icon('check'), 'Active') : h('span', { class: 'dq-badge', text: 'Off' }),
                ' ',
                p.blockPublish ? h('span', { class: 'dq-badge dq-badge--warn' }, icon('lock'), p.publishThreshold !== null ? 'Publishing needs ' + fmtScore(p.publishThreshold) : 'Blocking rules stop publishing') : null,
                p.locales.length ? h('span', { class: 'dq-muted', text: '  Languages: ' + p.locales.join(', ').toUpperCase() }) : null
            ];

            var out = [crumbs, pageHead(p.name, subtitle, actions)];

            if (ctx.query.created) {
                out.push(h('div', { class: 'dq-alert dq-alert--success' }, icon('check'), h('div', { class: 'dq-alert__body' },
                    h('strong', { text: 'Profile created' }),
                    h('p', { text: 'Check the rules and weights below, then select "Calculate scores" to score your existing objects. New saves are scored automatically.' }))));
            }
            if (p.classMissing) {
                out.push(h('div', { class: 'dq-alert dq-alert--danger' }, icon('alert'), h('div', { class: 'dq-alert__body' },
                    h('strong', { text: 'The class of this profile was deleted' }), h('p', { text: 'The rules can\'t run. Delete this profile or restore the class.' }))));
            }

            var st = p.stats || {};
            out.push(h('div', { class: 'dq-summarybar' },
                summaryItem('Rules', p.rules.filter(function (r) { return r.active; }).length + (p.rules.length ? ' of ' + p.rules.length + ' on' : '')),
                summaryItem('Total weight', fmtWeight(p.totalWeight)),
                summaryItem('Average score', st.objects ? [bandBadge(st.avgScore, p.passThreshold), ' ', fmtScore(st.avgScore)] : 'Not scored'),
                summaryItem('Passing score', fmtScore(p.passThreshold)),
                st.stale ? summaryItem('Outdated scores', [h('span', { class: 'dq-badge dq-badge--warn' }, icon('refresh'), fmtNumber(st.stale))]) : null));

            if (!p.rules.length) {
                out.push(emptyState({
                    icon: 'list', title: 'No rules yet',
                    text: CAN_MANAGE ? 'Add rules for what matters most, like required fields, allowed values and image quality. Each rule gets a weight; the score is the weighted share of rules that pass.' : 'No rules have been added to this profile yet.',
                    actions: CAN_MANAGE ? [h('button', { type: 'button', class: 'dq-btn dq-btn--primary', onclick: function () { openRuleEditor(p, m, fields, null, refresh); } }, icon('plus'), 'Add rule')] : null
                }));
            } else {
                out.push(rulesTable(p, m, refresh));
            }

            if (CAN_MANAGE) {
                out.push(suggestionsPanel(p, m, refresh));
            }
            out.push(h('p', { class: 'dq-footnote', text: 'Weights are relative: a rule\'s share is its weight divided by the total weight of all active rules. Rules that don\'t apply to an object (for example an empty optional field or a missing brick) are left out of that object\'s score.' }));
            return out;
        }

        function rulesTable(p, m, refresh) {
            var total = p.totalWeight;
            var weightNote = h('div', { class: 'dq-tablebar' },
                h('h2', { class: 'dq-tablebar__title', text: 'Rules' }),
                h('span', { class: 'dq-muted', text: p.rules.length + ' rules, total weight ' + fmtWeight(total) }),
                h('span', { class: 'dq-spacer' }),
                CAN_MANAGE && Math.abs(total - 100) > 0.01 && total > 0 ? (function () {
                    var b = h('button', { type: 'button', class: 'dq-btn dq-btn--sm', title: 'Shares stay the same; only the numbers change' }, 'Scale weights to 100');
                    b.addEventListener('click', function () {
                        withBusy(b, api('POST', '/profiles/' + p.id + '/normalize-weights')).then(function (r) { refresh(r.profile); toast('Weights now add up to 100.'); }, function (e) { toast(e.message, 'error'); });
                    });
                    return b;
                }()) : null);

            var tbody = h('tbody');
            var rows = [];
            p.rules.forEach(function (r, index) {
                var t = m.ruleTypes.filter(function (x) { return x.type === r.type; })[0];
                var row = h('tr', { class: r.active ? '' : 'is-off', dataset: { id: r.id } });
                var moveUp = h('button', { type: 'button', class: 'dq-iconbtn dq-iconbtn--sm', 'aria-label': 'Move "' + r.name + '" up', disabled: index === 0 }, icon('up'));
                var moveDown = h('button', { type: 'button', class: 'dq-iconbtn dq-iconbtn--sm', 'aria-label': 'Move "' + r.name + '" down', disabled: index === p.rules.length - 1 }, icon('down'));
                moveUp.addEventListener('click', function () { move(index, -1); });
                moveDown.addEventListener('click', function () { move(index, 1); });

                var activeSwitch = null;
                if (CAN_MANAGE) {
                    activeSwitch = toggle(r.active ? 'On' : 'Off', r.active, { 'aria-label': 'Rule "' + r.name + '" is active' });
                    activeSwitch.classList.add('dq-switch--compact');
                    activeSwitch.input.addEventListener('change', function () {
                        var on = activeSwitch.input.checked;
                        activeSwitch.input.disabled = true;
                        api('PUT', '/rules/' + r.id, { active: on }).then(function (res) {
                            refresh(res.profile);
                            toast('Rule "' + r.name + '" turned ' + (on ? 'on' : 'off') + '. Scores are marked outdated until recalculated.', 'info');
                        }, function (e) { activeSwitch.input.checked = !on; activeSwitch.input.disabled = false; toast(e.message, 'error'); });
                    });
                }

                append(row, [
                    CAN_MANAGE ? h('td', { class: 'dq-col-move' }, h('span', { class: 'dq-grip', 'aria-hidden': 'true', title: 'Drag to reorder' }, icon('grip')), moveUp, moveDown) : null,
                    h('td', null, h('div', { class: 'dq-rulecell' },
                        CAN_MANAGE ? h('button', { type: 'button', class: 'dq-rulecell__name', onclick: function () { openRuleEditor(p, m, fields, r, refresh); } }, r.name) : h('strong', { class: 'dq-rulecell__name', text: r.name }),
                        h('span', { class: 'dq-rulecell__meta' },
                            r.fieldLabel ? h('span', { text: r.fieldLabel }) : null,
                            h('span', { class: 'dq-tag dq-tag--type', text: t ? t.label : r.type }),
                            r.blocking ? h('span', { class: 'dq-tag dq-tag--danger' }, icon('lock'), 'Blocking') : null,
                            r.localeScope === 'each' ? h('span', { class: 'dq-tag', text: 'Every language' }) : null,
                            r.localeScope === 'none' ? h('span', { class: 'dq-tag', text: 'Language-independent' }) : null))),
                    h('td', { class: 'dq-col-share' }, r.active
                        ? h('div', { class: 'dq-share' }, h('span', { class: 'dq-meter', 'aria-hidden': 'true' }, h('span', { style: { width: Math.min(100, r.share) + '%' } })), h('span', { text: fmtScore(r.share) + '%' }))
                        : h('span', { class: 'dq-muted', text: 'Off' })),
                    h('td', { class: 'dq-num', text: fmtWeight(r.weight) }),
                    CAN_MANAGE ? h('td', { class: 'dq-col-active' }, activeSwitch) : null,
                    CAN_MANAGE ? h('td', { class: 'dq-col-actions' },
                        h('button', { type: 'button', class: 'dq-iconbtn', 'aria-label': 'Edit "' + r.name + '"', title: 'Edit', onclick: function () { openRuleEditor(p, m, fields, r, refresh); } }, icon('edit')),
                        h('button', { type: 'button', class: 'dq-iconbtn dq-iconbtn--danger', 'aria-label': 'Delete "' + r.name + '"', title: 'Delete', onclick: function () { deleteRule(r); } }, icon('trash'))) : null
                ]);

                if (CAN_MANAGE) {
                    row.draggable = true;
                    row.addEventListener('dragstart', function (e) { row.classList.add('is-dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(r.id)); });
                    row.addEventListener('dragend', function () { row.classList.remove('is-dragging'); });
                    row.addEventListener('dragover', function (e) { e.preventDefault(); row.classList.add('is-dropzone'); });
                    row.addEventListener('dragleave', function () { row.classList.remove('is-dropzone'); });
                    row.addEventListener('drop', function (e) {
                        e.preventDefault();
                        row.classList.remove('is-dropzone');
                        var from = p.rules.map(function (x) { return String(x.id); }).indexOf(e.dataTransfer.getData('text/plain'));
                        if (from !== -1 && from !== index) { move(from, index - from); }
                    });
                }
                rows.push(row);
                tbody.appendChild(row);
            });

            function move(from, delta) {
                var to = from + delta;
                if (to < 0 || to >= p.rules.length) { return; }
                var ids = p.rules.map(function (x) { return x.id; });
                var moved = ids.splice(from, 1)[0];
                ids.splice(to, 0, moved);
                api('POST', '/profiles/' + p.id + '/rules/reorder', { ids: ids }).then(function (res) {
                    refresh(res.profile);
                    var btn = container.querySelector('tr[data-id="' + moved + '"] .dq-col-move button:not([disabled])');
                    if (btn) { btn.focus(); }
                }, function (e) { toast(e.message, 'error'); });
            }

            function deleteRule(r) {
                confirmAction({ title: 'Delete rule?', text: 'The rule "' + r.name + '" is removed from this profile and scores are marked outdated. This can\'t be undone, but the change history keeps a copy of its settings.', confirmLabel: 'Delete rule', danger: true }).then(function (ok) {
                    if (!ok) { return; }
                    api('DELETE', '/rules/' + r.id).then(function (res) { refresh(res.profile); toast('Rule "' + r.name + '" deleted.'); }, function (e) { toast(e.message, 'error'); });
                });
            }

            var table = h('table', { class: 'dq-table dq-table--rules' },
                h('caption', { class: 'dq-sr', text: 'Rules of ' + p.name + ', in the order they run' }),
                h('thead', null, h('tr', null,
                    CAN_MANAGE ? h('th', { scope: 'col', class: 'dq-col-move' }, h('span', { class: 'dq-sr', text: 'Order' })) : null,
                    h('th', { scope: 'col', text: 'Rule' }),
                    h('th', { scope: 'col', class: 'dq-col-share', text: 'Share of score' }),
                    h('th', { scope: 'col', class: 'dq-num', text: 'Weight' }),
                    CAN_MANAGE ? h('th', { scope: 'col', class: 'dq-col-active', text: 'Active' }) : null,
                    CAN_MANAGE ? h('th', { scope: 'col', class: 'dq-col-actions' }, h('span', { class: 'dq-sr', text: 'Actions' })) : null)),
                tbody);
            return h('section', { class: 'dq-card dq-card--flush', 'aria-label': 'Rules' }, weightNote, h('div', { class: 'dq-tablewrap' }, table));
        }

        function duplicateProfile(p) {
            var m2 = modal({ title: 'Duplicate profile' });
            var nameInput = input({ value: 'Copy of ' + p.name, maxlength: 190 });
            var row = field({ name: 'name', label: 'Name of the copy', required: true, help: 'All rules and settings are copied. Scores are not.' }, nameInput);
            append(m2.body, row);
            var ok = h('button', { type: 'button', class: 'dq-btn dq-btn--primary', text: 'Duplicate' });
            ok.addEventListener('click', function () {
                if (!nameInput.value.trim()) { row.setError('Give the copy a name.'); nameInput.focus(); return; }
                withBusy(ok, api('POST', '/profiles/' + p.id + '/duplicate', { name: nameInput.value.trim() })).then(function (r) {
                    m2.close(true);
                    toast('Created "' + r.profile.name + '".');
                    go('/profiles/' + r.profile.id);
                }, function (e) { var rest = applyErrors(m2.body, e.errors); if (rest.length || !e.errors) { row.setError(e.message); } });
            });
            append(m2.foot, [h('button', { type: 'button', class: 'dq-btn', text: 'Cancel', onclick: function () { m2.close(false); } }), ok]);
            nameInput.select();
        }

        function deleteProfile(p) {
            confirmAction({
                title: 'Delete profile "' + p.name + '"?',
                text: 'This deletes the profile, its ' + plural(p.rules.length, 'rule') + ' and all stored scores. Objects are not changed. This can\'t be undone; export the configuration first if you may need it again.',
                confirmLabel: 'Delete profile', danger: true, typeToConfirm: p.name
            }).then(function (ok) {
                if (!ok) { return; }
                api('DELETE', '/profiles/' + p.id).then(function () { toast('Profile "' + p.name + '" deleted.'); go('/profiles'); }, function (e) { toast(e.message, 'error'); });
            });
        }

        append(container, build());
        return container;
    }

    function summaryItem(label, value) {
        return h('div', { class: 'dq-summarybar__item' }, h('span', { class: 'dq-summarybar__label', text: label }), h('span', { class: 'dq-summarybar__value' }, value));
    }

    function moreMenu(items) {
        var menu = h('details', { class: 'dq-menu' });
        var summary = h('summary', { class: 'dq-btn', 'aria-label': 'More actions' }, icon('dots'), h('span', { class: 'dq-sr', text: 'More actions' }));
        var list = h('div', { class: 'dq-menu__list', role: 'menu' });
        items.forEach(function (it) {
            var el = it.href
                ? h('a', { href: it.href, role: 'menuitem', class: 'dq-menu__item', download: '' }, icon(it.icon), it.label)
                : h('button', { type: 'button', role: 'menuitem', class: 'dq-menu__item' + (it.danger ? ' is-danger' : '') }, icon(it.icon), it.label);
            el.addEventListener('click', function () { menu.open = false; if (it.run) { it.run(); } });
            list.appendChild(el);
        });
        menu.addEventListener('keydown', function (e) { if (e.key === 'Escape') { menu.open = false; summary.focus(); } });
        append(menu, [summary, list]);
        return menu;
    }

    function suggestionsPanel(p, m, refresh) {
        var details = h('details', { class: 'dq-card dq-suggestpanel' });
        var body = h('div', { class: 'dq-card__body' });
        var loaded = false;
        details.appendChild(h('summary', { class: 'dq-suggestpanel__head' }, icon('idea'), h('span', null, h('strong', { text: 'Suggested rules' }), h('span', { class: 'dq-muted', text: ' Based on mandatory flags, option lists, ranges and field names in the class' }))));
        details.appendChild(body);
        details.addEventListener('toggle', function () {
            if (!details.open || loaded) { return; }
            loaded = true;
            body.appendChild(loading('Looking for rules you haven\'t added…'));
            api('GET', '/classes/' + encodeURIComponent(p.classId) + '/suggestions', undefined, { profile: p.id }).then(function (r) {
                clear(body);
                if (!r.suggestions.length) {
                    body.appendChild(h('p', { class: 'dq-muted', text: 'Nothing new to suggest. Your rules already cover what we can detect from the class.' }));
                    return;
                }
                var boxes = r.suggestions.map(function (s) {
                    return checkbox(h('span', { class: 'dq-suggest__text' },
                        h('strong', { text: s.name }),
                        h('span', { class: 'dq-suggest__meta', text: typeLabel(m, s.type) + ' · weight ' + fmtWeight(s.weight) + (s.blocking ? ' · blocking' : '') }),
                        s.reason ? h('span', { class: 'dq-suggest__reason', text: s.reason }) : null), false);
                });
                var add = h('button', { type: 'button', class: 'dq-btn', disabled: true }, icon('plus'), 'Add selected');
                var sync = function () {
                    var n = boxes.filter(function (b) { return b.input.checked; }).length;
                    add.disabled = n === 0;
                    add.lastChild.textContent = n ? 'Add ' + plural(n, 'rule') : 'Add selected';
                };
                boxes.forEach(function (b) { b.input.addEventListener('change', sync); });
                add.addEventListener('click', function () {
                    var rules = r.suggestions.filter(function (s, i) { return boxes[i].input.checked; }).map(function (s) {
                        return { type: s.type, fieldPath: s.fieldPath, name: s.name, weight: s.weight, blocking: !!s.blocking, options: s.options || {} };
                    });
                    withBusy(add, api('POST', '/profiles/' + p.id + '/rules', { rules: rules })).then(function (res) {
                        toast('Added ' + plural(rules.length, 'rule') + '.');
                        refresh(res.profile);
                    }, function (e) { toast(e.message, 'error'); });
                });
                append(body, [h('ul', { class: 'dq-suggestlist' }, boxes.map(function (b) { return h('li', null, b); })), h('div', { class: 'dq-inline-actions' }, add)]);
            }).catch(function (e) { clear(body); body.appendChild(errorBox(e)); loaded = false; });
        });
        return details;
    }

    function openProfileSettings(p, m, refresh) {
        var f = profileForm(m, p, { lockClass: p.rules.length > 0, showActive: true });
        var dirty = false;
        var d = drawer({
            title: 'Profile settings', subtitle: p.name,
            beforeClose: function () {
                if (!dirty) { return true; }
                confirmAction({ title: 'Discard changes?', text: 'Your changes to the profile settings are not saved yet.', confirmLabel: 'Discard', danger: true }).then(function (ok) { if (ok) { dirty = false; d.close(); } });
                return false;
            }
        });
        var form = h('form', { novalidate: true },
            h('h3', { class: 'dq-formsection', text: 'Basics' }), f.sections.basics,
            h('h3', { class: 'dq-formsection', text: 'Languages' }), f.sections.languages,
            h('h3', { class: 'dq-formsection', text: 'Targets and publishing' }), f.sections.thresholds,
            h('details', { class: 'dq-advanced' }, h('summary', null, 'Advanced options'), f.sections.advanced));
        form.addEventListener('input', function () { dirty = true; });
        form.addEventListener('change', function () { dirty = true; });
        d.body.appendChild(form);
        var save = h('button', { type: 'button', class: 'dq-btn dq-btn--primary', text: 'Save settings' });
        form.addEventListener('submit', function (e) { e.preventDefault(); save.click(); });
        save.addEventListener('click', function () {
            var errors = f.check();
            if (Object.keys(errors).length) { applyErrors(form, errors); return; }
            withBusy(save, api('PUT', '/profiles/' + p.id, f.values())).then(function (r) {
                dirty = false;
                d.close();
                refresh(r.profile);
                toast('Profile settings saved.');
            }, function (e) {
                var rest = applyErrors(form, e.errors);
                if (rest.length || !e.errors) { toast(rest[0] || e.message, 'error'); }
            });
        });
        append(d.foot, [h('button', { type: 'button', class: 'dq-btn', text: 'Cancel', onclick: d.close }), save]);
        f.name.focus();
    }

    /* ------------------------------------------------------------------ rule editor */

    var WEIGHT_PRESETS = [
        { label: 'Low', value: 5 },
        { label: 'Normal', value: 10 },
        { label: 'High', value: 20 },
        { label: 'Critical', value: 40 }
    ];

    function openRuleEditor(profile, m, fields, rule, onSaved) {
        var isNew = !rule;
        var draft = rule ? JSON.parse(JSON.stringify(rule)) : { type: '', fieldPath: '', name: '', options: {}, weight: 10, blocking: false, localeScope: 'auto', locales: [], message: null, active: true };
        if (Array.isArray(draft.options)) { draft.options = {}; }
        var dirty = false;
        var d = drawer({
            title: isNew ? 'Add rule' : 'Edit rule',
            subtitle: profile.name + ' · ' + (profile.className || profile.classId),
            beforeClose: function () {
                if (!dirty) { return true; }
                confirmAction({ title: 'Discard this rule?', text: 'Your changes are not saved yet.', confirmLabel: 'Discard', danger: true }).then(function (ok) { if (ok) { dirty = false; d.close(); } });
                return false;
            }
        });
        d.el.classList.add('dq-drawer--wide');

        if (isNew) {
            showTypeStep();
        } else {
            showConfigure();
        }

        // Step 1: what to check, as cards grouped by category.
        function showTypeStep() {
            clear(d.body);
            clear(d.foot);
            d.title.textContent = 'Add rule';
            var filter = input({ type: 'search', placeholder: 'Search rule types, e.g. "range" or "image"', 'aria-label': 'Search rule types', class: 'dq-input dq-input--filter' });
            var groups = h('div', { class: 'dq-typegroups' });
            var categories = [];
            m.ruleTypes.forEach(function (t) { if (categories.indexOf(t.category) === -1) { categories.push(t.category); } });

            function draw() {
                clear(groups);
                var q = filter.value.trim().toLowerCase();
                var any = false;
                categories.forEach(function (cat) {
                    var types = m.ruleTypes.filter(function (t) {
                        return t.category === cat && (!q || (t.label + ' ' + t.description + ' ' + t.type + ' ' + cat).toLowerCase().indexOf(q) !== -1);
                    });
                    if (!types.length) { return; }
                    any = true;
                    groups.appendChild(h('div', { class: 'dq-typegroup' },
                        h('h3', { text: cat }),
                        h('div', { class: 'dq-typegrid' }, types.map(function (t) {
                            return h('button', { type: 'button', class: 'dq-typecard' + (draft.type === t.type ? ' is-selected' : ''), onclick: function () {
                                if (draft.type !== t.type) { draft.options = {}; }
                                draft.type = t.type;
                                dirty = true;
                                showConfigure();
                            } }, h('strong', { text: t.label }), h('span', { text: t.description }));
                        }))));
                });
                if (!any) {
                    groups.appendChild(h('p', { class: 'dq-muted', text: 'No rule type matches "' + filter.value + '". Try another word, or use "Custom check" for logic your developers add.' }));
                }
            }
            filter.addEventListener('input', draw);
            draw();
            append(d.body, [
                stepper(1),
                h('h3', { class: 'dq-formsection', text: 'What should this rule check?' }),
                filter, groups]);
            append(d.foot, h('button', { type: 'button', class: 'dq-btn', text: 'Cancel', onclick: d.close }));
            filter.focus();
        }

        function stepper(n) {
            if (!isNew) { return null; }
            return h('ol', { class: 'dq-ministeps', 'aria-label': 'Progress' },
                h('li', { class: n === 1 ? 'is-current' : 'is-done', 'aria-current': n === 1 ? 'step' : null }, h('span', { class: 'dq-sr', text: 'Step 1 of 2: ' }), 'Choose a check'),
                h('li', { class: n === 2 ? 'is-current' : 'is-todo', 'aria-current': n === 2 ? 'step' : null }, h('span', { class: 'dq-sr', text: 'Step 2 of 2: ' }), 'Set it up'));
        }

        // Step 2: field, settings, weight.
        function showConfigure() {
            clear(d.body);
            clear(d.foot);
            var type = m.ruleTypes.filter(function (t) { return t.type === draft.type; })[0];
            if (!type) {
                d.body.appendChild(h('div', { class: 'dq-alert dq-alert--danger' }, icon('alert'), h('div', { class: 'dq-alert__body' },
                    h('strong', { text: 'Unknown rule type "' + draft.type + '"' }), h('p', { text: 'The code for this rule type is no longer installed. Delete the rule or reinstall the extension that provided it.' }))));
                append(d.foot, h('button', { type: 'button', class: 'dq-btn', text: 'Close', onclick: d.close }));
                return;
            }
            d.title.textContent = isNew ? 'Add rule: ' + type.label : 'Edit rule';
            var form = h('form', { class: 'dq-ruleform', novalidate: true });
            form.addEventListener('submit', function (e) { e.preventDefault(); save.click(); });

            var typeSummary = h('div', { class: 'dq-typesummary' },
                h('div', null, h('span', { class: 'dq-tag dq-tag--type', text: type.category }), h('strong', { text: type.label }), h('p', { text: type.description })),
                h('button', { type: 'button', class: 'dq-btn dq-btn--sm dq-btn--ghost', onclick: function () {
                    if (!isNew) {
                        confirmAction({ title: 'Change the rule type?', text: 'The settings of this rule are reset because each type has its own settings.', confirmLabel: 'Change type' }).then(function (ok) { if (ok) { showTypeStep(); } });
                    } else {
                        showTypeStep();
                    }
                } }, 'Change'));

            // Field
            var picker = fieldPicker(fields, draft.fieldPath, { emptyLabel: type.requiresField ? 'Choose a field…' : 'No field (whole object)' });
            var fieldRow = field({ name: 'fieldPath', label: 'Field', required: type.requiresField, optional: !type.requiresField,
                help: 'Localized fields are checked per language. Fields in bricks, field collections and the classification store are listed by group.' }, picker.select);
            if (picker.firstChild) { fieldRow.insertBefore(picker.firstChild, picker.select); }
            var fieldHint = h('p', { class: 'dq-hint', hidden: true });
            fieldRow.appendChild(fieldHint);
            picker.select.addEventListener('change', function () { draft.fieldPath = picker.select.value; dirty = true; syncLocalized(); validateSoon(); });

            // Options
            var optionRows = [];
            var basicOpts = h('div', { class: 'dq-optgrid' });
            var advOpts = h('div', { class: 'dq-optgrid' });
            type.options.forEach(function (o) {
                if (draft.options[o.name] === undefined && o.default !== null && o.default !== undefined) {
                    draft.options[o.name] = o.default;
                }
                var row = optionControl(o, draft.options, fields, function () { dirty = true; syncShowIf(); validateSoon(); });
                optionRows.push({ def: o, row: row });
                (o.advanced ? advOpts : basicOpts).appendChild(row);
            });
            function syncShowIf() {
                optionRows.forEach(function (x) {
                    if (!x.def.showIf) { x.row.hidden = false; return; }
                    var key = Object.keys(x.def.showIf)[0];
                    var current = draft.options[key];
                    x.row.hidden = x.def.showIf[key].map(String).indexOf(String(current === undefined || current === null ? '' : current)) === -1;
                });
            }
            syncShowIf();

            // Weight and impact
            var weightInput = input({ type: 'number', min: 0.1, max: 1000, step: 'any', value: draft.weight, inputmode: 'decimal', class: 'dq-input dq-input--short' });
            var shareText = h('p', { class: 'dq-impact', 'aria-live': 'polite' });
            var presetGroup = h('div', { class: 'dq-presets', role: 'group', 'aria-label': 'Weight presets' }, WEIGHT_PRESETS.map(function (pr) {
                return h('button', { type: 'button', class: 'dq-chip', dataset: { value: pr.value }, onclick: function () { weightInput.value = pr.value; weightInput.dispatchEvent(new Event('input', { bubbles: true })); } }, pr.label + ' · ' + pr.value);
            }));
            function syncShare() {
                var w = parseFloat(weightInput.value);
                draft.weight = isNaN(w) ? 0 : w;
                var others = profile.rules.filter(function (r) { return r.active && (!rule || r.id !== rule.id); }).reduce(function (a, r) { return a + r.weight; }, 0);
                var total = others + (draft.active ? draft.weight : 0);
                var share = total > 0 && draft.active ? draft.weight / total * 100 : 0;
                shareText.textContent = draft.active
                    ? 'This rule will be worth about ' + fmtScore(share) + '% of the score (' + fmtWeight(draft.weight) + ' of a total weight of ' + fmtWeight(total) + ').'
                    : 'The rule is off, so it doesn\'t count towards the score.';
                presetGroup.querySelectorAll('.dq-chip').forEach(function (c) { c.setAttribute('aria-pressed', String(Number(c.dataset.value) === draft.weight)); });
            }
            weightInput.addEventListener('input', function () { dirty = true; syncShare(); validateSoon(); });

            var blocking = toggle('Block publishing when this rule fails', !!draft.blocking);
            blocking.input.addEventListener('change', function () { draft.blocking = blocking.input.checked; dirty = true; });
            var active = toggle('Rule is active', draft.active !== false);
            active.input.addEventListener('change', function () { draft.active = active.input.checked; dirty = true; syncShare(); });

            // Advanced
            var nameInput = input({ value: draft.name || '', maxlength: 190, placeholder: 'Created from the field and check if empty' });
            nameInput.addEventListener('input', function () { draft.name = nameInput.value; dirty = true; });
            var scope = select([
                { value: 'auto', label: 'Automatic: per language for localized fields' },
                { value: 'each', label: 'Run once for every language' },
                { value: 'none', label: 'Language-independent' }
            ], draft.localeScope || 'auto');
            scope.addEventListener('change', function () { draft.localeScope = scope.value; dirty = true; syncLocalized(); });
            var localeBoxes = h('div', { class: 'dq-checkgrid' });
            var localeChecks = (profile.locales.length ? profile.locales : m.languages.map(function (l) { return l.code; })).map(function (code) {
                var c = checkbox(code.toUpperCase(), (draft.locales || []).indexOf(code) !== -1, { value: code });
                c.input.addEventListener('change', function () { draft.locales = localeChecks.filter(function (x) { return x.checked; }).map(function (x) { return x.value; }); dirty = true; });
                localeBoxes.appendChild(c);
                return c.input;
            });
            var localeRow = h('fieldset', { class: 'dq-fieldset dq-field', dataset: { field: 'locales' } },
                h('legend', { class: 'dq-label', text: 'Only these languages' }),
                h('p', { class: 'dq-help', text: 'Leave all unticked to use the languages of the profile.' }), localeBoxes);
            var msgInput = h('textarea', { class: 'dq-input', rows: 2, maxlength: 500, placeholder: 'e.g. Add at least 3 product images so the gallery looks complete.' });
            msgInput.value = draft.message || '';
            msgInput.addEventListener('input', function () { draft.message = msgInput.value; dirty = true; });

            function syncLocalized() {
                var info = picker.info();
                var localized = !!(info && info.localized);
                localeRow.hidden = !(localized || scope.value === 'each');
                fieldHint.hidden = !info;
                if (info) {
                    fieldHint.textContent = (localized ? 'Checked separately for every language; the rule scores the share of languages that pass.' : 'Checked once per object.')
                        + (info.mandatory ? ' This field is mandatory in the class.' : '');
                }
            }
            syncLocalized();
            syncShare();

            // Test
            var tester = ruleTester(profile, function () { return collect(); });

            append(form, [
                stepper(2),
                typeSummary,
                h('h3', { class: 'dq-formsection', text: '1. Field' }),
                fieldRow,
                type.options.some(function (o) { return !o.advanced; }) ? [h('h3', { class: 'dq-formsection', text: '2. Settings' }), basicOpts] : null,
                type.options.some(function (o) { return o.advanced; }) ? h('details', { class: 'dq-advanced' }, h('summary', null, 'More settings'), advOpts) : null,
                h('h3', { class: 'dq-formsection', text: (type.options.some(function (o) { return !o.advanced; }) ? '3' : '2') + '. Weight' }),
                field({ name: 'weight', label: 'Weight', help: 'Higher weight means the rule counts more. Pick a preset or type any number.' }, weightInput),
                presetGroup, shareText,
                h('div', { class: 'dq-field' }, blocking, h('p', { class: 'dq-help', text: profile.blockPublish
                    ? 'A failing blocking rule stops a published object from being saved, whatever its score.'
                    : 'Publishing checks are off for this profile. Turn them on in the profile settings for this to take effect.' })),
                h('div', { class: 'dq-field' }, active),
                h('details', { class: 'dq-advanced' }, h('summary', null, 'Name, languages and message'),
                    field({ name: 'name', label: 'Rule name', optional: true }, nameInput),
                    field({ name: 'localeScope', label: 'Languages', help: '"Every language" is useful for rules on fields that are not localized but should be checked per market.' }, scope),
                    localeRow,
                    field({ name: 'message', label: 'Message when it fails', optional: true, help: 'Shown to editors next to the object. Tell them how to fix it. {field} is replaced with the field name.' }, msgInput)),
                tester
            ]);
            d.body.appendChild(form);

            function collect() {
                var data = {
                    type: draft.type,
                    fieldPath: picker.select.value,
                    name: nameInput.value.trim(),
                    options: draft.options,
                    weight: draft.weight,
                    blocking: draft.blocking,
                    localeScope: scope.value,
                    locales: draft.locales || [],
                    message: msgInput.value.trim(),
                    active: draft.active
                };
                if (rule) { data.id = rule.id; }
                return data;
            }

            var validating = 0;
            var validateSoon = debounce(function () {
                validating += 1;
                var mine = validating;
                api('POST', '/profiles/' + profile.id + '/rules/validate', collect()).then(function () {
                    if (mine === validating) { applyErrors(form, {}); }
                }, function (e) {
                    if (mine !== validating || !e.errors) { return; }
                    // Only show errors for fields the user already touched to avoid shouting while they type.
                    var shown = {};
                    Object.keys(e.errors).forEach(function (k) { if (form.querySelector('.dq-field[data-field="' + cssEscape(k) + '"].is-touched')) { shown[k] = e.errors[k]; } });
                    form.querySelectorAll('.dq-field.has-error').forEach(function (f) { if (!shown[f.dataset.field] && f.setError) { f.setError(''); } });
                    Object.keys(shown).forEach(function (k) { var t = form.querySelector('.dq-field[data-field="' + cssEscape(k) + '"]'); if (t && t.setError) { t.setError(shown[k]); } });
                });
            }, 500);
            form.addEventListener('focusout', function (e) {
                var f = e.target.closest ? e.target.closest('.dq-field') : null;
                if (f) { f.classList.add('is-touched'); validateSoon(); }
            });

            var save = h('button', { type: 'button', class: 'dq-btn dq-btn--primary', text: isNew ? 'Add rule' : 'Save rule' });
            save.addEventListener('click', function () {
                var data = collect();
                var errs = {};
                if (type.requiresField && !data.fieldPath) { errs.fieldPath = 'Choose the field to check.'; }
                if (!(data.weight > 0)) { errs.weight = 'Weight must be more than 0.'; }
                if (Object.keys(errs).length) { applyErrors(form, errs); return; }
                validating += 1;
                var req = rule ? api('PUT', '/rules/' + rule.id, data) : api('POST', '/profiles/' + profile.id + '/rules', data);
                withBusy(save, req).then(function (r) {
                    dirty = false;
                    d.close();
                    onSaved(r.profile);
                    toast(isNew ? 'Rule added. Existing scores are marked outdated until you recalculate.' : 'Rule saved. Existing scores are marked outdated until you recalculate.');
                }, function (e) {
                    var rest = applyErrors(form, e.errors);
                    var adv = form.querySelector('.has-error');
                    if (adv) {
                        var det = adv.closest('details');
                        if (det) { det.open = true; }
                    }
                    if (rest.length || !e.errors) { toast(rest[0] || e.message, 'error'); }
                });
            });
            append(d.foot, [
                isNew ? h('button', { type: 'button', class: 'dq-btn', text: 'Back', onclick: showTypeStep }) : h('button', { type: 'button', class: 'dq-btn', text: 'Cancel', onclick: d.close }),
                save]);
            (type.requiresField && !draft.fieldPath ? picker.select : save).focus();
        }
    }

    // One control per option schema entry; writes straight into the options object.
    function optionControl(o, options, fields, onChange) {
        var value = options[o.name];
        var ctl;
        var name = 'options.' + o.name;
        var set = function (v) { options[o.name] = v; onChange(); };

        if (o.type === 'boolean') {
            var t = toggle(o.label, !!value);
            t.input.addEventListener('change', function () { set(t.input.checked); });
            var wrap = h('div', { class: 'dq-field', dataset: { field: name } }, t, o.help ? h('p', { class: 'dq-help', text: o.help }) : null, h('p', { class: 'dq-error', hidden: true }));
            wrap.setError = function (msg) { var e = wrap.querySelector('.dq-error'); e.textContent = msg || ''; e.hidden = !msg; wrap.classList.toggle('has-error', !!msg); };
            return wrap;
        }
        if (o.type === 'select') {
            var choices = o.choices.slice();
            if (!o.required || value === undefined || value === null || value === '') {
                choices.unshift({ value: '', label: o.required ? 'Choose…' : 'Any' });
            }
            ctl = select(choices, value === undefined || value === null ? '' : value);
            ctl.addEventListener('change', function () { set(ctl.value); });
        } else if (o.type === 'field') {
            var fp = fieldPicker(fields, value || '', { emptyLabel: 'Choose a field…' });
            ctl = fp.select;
            ctl.addEventListener('change', function () { set(ctl.value); });
            var row = field({ name: name, label: o.label, required: o.required, optional: !o.required, help: o.help }, ctl);
            if (fp.firstChild) { row.insertBefore(fp.firstChild, ctl); }
            return row;
        } else if (o.type === 'tags') {
            ctl = h('textarea', { class: 'dq-input', rows: 3, placeholder: o.placeholder || 'One value per line' });
            ctl.value = Array.isArray(value) ? value.join('\n') : (value || '');
            ctl.addEventListener('input', function () {
                set(ctl.value.split(/\n/).map(function (x) { return x.trim(); }).filter(Boolean));
            });
            return field({ name: name, label: o.label, required: o.required, optional: !o.required, help: (o.help ? o.help + ' ' : '') + 'One value per line.' }, ctl);
        } else if (o.type === 'textarea') {
            ctl = h('textarea', { class: 'dq-input dq-input--mono', rows: 3, placeholder: o.placeholder || '' });
            ctl.value = value === undefined || value === null ? '' : (typeof value === 'object' ? JSON.stringify(value) : String(value));
            ctl.addEventListener('input', function () { set(ctl.value); });
        } else if (o.type === 'number' || o.type === 'integer') {
            ctl = input({ type: 'number', step: o.type === 'integer' ? 1 : 'any', inputmode: o.type === 'integer' ? 'numeric' : 'decimal', class: 'dq-input dq-input--short', placeholder: o.placeholder || '', value: value === undefined || value === null ? '' : value });
            ctl.addEventListener('input', function () { set(ctl.value === '' ? null : Number(ctl.value)); });
        } else {
            ctl = input({ placeholder: o.placeholder || '', value: value === undefined || value === null ? '' : value, class: 'dq-input' + (o.name === 'pattern' ? ' dq-input--mono' : '') });
            ctl.addEventListener('input', function () { set(ctl.value); });
        }
        return field({ name: name, label: o.label, required: o.required, optional: !o.required, help: o.help }, ctl);
    }

    // Lets the editor run the unsaved rule against one real object.
    function ruleTester(profile, collect) {
        var q = input({ type: 'search', placeholder: 'Search by key, path or ID', 'aria-label': 'Find an object to test with', autocomplete: 'off' });
        var results = h('ul', { class: 'dq-picklist', role: 'listbox', 'aria-label': 'Objects', hidden: true });
        var chosen = null;
        var chosenLabel = h('span', { class: 'dq-muted', text: 'No object picked yet' });
        var run = h('button', { type: 'button', class: 'dq-btn', disabled: true }, icon('play'), 'Run test');
        var out = h('div', { class: 'dq-testresult', 'aria-live': 'polite' });

        var search = debounce(function () {
            api('GET', '/classes/' + encodeURIComponent(profile.classId) + '/objects', undefined, { q: q.value }).then(function (r) {
                clear(results);
                results.hidden = false;
                if (!r.items.length) {
                    results.appendChild(h('li', { class: 'dq-picklist__empty', text: 'No objects found.' }));
                    return;
                }
                r.items.forEach(function (o) {
                    results.appendChild(h('li', null, h('button', { type: 'button', role: 'option', class: 'dq-picklist__item', onclick: function () {
                        chosen = o;
                        chosenLabel.textContent = o.key + '  (#' + o.id + ')';
                        chosenLabel.className = '';
                        results.hidden = true;
                        run.disabled = false;
                        run.focus();
                    } }, h('strong', { text: o.key }), h('span', { class: 'dq-muted', text: ' #' + o.id + ' · ' + o.path }))));
                });
            }, function (e) { toast(e.message, 'error'); });
        }, 300);
        q.addEventListener('input', search);
        q.addEventListener('focus', function () { if (!results.childNodes.length) { search(); } });

        run.addEventListener('click', function () {
            if (!chosen) { return; }
            clear(out);
            withBusy(run, api('POST', '/profiles/' + profile.id + '/rules/test', { rule: collect(), objectId: chosen.id })).then(function (r) {
                out.appendChild(resultLine(r.result, true));
            }, function (e) {
                out.appendChild(h('div', { class: 'dq-alert dq-alert--danger' }, icon('alert'), h('div', { class: 'dq-alert__body' },
                    h('strong', { text: 'The test could not run' }),
                    h('p', { text: e.errors ? Object.keys(e.errors).map(function (k) { return e.errors[k]; }).join(' ') : e.message }))));
            });
        });

        return h('details', { class: 'dq-advanced dq-tester' },
            h('summary', null, 'Test on an object'),
            h('p', { class: 'dq-help', text: 'Runs the rule as it is now, without saving, against one object.' }),
            h('div', { class: 'dq-tester__row' }, h('div', { class: 'dq-tester__search' }, q, results), run),
            h('p', { class: 'dq-tester__chosen' }, 'Testing with: ', chosenLabel),
            out);
    }

    var STATUS = {
        passed: { label: 'Passes', cls: 'good', icon: 'check' },
        partial: { label: 'Partly passes', cls: 'warn', icon: 'info' },
        failed: { label: 'Fails', cls: 'bad', icon: 'x' },
        not_applicable: { label: 'Does not apply', cls: 'neutral', icon: 'info' },
        error: { label: 'Could not run', cls: 'bad', icon: 'alert' }
    };

    function resultLine(r, detailed) {
        var st = STATUS[r.status] || STATUS.error;
        var msgs = (r.failures || []).map(function (f) {
            return h('li', null, f.locale ? h('span', { class: 'dq-tag', text: String(f.locale).toUpperCase() }) : null, ' ', f.message || 'Does not meet the rule.');
        });
        var locales = r.localeRatios ? Object.keys(r.localeRatios) : [];
        return h('div', { class: 'dq-result dq-result--' + st.cls },
            h('div', { class: 'dq-result__head' },
                h('span', { class: 'dq-badge dq-badge--' + st.cls }, icon(st.icon), st.label),
                r.status === 'partial' || (detailed && r.status !== 'not_applicable') ? h('span', { class: 'dq-muted', text: Math.round(r.ratio * 100) + '% of this rule\'s weight earned' }) : null),
            msgs.length ? h('ul', { class: 'dq-result__msgs' }, msgs) : null,
            detailed && locales.length > 1 ? h('p', { class: 'dq-result__locales' }, locales.map(function (l) {
                var ok = r.localeRatios[l] >= 1;
                return h('span', { class: 'dq-tag ' + (ok ? 'dq-tag--good' : 'dq-tag--danger') }, icon(ok ? 'check' : 'x'), l.toUpperCase());
            })) : null);
    }

    /* ------------------------------------------------------------------ objects */

    var STATUS_FILTERS = [
        { value: '', label: 'All objects' },
        { value: 'failing', label: 'Below target' },
        { value: 'passing', label: 'Passing' },
        { value: 'blocked', label: 'Blocked from publishing' },
        { value: 'stale', label: 'Outdated scores' }
    ];

    function pageObjects(ctx) {
        return loadProfiles().then(function (profiles) {
            if (!profiles.length) {
                return noProfiles();
            }
            var profile = pickProfile(profiles, ctx.query.profile);
            rememberProfile(profile.id);
            return api('GET', '/profiles/' + profile.id).then(function (r) {
                return renderObjects(ctx, profiles, r.profile);
            });
        });
    }

    function renderObjects(ctx, profiles, profile) {
        var q = ctx.query;
        var state = {
            profile: profile.id, q: q.q || '', status: q.status === undefined ? '' : q.status, min: q.min || '', max: q.max || '',
            ruleId: q.ruleId || '', locale: q.locale || '', page: parseInt(q.page || '1', 10) || 1, sort: q.sort || 'score', dir: q.dir || 'asc'
        };
        var update = function (patch, keepPage) {
            Object.keys(patch).forEach(function (k) { state[k] = patch[k]; });
            if (!keepPage) { state.page = 1; }
            go('/objects', state);
        };

        var csv = h('a', { class: 'dq-btn', href: url('/api/profiles/' + profile.id + '/export.csv'), download: '' }, icon('download'), 'Download CSV');
        var head = pageHead('Objects', 'Find what to fix first. Select an object to see which rules fail and why.',
            [profilePicker(profiles, profile, function (id) { go('/objects', { profile: id }); }), csv]);

        var search = input({ type: 'search', value: state.q, placeholder: 'Key, path or ID', 'aria-label': 'Search objects' });
        search.addEventListener('input', debounce(function () { update({ q: search.value.trim() }); }, 450));
        var status = select(STATUS_FILTERS, state.status, { 'aria-label': 'Status' });
        status.addEventListener('change', function () { update({ status: status.value }); });
        var min = input({ type: 'number', min: 0, max: 100, value: state.min, placeholder: '0', class: 'dq-input dq-input--tiny', 'aria-label': 'Minimum score' });
        var max = input({ type: 'number', min: 0, max: 100, value: state.max, placeholder: '100', class: 'dq-input dq-input--tiny', 'aria-label': 'Maximum score' });
        var applyRange = debounce(function () { update({ min: min.value, max: max.value }); }, 600);
        min.addEventListener('input', applyRange);
        max.addEventListener('input', applyRange);
        var ruleSel = select([{ value: '', label: 'Any rule' }].concat(profile.rules.map(function (r) { return { value: r.id, label: r.name }; })), state.ruleId, { 'aria-label': 'Failing rule' });
        ruleSel.addEventListener('change', function () { update({ ruleId: ruleSel.value }); });
        var locales = profile.locales.length ? profile.locales : [];
        var localeSel = locales.length ? select([{ value: '', label: 'Overall' }].concat(locales.map(function (l) { return { value: l, label: l.toUpperCase() }; })), state.locale, { 'aria-label': 'Language' }) : null;
        if (localeSel) { localeSel.addEventListener('change', function () { update({ locale: localeSel.value }); }); }

        var hasFilters = state.q || state.status || state.min || state.max || state.ruleId || state.locale;
        var filters = h('form', { class: 'dq-filters', role: 'search', onsubmit: function (e) { e.preventDefault(); } },
            filterItem('Search', search, 'dq-filters__grow'),
            filterItem('Status', status),
            filterItem('Score', h('span', { class: 'dq-range' }, min, h('span', { 'aria-hidden': 'true', text: '–' }), max)),
            filterItem('Failing rule', ruleSel),
            localeSel ? filterItem('Language', localeSel) : null,
            hasFilters ? h('button', { type: 'button', class: 'dq-btn dq-btn--ghost dq-btn--sm', onclick: function () { go('/objects', { profile: profile.id, status: '' }); } }, icon('x'), 'Clear filters') : null);

        var results = h('div', { class: 'dq-card dq-card--flush' }, loading('Loading objects…'));

        api('GET', '/profiles/' + profile.id + '/objects', undefined, {
            q: state.q, status: state.status, min: state.min, max: state.max, ruleId: state.ruleId, locale: state.locale,
            page: state.page, limit: 50, sort: state.sort, dir: state.dir
        }).then(function (r) {
            if (!ctx.alive()) { return; }
            clear(results);
            var pages = Math.max(1, Math.ceil(r.total / r.limit));
            results.appendChild(h('div', { class: 'dq-tablebar' },
                h('h2', { class: 'dq-tablebar__title', text: plural(r.total, 'object') }),
                h('span', { class: 'dq-muted', text: state.locale ? 'Scores for ' + state.locale.toUpperCase() : 'Overall scores' })));
            if (!r.items.length) {
                results.appendChild(emptyState({ compact: true, icon: 'search', title: hasFilters ? 'No objects match these filters' : 'No scored objects yet',
                    text: hasFilters ? 'Try a wider score range or clear the filters.' : 'Objects get a score when they are saved or when you calculate scores for the profile.' }));
                return;
            }
            var sortHeader = function (key, label, cls) {
                var active = state.sort === key;
                var nextDir = active && state.dir === 'asc' ? 'desc' : 'asc';
                return h('th', { scope: 'col', class: cls || '', 'aria-sort': active ? (state.dir === 'asc' ? 'ascending' : 'descending') : 'none' },
                    h('button', { type: 'button', class: 'dq-sort' + (active ? ' is-active' : ''), onclick: function () { update({ sort: key, dir: nextDir }, true); } },
                        label, active ? icon(state.dir === 'asc' ? 'up' : 'down') : null));
            };
            var table = h('table', { class: 'dq-table' },
                h('thead', null, h('tr', null,
                    sortHeader('key', 'Object'),
                    sortHeader('score', 'Score', 'dq-col-score'),
                    sortHeader('failed', 'Failed rules', 'dq-num'),
                    h('th', { scope: 'col', text: 'Status' }),
                    sortHeader('calculated', 'Calculated'),
                    h('th', { scope: 'col' }, h('span', { class: 'dq-sr', text: 'Details' })))),
                h('tbody', null, r.items.map(function (o) {
                    return h('tr', null,
                        h('td', null, h('div', { class: 'dq-objcell' },
                            objectLink(o.id, o.key || ('#' + o.id)),
                            h('span', { class: 'dq-objcell__path', text: o.path + '  ·  #' + o.id }),
                            o.published ? null : h('span', { class: 'dq-tag', text: 'Unpublished' }))),
                        h('td', { class: 'dq-col-score' }, scoreCell(o.score, profile.passThreshold)),
                        h('td', { class: 'dq-num' }, String(o.failedRules),
                            o.blockingFailures ? h('span', { class: 'dq-tag dq-tag--danger', title: 'Blocking rules failing' }, icon('lock'), String(o.blockingFailures)) : null),
                        h('td', null, statusChips(o, profile.passThreshold)),
                        h('td', { class: 'dq-nowrap', title: fmtDateTime(o.calculatedAt) }, fmtDate(o.calculatedAt)),
                        h('td', { class: 'dq-col-actions' }, h('button', { type: 'button', class: 'dq-btn dq-btn--sm', onclick: function () { openObjectDrawer(o.id, profile.id); } }, 'Details')));
                })));
            results.appendChild(h('div', { class: 'dq-tablewrap' }, table));
            results.appendChild(h('nav', { class: 'dq-pager', 'aria-label': 'Pages' },
                h('button', { type: 'button', class: 'dq-btn dq-btn--sm', disabled: state.page <= 1, onclick: function () { update({ page: state.page - 1 }, true); } }, icon('back'), 'Previous'),
                h('span', { class: 'dq-pager__info', text: 'Page ' + state.page + ' of ' + pages }),
                h('button', { type: 'button', class: 'dq-btn dq-btn--sm', disabled: state.page >= pages, onclick: function () { update({ page: state.page + 1 }, true); } }, 'Next', icon('chevron'))));
        }).catch(function (e) {
            if (!ctx.alive()) { return; }
            clear(results);
            results.appendChild(errorBox(e, render));
        });

        if (q.open) {
            setTimeout(function () { openObjectDrawer(parseInt(q.open, 10), profile.id); }, 0);
        }
        return [head, filters, results];
    }

    function filterItem(label, control, cls) {
        var id = control.id || nextId('flt');
        if (control.tagName === 'INPUT' || control.tagName === 'SELECT') { control.id = id; }
        return h('div', { class: 'dq-filters__item' + (cls ? ' ' + cls : '') },
            h(control.tagName === 'INPUT' || control.tagName === 'SELECT' ? 'label' : 'span', { class: 'dq-filters__label', for: control.tagName === 'INPUT' || control.tagName === 'SELECT' ? id : null, text: label }),
            control);
    }

    function openObjectDrawer(objectId, profileId) {
        var d = drawer({ title: 'Object #' + objectId, subtitle: 'Live check against the current data' });
        d.el.classList.add('dq-drawer--wide');
        var body = d.body;
        var load = function (method) {
            clear(body);
            body.appendChild(loading('Checking the object…'));
            return api(method, '/objects/' + objectId + (method === 'POST' ? '/recalculate' : '/quality')).then(function (r) {
                d.title.textContent = r.object.key || ('Object #' + objectId);
                d.subtitle.textContent = r.object.path + ' · ' + (r.object.className || '') + ' · #' + r.object.id;
                clear(body);
                append(body, objectQualityView(r, { focusProfile: profileId }));
                return r;
            }, function (e) { clear(body); body.appendChild(errorBox(e, function () { load('GET'); })); throw e; });
        };
        var recalc = h('button', { type: 'button', class: 'dq-btn dq-btn--primary' }, icon('refresh'), 'Save new score');
        recalc.addEventListener('click', function () {
            withBusy(recalc, load('POST')).then(function () { toast('Score saved.'); }, function () {});
        });
        append(d.foot, [
            h('button', { type: 'button', class: 'dq-btn', onclick: function () { if (openInClassicAdmin(objectId)) { d.close(); } else { location.href = objectUrl(objectId); } } }, icon('external'), 'Open object'),
            h('span', { class: 'dq-spacer' }),
            h('button', { type: 'button', class: 'dq-btn', text: 'Close', onclick: d.close }),
            recalc]);
        load('GET').catch(function () {});
    }

    // Per-object view, used in the drawer and in the object editor tab.
    function objectQualityView(r, opts) {
        opts = opts || {};
        if (!r.profiles.length) {
            return emptyState({ compact: true, icon: 'list', title: 'No quality profile for this class',
                text: CAN_MANAGE ? 'Create a profile for the "' + (r.object.className || 'object') + '" class to start scoring these objects.' : 'Nobody has set up a quality profile for this class yet.',
                actions: CAN_MANAGE && !BOOT.embed ? h('a', { href: '#/profiles/new', class: 'dq-btn' }, 'Create profile') : null });
        }
        var stored = {};
        (r.stored || []).forEach(function (s) { stored[s.profileId] = s; });
        var list = r.profiles.slice().sort(function (a, b) { return (a.profileId === opts.focusProfile ? -1 : 0) - (b.profileId === opts.focusProfile ? -1 : 0); });

        return list.map(function (ev) {
            var issues = ev.results.filter(function (x) { return x.status === 'failed' || x.status === 'partial'; })
                .sort(function (a, b) { return (b.blocking - a.blocking) || (b.weight * (1 - b.ratio) - a.weight * (1 - a.ratio)); });
            var errors = ev.results.filter(function (x) { return x.status === 'error'; });
            var passed = ev.results.filter(function (x) { return x.status === 'passed'; });
            var na = ev.results.filter(function (x) { return x.status === 'not_applicable'; });
            var total = ev.totalWeight || 0;
            var saved = stored[ev.profileId];
            var locales = Object.keys(ev.localeScores || {});

            var section = h('section', { class: 'dq-objprofile', 'aria-label': ev.profileName },
                h('div', { class: 'dq-objprofile__head' },
                    scoreRing(ev.score, ev.passThreshold, 84),
                    h('div', { class: 'dq-objprofile__title' },
                        h('h3', { text: ev.profileName }),
                        h('p', null, ev.passed
                            ? h('span', { class: 'dq-badge dq-badge--good' }, icon('check'), 'Meets the target of ' + fmtScore(ev.passThreshold))
                            : (ev.score >= ev.passThreshold && ev.blockingFailures
                                // the score is high enough; what stops it from passing is a blocking rule
                                ? h('span', { class: 'dq-badge dq-badge--bad' }, icon('lock'), ev.blockingFailures === 1 ? 'A blocking rule fails' : ev.blockingFailures + ' blocking rules fail')
                                : h('span', { class: 'dq-badge dq-badge--bad' }, icon('x'), 'Below the target of ' + fmtScore(ev.passThreshold)))),
                        locales.length ? h('p', { class: 'dq-localescores' }, locales.map(function (l) {
                            var b = band(ev.localeScores[l], ev.passThreshold);
                            return h('span', { class: 'dq-tag dq-band--' + b.key, title: b.label }, l.toUpperCase() + ' ' + fmtScore(ev.localeScores[l]));
                        })) : null,
                        saved && Math.abs(saved.score - ev.score) >= 0.05
                            ? h('p', { class: 'dq-muted', text: 'Saved score: ' + fmtScore(saved.score) + (saved.stale ? ' (outdated)' : '') + '. It updates when the object is saved.' })
                            : null)));

            if (ev.publishBlockReason) {
                section.appendChild(h('div', { class: 'dq-alert dq-alert--warning' }, icon('lock'), h('div', { class: 'dq-alert__body' },
                    h('strong', { text: 'Publishing is blocked' }), h('p', { text: ev.publishBlockReason }))));
            }

            if (issues.length) {
                section.appendChild(h('h4', { class: 'dq-objprofile__sub', text: 'To fix (' + issues.length + ')' }));
                section.appendChild(h('ul', { class: 'dq-issues' }, issues.map(function (x) {
                    var gain = total ? x.weight * (1 - x.ratio) / total * 100 : 0;
                    var st = STATUS[x.status];
                    return h('li', { class: 'dq-issue dq-issue--' + st.cls },
                        h('span', { class: 'dq-issue__icon', 'aria-hidden': 'true' }, icon(st.icon)),
                        h('div', { class: 'dq-issue__body' },
                            h('div', { class: 'dq-issue__title' },
                                h('strong', { text: x.name }),
                                h('span', { class: 'dq-sr', text: ' (' + st.label + ')' }),
                                x.blocking ? h('span', { class: 'dq-tag dq-tag--danger' }, icon('lock'), 'Blocking') : null),
                            h('p', { class: 'dq-issue__meta', text: [x.fieldLabel, x.typeLabel].filter(Boolean).join(' · ') }),
                            x.failures && x.failures.length ? h('ul', { class: 'dq-issue__msgs' }, x.failures.map(function (f) {
                                return h('li', null, f.locale ? h('span', { class: 'dq-tag', text: String(f.locale).toUpperCase() }) : null, ' ', f.message || 'Does not meet the rule.');
                            })) : null),
                        h('span', { class: 'dq-issue__gain', title: 'Score points gained when fixed' }, '+' + fmtScore(gain)));
                })));
            } else {
                section.appendChild(h('div', { class: 'dq-alert dq-alert--success' }, icon('check'), h('div', { class: 'dq-alert__body' }, h('p', { text: 'Every rule that applies to this object passes.' }))));
            }

            if (errors.length) {
                section.appendChild(h('div', { class: 'dq-alert dq-alert--danger' }, icon('alert'), h('div', { class: 'dq-alert__body' },
                    h('strong', { text: plural(errors.length, 'rule') + ' could not run' }),
                    h('p', { text: errors.map(function (x) { return x.name; }).join(', ') + '. These are left out of the score. An administrator can find the reason in the server log.' }))));
            }
            if (passed.length) {
                section.appendChild(h('details', { class: 'dq-advanced' }, h('summary', null, 'Passing rules (' + passed.length + ')'),
                    h('ul', { class: 'dq-plainlist' }, passed.map(function (x) { return h('li', null, icon('check', 'dq-text-good'), ' ', x.name, h('span', { class: 'dq-muted', text: x.fieldLabel ? ' · ' + x.fieldLabel : '' })); }))));
            }
            if (na.length) {
                section.appendChild(h('details', { class: 'dq-advanced' }, h('summary', null, 'Not counted for this object (' + na.length + ')'),
                    h('p', { class: 'dq-help', text: 'These rules don\'t apply, for example because an optional field is empty or a brick is not used. They don\'t lower the score.' }),
                    h('ul', { class: 'dq-plainlist' }, na.map(function (x) { return h('li', null, x.name, h('span', { class: 'dq-muted', text: x.fieldLabel ? ' · ' + x.fieldLabel : '' })); }))));
            }
            return section;
        });
    }

    /* ------------------------------------------------------------------ object tab inside the object editor */

    function renderObjectMode() {
        clear(root);
        var main = h('main', { id: 'dq-main', class: 'dq-page dq-page--object', tabindex: '-1' });
        root.appendChild(main);
        var btn = h('button', { type: 'button', class: 'dq-btn dq-btn--primary' }, icon('refresh'), 'Check again');
        var content = h('div');
        var title = h('h1', { tabindex: '-1', text: 'Data quality' });
        append(main, [h('div', { class: 'dq-pagehead' }, h('div', { class: 'dq-pagehead__text' }, title, h('p', { class: 'dq-muted', text: 'Shows the data as last saved. Save the object, then check again to see your changes.' })), h('div', { class: 'dq-pagehead__actions' }, btn)), content]);

        function load(method) {
            clear(content);
            content.appendChild(loading('Checking the object…'));
            return api(method, '/objects/' + BOOT.objectId + (method === 'POST' ? '/recalculate' : '/quality')).then(function (r) {
                clear(content);
                append(content, objectQualityView(r, {}));
            }, function (e) {
                clear(content);
                content.appendChild(errorBox(e, function () { load('GET'); }));
                throw e;
            });
        }
        btn.addEventListener('click', function () { withBusy(btn, load('POST')).catch(function () {}); });
        window.addEventListener('message', function (e) {
            if (e.origin === location.origin && e.data && e.data.type === 'catlyn-dq-refresh') { load('GET').catch(function () {}); }
        });
        load('GET').catch(function () {});
    }

    /* ------------------------------------------------------------------ history */

    function pageHistory(ctx) {
        var page = parseInt(ctx.query.page || '1', 10) || 1;
        var profileId = ctx.query.profile || '';
        return Promise.all([loadProfiles(), api('GET', '/audit', undefined, { profile: profileId, page: page })]).then(function (res) {
            var profiles = res[0];
            var r = res[1];
            var names = {};
            profiles.forEach(function (p) { names[p.id] = p.name; });
            var sel = select([{ value: '', label: 'All profiles' }].concat(profiles.map(function (p) { return { value: p.id, label: p.name }; })), profileId, { 'aria-label': 'Profile' });
            sel.addEventListener('change', function () { go('/history', { profile: sel.value }); });
            var pages = Math.max(1, Math.ceil(r.total / 50));
            var ACTIONS = { create: ['Added', 'good'], update: ['Changed', 'neutral'], delete: ['Deleted', 'bad'], reorder: ['Reordered', 'neutral'], import: ['Imported', 'neutral'] };
            var body = r.items.length ? h('div', { class: 'dq-card dq-card--flush' },
                h('div', { class: 'dq-tablewrap' }, h('table', { class: 'dq-table' },
                    h('thead', null, h('tr', null, h('th', { scope: 'col', text: 'When' }), h('th', { scope: 'col', text: 'Who' }), h('th', { scope: 'col', text: 'Change' }), h('th', { scope: 'col', text: 'Profile' }))),
                    h('tbody', null, r.items.map(function (it) {
                        var a = ACTIONS[it.action] || [it.action, 'neutral'];
                        return h('tr', null,
                            h('td', { class: 'dq-nowrap', title: fmtDateTime(it.createdAt) }, fmtDate(it.createdAt)),
                            h('td', { text: it.user || 'System' }),
                            h('td', null, h('span', { class: 'dq-badge dq-badge--' + a[1], text: a[0] }), ' ', it.summary),
                            h('td', null, it.profileId && names[it.profileId] ? h('a', { href: '#/profiles/' + it.profileId, class: 'dq-link', text: names[it.profileId] }) : h('span', { class: 'dq-muted', text: it.profileId ? 'Deleted profile' : '–' })));
                    })))),
                h('nav', { class: 'dq-pager', 'aria-label': 'Pages' },
                    h('button', { type: 'button', class: 'dq-btn dq-btn--sm', disabled: page <= 1, onclick: function () { go('/history', { profile: profileId, page: page - 1 }); } }, icon('back'), 'Previous'),
                    h('span', { class: 'dq-pager__info', text: 'Page ' + page + ' of ' + pages }),
                    h('button', { type: 'button', class: 'dq-btn dq-btn--sm', disabled: page >= pages, onclick: function () { go('/history', { profile: profileId, page: page + 1 }); } }, 'Next', icon('chevron'))))
                : emptyState({ compact: true, icon: 'history', title: 'No changes yet', text: 'Every change to profiles and rules is listed here with who made it.' });
            return [pageHead('Change history', 'Who changed which profile or rule, and when.', h('div', { class: 'dq-picker' }, h('span', { class: 'dq-picker__label', 'aria-hidden': 'true', text: 'Show' }), sel)), body];
        });
    }

    /* ------------------------------------------------------------------ import & export */

    function pageTransfer() {
        return loadProfiles().then(function (profiles) {
            var boxes = profiles.map(function (p) { return checkbox(h('span', null, p.name, h('span', { class: 'dq-muted', text: ' · ' + (p.className || p.classId) + ' · ' + plural(p.ruleCount, 'rule') })), true, { value: p.id }); });
            var dl = h('a', { class: 'dq-btn', download: '' }, icon('download'), 'Download configuration');
            var syncDl = function () {
                var ids = boxes.filter(function (b) { return b.input.checked; }).map(function (b) { return b.input.value; });
                dl.href = url('/api/config/export', ids.length === boxes.length ? {} : { profiles: ids.join(',') });
                dl.classList.toggle('is-disabled', ids.length === 0);
                dl.setAttribute('aria-disabled', ids.length === 0 ? 'true' : 'false');
            };
            boxes.forEach(function (b) { b.input.addEventListener('change', syncDl); });
            dl.addEventListener('click', function (e) { if (dl.getAttribute('aria-disabled') === 'true') { e.preventDefault(); } });
            syncDl();

            var exportCard = card('Export', [
                h('p', { class: 'dq-help', text: 'Download profiles and rules as a JSON file, for example to move them from staging to production or keep them in version control. Scores are not included.' }),
                profiles.length ? h('fieldset', { class: 'dq-fieldset' }, h('legend', { class: 'dq-label', text: 'Profiles to export' }), h('div', { class: 'dq-checklist' }, boxes)) : h('p', { class: 'dq-muted', text: 'There are no profiles to export yet.' }),
                profiles.length ? h('div', { class: 'dq-inline-actions' }, dl) : null]);

            var importCard;
            if (!CAN_MANAGE) {
                importCard = card('Import', h('p', { class: 'dq-muted', text: 'Only users with the "Data Quality: manage rules" permission can import configuration.' }));
            } else {
                var fileInput = h('input', { type: 'file', accept: '.json,application/json', class: 'dq-file' });
                var fileRow = field({ name: 'file', label: 'Configuration file', help: 'A JSON file exported from Data Quality, in this system or another one.' }, fileInput);
                var preview = h('div');
                var go2 = h('button', { type: 'button', class: 'dq-btn dq-btn--primary', disabled: true }, icon('upload'), 'Import');
                var payload = null;
                fileInput.addEventListener('change', function () {
                    payload = null;
                    go2.disabled = true;
                    clear(preview);
                    fileRow.setError('');
                    var file = fileInput.files && fileInput.files[0];
                    if (!file) { return; }
                    if (file.size > 5 * 1024 * 1024) { fileRow.setError('The file is too large (5 MB at most).'); return; }
                    var reader = new FileReader();
                    reader.onload = function () {
                        try {
                            payload = JSON.parse(String(reader.result));
                        } catch (e) {
                            fileRow.setError('This file is not valid JSON. Export it again from the source system.');
                            return;
                        }
                        if (!payload || payload.format !== 'catlyn-data-quality/1' || !Array.isArray(payload.profiles)) {
                            payload = null;
                            fileRow.setError('This file is not a Data Quality export. Export it again from the source system.');
                            return;
                        }
                        var existing = {};
                        profiles.forEach(function (p) { existing[(p.className || '') + '|' + p.name.toLowerCase()] = true; });
                        preview.appendChild(h('div', { class: 'dq-preview' },
                            h('p', null, h('strong', { text: plural(payload.profiles.length, 'profile') }), ' in this file' + (payload.exportedAt ? ', exported ' + new Date(payload.exportedAt).toLocaleString() : '') + ':'),
                            h('ul', { class: 'dq-plainlist' }, payload.profiles.map(function (p) {
                                var replaces = existing[(p.className || '') + '|' + String(p.name || '').toLowerCase()];
                                return h('li', null, h('strong', { text: p.name || 'Unnamed' }), h('span', { class: 'dq-muted', text: ' · ' + (p.className || p.classId) + ' · ' + plural((p.rules || []).length, 'rule') }), ' ',
                                    replaces ? h('span', { class: 'dq-badge dq-badge--warn', text: 'Replaces existing rules' }) : h('span', { class: 'dq-badge dq-badge--good', text: 'New' }));
                            }))));
                        go2.disabled = false;
                    };
                    reader.readAsText(file);
                });
                go2.addEventListener('click', function () {
                    if (!payload) { return; }
                    confirmAction({ title: 'Import configuration?', text: 'Profiles with the same name and class are updated and their rules replaced by the rules in the file. Other profiles are added. Scores are marked outdated.', confirmLabel: 'Import' }).then(function (ok) {
                        if (!ok) { return; }
                        withBusy(go2, api('POST', '/config/import', payload)).then(function (r) {
                            toast('Imported: ' + r.created + ' new, ' + r.updated + ' updated.');
                            go('/profiles');
                        }, function (e) {
                            var msgs = e.errors ? Object.keys(e.errors).map(function (k) { return e.errors[k]; }) : [e.message];
                            clear(preview);
                            preview.appendChild(h('div', { class: 'dq-alert dq-alert--danger', role: 'alert' }, icon('alert'), h('div', { class: 'dq-alert__body' },
                                h('strong', { text: 'Nothing was imported' }), h('ul', null, msgs.map(function (m) { return h('li', { text: m }); })))));
                        });
                    });
                });
                importCard = card('Import', [fileRow, preview, h('div', { class: 'dq-inline-actions' }, go2)]);
            }
            return [pageHead('Import & export', 'Move profiles and rules between systems.'), h('div', { class: 'dq-grid dq-grid--2' }, exportCard, importCard)];
        });
    }

    /* ------------------------------------------------------------------ start */

    document.addEventListener('click', function (e) {
        root.querySelectorAll('details.dq-menu[open]').forEach(function (menu) { if (!menu.contains(e.target)) { menu.open = false; } });
    });
    if (BOOT.embed) {
        document.body.classList.add('dq--embed');
    }
    if (BOOT.mode === 'object') {
        renderObjectMode();
    } else {
        window.addEventListener('hashchange', render);
        render();
    }
}());
