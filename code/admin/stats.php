<?php
require_once __DIR__ . '/securitycheck.php';
require_once __DIR__ . '/../settings.php';
require_once __DIR__ . '/tablecolumns.php';
require_once __DIR__ . '/dates.php';

global $db;
$gs = $db->get_common_settings();
$timeRange = Dates::get_time_range($gs['statistics']['timezone']);

$views = $gs['statistics']['views'] ?? [];
$views = is_array($views) ? array_values(array_filter(
    $views,
    static fn($view): bool => is_array($view)
        && isset($view['id'], $view['name'], $view['columns'], $view['groupby'])
        && is_array($view['columns'])
        && $view['columns'] !== []
        && is_array($view['groupby'])
        && $view['groupby'] !== []
)) : [];

$curViewId = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$currentView = null;
foreach ($views as $view) {
    if ((int)$view['id'] === $curViewId) {
        $currentView = $view;
        break;
    }
}
if ($currentView === null && $views !== []) {
    $currentView = $views[0];
    $curViewId = (int)$currentView['id'];
}

$dataset = [];
$tColumns = '[]';
$tName = '';
if ($currentView !== null) {
    $tName = (string)$currentView['name'];
    $tFilters = isset($currentView['filters']) && is_array($currentView['filters'])
        ? $currentView['filters']
        : [];
    $tOrderby = isset($currentView['orderby']) && is_array($currentView['orderby'])
        ? $currentView['orderby']
        : [];
    $dataset = $db->get_statistics(
        $currentView['columns'],
        $currentView['groupby'],
        null,
        $timeRange[0],
        $timeRange[1],
        $gs['statistics']['timezone'],
        $tFilters,
        $tOrderby
    );
    $tColumns = Tabulator::get_stats_columns($currentView['columns'], $tName, $currentView['groupby']);
}

$currentViewConfig = null;
if ($currentView !== null) {
    $currentViewConfig = [
        'id' => (int)$currentView['id'],
        'name' => (string)$currentView['name'],
        'columns' => $currentView['columns'],
        'groupby' => $currentView['groupby'],
        'filters' => isset($currentView['filters']) && is_array($currentView['filters']) && $currentView['filters'] !== []
            ? $currentView['filters']
            : new stdClass(),
        'orderby' => isset($currentView['orderby']) && is_array($currentView['orderby'])
            ? $currentView['orderby']
            : [],
    ];
}
?>
<!doctype html>
<html lang="en">
<?php include "head.php" ?>

