/**
 * Table tools for every admin dashboard: sorting, search, rows-per-page and
 * pagination, with one pager design that matches config/pagination.php.
 *
 * Applied automatically to every table on the page, except:
 *   - tables in modals, and tables marked data-no-tools
 *   - tables built by page scripts (use TableTools.renderPager() there)
 *
 * Modes
 *   - Server-paginated tables (the PHP pager, nav[data-pager="server"], sits
 *     next to them). The PHP page marks what the server can do:
 *       <th data-sort-key="name">       header sorts the whole list on the server
 *                                       (?sort=name / ?sort=-name, see sort_order())
 *       <table data-search-param="q">   adds a search bar that searches every page
 *       data-sort-param / data-page-param on <table> when a page has several lists.
 *   - All other tables: sorting + search + rows-per-page + pagination in the
 *     browser. <table data-paginate="25"> sets the rows per page (default 10).
 *     Rows the page's own filters hide (style.display = "none", .d-none) are
 *     skipped and the pager goes back to page 1 on changes.
 *
 * Rows with a single cell (empty-state messages) are never paged or sorted.
 */
(function () {
    'use strict';

    var PAGE_HIDDEN = 'tt-page-hidden';
    var SEARCH_HIDDEN = 'tt-search-hidden';
    var SIZES = [10, 25, 50, 100];

    function addStyle() {
        if (document.getElementById('table-tools-style')) return;
        var style = document.createElement('style');
        style.id = 'table-tools-style';
        style.textContent =
            'tr.' + PAGE_HIDDEN + ',tr.' + SEARCH_HIDDEN + '{display:none!important}' +
            'th.tt-sortable{cursor:pointer;user-select:none;white-space:nowrap}' +
            'th.tt-sortable .tt-arrow{opacity:.35;font-size:.75em;margin-left:.35em}' +
            'th.tt-sortable[aria-sort] .tt-arrow{opacity:1}' +
            '.tt-toolbar .form-control,.tt-toolbar .form-select{max-width:240px}';
        document.head.appendChild(style);
    }

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /* ---------- Shared pager markup ---------- */

    function pageNumbers(page, pages) {
        var list = [1, pages, page - 2, page - 1, page, page + 1, page + 2]
            .filter(function (n) { return n >= 1 && n <= pages; });
        return list.filter(function (n, i) { return list.indexOf(n) === i; })
            .sort(function (a, b) { return a - b; });
    }

    function item(label, target, current, aria) {
        if (current) {
            return '<li class="page-item active" aria-current="page"><span class="page-link">' + label + '</span></li>';
        }
        if (target === null) {
            return '<li class="page-item disabled"><span class="page-link">' + label + '</span></li>';
        }
        return '<li class="page-item"><a class="page-link" href="#" data-page="' + target + '"' +
            (aria ? ' aria-label="' + aria + '"' : '') + '>' + label + '</a></li>';
    }

    /**
     * Renders the pager into `nav` and calls onChange(newPage) on clicks.
     * Public so page scripts that build their own rows use the same pager.
     */
    function renderPager(nav, page, perPage, total, onChange) {
        var pages = Math.max(1, Math.ceil(total / perPage));
        nav.classList.add('d-flex', 'flex-wrap', 'justify-content-between', 'align-items-center', 'gap-2', 'mt-3');
        nav.setAttribute('aria-label', 'Pagination');

        if (pages <= 1) {
            nav.innerHTML = total ? '<small class="text-muted">Showing ' + total + ' of ' + total + '</small>' : '';
            return;
        }

        var html = item('&laquo;', page > 1 ? page - 1 : null, false, 'Previous');
        var previous = 0;
        pageNumbers(page, pages).forEach(function (n) {
            if (n - previous > 1) html += item('&hellip;', null, false);
            html += item(String(n), n, n === page);
            previous = n;
        });
        html += item('&raquo;', page < pages ? page + 1 : null, false, 'Next');

        var from = (page - 1) * perPage + 1;
        var to = Math.min(page * perPage, total);
        nav.innerHTML = '<small class="text-muted">Showing ' + from + '&ndash;' + to + ' of ' + total + '</small>' +
            '<ul class="pagination pagination-sm mb-0">' + html + '</ul>';

        nav.onclick = function (e) {
            var link = e.target.closest('a[data-page]');
            if (!link) return;
            e.preventDefault();
            onChange(parseInt(link.dataset.page, 10));
        };
    }

    /* ---------- Sorting ---------- */

    function textOf(el) {
        return el.textContent.replace(/\s+/g, ' ').trim();
    }

    function cellValue(row, index) {
        var cell = row.cells[index];
        if (!cell) return '';
        return (cell.dataset.sortValue !== undefined ? cell.dataset.sortValue.trim() : textOf(cell));
    }

    function asNumber(text) {
        var cleaned = text.replace(/[₦$€£,%\s]/g, '');
        return cleaned !== '' && !isNaN(cleaned) ? parseFloat(cleaned) : null;
    }

    function asDate(text) {
        if (!/\d{4}|\d{1,2}[\/\-.]\d{1,2}|[A-Za-z]{3}/.test(text) || !/\d/.test(text)) return null;
        var time = Date.parse(text);
        return isNaN(time) ? null : time;
    }

    function compare(a, b) {
        var na = asNumber(a), nb = asNumber(b);
        if (na !== null && nb !== null) return na - nb;
        var da = asDate(a), db = asDate(b);
        if (da !== null && db !== null) return da - db;
        return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
    }

    function isDataRow(row) {
        return row.cells.length > 1;
    }

    function canSort(table, headers) {
        var rows = Array.prototype.filter.call(table.tBodies[0].rows, isDataRow);
        return rows.every(function (row) {
            if (row.cells.length !== headers.length) return false;
            return !Array.prototype.some.call(row.cells, function (c) { return c.rowSpan > 1; });
        });
    }

    function setupSorting(table) {
        var head = table.tHead && table.tHead.rows[table.tHead.rows.length - 1];
        if (!head) return;
        var headers = Array.prototype.slice.call(head.cells);
        if (headers.length < 2 || !canSort(table, headers)) return;

        headers.forEach(function (th, index) {
            var label = textOf(th);
            if (th.hasAttribute('data-no-sort') || th.colSpan > 1 || th.querySelector('input,button,select') ||
                label === '' || /^actions?$/i.test(label)) {
                return;
            }
            th.classList.add('tt-sortable');
            th.setAttribute('role', 'button');
            th.setAttribute('tabindex', '0');
            th.insertAdjacentHTML('beforeend', '<span class="tt-arrow" aria-hidden="true">&#8597;</span>');

            function sort() {
                var ascending = th.getAttribute('aria-sort') !== 'ascending';
                headers.forEach(function (other) {
                    other.removeAttribute('aria-sort');
                    var arrow = other.querySelector('.tt-arrow');
                    if (arrow) arrow.innerHTML = '&#8597;';
                });
                th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                th.querySelector('.tt-arrow').innerHTML = ascending ? '&#9650;' : '&#9660;';

                var tbody = table.tBodies[0];
                var rows = Array.prototype.filter.call(tbody.rows, isDataRow);
                rows.sort(function (a, b) {
                    var result = compare(cellValue(a, index), cellValue(b, index));
                    return ascending ? result : -result;
                });
                var fragment = document.createDocumentFragment();
                rows.forEach(function (row) { fragment.appendChild(row); });
                tbody.appendChild(fragment);
            }

            th.addEventListener('click', sort);
            th.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    sort();
                }
            });
        });
    }

    /* ---------- Search + pagination (client mode) ---------- */

    function hiddenByPage(row) {
        return row.style.display === 'none' || row.classList.contains('d-none');
    }

    function setupPaging(table) {
        var tbody = table.tBodies[0];
        var perPage = parseInt(table.dataset.paginate, 10) || SIZES[0];
        var page = 1;
        var query = '';

        var container = table.closest('.table-responsive') || table;
        var total = Array.prototype.filter.call(tbody.rows, isDataRow).length;

        // Toolbar: search + rows per page.
        if (total > 0) {
            var toolbar = document.createElement('div');
            toolbar.className = 'tt-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2';
            toolbar.innerHTML =
                '<input type="search" class="form-control form-control-sm" placeholder="Search this list..." aria-label="Search table">' +
                '<label class="d-flex align-items-center gap-2 small text-muted mb-0">Rows' +
                '<select class="form-select form-select-sm" aria-label="Rows per page">' +
                SIZES.map(function (n) {
                    return '<option value="' + n + '"' + (n === perPage ? ' selected' : '') + '>' + n + '</option>';
                }).join('') + '</select></label>';
            container.parentNode.insertBefore(toolbar, container);

            var search = toolbar.querySelector('input[type="search"]');
            if (search) {
                search.addEventListener('input', function () {
                    query = search.value.toLowerCase().trim();
                    Array.prototype.forEach.call(tbody.rows, function (row) {
                        if (!isDataRow(row)) return;
                        row.classList.toggle(SEARCH_HIDDEN, query !== '' && textOf(row).toLowerCase().indexOf(query) === -1);
                    });
                    page = 1;
                    render();
                });
            }
            toolbar.querySelector('select').addEventListener('change', function () {
                perPage = parseInt(this.value, 10);
                page = 1;
                render();
            });
        }

        var nav = document.createElement('nav');
        container.parentNode.insertBefore(nav, container.nextSibling);

        var observer = new MutationObserver(function () {
            page = 1;
            render();
        });
        var watch = { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class'] };

        function render() {
            observer.disconnect(); // our own class changes below must not re-trigger render()
            var rows = Array.prototype.filter.call(tbody.rows, function (row) {
                return isDataRow(row) && !hiddenByPage(row) && !row.classList.contains(SEARCH_HIDDEN);
            });
            var pages = Math.max(1, Math.ceil(rows.length / perPage));
            page = Math.min(Math.max(1, page), pages);

            Array.prototype.forEach.call(tbody.rows, function (row) { row.classList.remove(PAGE_HIDDEN); });
            rows.forEach(function (row, i) {
                if (i < (page - 1) * perPage || i >= page * perPage) row.classList.add(PAGE_HIDDEN);
            });

            renderPager(nav, page, perPage, rows.length, function (p) {
                page = p;
                render();
            });

            // Re-render when the page's own filters change row visibility, or rows are added, removed or sorted.
            observer.observe(tbody, watch);
        }

        render();
    }

    /* ---------- Server mode: sorting + search through the URL ---------- */

    function go(params, table) {
        var url = new URL(window.location.href);
        Object.keys(params).forEach(function (key) {
            if (params[key] === null || params[key] === '') url.searchParams.delete(key);
            else url.searchParams.set(key, params[key]);
        });
        var pane = table.closest('.tab-pane[id]');
        url.hash = pane ? pane.id : url.hash;
        window.location.href = url.toString();
    }

    function setupServerTools(table) {
        var current = new URL(window.location.href).searchParams;
        var sortParam = table.dataset.sortParam || 'sort';
        var pageParam = table.dataset.pageParam || 'page';
        var keyed = table.querySelectorAll('thead th[data-sort-key]');

        if (!keyed.length) {
            setupSorting(table); // nothing mapped on the server: sort the rows shown
        }

        Array.prototype.forEach.call(keyed, function (th) {
            var key = th.dataset.sortKey;
            var active = current.get(sortParam) || table.dataset.sortDefault || '';
            var state = active === key ? 'ascending' : (active === '-' + key ? 'descending' : '');

            th.classList.add('tt-sortable');
            th.setAttribute('role', 'button');
            th.setAttribute('tabindex', '0');
            if (state) th.setAttribute('aria-sort', state);
            th.insertAdjacentHTML('beforeend', '<span class="tt-arrow" aria-hidden="true">' +
                (state === 'ascending' ? '&#9650;' : state === 'descending' ? '&#9660;' : '&#8597;') + '</span>');

            function sort() {
                var params = {};
                params[sortParam] = state === 'ascending' ? '-' + key : key;
                params[pageParam] = null;
                go(params, table);
            }
            th.addEventListener('click', sort);
            th.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    sort();
                }
            });
        });

        var searchParam = table.dataset.searchParam;
        if (!searchParam) return;

        var container = table.closest('.table-responsive') || table;
        var form = document.createElement('form');
        form.className = 'tt-toolbar d-flex flex-wrap align-items-center gap-2 mb-2';
        form.setAttribute('role', 'search');
        form.innerHTML = '<input type="search" class="form-control form-control-sm" placeholder="Search all records..." aria-label="Search">' +
            '<button type="submit" class="btn btn-sm btn-primary">Search</button>';
        var input = form.querySelector('input');
        input.value = current.get(searchParam) || '';
        container.parentNode.insertBefore(form, container);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var params = {};
            params[searchParam] = input.value.trim();
            params[pageParam] = null;
            go(params, table);
        });
        input.addEventListener('search', function () { // the "x" clear button
            if (input.value === '' && current.get(searchParam)) form.requestSubmit();
        });
    }

    /* ---------- Wiring ---------- */

    function isServerPaginated(table) {
        var scope = table.closest('.tab-pane, .card, section, .table-wrapper') || table.parentNode;
        while (scope && scope !== document.body) {
            if (scope.querySelector('nav[data-pager="server"]')) return true;
            if (scope.matches('.tab-pane, .card, section')) break;
            scope = scope.parentElement;
        }
        return false;
    }

    function init(table) {
        if (table.dataset.ttReady || table.hasAttribute('data-no-tools') ||
            table.closest('.modal, .app-sidebar, aside, nav, .dropdown-menu')) return;
        var tbody = table.tBodies[0];
        if (!tbody || !table.tHead) return;
        table.dataset.ttReady = '1';

        if (isServerPaginated(table) || table.querySelector('thead th[data-sort-key]')) {
            setupServerTools(table);
        } else {
            setupSorting(table);
            setupPaging(table);
        }
    }

    function initAll() {
        addStyle();
        document.querySelectorAll('table').forEach(init);
    }

    window.TableTools = { renderPager: renderPager, escapeHtml: escapeHtml, refresh: initAll };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
