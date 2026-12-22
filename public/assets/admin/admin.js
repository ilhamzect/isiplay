/* Isiplay admin — small shared behaviours. */
(() => {
    /**
     * Pager for anything that shows a long list in pages.
     * render(page) is called with the 1-based page to show.
     */
    window.buildPager = function (el, total, perPage, page, render) {
        const pages = Math.max(1, Math.ceil(total / perPage));
        page = Math.min(Math.max(1, page), pages);
        el.innerHTML = '';
        el.hidden = total === 0;

        const info = document.createElement('span');
        info.className = 'pager-info';
        const from = total ? (page - 1) * perPage + 1 : 0;
        info.textContent = from + '–' + Math.min(total, page * perPage) + ' dari ' + total;
        el.appendChild(info);

        if (pages === 1) return page;

        const nav = document.createElement('div');
        nav.className = 'pager-nav';
        const button = (label, target, opts = {}) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'pager-btn' + (opts.current ? ' current' : '');
            b.textContent = label;
            b.disabled = !!opts.disabled;
            if (opts.aria) b.setAttribute('aria-label', opts.aria);
            if (opts.current) b.setAttribute('aria-current', 'page');
            b.addEventListener('click', () => render(target));
            nav.appendChild(b);
        };

        button('‹', page - 1, { disabled: page === 1, aria: 'Halaman sebelumnya' });
        const shown = new Set([1, pages, page - 1, page, page + 1].filter(p => p >= 1 && p <= pages));
        let last = 0;
        [...shown].sort((a, b) => a - b).forEach(p => {
            if (p - last > 1) {
                const gap = document.createElement('span');
                gap.className = 'pager-gap';
                gap.textContent = '…';
                nav.appendChild(gap);
            }
            button(String(p), p, { current: p === page });
            last = p;
        });
        button('›', page + 1, { disabled: page === pages, aria: 'Halaman berikutnya' });
        el.appendChild(nav);

        return page;
    };

    /**
     * <table data-datatable data-per-page="25"> — sortable headers, search box
     * and pager for a table whose rows are all in the page.
     *   th[data-sort]          sortable column (every th when the table sets data-sort-all)
     *   td[data-value]         value to sort by instead of the cell text (dates, amounts)
     *   data-search="false"    never show the search box; "true" always shows it
     * Search appears from 6 rows, the pager only past data-per-page rows.
     * Server-paged lists use admin.partials.sort-th + ?q= instead.
     */
    document.querySelectorAll('table[data-datatable]').forEach(table => {
        const body = table.tBodies[0];
        if (!body) return;
        const rows = [...body.rows];
        if (!rows.length) return;
        const perPage = +table.dataset.perPage || 25;
        const wantSearch = table.dataset.search === 'true' || (table.dataset.search !== 'false' && rows.length > 5);
        const paged = rows.length > perPage;

        const anchor = table.closest('.table-wrap') || table;
        let search = null;
        if (wantSearch) {
            const tools = document.createElement('div');
            tools.className = 'table-tools';
            search = document.createElement('input');
            search.type = 'search';
            search.className = 'input';
            search.placeholder = 'Cari ...';
            search.setAttribute('aria-label', 'Cari di tabel');
            tools.appendChild(search);
            anchor.parentNode.insertBefore(tools, anchor);
        }

        const pager = document.createElement('div');
        pager.className = 'pager';
        anchor.parentNode.insertBefore(pager, anchor.nextSibling);

        const columns = table.tHead ? table.tHead.rows[0].cells.length : rows[0].cells.length;
        const empty = document.createElement('tr');
        empty.innerHTML = '<td class="empty" colspan="' + columns + '">Tidak ada yang cocok.</td>';

        let page = 1, sortCol = -1, sortDir = 1;
        const text = (row, i) => (row.cells[i]?.dataset.value ?? row.cells[i]?.textContent ?? '').trim();
        const number = v => parseFloat(v.replace(/[^\d,-]/g, '').replace(',', '.'));

        function draw(target) {
            const term = search ? search.value.trim().toLowerCase() : '';
            let list = rows.filter(r => !term || r.textContent.toLowerCase().includes(term));
            if (sortCol >= 0) {
                list = list.slice().sort((a, b) => {
                    const x = text(a, sortCol), y = text(b, sortCol);
                    const nx = number(x), ny = number(y);
                    const numeric = !isNaN(nx) && !isNaN(ny) && /^[^a-z]*\d[^a-z]*$/i.test(x.replace(/rp/i, '')) && /^[^a-z]*\d[^a-z]*$/i.test(y.replace(/rp/i, ''));
                    return (numeric ? nx - ny : x.localeCompare(y, 'id', { numeric: true })) * sortDir;
                });
            }
            if (paged || term) {
                page = window.buildPager(pager, list.length, perPage, target, draw);
            } else {
                pager.hidden = true;
            }
            const shown = paged ? list.slice((page - 1) * perPage, page * perPage) : list;
            body.replaceChildren(...(shown.length ? shown : [empty]));
        }

        const headers = table.tHead ? [...table.tHead.rows[0].cells] : [];
        headers.filter(th => th.hasAttribute('data-sort') || (table.hasAttribute('data-sort-all') && th.textContent.trim() !== '' && !th.hasAttribute('data-nosort')))
            .forEach(th => {
                th.classList.add('sortable');
                th.tabIndex = 0;
                const sort = () => {
                    const i = th.cellIndex;
                    sortDir = sortCol === i ? -sortDir : 1;
                    sortCol = i;
                    headers.forEach(x => x.removeAttribute('aria-sort'));
                    th.setAttribute('aria-sort', sortDir === 1 ? 'ascending' : 'descending');
                    draw(1);
                };
                th.addEventListener('click', sort);
                th.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(); } });
            });

        if (search) search.addEventListener('input', () => draw(1));
        draw(1);
    });
    /**
     * <div data-tabs data-tab-initial="key"> with <nav class="tabs"><button data-tab="key">
     * and <section data-tab-panel="key">. A URL hash naming a panel (or an element
     * inside one) opens that tab; the chosen tab is kept in the hash.
     */
    document.querySelectorAll('[data-tabs]').forEach(box => {
        const buttons = [...box.querySelectorAll('[data-tab]')];
        const panels = [...box.querySelectorAll('[data-tab-panel]')];
        const show = (key, remember) => {
            if (!panels.some(p => p.dataset.tabPanel === key)) return false;
            buttons.forEach(b => {
                const on = b.dataset.tab === key;
                b.setAttribute('aria-selected', on);
                b.tabIndex = on ? 0 : -1;
            });
            panels.forEach(p => { p.hidden = p.dataset.tabPanel !== key; });
            box.querySelectorAll('[data-tab-only]').forEach(el => {
                el.hidden = !el.dataset.tabOnly.split(' ').includes(key);
            });
            if (remember) history.replaceState(null, '', '#' + key);
            return true;
        };
        buttons.forEach((b, i) => {
            b.setAttribute('role', 'tab');
            b.addEventListener('click', () => show(b.dataset.tab, true));
            b.addEventListener('keydown', e => {
                const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
                if (!step) return;
                const next = buttons[(i + step + buttons.length) % buttons.length];
                next.focus();
                show(next.dataset.tab, true);
            });
        });
        const fromHash = () => {
            const id = decodeURIComponent(location.hash.slice(1));
            if (!id) return false;
            const target = document.getElementById(id);
            const panel = target && target.closest('[data-tab-panel]');
            return show(panel ? panel.dataset.tabPanel : id, false);
        };
        if (!(box.dataset.tabInitial && show(box.dataset.tabInitial, false)) && !fromHash()) {
            show(buttons[0].dataset.tab, false);
        }
        window.addEventListener('hashchange', fromHash);
        // A required field on a hidden tab would block the submit silently: open its tab.
        box.addEventListener('invalid', e => {
            const panel = e.target.closest('[data-tab-panel]');
            if (panel && panel.hidden) show(panel.dataset.tabPanel, true);
        }, true);
    });
    /** <button data-copy="text"> — copies the text and says so on the button. */
    document.addEventListener('click', async e => {
        const btn = e.target.closest('[data-copy]');
        if (!btn) return;
        try {
            await navigator.clipboard.writeText(btn.dataset.copy);
        } catch {
            const field = btn.parentNode.querySelector('input');
            if (field) { field.select(); document.execCommand('copy'); }
        }
        const label = btn.lastChild;
        const before = label.textContent;
        label.textContent = ' Tersalin';
        clearTimeout(btn.copyTimer);
        btn.copyTimer = setTimeout(() => { label.textContent = before; }, 1500);
    });
})();
