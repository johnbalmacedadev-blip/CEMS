{{--
    Click-to-sort table headers, used on every page with the main layout.

    * Lists with pages: put data-server-sort on the <table> (value = the URL parameter, default "sort")
      and data-sort="column" on each sortable <th>. Clicking reloads the page sorted on the server,
      so the order covers every page. The controller calls ->sortFromRequest() (App\Support\HeaderSort).
    * Every other table with a header row is sorted right in the browser.
    * Opt out: class "no-sort" on the <table>, or data-no-sort on a <th>.
--}}
<style>
    .ts-th { cursor: pointer; user-select: none; white-space: nowrap; }
    .ts-th:hover { text-decoration: underline; }
    .ts-th a.ts-link { color: inherit; text-decoration: none; }
    .ts-th a.ts-link:hover { text-decoration: underline; }
    .ts-icon { margin-left: .3rem; font-size: .75em; opacity: .35; }
    .ts-th.ts-active .ts-icon { opacity: 1; }
    @media print { .ts-icon { display: none; } }
</style>
<script>
(function () {
    var SKIP_LABELS = ['action', 'actions', ''];

    function label(th) { return (th.textContent || '').replace(/\s+/g, ' ').trim(); }
    function skipHeader(th) {
        if (th.hasAttribute('data-no-sort')) return true;
        if ((th.getAttribute('colspan') || '1') !== '1') return true;
        if (th.querySelector('input, select, button, a')) return true;
        return SKIP_LABELS.indexOf(label(th).toLowerCase()) !== -1;
    }
    function icon(state) {
        var i = document.createElement('i');
        i.className = 'fas ts-icon ' + (state === 'asc' ? 'fa-sort-up' : state === 'desc' ? 'fa-sort-down' : 'fa-sort');
        return i;
    }

    // ---------- server side (lists with pages) ----------
    function initServer(table) {
        var param = table.getAttribute('data-server-sort') || 'sort';
        var dirParam = param === 'sort' ? 'dir' : param + '_dir';
        var url = new URL(window.location.href);
        var current = url.searchParams.get(param);
        var currentDir = url.searchParams.get(dirParam) === 'desc' ? 'desc' : 'asc';

        table.querySelectorAll('thead th[data-sort]').forEach(function (th) {
            if (th.dataset.tsReady) return;
            th.dataset.tsReady = '1';
            var key = th.getAttribute('data-sort');
            var active = current === key;
            var next = active && currentDir === 'asc' ? 'desc' : 'asc';
            var u = new URL(window.location.href);
            u.searchParams.set(param, key);
            u.searchParams.set(dirParam, next);
            Array.from(u.searchParams.keys()).forEach(function (k) {
                if (k === 'page' || /_page$/.test(k)) u.searchParams.delete(k);
            });
            var a = document.createElement('a');
            a.href = u.toString();
            a.className = 'ts-link';
            a.title = 'Sort by ' + label(th) + (next === 'asc' ? ' (A–Z / low–high)' : ' (Z–A / high–low)');
            while (th.firstChild) a.appendChild(th.firstChild);
            a.appendChild(icon(active ? currentDir : null));
            th.appendChild(a);
            th.classList.add('ts-th');
            if (active) th.classList.add('ts-active');
        });
    }

    // ---------- browser side (everything else) ----------
    var EMPTY = /^(—|-|–|n\/a|none|)$/i;
    function cellValue(cell) {
        if (!cell) return { empty: true };
        var raw = cell.hasAttribute('data-sort-value') ? cell.getAttribute('data-sort-value') : (cell.innerText || cell.textContent || '');
        raw = raw.replace(/\s+/g, ' ').trim();
        if (EMPTY.test(raw)) return { empty: true };
        var num = raw.replace(/[₱$,%\s]/g, '').replace(/^php/i, '');
        if (/^-?\d+(\.\d+)?$/.test(num)) return { n: parseFloat(num) };
        if (/\d/.test(raw) && /[a-z]{3}|\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{2,4}/i.test(raw) && raw.length <= 40) {
            var t = Date.parse(raw.replace(/(\d)(st|nd|rd|th)\b/g, '$1'));
            if (!isNaN(t)) return { d: t };
        }
        return { s: raw.toLowerCase() };
    }
    function compare(a, b) {
        if (a.empty || b.empty) return a.empty && b.empty ? 0 : (a.empty ? 1 : -1);
        if (a.n !== undefined && b.n !== undefined) return a.n - b.n;
        if (a.d !== undefined && b.d !== undefined) return a.d - b.d;
        var sa = a.s !== undefined ? a.s : String(a.n !== undefined ? a.n : a.d);
        var sb = b.s !== undefined ? b.s : String(b.n !== undefined ? b.n : b.d);
        return sa.localeCompare(sb, undefined, { numeric: true, sensitivity: 'base' });
    }

    function initClient(table) {
        var thead = table.tHead;
        if (!thead || thead.rows.length !== 1 || !table.tBodies.length) return;
        if (table.querySelector('tbody td[rowspan], tbody th[rowspan]')) return;
        var headerRow = thead.rows[0];
        var colIndex = 0;
        Array.from(headerRow.cells).forEach(function (th) {
            var idx = colIndex;
            colIndex += parseInt(th.getAttribute('colspan') || '1', 10) || 1;
            if (th.dataset.tsReady || skipHeader(th)) return;
            th.dataset.tsReady = '1';
            th.classList.add('ts-th');
            th.title = 'Sort by ' + label(th);
            var ic = icon(null);
            th.appendChild(ic);
            th.addEventListener('click', function () {
                var dir = th.getAttribute('data-ts-dir') === 'asc' ? 'desc' : 'asc';
                Array.from(headerRow.cells).forEach(function (other) {
                    other.removeAttribute('data-ts-dir');
                    other.classList.remove('ts-active');
                    var oi = other.querySelector('.ts-icon');
                    if (oi) oi.className = 'fas ts-icon fa-sort';
                });
                th.setAttribute('data-ts-dir', dir);
                th.classList.add('ts-active');
                ic.className = 'fas ts-icon ' + (dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down');
                Array.from(table.tBodies).forEach(function (tb) {
                    var rows = Array.from(tb.rows);
                    var data = [], fixed = [];
                    rows.forEach(function (r, i) {
                        if (r.cells.length < 2 || r.querySelector('td[colspan]') && r.cells.length < headerRow.cells.length) fixed.push(r);
                        else data.push({ r: r, v: cellValue(r.cells[idx]), i: i });
                    });
                    if (data.length < 2) return;
                    data.sort(function (a, b) {
                        var c = compare(a.v, b.v);
                        if (a.v.empty || b.v.empty) return c || a.i - b.i; // blanks always last
                        return (dir === 'asc' ? c : -c) || a.i - b.i;
                    });
                    data.forEach(function (d) { tb.appendChild(d.r); });
                    fixed.forEach(function (r) { tb.appendChild(r); });
                });
            });
        });
    }

    function init(root) {
        (root || document).querySelectorAll('table').forEach(function (table) {
            if (table.classList.contains('no-sort') || table.closest('.no-sort')) return;
            if (table.querySelector('thead a.sort-th-link')) return; // tables with their own sorting (Unit Report)
            if (table.hasAttribute('data-server-sort')) initServer(table);
            else initClient(table);
        });
    }

    window.initTableSort = init;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { init(); });
    else init();
    // Tables inside pop-ups and tabs that are filled in later
    document.addEventListener('shown.bs.modal', function (e) { init(e.target); });
    document.addEventListener('shown.bs.tab', function () { init(); });
})();
</script>
