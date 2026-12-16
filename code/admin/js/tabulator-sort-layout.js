(function () {
    const WIDE_ARROW_SPACE = 16;
    const observedColumns = new WeakSet();
    const pendingColumns = new Set();
    let frame = 0;

    function naturalTitleWidth(title) {
        const range = document.createRange();
        range.selectNodeContents(title);
        return range.getBoundingClientRect().width;
    }

    function updateColumn(col) {
        if (!col.isConnected || !col.classList.contains('tabulator-sortable')) return;

        const title = col.querySelector('.tabulator-col-title');
        if (!title) return;

        const fitsOnRight = title.clientWidth >= naturalTitleWidth(title) + WIDE_ARROW_SPACE;
        col.classList.toggle('sort-arrow-top', !fitsOnRight);
    }

    function scheduleColumns(columns) {
        columns.forEach((col) => pendingColumns.add(col));
        if (frame) return;

        frame = requestAnimationFrame(() => {
            frame = 0;
            const columnsToUpdate = Array.from(pendingColumns);
            pendingColumns.clear();
            columnsToUpdate.forEach(updateColumn);
        });
    }

    const columnObserver = new ResizeObserver((entries) => {
        const columns = [];
        entries.forEach((entry) => {
            const col = entry.target.closest('.tabulator-col');
            if (col) columns.push(col);
        });
        scheduleColumns(columns);
    });

    function registerColumn(col) {
        if (observedColumns.has(col)) return;
        observedColumns.add(col);
        columnObserver.observe(col);
        scheduleColumns([col]);
    }

    function registerTree(root) {
        if (root.matches && root.matches('.tabulator-col.tabulator-sortable')) {
            registerColumn(root);
        }
        if (root.querySelectorAll) {
            root.querySelectorAll('.tabulator-col.tabulator-sortable').forEach(registerColumn);
        }
    }

    function handleAddedNode(node) {
        if (node.nodeType !== Node.ELEMENT_NODE || node.closest('.tabulator-row')) return;

        registerTree(node);

        const parentColumn = node.closest('.tabulator-col.tabulator-sortable');
        if (parentColumn) scheduleColumns([parentColumn]);
    }

    const domObserver = new MutationObserver((records) => {
        records.forEach((record) => {
            record.addedNodes.forEach(handleAddedNode);
        });
    });

    function refreshAllColumns() {
        scheduleColumns(Array.from(document.querySelectorAll('.tabulator-col.tabulator-sortable')));
    }

    function start() {
        registerTree(document);
        refreshAllColumns();
        domObserver.observe(document.documentElement, { childList: true, subtree: true });
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(refreshAllColumns);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
