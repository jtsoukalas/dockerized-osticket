/*
 * staff-ui.js - behaviour of the new staff panel look.
 *
 * Loaded once (footer.inc.php). The page header, left rail, top bar and the ticket list are all
 * re-drawn by PJAX, so this file does two things:
 *   1. binds every click/submit handler ONCE, on the document (no "already bound" flags needed), and
 *   2. repaints the parts of the page that need it in init(), on page load and after every PJAX load.
 * The templates only print markup (with data-* attributes for the texts that need translating).
 *
 * The saved choices (theme, sidebar, density, split) are applied before the first paint by the
 * small script in header.inc.php; this file only changes them and stores the new choice.
 */
(function ($) {
    'use strict';

    var root = document.documentElement;
    var SPLIT_MIN_WIDTH = 1281;           // split view needs a wide screen
    var PHONE = '(max-width: 760px)';

    function save(key, value) { try { localStorage.setItem(key, value); } catch (e) {} }
    function attr(name) { return root.getAttribute(name); }
    function isPhone() { return !!(window.matchMedia && window.matchMedia(PHONE).matches); }
    function setLabel(el, text) { el.title = text; el.setAttribute('aria-label', text); }
    function setPressed(el, on) { el.classList.toggle('on', on); el.setAttribute('aria-pressed', on ? 'true' : 'false'); }


    /* ---- left rail / sidebar ------------------------------------------------------------ */

    function rail() { return document.getElementById('nav'); }
    function railState() { return attr('data-rail') === 'narrow' ? 'narrow' : 'wide'; }
    function railItems(name) {
        return [].filter.call(rail().querySelectorAll('li[data-for]'), function (li) {
            return li.getAttribute('data-for') === name;
        });
    }

    // How well a menu entry matches this page: -1 when it is another file or names a different
    // parameter value, else the number of parameters it names that are the same (more = better).
    function matchScore(li, here, query) {
        var u = new URL(li.querySelector('a').href, location.href), score = 0, ok = true;
        if (u.pathname.split('/').pop() !== here) return -1;
        u.searchParams.forEach(function (v, k) { if (query.get(k) === v) score++; else ok = false; });
        return ok ? score : -1;
    }

    // phones: swap the tab strip for the sub-menu of one section (name), or back (null)
    function setSub(name) {
        var r = rail();
        [].forEach.call(r.querySelectorAll('li[data-for]'), function (li) { li.classList.remove('on'); });
        r.classList.remove('sub-mode');
        try { name ? sessionStorage.setItem('st-rail-sub', name) : sessionStorage.removeItem('st-rail-sub'); } catch (e) {}
        if (!name || !railItems(name).length) return;
        railItems(name).forEach(function (li) { li.classList.add('on'); });
        r.classList.add('sub-mode');

        var here = location.pathname.split('/').pop(), query = new URLSearchParams(location.search), hit = null, best = -1;
        railItems(name).forEach(function (li) {
            if (li.classList.contains('server')) hit = li;                 // the server already marked one
            if (hit && hit.classList.contains('server')) return;
            if (!li.classList.contains('rail-sub')) return;
            var s = matchScore(li, here, query);
            if (s > best) { best = s; hit = li; }
        });
        railItems(name).forEach(function (li) { li.classList.remove('current'); });
        if (hit) {
            hit.classList.add('current');
            if (r.scrollWidth > r.clientWidth) r.scrollLeft = hit.offsetLeft - (r.clientWidth - hit.offsetWidth) / 2;
        }
    }

    // the link of the open section that matches this page; keep the server's choice when none does
    function markCurrentLink() {
        var subs = [].slice.call(rail().querySelectorAll('li.rail-sub.act'));
        var here = location.pathname.split('/').pop(), query = new URLSearchParams(location.search), hit = null, best = -1;
        subs.forEach(function (li) {
            var s = matchScore(li, here, query);
            if (s > best) { best = s; hit = li; }
        });
        if (hit) { subs.forEach(function (li) { li.classList.remove('current'); }); hit.classList.add('current'); }
    }

    function paintRailToggle() {
        var b = rail().querySelector('[data-rail-toggle]');
        if (!b) return;
        var narrow = railState() === 'narrow';
        var text = b.getAttribute(narrow ? 'data-l-expand' : 'data-l-collapse');
        setLabel(b, text);
        b.querySelector('span').textContent = text;
        b.querySelector('i').className = narrow ? 'icon-chevron-right' : 'icon-chevron-left';
    }

    function initRail() {
        if (!rail()) return;
        markCurrentLink();
        try {
            var saved = sessionStorage.getItem('st-rail-sub'), act = rail().querySelector('li.active[data-tab]');
            if (!isPhone() && railState() === 'wide') { if (saved) sessionStorage.removeItem('st-rail-sub'); }
            else if (saved && act && act.getAttribute('data-tab') === saved) setSub(saved);
            else if (saved) setSub(null);
        } catch (e) {}
        paintRailToggle();
        // phones: the tab row scrolls sideways, bring the current tab into view
        var cur = rail().querySelector(':scope > li.active'), row = cur && cur.parentNode;
        if (row && row.scrollWidth > row.clientWidth) row.scrollLeft = cur.offsetLeft - (row.clientWidth - cur.offsetWidth) / 2;
    }

    function bindRail() {
        // capture phase: runs before the PJAX link handler, so a tab click can open the sub-menu instead
        document.addEventListener('click', function (e) {
            if (!rail()) return;
            if (e.target.closest('[data-rail-toggle]')) {
                var next = railState() === 'narrow' ? 'wide' : 'narrow';
                root.setAttribute('data-rail', next);
                if (next === 'wide') setSub(null);
                save('st-rail', next);
                paintRailToggle();
                return;
            }
            if (e.target.closest('[data-rail-back]')) { e.preventDefault(); setSub(null); return; }

            var tab = e.target.closest('#nav > li[data-tab] > a');
            if (!tab) return;
            // wide sidebar on a desktop: the section's links already show under it, a click just goes there
            if (railState() === 'wide' && !isPhone()) return;
            var name = tab.parentNode.getAttribute('data-tab');
            var first = document.querySelector('#nav li.rail-sub[data-for="' + name + '"] > a');
            if (!first) return;
            e.preventDefault(); e.stopPropagation();
            var home = new URL(tab.href, location.href), here = new URL(location.href);
            // on one of the section's list pages the sub-menu opens in place; from an open ticket, a form or any
            // other page the section opens on its own start page (for Tickets: the ticket list)
            var onList = home.pathname === here.pathname && !here.searchParams.has('id') && !here.searchParams.get('a');
            if (onList) {
                setSub(name);
                var u = new URL(first.href, location.href);
                if (u.pathname !== here.pathname || u.search !== here.search) first.click();
            } else {
                try { sessionStorage.setItem('st-rail-sub', name); } catch (x) {}
                location.href = home.href;
            }
        }, true);

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && rail() && rail().classList.contains('sub-mode')) setSub(null);
        });

        // user menu (name, theme, log out)
        $(document).on('click', '.nav-user-btn', function (e) {
            e.stopPropagation();
            var $li = $(this).closest('.nav-user'), open = !$li.hasClass('open');
            $li.toggleClass('open', open);
            $(this).attr('aria-expanded', open ? 'true' : 'false');
        });
        $(document).on('click', '.nav-theme button', function (e) {
            e.stopPropagation();
            if (window.stSetTheme) window.stSetTheme($(this).data('theme-set'));
        });
        $(document).on('click keydown', function (e) {
            if (e.type === 'keydown' && e.key !== 'Escape') return;
            $('.nav-user.open').removeClass('open').find('.nav-user-btn').attr('aria-expanded', 'false');
        });
    }


    /* ---- top bar: breadcrumb, search, layout switches -------------------------------------- */

    // the breadcrumb only gains a last part (#number) while a ticket is open: in the split pane or on its own page
    function paintCrumb() {
        var num = '', m, $sel = $('table.queue tbody tr.split-sel').first();
        if ($('#split-pane iframe').length && $sel.length) num = $.trim($sel.find('td.c-number').text());
        else if (!$('.views-main').length && (m = /#\d+/.exec($('#content .sticky.bar h2').first().text() || ''))) num = m[0];
        if (num && num.charAt(0) !== '#') num = '#' + num;
        $('.sn-current').text(num);
        $('.sn-crumbs').toggleClass('no-cur', !num);
    }

    // the split / density switches live in the top bar, next to Create Ticket
    function dockSwitches() {
        var $bar = $('#sub_nav');
        $bar.find('li.sn-view').remove();
        var $btns = $('.views-main .list-density');
        if (!$bar.length || !$btns.length) return;
        var $li = $('<li class="sn-view"></li>').append($btns), $create = $bar.find('li:has(> a.create-btn)');
        if ($create.length) $li.insertBefore($create); else $bar.append($li);
    }

    function bindTopBar() {
        $(document).on('st:crumb', paintCrumb);
        // the top bar search runs without reloading the whole page, like the list's own box did
        $(document).on('submit', '#topsearch', function () {
            if (!$.pjax) return true;
            $.pjax({url: 'tickets.php?' + $(this).serialize(), container: '#pjax-container', timeout: 0});
            return false;
        });
    }


    /* ---- ticket list: density, bulk actions, split view ------------------------------------- */

    function paintDensity() {
        var compact = attr('data-density') === 'compact';
        $('[data-density-toggle]').each(function () {
            setLabel(this, this.getAttribute(compact ? 'data-l-comfy' : 'data-l-compact'));
            setPressed(this, compact);
        });
    }

    function paintSelection() {
        $('.views-main').toggleClass('has-sel', $('table.queue input.ckb:checked').length > 0);
    }

    function splitOn() { return attr('data-split') === 'on' && window.innerWidth >= SPLIT_MIN_WIDTH; }

    function paintSplit() {
        var on = attr('data-split') === 'on';
        $('[data-split-toggle]').each(function () {
            setLabel(this, this.getAttribute(on ? 'data-l-off' : 'data-l-on'));
            setPressed(this, on);
        });
        if (!on) $('#split-pane').remove();
    }

    function ensurePane() {
        var $pane = $('#split-pane'), toggle = $('[data-split-toggle]').get(0);
        if ($pane.length) return $pane;
        if (!toggle || !$('.views-main').length) return $();
        $pane = $('<div id="split-pane"><div class="sp-bar"><a class="sp-full" target="_blank" rel="noopener"></a>' +
            '<button type="button" class="sp-close"></button></div><div class="sp-empty"></div></div>');
        $pane.find('.sp-full').text(toggle.getAttribute('data-l-full'));
        $pane.find('.sp-close').text('×').attr({title: toggle.getAttribute('data-l-close'), 'aria-label': toggle.getAttribute('data-l-close')});
        $pane.find('.sp-empty').text(toggle.getAttribute('data-l-empty'));
        $pane.find('.sp-bar').hide();
        $('.views-main').first().append($pane);
        return $pane;
    }

    function openInPane(link) {
        var $pane = ensurePane();
        $('table.queue tbody tr.split-sel').removeClass('split-sel');
        $(link).closest('tr').addClass('split-sel');
        $pane.find('.sp-empty, iframe').remove();
        $pane.find('.sp-full').attr('href', link.href);
        $pane.find('.sp-bar').show();
        $('<iframe title="" loading="eager"></iframe>').attr('src', link.href).appendTo($pane);
        $(document).trigger('st:crumb');
    }

    function bindList() {
        // the ticket you click opens beside the list (capture phase: before the PJAX link handler)
        document.addEventListener('click', function (e) {
            if (!splitOn() || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey) return;
            var a = e.target.closest && e.target.closest('table.queue tbody a[href*="tickets.php?id="]');
            if (!a) return;
            e.preventDefault(); e.stopPropagation();
            openInPane(a);
        }, true);

        $(document).on('click', '[data-split-toggle]', function () {
            var next = attr('data-split') === 'on' ? 'off' : 'on';
            root.setAttribute('data-split', next);
            save('st-split', next);
            if (next === 'on' && window.innerWidth >= SPLIT_MIN_WIDTH) ensurePane();
            paintSplit();
        });
        $(document).on('click', '#split-pane .sp-close', function () {
            $('#split-pane iframe').remove();
            $('#split-pane .sp-bar').hide();
            $('table.queue tbody tr.split-sel').removeClass('split-sel');
            $('#split-pane').append($('<div class="sp-empty"></div>').text($('[data-split-toggle]').attr('data-l-empty')));
            $(document).trigger('st:crumb');
        });
        $(document).on('click', '[data-density-toggle]', function () {
            var next = attr('data-density') === 'compact' ? 'comfortable' : 'compact';
            root.setAttribute('data-density', next);
            save('st-density', next);
            paintDensity();
        });
        // bulk action buttons only show in the split layout once a ticket is ticked
        $(document).on('change click', '.views-main', function () { setTimeout(paintSelection, 0); });
    }


    /* ---- start ----------------------------------------------------------------------------- */

    // runs on page load and after every PJAX load
    function init() {
        initRail();
        // Sort sits in the title row of the list (the empty search card above it is hidden)
        $('.views-main #basic_search > .pull-right').addClass('q-sort').appendTo('.views-main .sticky.bar .content');
        dockSwitches();
        paintDensity();
        paintSelection();
        paintSplit();
        if (splitOn()) ensurePane();
        paintCrumb();
    }

    bindRail();
    bindTopBar();
    bindList();
    $(init);
    $(document).on('pjax:end', init);

})(jQuery);
