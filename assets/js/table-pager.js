/**
 * Client-side pager for tables whose rows are all rendered on the page
 * (used where the page filters/searches rows in the browser).
 *
 *   <table data-paginate="10"> ... </table>
 *
 * Works together with existing filters: rows a filter hides with
 * style.display = "none" are skipped, and the pager returns to page 1
 * whenever the filter changes. Rows with a single cell (empty-state
 * messages) are never paged. Markup matches config/pagination.php.
 */
(function () {
    'use strict';

    var HIDDEN = 'table-pager-hidden';

    function addStyle() {
        if (document.getElementById('table-pager-style')) return;
        var style = document.createElement('style');
        style.id = 'table-pager-style';
        style.textContent = 'tr.' + HIDDEN + '{display:none!important}';
        document.head.appendChild(style);
    }

    function pageNumbers(page, pages) {
        var set = [1, pages, page - 2, page - 1, page, page + 1, page + 2]
            .filter(function (n) { return n >= 1 && n <= pages; });
        return set.filter(function (n, i) { return set.indexOf(n) === i; })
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

    function init(table) {
        var tbody = table.tBodies[0];
        if (!tbody || table.dataset.pagerReady) return;
        table.dataset.pagerReady = '1';

        var perPage = parseInt(table.dataset.paginate, 10) || 10;
        var page = 1;

        var nav = document.createElement('nav');
        nav.className = 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-3';
        nav.setAttribute('aria-label', 'Pagination');
        var container = table.closest('.table-responsive') || table;
        container.parentNode.insertBefore(nav, container.nextSibling);

        function pageableRows() {
            return Array.prototype.filter.call(tbody.rows, function (row) {
                return row.cells.length > 1 && row.style.display !== 'none';
            });
        }

        function render() {
            var rows = pageableRows();
            var pages = Math.max(1, Math.ceil(rows.length / perPage));
            page = Math.min(Math.max(1, page), pages);

            Array.prototype.forEach.call(tbody.rows, function (row) { row.classList.remove(HIDDEN); });
            rows.forEach(function (row, i) {
                if (i < (page - 1) * perPage || i >= page * perPage) row.classList.add(HIDDEN);
            });

            if (pages <= 1) {
                nav.innerHTML = '';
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
            var to = Math.min(page * perPage, rows.length);
            nav.innerHTML = '<small class="text-muted">Showing ' + from + '&ndash;' + to + ' of ' + rows.length + '</small>' +
                '<ul class="pagination pagination-sm mb-0">' + html + '</ul>';
        }

        nav.addEventListener('click', function (e) {
            var link = e.target.closest('a[data-page]');
            if (!link) return;
            e.preventDefault();
            page = parseInt(link.dataset.page, 10);
            render();
        });

        // A filter changed row visibility, or rows were added/removed: start again at page 1.
        new MutationObserver(function () {
            page = 1;
            render();
        }).observe(tbody, { childList: true, subtree: true, attributes: true, attributeFilter: ['style'] });

        render();
    }

    function initAll() {
        addStyle();
        document.querySelectorAll('table[data-paginate]').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