<body>
    <?php include "header.php" ?>
    <div class="all-content-wrapper">
    <?php include __DIR__ . "/statstableeditor.html" ?>

    <style>
        .stats-empty-state {
            margin-top: 40px;
            padding: 48px 24px;
            border: 1px dashed #334155;
            border-radius: 10px;
            text-align: center;
            color: #94a3b8;
            font-size: 16px;
        }
    </style>

    <div class="buttons-block" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <button id="addNewView" title="Add new statistics view" class="btn btn-primary"><i
                    class="bi bi-plus-circle-fill"></i>&nbsp;View</button>
            <?php if ($views !== []) { ?>
            <span style="margin-left: 20px; display: inline-block;">
                <label for="viewSelector" style="color: white; font-weight: bold;">View:</label>
                <select id="viewSelector" class="form-control" style="width: 180px; display: inline-block; margin-left: 10px; background-color: #fff; color: #000; appearance: auto; -webkit-appearance: menulist; padding-right: 24px;">
                    <?php foreach ($views as $view) { ?>
                    <option value="<?=(int)$view['id']?>"<?=(int)$view['id'] === $curViewId ? ' selected' : ''?>><?=htmlspecialchars((string)$view['name'])?></option>
                    <?php } ?>
                </select>
            </span>
            <?php } ?>
        </div>
        <?php if ($currentView !== null) { ?>
        <div class="stats-toolbar-actions">
            <button id="editView" title="Edit view" class="btn btn-info" style="margin-left: 8px;"><i
                    class="bi bi-layout-three-columns"></i></button>
            <button id="downloadView" title="Download view as XLSX" class="btn btn-success" style="margin-left: 8px;"><i
                    class="bi bi-download"></i></button>
            <button id="deleteView" title="Delete view" class="btn btn-danger" style="margin-left: 8px;"><i
                    class="bi bi-trash-fill"></i></button>
        </div>
        <?php } ?>
    </div>

    <?php if ($currentView !== null) { ?>
    <div class="tabulator-scroll-wrapper">
    <div id="statsViewTable" style="clear: both;"></div>
    </div>
    <?php } else { ?>
    <div class="stats-empty-state">
        No statistics views yet. Create one to analyse traffic across campaigns.
    </div>
    <?php } ?>

    <script src="js/statsview.js"></script>
    <script>
        const currentView = <?= json_encode($currentViewConfig) ?>;
        let statsCatalogPromise = null;

        function fetchStatsCatalog() {
            if (!statsCatalogPromise) {
                statsCatalogPromise = fetch('clmnseditor.php?action=catalog')
                    .then(response => response.json())
                    .then(data => {
                        if (data.error) throw new Error(data.result || 'Catalog load failed');
                        return data;
                    });
            }
            return statsCatalogPromise;
        }

        async function openViewEditor(view) {
            let catalog;
            try {
                catalog = await fetchStatsCatalog();
            } catch (error) {
                alert('Error loading statistics catalog: ' + error.message);
                return;
            }

            const saveUrl = 'clmnseditor.php?action=saveview'
                + (view && view.id ? '&id=' + encodeURIComponent(view.id) : '');

            initializeStatsTableEditor(
                catalog.columns,
                view ? view.columns : [],
                catalog.dimensions,
                view ? view.groupby : [],
                view ? view.name : '',
                saveUrl,
                view ? view.filters : {},
                view ? view.orderby : [],
                catalog.statuses,
                [],
                {},
                {
                    redirectParam: 'view',
                    nameLabel: 'View Name',
                    entityLabel: 'view',
                    showMvt: false,
                }
            );

            $('#statsTableModal').modal({
                modalClass: 'ywbmodal',
                fadeDuration: 250,
                fadeDelay: 0.80,
                showClose: false
            });
        }

        document.getElementById('addNewView').onclick = () => openViewEditor(null);

        const viewSelector = document.getElementById('viewSelector');
        if (viewSelector) {
            viewSelector.addEventListener('change', function () {
                const url = new URL(window.location.href);
                url.searchParams.set('view', this.value);
                window.location.href = url.toString();
            });
        }

        <?php if ($currentView !== null) { ?>
        let statsViewData = <?= json_encode($dataset) ?>;
        let statsViewColumns = <?= $tColumns ?>;
        let statsViewTable = createStatsTable('#statsViewTable', statsViewColumns, statsViewData);

        statsViewTable.on("columnResized", async function (column) {
            const updatedColumn = { field: column.getField(), width: column.getWidth() };
            await fetch("clmnseditor.php?action=viewwidth&id=<?=$curViewId?>", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                },
                body: JSON.stringify(updatedColumn),
            });
        });

        document.getElementById('editView').onclick = () => openViewEditor(currentView);

        document.getElementById('downloadView').onclick = () => {
            downloadStatsTableXlsx(statsViewTable, statsViewData, currentView.name);
        };

        document.getElementById('deleteView').onclick = async () => {
            if (!confirm('Delete view "' + currentView.name + '"?')) return;
            try {
                const response = await fetch('clmnseditor.php?action=delview&id=' + encodeURIComponent(currentView.id));
                const data = await response.json();
                if (data.error) throw new Error(data.result || 'Delete failed');
                const url = new URL(window.location.href);
                url.searchParams.delete('view');
                window.location.href = url.toString();
            } catch (error) {
                alert('Error deleting view: ' + error.message);
            }
        };
        <?php } ?>
    </script>
    <br/>
    <br/>
    </div>
</body>

</html>
