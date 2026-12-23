/**
 * docs.luany.dev — Site behaviour
 *
 *  1. Appearance (system | light | dark)
 *  2. Navbar: scrolled state, mega menus, mobile drawer
 *  3. Docs: highlighting, code labels and PT/EN tabs, copy buttons, heading links,
 *     text size, reading mode, progress, resume, outline, sidebar, search
 *  4. Carousel (ecosystem) and stat slider
 *  5. GSAP: reveals, split headlines, hero stage, process line, tilt
 *
 * Everything degrades gracefully: without JS or with reduced motion,
 * content is fully visible and usable.
 */
(function () {
    'use strict';

    var root    = document.documentElement;
    var reduced = root.classList.contains('reduced-motion');
    var hasGsap = typeof window.gsap !== 'undefined';
    var script  = document.currentScript || document.querySelector('script[data-copy]');
    var T = { copy: (script && script.dataset.copy) || 'Copy', copied: (script && script.dataset.copied) || 'Copied' };

    function $(sel, ctx)  { return (ctx || document).querySelector(sel); }
    function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }

    // ── 1. Appearance ─────────────────────────────────────────────────────
    var media = window.matchMedia('(prefers-color-scheme: dark)');

    function applyTheme(pref) {
        var theme = pref === 'system' ? (media.matches ? 'dark' : 'light') : pref;
        root.setAttribute('data-theme', theme);
        root.setAttribute('data-theme-pref', pref);
        $$('[data-theme-set]').forEach(function (b) {
            b.setAttribute('aria-pressed', b.getAttribute('data-theme-set') === pref ? 'true' : 'false');
        });
        var light = $('#hl-light'), dark = $('#hl-dark');
        if (light) light.media = theme === 'dark' ? 'not all' : 'all';
        if (dark) dark.media = theme === 'dark' ? 'all' : 'not all';
    }
    function currentPref() { return root.getAttribute('data-theme-pref') || 'system'; }

    $$('[data-theme-set]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var pref = btn.getAttribute('data-theme-set');
            try { localStorage.setItem('luany-theme', pref); } catch (e) {}
            root.classList.add('theme-transition');
            applyTheme(pref);
            setTimeout(function () { root.classList.remove('theme-transition'); }, 400);
        });
    });
    if (media.addEventListener) media.addEventListener('change', function () { if (currentPref() === 'system') applyTheme('system'); });
    applyTheme(currentPref());

    // ── 2. Navbar ─────────────────────────────────────────────────────────
    var nav = $('#navbar');
    var setDrawer = function () {};
    if (nav) {
        var onScroll = function () { nav.classList.toggle('is-scrolled', window.scrollY > 12); };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();

        var triggers = $$('[data-menu-trigger]', nav);
        var backdrop = $('#navBackdrop');
        var closeTimer = 0;
        var closeAll = function () {
            triggers.forEach(function (t) {
                t.setAttribute('aria-expanded', 'false');
                var p = document.getElementById(t.getAttribute('aria-controls'));
                if (p) p.classList.remove('is-open');
            });
            nav.classList.remove('menu-open');
            if (backdrop) backdrop.classList.remove('is-open');
        };
        var open = function (t) {
            clearTimeout(closeTimer);
            if (t.getAttribute('aria-expanded') === 'true') return;
            closeAll();
            t.setAttribute('aria-expanded', 'true');
            var p = document.getElementById(t.getAttribute('aria-controls'));
            if (p) {
                p.classList.add('is-open');
                if (hasGsap && !reduced) {
                    gsap.fromTo($$('.mega-item', p), { y: 10, opacity: 0 }, { y: 0, opacity: 1, duration: .35, stagger: .02, ease: 'power3.out', overwrite: true });
                }
            }
            nav.classList.add('menu-open');
            if (backdrop) backdrop.classList.add('is-open');
        };
        var scheduleClose = function () { closeTimer = setTimeout(closeAll, 180); };

        triggers.forEach(function (t) {
            var panel = document.getElementById(t.getAttribute('aria-controls'));
            t.addEventListener('click', function () { t.getAttribute('aria-expanded') === 'true' ? closeAll() : open(t); });
            if (window.matchMedia('(hover: hover)').matches) {
                t.addEventListener('mouseenter', function () { open(t); });
                t.addEventListener('mouseleave', scheduleClose);
                if (panel) {
                    panel.addEventListener('mouseenter', function () { clearTimeout(closeTimer); });
                    panel.addEventListener('mouseleave', scheduleClose);
                }
            }
        });
        if (backdrop) backdrop.addEventListener('click', closeAll);

        var toggle = $('#navToggle');
        setDrawer = function (openIt) {
            nav.classList.toggle('drawer-open', openIt);
            document.body.style.overflow = openIt ? 'hidden' : '';
            if (toggle) toggle.setAttribute('aria-expanded', openIt ? 'true' : 'false');
        };
        if (toggle) toggle.addEventListener('click', function () { setDrawer(!nav.classList.contains('drawer-open')); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeAll(); setDrawer(false); } });
    }

    var isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
    $$('[data-shortcut]').forEach(function (k) { k.textContent = isMac ? '⌘ K' : 'Ctrl K'; });

    // ── 3. Docs ───────────────────────────────────────────────────────────
    var D = script ? script.dataset : {};
    T.linkCopied = D.linkCopied || 'Link copied';
    var LOCALE = D.locale || 'en';
    function stored(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function store(k, v) { try { if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) {} }

    if (window.hljs) {
        if (hljs.getLanguage('php-template')) hljs.registerAliases(['lte'], { languageName: 'php-template' });
        if (hljs.getLanguage('ini')) hljs.registerAliases(['env', 'dotenv'], { languageName: 'ini' });
        $$('.prose pre code').forEach(function (block) {
            if (/language-(plaintext|text)\b/.test(block.className)) return;   // plain text: never guessed
            hljs.highlightElement(block);
        });
    }

    function copy(text, el, done) {
        if (!navigator.clipboard) return;
        navigator.clipboard.writeText(text).then(function () {
            el.classList.add('is-copied');
            if (done) done(true);
            setTimeout(function () { el.classList.remove('is-copied'); if (done) done(false); }, 1600);
        });
    }
    function copyButton(target) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'copy-btn';
        btn.textContent = T.copy;
        btn.addEventListener('click', function () {
            var pre = typeof target === 'function' ? target() : target;
            copy(($('code', pre) || pre).innerText, btn, function (on) { btn.textContent = on ? T.copied : T.copy; });
        });
        return btn;
    }

    // Language label of a block: "PHP", "Bash", "LTE"… (none for plain text)
    var LANGS = { php: 'PHP', bash: 'Bash', sh: 'Shell', lte: 'LTE', html: 'HTML', env: '.env', dotenv: '.env', json: 'JSON',
                  nginx: 'Nginx', apache: 'Apache', yaml: 'YAML', js: 'JavaScript', javascript: 'JavaScript', sql: 'SQL' };
    function langOf(pre) {
        var m = /language-([\w-]+)/.exec(($('code', pre) || pre).className);
        return m ? (LANGS[m[1]] || '') : '';
    }
    function label(text) {
        var span = document.createElement('span');
        span.className = 'code-lang';
        span.textContent = text;
        return span;
    }

    // Plain blocks: label + copy button
    $$('.prose pre').forEach(function (pre) {
        if (pre.parentNode.hasAttribute('data-code-tabs')) return;
        var lang = langOf(pre);
        if (lang) pre.appendChild(label(lang));
        pre.appendChild(copyButton(pre));
    });

    // Português ⇄ English: one choice for every block on every page
    var groups = $$('[data-code-tabs]');
    var variant = stored('luany-code') || (LOCALE === 'pt' ? 'pt' : 'en');
    function showVariant(v) {
        variant = v;
        groups.forEach(function (g) {
            $$('pre', g).forEach(function (pre) { pre.hidden = pre.dataset.variant !== v; });
            $$('[role="tab"]', g).forEach(function (b) {
                var on = b.dataset.variant === v;
                b.setAttribute('aria-selected', on ? 'true' : 'false');
                b.tabIndex = on ? 0 : -1;
            });
        });
    }
    groups.forEach(function (g) {
        var bar = document.createElement('div');
        bar.className = 'code-tabs-bar';
        var list = document.createElement('div');
        list.setAttribute('role', 'tablist');
        list.setAttribute('aria-label', D.codeChoice || 'Language of the examples');
        [['pt', D.codePt || 'Português'], ['en', D.codeEn || 'English']].forEach(function (pair) {
            var b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('role', 'tab');
            b.dataset.variant = pair[0];
            b.textContent = pair[1];
            b.addEventListener('click', function () {
                // Keep the clicked bar where it is while every block changes height.
                var before = bar.getBoundingClientRect().top;
                showVariant(pair[0]);
                store('luany-code', pair[0]);
                window.scrollBy(0, bar.getBoundingClientRect().top - before);
            });
            b.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                    var other = $('[role="tab"]:not([aria-selected="true"])', list);
                    if (other) { other.click(); other.focus(); }
                }
            });
            list.appendChild(b);
        });
        bar.appendChild(list);
        var lang = langOf($('pre', g));
        if (lang) bar.appendChild(label(lang));
        bar.appendChild(copyButton(function () { return $('pre:not([hidden])', g); }));
        g.insertBefore(bar, g.firstChild);
    });
    if (groups.length) showVariant(variant);

    // Toast ("Link copied")
    var toastTimer;
    function toast(text) {
        var el = $('.toast') || document.body.appendChild(Object.assign(document.createElement('div'), { className: 'toast', role: 'status' }));
        el.textContent = text;
        el.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { el.classList.remove('is-visible'); }, 1800);
    }

    // Heading links: click copies the section's address
    $$('.prose .anchor').forEach(function (a) {
        a.removeAttribute('aria-hidden');
        a.setAttribute('aria-label', a.parentNode.textContent.replace(/^#/, '').trim());
        a.addEventListener('click', function () {
            var url = location.origin + location.pathname + a.getAttribute('href');
            if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { toast(T.linkCopied); });
        });
    });

    // Text size (−1 … +2) and reading mode, remembered. The buttons carry data-text-step: <html> holds
    // data-text-size, and a shared attribute would make <html> itself a "button" that every click triggers.
    var sizeBtns = $$('button[data-text-step]');
    function textSize() {
        var n = parseInt(root.getAttribute('data-text-size') || '0', 10);
        return isNaN(n) ? 0 : Math.max(-1, Math.min(2, n));
    }
    function syncSize() {
        var now = textSize();
        sizeBtns.forEach(function (btn) {
            var step = parseInt(btn.dataset.textStep, 10);
            btn.disabled = (step < 0 && now <= -1) || (step > 0 && now >= 2);
        });
    }
    sizeBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var next = Math.max(-1, Math.min(2, textSize() + parseInt(btn.dataset.textStep, 10)));
            if (next) root.setAttribute('data-text-size', String(next)); else root.removeAttribute('data-text-size');
            store('luany-text-size', next ? String(next) : null);
            syncSize();
        });
    });
    syncSize();
    var modeBtn = $('[data-reading-mode]');
    function syncMode() {
        if (!modeBtn) return;
        var on = root.classList.contains('reading-mode');
        modeBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        modeBtn.title = on ? modeBtn.dataset.labelOn : modeBtn.dataset.labelOff;
        modeBtn.setAttribute('aria-label', modeBtn.title);
    }
    if (modeBtn) {
        syncMode();
        modeBtn.addEventListener('click', function () {
            root.classList.toggle('reading-mode');
            store('luany-reading-mode', root.classList.contains('reading-mode') ? '1' : null);
            syncMode();
        });
    }

    // Sidebar sections that open and close; the closed ones are remembered (applied before paint in doc.lte)
    $$('[data-nav-group]').forEach(function (group) {
        group.addEventListener('toggle', function () {
            var closed = $$('[data-nav-group]').filter(function (d) { return !d.open; }).map(function (d) { return d.dataset.navGroup; });
            store('luany-nav-closed', closed.length ? JSON.stringify(closed) : null);
        });
    });

    // "On this page" bar on phones and tablets
    var tocMobile = $('[data-toc-mobile]');
    if (tocMobile) {
        $$('a', tocMobile).forEach(function (a) { a.addEventListener('click', function () { tocMobile.open = false; }); });
        document.addEventListener('click', function (e) { if (tocMobile.open && !tocMobile.contains(e.target)) tocMobile.open = false; });
    }

    // Print / PDF: always the light theme on paper
    var printBtn = $('[data-print]');
    if (printBtn) printBtn.addEventListener('click', function () { window.print(); });
    var prefBeforePrint = null;
    window.addEventListener('beforeprint', function () { prefBeforePrint = currentPref(); applyTheme('light'); });
    window.addEventListener('afterprint', function () { if (prefBeforePrint) applyTheme(prefBeforePrint); prefBeforePrint = null; });

    // The heading a link lands on is briefly highlighted
    function flashTarget() {
        var id = decodeURIComponent(location.hash.slice(1));
        var el = id && document.getElementById(id);
        if (!el || !el.closest('.prose')) return;
        el.classList.remove('is-target');
        void el.offsetWidth;   // restart the animation
        el.classList.add('is-target');
        setTimeout(function () { el.classList.remove("is-target"); }, 2300);
    }
    window.addEventListener('hashchange', flashTarget);
    if (location.hash) setTimeout(flashTarget, 150);

    // Keyboard shortcuts on doc pages
    var kbd = $('[data-kbd-help]');
    if (kbd) {
        var openKbd = function () { kbd.hidden = false; var x = $('.kbd-x', kbd); if (x) x.focus(); };
        var closeKbd = function () { kbd.hidden = true; };
        $$('[data-kbd-open]').forEach(function (b) { b.addEventListener('click', openKbd); });
        $$('[data-kbd-close]', kbd).forEach(function (b) { b.addEventListener('click', closeKbd); });
        document.addEventListener('keydown', function (e) {
            var tag = ((e.target || {}).tagName || '').toLowerCase();
            // AltGr (Ctrl+Alt on Windows) types [ and ] on Portuguese keyboards: it is not a modifier here.
            var altGr = e.getModifierState && e.getModifierState('AltGraph');
            if ((!altGr && (e.ctrlKey || e.metaKey || e.altKey)) || /input|textarea|select/.test(tag) || (e.target && e.target.isContentEditable)) return;
            var search = $('[data-search-modal]');
            if (search && !search.hidden) return;
            if (e.key === 'Escape') { closeKbd(); if (tocMobile) tocMobile.open = false; return; }
            if (e.key === '?') { e.preventDefault(); kbd.hidden ? openKbd() : closeKbd(); return; }
            if (!kbd.hidden) return;
            var go = function (sel) { var a = $(sel); if (a) window.location.href = a.getAttribute('href'); };
            var click = function (sel) { var b = $(sel); if (b && !b.disabled && b.offsetParent !== null) b.click(); };
            switch (e.key) {
                case '[': go('.pager .prev'); break;
                case ']': go('.pager .next'); break;
                case '-': case '_': click('button[data-text-step="-1"]'); break;
                case '+': case '=': click('button[data-text-step="1"]'); break;
                case 'r': case 'R': click('[data-reading-mode]'); break;
                default: return;
            }
            e.preventDefault();
        });
    }

    // ── Study: pages read, learning paths, glossary filter, release filter ──
    // Everything stays in this browser (localStorage); nothing is sent anywhere.
    function foldText(v) {
        return String(v).toLowerCase().split('').map(function (c) { return c.normalize('NFD').replace(/[\u0300-\u036f]/g, '') || c; }).join('');
    }
    var docSlug = (($('[data-doc]') || { dataset: {} }).dataset.doc || '').split('/')[1] || null;
    function readSet() {
        try { var o = JSON.parse(stored('luany-read') || '{}'); return o && typeof o === 'object' && !Array.isArray(o) ? o : {}; } catch (e) { return {}; }
    }
    function setRead(slug, on) {
        var o = readSet();
        if (on) o[slug] = Date.now(); else delete o[slug];
        store('luany-read', Object.keys(o).length ? JSON.stringify(o) : null);
        paintRead();
    }
    function paintRead() {
        var o = readSet();
        $$('a[data-slug]').forEach(function (a) { a.classList.toggle('is-read', !!o[a.dataset.slug]); });
        var state = $('[data-read-state]');
        if (state && docSlug) {
            var on = !!o[docSlug];
            state.classList.toggle('is-read', on);
            $('[data-read-toggle]', state).textContent = on ? state.dataset.labelUnread : state.dataset.labelRead;
        }
        $$('[data-path]').forEach(function (card) {
            var links = $$('.path-steps a[data-slug]', card);
            var read = links.filter(function (a) { return o[a.dataset.slug]; }).length;
            var firstUnread = links.filter(function (a) { return !o[a.dataset.slug]; })[0];
            var bar = $('[data-path-bar]', card), text = $('[data-path-progress]', card), go = $('[data-path-go]', card);
            if (bar) bar.style.width = (links.length ? read / links.length * 100 : 0) + '%';
            if (text) text.textContent = read ? text.dataset.template.replace(':read', read).replace(':total', links.length) : '';
            card.classList.toggle('is-done', links.length > 0 && read === links.length);
            if (go) {
                var label = $('[data-path-go-label]', go);
                if (!read) label.textContent = go.dataset.labelStart;
                else if (firstUnread) { label.textContent = go.dataset.labelContinue; go.href = firstUnread.getAttribute('href'); }
                else label.textContent = go.dataset.labelReview;
            }
        });
    }
    // A page counts as read once its end is reached after a real visit (not a fly-by).
    var openedAt = Date.now(), manualRead = false;
    function maybeMarkRead(p) {
        if (!docSlug || manualRead || p < 0.92 || Date.now() - openedAt < 12000 || readSet()[docSlug]) return;
        setRead(docSlug, true);
    }
    var readToggle = $('[data-read-toggle]');
    if (readToggle && docSlug) readToggle.addEventListener('click', function () { manualRead = true; setRead(docSlug, !readSet()[docSlug]); });

    // Learning path: ?path=<id> (links from the paths page) makes that path the active one
    var pathCards = $$('[data-path-step]');
    if (pathCards.length) {
        var wanted = new URLSearchParams(location.search).get('path');
        if (wanted && pathCards.some(function (c) { return c.dataset.pathStep === wanted; })) store('luany-path', wanted);
        if (wanted !== null && window.history.replaceState) {
            window.history.replaceState(null, '', location.pathname + location.hash);   // keep the address clean
        }
        var active = stored('luany-path');
        pathCards.forEach(function (c) { c.hidden = c.dataset.pathStep !== active; });
        $$('[data-path-leave]').forEach(function (b) {
            b.addEventListener('click', function () { store('luany-path', null); pathCards.forEach(function (c) { c.hidden = true; }); });
        });
    }
    paintRead();
    window.addEventListener('storage', function (e) { if (e.key === 'luany-read') paintRead(); });   // other tabs

    // Glossary: filter as you type (accents and case ignored)
    var gFilter = $('[data-glossary-filter]');
    if (gFilter) {
        var gRows = $$('tr[data-term]').map(function (tr) { return { tr: tr, hay: foldText(tr.dataset.term) }; });
        var gCount = $('[data-glossary-count]'), gEmpty = $('[data-glossary-empty]');
        var applyGlossary = function () {
            var q = foldText(gFilter.value.trim()), shown = 0;
            gRows.forEach(function (r) { var on = !q || r.hay.indexOf(q) !== -1; r.tr.hidden = !on; if (on) shown++; });
            $$('[data-glossary-group]').forEach(function (g) {
                var any = $$('tr[data-term]', g).some(function (tr) { return !tr.hidden; });
                g.hidden = !any;
                var chip = $('[data-glossary-chip="' + g.id + '"]');
                if (chip) chip.hidden = !any;
            });
            if (gCount) gCount.textContent = gCount.dataset.template.replace(':n', shown);
            if (gEmpty) { gEmpty.hidden = shown > 0; $('[data-glossary-query]', gEmpty).textContent = gFilter.value.trim(); }
        };
        gFilter.addEventListener('input', applyGlossary);
        if (gFilter.value) applyGlossary();
    }

    // What's new: filter by package
    var rButtons = $$('[data-release-filter]');
    rButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var repo = btn.dataset.releaseFilter;
            rButtons.forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
            $$('[data-release]').forEach(function (r) { r.hidden = repo !== '' && r.dataset.release !== repo; });
            $$('[data-release-month]').forEach(function (m) { m.hidden = !$$('[data-release]', m).some(function (r) { return !r.hidden; }); });
        });
    });

    // Reading progress and "continue where you left off"
    var article = $('.prose'), bar = $('[data-reading-progress]'), docEl = $('[data-doc]');
    if (article && docEl) {
        var key = 'luany-pos:' + docEl.dataset.doc;
        var headings = $$('.prose h2[id], .prose h3[id]');
        var saveTimer;
        function progress() {
            var r = article.getBoundingClientRect();
            var total = r.height - window.innerHeight * 0.6;
            return Math.max(0, Math.min(1, total > 0 ? -r.top / total : 1));
        }
        function current() {
            var id = null;
            headings.forEach(function (h) { if (h.getBoundingClientRect().top < window.innerHeight * 0.3) id = h.id; });
            return id;
        }
        function onScroll() {
            var p = progress();
            if (bar) bar.style.transform = 'scaleX(' + p.toFixed(4) + ')';
            setTocCurrent(current());
            maybeMarkRead(p);
            clearTimeout(saveTimer);
            saveTimer = setTimeout(function () {
                var id = current();
                if (p > 0.97 || !id) store(key, null);       // finished, or back at the top
                else store(key, id);
            }, 400);
        }
        window.addEventListener('scroll', function () { window.requestAnimationFrame(onScroll); }, { passive: true });
        onScroll();
        setTimeout(function () { maybeMarkRead(progress()); }, 12500);   // short page already at its end

        var saved = stored(key), resume = $('[data-resume]');
        var target = saved && !location.hash ? document.getElementById(saved) : null;
        if (resume && target && headings.indexOf(target) > 0) {
            $('[data-resume-title]', resume).textContent = target.textContent.replace(/^#/, '').trim();
            var link = $('[data-resume-link]', resume);
            link.href = '#' + saved;
            link.addEventListener('click', function () { resume.hidden = true; });
            $('[data-resume-dismiss]', resume).addEventListener('click', function () { resume.hidden = true; store(key, null); });
            resume.hidden = false;
        }
    }

    $$('[data-copy-text]').forEach(function (btn) { btn.addEventListener('click', function () { copy(btn.dataset.copyText, btn); }); });

    var sidebar = $('[data-sidebar]');
    $$('[data-toggle-sidebar]').forEach(function (btn) {
        btn.addEventListener('click', function () { if (sidebar) sidebar.classList.toggle('open'); });
    });

    // The phone bar shows the heading being read (empty above the first one: the bar then shows its label)
    function setTocCurrent(id) {
        if (!tocMobile) return;
        var label = $('[data-toc-current]', tocMobile), text = '';
        $$('a', tocMobile).forEach(function (a) {
            var on = id !== null && decodeURIComponent(a.getAttribute('href').slice(1)) === id;
            a.classList.toggle('current', on);
            if (on) text = a.textContent;
        });
        if (label && label.textContent !== text) label.textContent = text;
    }
    var outline = $$('.outline a');
    if (outline.length && 'IntersectionObserver' in window) {
        var map = {};
        outline.forEach(function (a) { map[decodeURIComponent(a.getAttribute('href').slice(1))] = a; });
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting && map[entry.target.id]) {
                    outline.forEach(function (a) { a.classList.remove('current'); });
                    map[entry.target.id].classList.add('current');
                }
            });
        }, { rootMargin: '0px 0px -70% 0px' });
        Object.keys(map).forEach(function (id) { var el = document.getElementById(id); if (el) io.observe(el); });
    }

    (function search() {
        var modal = $('[data-search-modal]');
        if (!modal) return;
        var input = $('[data-search-input]', modal), list = $('[data-search-results]', modal);
        var locale = modal.dataset.locale || 'en';
        var index = null, selected = 0;

        function load() {
            if (index) return Promise.resolve(index);
            return fetch('/' + locale + '/search.json').then(function (r) { return r.json(); }).then(function (data) {
                index = data.map(function (e) { e.hay = fold(e.title + ' ' + e.page + ' ' + e.text); e.t = fold(e.title); return e; });
                return index;
            });
        }
        function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        // Accents and case do not matter: "validacao" finds "Validação". Folding keeps one character per
        // character (NFC text), so positions in the folded string are positions in the original.
        function fold(s) {
            return String(s).toLowerCase().split('').map(function (c) { return c.normalize('NFD').replace(/[\u0300-\u036f]/g, '') || c; }).join('');
        }
        function mark(text, terms) {
            var folded = fold(text), hit = new Array(text.length + 1).join('0').split('');
            terms.forEach(function (t) {
                if (t.length < 2) return;
                for (var i = folded.indexOf(t); i !== -1; i = folded.indexOf(t, i + t.length)) {
                    for (var j = i; j < i + t.length; j++) hit[j] = '1';
                }
            });
            var out = '', open = false;
            for (var k = 0; k < text.length; k++) {
                if (hit[k] === '1' && !open) { out += '<mark>'; open = true; }
                if (hit[k] !== '1' && open) { out += '</mark>'; open = false; }
                out += esc(text[k]);
            }
            return out + (open ? '</mark>' : '');
        }
        function snippet(text, term) {
            var i = fold(text).indexOf(term);
            if (i < 0) return text.slice(0, 110);
            var start = Math.max(0, i - 40);
            return (start > 0 ? '…' : '') + text.slice(start, start + 120);
        }
        function render() {
            var q = fold(input.value.trim());
            if (!q) { list.innerHTML = ''; return; }
            var terms = q.split(/\s+/);
            var results = index.filter(function (e) { return terms.every(function (t) { return e.hay.indexOf(t) !== -1; }); })
                .map(function (e) { return { e: e, s: (e.t.indexOf(q) === 0 ? 10 : 0) + (e.t.indexOf(q) !== -1 ? 5 : 0) + (e.title === e.page ? 2 : 0) }; })
                .sort(function (a, b) { return b.s - a.s; }).slice(0, 12).map(function (x) { return x.e; });
            selected = 0;
            list.innerHTML = results.length ? results.map(function (e, i) {
                return '<li><a href="' + e.url + '"' + (i === 0 ? ' class="selected"' : '') + '><small>' + esc(e.section + ' › ' + e.page) + '</small>'
                    + mark(e.title, terms) + (e.text ? '<span>' + mark(snippet(e.text, terms[0]), terms) + '</span>' : '') + '</a></li>';
            }).join('') : '<li class="empty">' + esc(modal.dataset.empty || 'No results for') + ' “' + esc(input.value.trim()) + '”</li>';
        }
        function open() { setDrawer(false); modal.hidden = false; input.value = ''; list.innerHTML = ''; input.focus(); load(); }
        function close() { modal.hidden = true; }

        $$('[data-open-search]').forEach(function (b) { b.addEventListener('click', open); });
        $$('[data-close-search]', modal).forEach(function (b) { b.addEventListener('click', close); });
        input.addEventListener('input', function () { load().then(render); });
        input.addEventListener('keydown', function (e) {
            var items = $$('a', list);
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!items.length) return;
                items[selected].classList.remove('selected');
                selected = (selected + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length;
                items[selected].classList.add('selected');
                items[selected].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter' && items[selected]) {
                window.location.href = items[selected].getAttribute('href');
            }
        });
        document.addEventListener('keydown', function (e) {
            var typing = /input|textarea|select/i.test((e.target || {}).tagName || '');
            if (e.key === '/' && !typing) { e.preventDefault(); open(); }
            else if ((e.key === 'k' || e.key === 'K') && (e.ctrlKey || e.metaKey)) { e.preventDefault(); modal.hidden ? open() : close(); }
            else if (e.key === 'Escape' && !modal.hidden) { close(); }
        });
    }());

    // ── 4a. Ecosystem carousel (works without GSAP) ───────────────────────
    $$('[data-carousel]').forEach(function (wrap) {
        var track = $('[data-carousel-track]', wrap), prev = $('[data-carousel-prev]', wrap), next = $('[data-carousel-next]', wrap), count = $('[data-carousel-count]', wrap);
        if (!track) return;
        var cards = $$('[data-carousel-card]', track);
        var stepSize = function () { return cards[0] ? cards[0].getBoundingClientRect().width + 24 : 300; };
        var update = function () {
            var i = Math.round(track.scrollLeft / stepSize());
            if (count) count.textContent = String(Math.min(i + 1, cards.length)).padStart(2, '0');
            if (prev) prev.disabled = track.scrollLeft <= 4;
            if (next) next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
        };
        if (prev) prev.addEventListener('click', function () { track.scrollBy({ left: -stepSize(), behavior: 'smooth' }); });
        if (next) next.addEventListener('click', function () { track.scrollBy({ left: stepSize(), behavior: 'smooth' }); });
        track.addEventListener('scroll', function () { window.requestAnimationFrame(update); }, { passive: true });
        update();
    });

    // ── 4b. Stat slider ───────────────────────────────────────────────────
    function format(n) { return Math.round(n).toLocaleString('pt-PT').replace(/ | |\./g, ' '); }
    function countUp(el, duration) {
        var target = parseFloat(el.getAttribute('data-count')) || 0;
        if (!hasGsap || reduced) { el.textContent = format(target); return; }
        var o = { v: 0 };
        gsap.to(o, { v: target, duration: duration || 1.6, ease: 'power2.out', onUpdate: function () { el.textContent = format(o.v); } });
    }
    $$('[data-slider]').forEach(function (slider) {
        var slides = $$('[data-slide]', slider), dots = $$('[data-slide-dot]', slider), label = $('[data-slide-count]', slider);
        var index = 0, timer = 0;
        if (slides.length < 2) return;
        var show = function (i, animate) {
            var from = slides[index];
            index = (i + slides.length) % slides.length;
            var to = slides[index];
            slides.forEach(function (s) { s.setAttribute('aria-hidden', s === to ? 'false' : 'true'); });
            dots.forEach(function (d, k) { d.classList.toggle('is-active', k === index); });
            if (label) label.textContent = String(index + 1).padStart(2, '0');
            if (hasGsap && !reduced && animate && from !== to) {
                gsap.to(from, { autoAlpha: 0, y: -24, duration: .45, ease: 'power2.in' });
                gsap.fromTo(to, { autoAlpha: 0, y: 30 }, { autoAlpha: 1, y: 0, duration: .7, delay: .35, ease: 'power3.out' });
                var num = $('[data-count]', to);
                if (num) countUp(num, 1.1);
            } else {
                slides.forEach(function (s) { s.style.opacity = s === to ? 1 : 0; s.style.visibility = s === to ? 'visible' : 'hidden'; });
            }
        };
        var restart = function () { clearInterval(timer); if (!reduced) timer = setInterval(function () { show(index + 1, true); }, 5500); };
        $$('[data-slide-prev]', slider).forEach(function (b) { b.addEventListener('click', function () { show(index - 1, true); restart(); }); });
        $$('[data-slide-next]', slider).forEach(function (b) { b.addEventListener('click', function () { show(index + 1, true); restart(); }); });
        dots.forEach(function (d, k) { d.addEventListener('click', function () { show(k, true); restart(); }); });
        show(0, false);
        restart();
        if (hasGsap && !reduced && window.ScrollTrigger) {
            ScrollTrigger.create({ trigger: slider, start: 'top 80%', once: true, onEnter: function () { var n = $('[data-count]', slides[index]); if (n) countUp(n, 1.4); } });
        }
    });

    // ── 5. GSAP ───────────────────────────────────────────────────────────
    if (!hasGsap || reduced) {
        $$('[data-reveal]').forEach(function (el) { el.style.opacity = 1; });
        $$('[data-split]').forEach(function (el) { el.style.visibility = 'visible'; });
        return;
    }

    gsap.registerPlugin(ScrollTrigger);
    if (window.SplitText) gsap.registerPlugin(SplitText);

    var fontsReady = (document.fonts && document.fonts.ready) ? document.fonts.ready : Promise.resolve();
    fontsReady.then(function () {
        $$('[data-split]').forEach(function (el) {
            if (!window.SplitText) { el.style.visibility = 'visible'; return; }
            var split = SplitText.create(el, { type: 'lines,words', mask: 'lines', linesClass: 'split-line', wordsClass: 'split-word' });
            el.classList.add('is-split');
            el.style.visibility = 'visible';
            var tl = gsap.from(split.words, { yPercent: 115, duration: 1.05, stagger: .045, ease: 'expo.out', paused: el.hasAttribute('data-split-scroll') });
            if (el.hasAttribute('data-split-scroll')) {
                ScrollTrigger.create({ trigger: el, start: 'top 85%', once: true, onEnter: function () { tl.play(); } });
            }
        });
    });

    gsap.set('[data-reveal]', { y: 36 });
    ScrollTrigger.batch('[data-reveal]', {
        start: 'top 88%', once: true,
        onEnter: function (els) { gsap.to(els, { opacity: 1, y: 0, duration: .9, stagger: .09, ease: 'power3.out', overwrite: true }); }
    });

    // Hero stage: entrance, idle float and pointer parallax
    var stage = $('[data-hero-stage]');
    if (stage) {
        var layers = $$('[data-depth]', stage).filter(function (l) { return !l.classList.contains('mk-toast'); });
        gsap.from(layers, { y: 80, opacity: 0, rotateX: 12, duration: 1.4, stagger: .14, ease: 'expo.out', delay: .25 });
        layers.forEach(function (layer, i) {
            gsap.to(layer, { y: '+=' + (8 + i * 3), duration: 3 + i * .7, ease: 'sine.inOut', yoyo: true, repeat: -1, delay: 1.6 });
        });
        if (window.matchMedia('(hover: hover)').matches) {
            var qx = layers.map(function (l) { return gsap.quickTo(l, 'x', { duration: .9, ease: 'power3' }); });
            var qr = layers.map(function (l) { return gsap.quickTo(l, 'rotationY', { duration: .9, ease: 'power3' }); });
            stage.closest('section').addEventListener('pointermove', function (e) {
                var nx = e.clientX / window.innerWidth - .5;
                layers.forEach(function (l, i) {
                    var d = parseFloat(l.getAttribute('data-depth')) || 1;
                    qx[i](nx * 30 * d);
                    qr[i](nx * 6 * d);
                });
            });
        }
        var toast = $('.mk-toast', stage);
        if (toast) {
            gsap.timeline({ repeat: -1, repeatDelay: 2.5, delay: 3 })
                .fromTo(toast, { y: -16, opacity: 0, scale: .96 }, { y: 0, opacity: 1, scale: 1, duration: .6, ease: 'back.out(1.6)' })
                .to(toast, { y: -10, opacity: 0, duration: .4, ease: 'power2.in' }, '+=3');
        }
    }

    gsap.from('[data-hero-fade]', { y: 24, opacity: 0, duration: 1, stagger: .12, ease: 'power3.out', delay: .5 });

    // Process: the line draws with scroll, steps light up as it passes
    $$('[data-process]').forEach(function (proc) {
        var line = $('[data-process-line]', proc), steps = $$('[data-process-step]', proc);
        var tl = gsap.timeline({ scrollTrigger: { trigger: proc, start: 'top 75%', end: 'bottom 55%', scrub: .6 } });
        if (line) tl.fromTo(line, { scaleX: 0 }, { scaleX: 1, ease: 'none', duration: steps.length }, 0);
        steps.forEach(function (s, i) {
            tl.call(function () { s.classList.toggle('is-active', tl.scrollTrigger.direction > 0 || tl.progress() * steps.length > i); }, null, i + .01);
            tl.fromTo(s, { opacity: .35 }, { opacity: 1, duration: .5 }, i);
        });
    });

    // Product visuals: subtle tilt on scroll
    $$('[data-tilt]').forEach(function (el) {
        gsap.fromTo(el, { rotateX: 10, y: 40 }, { rotateX: 0, y: 0, ease: 'none', scrollTrigger: { trigger: el, start: 'top bottom', end: 'center center', scrub: true } });
    });

    window.addEventListener('load', function () { ScrollTrigger.refresh(); });
}());
