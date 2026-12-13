<?php
require_once __DIR__ . '/../paths.php';
//fix for Apache Multiviews and/or PHP Development Server
if ($_SERVER['SCRIPT_NAME'] !== $_SERVER['PHP_SELF']) {
    http_response_code(404);
    exit("Not Found");
}
//we always need a slash at the end of the url, otherwise links will not work properly
$url = $_SERVER['REQUEST_URI'];
$urlPath = parse_url($url, PHP_URL_PATH);
$urlPath = is_string($urlPath) ? $urlPath : $url;
if (str_ends_with($urlPath, '/' . get_admin_path_segment())){
    header("Location: " . $url . "/");
    exit();
}

require_once __DIR__ . '/securitycheck.php';
require_once __DIR__ . '/../db/db.php';
require_once __DIR__ . '/clmns.php';
require_once __DIR__ . '/tablecolumns.php';
require_once __DIR__ . '/dates.php';

$gs = $db->get_common_settings();
$savedFilters = $gs['statistics']['campaignsFilters'] ?? [];
$hasActiveFilters = !empty($savedFilters) && !empty($savedFilters['rules']);
$calendarDates = Dates::get_calend_dates();
?>
<!doctype html>
<html lang="en">
<?php include __DIR__ . "/head.php" ?>
<body class="dashboard-page">
    <?php include __DIR__ . "/header.php" ?>
    <div class="all-content-wrapper dashboard-content" id="dashboardContent">
        <div class="toolbar">
            <div class="toolbar-group toolbar-primary">
                <button id="newCampaign" title="Create new campaign" class="btn btn-primary"><i
                        class="bi bi-plus-circle-fill"></i> Campaign</button>
                <a id="openStatistics" href="stats.php?startdate=<?=urlencode($calendarDates[0])?>&amp;enddate=<?=urlencode($calendarDates[1])?>"
                   title="Open statistics across all campaigns" class="btn btn-info"><i
                        class="bi bi-bar-chart-line-fill"></i> Statistics</a>
            </div>
            <div class="system-status" id="systemStatus" role="status" aria-live="polite">
                <button type="button" class="system-status-toggle" id="systemStatusToggle" aria-expanded="false"
                        aria-controls="systemStatusPanel" title="System status">
                    <i class="bi bi-hdd-network" aria-hidden="true"></i>
                    <span class="system-status-summary" id="systemStatusSummary">System</span>
                    <span class="system-status-dot" aria-hidden="true"></span>
                    <i class="bi bi-chevron-down system-status-caret" aria-hidden="true"></i>
                </button>
                <div class="system-status-panel" id="systemStatusPanel">
                    <span class="system-status-item" id="statusFree" title="Free space on the disk containing YellowTDS">
                        <i class="bi bi-device-hdd" aria-hidden="true"></i>
                        <span class="system-status-label">Free:</span>
                        <span class="system-status-value" id="statusFreeValue">…</span>
                    </span>
                    <span class="system-status-separator" aria-hidden="true"></span>
                    <a class="system-status-item" id="statusDatabase" href="database.php?startdate=<?=urlencode($calendarDates[0])?>&amp;enddate=<?=urlencode($calendarDates[1])?>" title="Open SQLite database maintenance">
                        <i class="bi bi-database" aria-hidden="true"></i>
                        <span class="system-status-label">DB:</span>
                        <span class="system-status-value" id="statusDatabaseValue">…</span>
                    </a>
                    <span class="system-status-separator" aria-hidden="true"></span>
                    <span class="system-status-item" id="statusCache" title="All files in the configured cache directory, including landing and safe pages">
                        <i class="bi bi-folder2-open" aria-hidden="true"></i>
                        <span class="system-status-label">Cache:</span>
                        <span class="system-status-value" id="statusCacheValue">…</span>
                    </span>
                    <span class="system-status-separator" aria-hidden="true"></span>
                    <a class="system-status-item" id="statusLogs" href="logs.php" title="Open YellowTDS server logs">
                        <i class="bi bi-journal-text" aria-hidden="true"></i>
                        <span class="system-status-label">Logs:</span>
                        <span class="system-status-value" id="statusLogsValue">…</span>
                    </a>
                </div>
            </div>
            <div class="toolbar-group toolbar-actions">
                <button id="refreshCampaigns" title="Refresh data" class="btn btn-info btn-icon"><i
                        class="bi bi-arrow-clockwise"></i></button>
                <button id="resetFilters" title="Reset all filters" class="btn btn-outline-danger btn-icon" style="<?= $hasActiveFilters ? '' : 'display:none;' ?>"><i
                        class="bi bi-funnel"></i></button>
                <button id="columnsSelect" title="Select and order columns" class="btn btn-info btn-icon"><i
                        class="bi bi-layout-three-columns"></i></button>
                <button id="downloadCsv" title="Download table as XLSX" class="btn btn-success btn-icon"><i
                        class="bi bi-download"></i></button>
            </div>
        </div>
        <div class="campaign-table-shell">
            <div id="campaigns"></div>
        </div>
    </div>
    <style>
        .camp-name-cell {
            display: flex;
            align-items: center;
            width: 100%;
            gap: 4px;
        }
        .camp-name-link {
            flex: 1;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .camp-menu-btn {
            flex: 0 0 auto;
            background: none;
            border: none;
            color: #8a9bb5;
            cursor: pointer;
            padding: 0 2px;
            font-size: 14px;
            line-height: 1;
            transition: color 0.15s;
        }
        .camp-menu-btn:hover {
            color: #60a5fa;
        }
        .dashboard-page {
            overflow: hidden;
        }
        .dashboard-content {
            display: flex;
            flex-direction: column;
            min-height: 220px;
        }
        .campaign-table-shell {
            flex: 1 1 auto;
            min-height: 0;
        }
        #campaigns {
            height: 100%;
        }
    </style>
    <script>
        function resizeDashboard() {
            const dashboard = document.getElementById('dashboardContent');
            const top = dashboard.getBoundingClientRect().top;
            dashboard.style.height = `${Math.max(220, Math.floor(window.innerHeight - top - 5))}px`;
        }

        resizeDashboard();

        let tableColumns = <?= Tabulator::get_campaigns_columns($gs['statistics']['table']) ?>;
        const compactQuery = window.matchMedia('(max-width: 768px)');
        let table = null;
        let campaignsData = [];

        // Narrow screens hide the columns that do not fit and show them as metric cards instead.
        function collapseFormatter(data) {
            if (!data.length) return '';
            const grid = document.createElement('div');
            grid.className = 'camp-metrics';
            data.forEach(item => {
                const metric = document.createElement('div');
                metric.className = 'camp-metric';
                const label = document.createElement('span');
                label.className = 'camp-metric-label';
                label.textContent = item.title;
                const value = document.createElement('span');
                value.className = 'camp-metric-value';
                if (item.value instanceof Node) {
                    value.appendChild(item.value);
                } else {
                    value.innerHTML = item.value;
                }
                metric.append(label, value);
                grid.appendChild(metric);
            });
            return grid;
        }

        function buildColumns(compact) {
            if (!compact) return tableColumns;

            const columns = tableColumns.map(column => ({ ...column }));
            const nameIndex = columns.findIndex(column => column.field === 'name');
            const insertAt = nameIndex >= 0 ? nameIndex : 0;
            if (nameIndex >= 0) {
                // responsive: 0 keeps the campaign name visible at any width.
                columns[nameIndex] = { ...columns[nameIndex], responsive: 0, width: 170, minWidth: 130 };
            }
            columns.splice(insertAt, 0, {
                title: '',
                formatter: 'responsiveCollapse',
                headerSort: false,
                width: 44,
                minWidth: 44,
                hozAlign: 'center',
                headerHozAlign: 'center',
                cssClass: 'camp-collapse-cell',
                responsive: 0,
            });
            return columns;
        }

        function saveColumnWidth(column) {
            const field = column.getField();
            if (!field) return; // the collapse toggle column has no field to store
            const updatedColumn = { field: field, width: column.getWidth() };
            fetch("clmnseditor.php?action=width&table=campaigns", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                },
                body: JSON.stringify(updatedColumn),
            });
        }

        function buildTable() {
            const compact = compactQuery.matches;
            if (table) table.destroy();
            table = new Tabulator('#campaigns', {
                layout: compact ? "fitDataFill" : "fitColumns",
                columns: buildColumns(compact),
                pagination: false,
                height: "100%",
                data: campaignsData,
                columnDefaults: {
                    tooltip: true,
                },
                columnCalcs: "both",
                responsiveLayout: compact ? "collapse" : false,
                responsiveLayoutCollapseStartOpen: false,
                responsiveLayoutCollapseFormatter: collapseFormatter,
                dependencies:{
                    XLSX:XLSX,
                }
            });
            table.on("columnResized", saveColumnWidth);
        }

        buildTable();

        async function loadCampaignsData() {
            const response = await fetch(getDateFilteredUrl('campaignsdata.php'), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });
            const payload = await response.json();
            if (payload.error) throw new Error(payload.error);
            campaignsData = payload.data;
            await table.setData(campaignsData);
        }

        async function refreshCampaignsData() {
            const button = document.getElementById('refreshCampaigns');
            button.disabled = true;
            button.classList.add('is-refreshing');
            try {
                await loadCampaignsData();
            } catch (error) {
                alert('Error refreshing data: ' + error.message);
            } finally {
                button.disabled = false;
                button.classList.remove('is-refreshing');
            }
        }

        let dashboardResizeTimer;
        window.addEventListener('resize', function () {
            clearTimeout(dashboardResizeTimer);
            dashboardResizeTimer = setTimeout(function () {
                resizeDashboard();
                table.redraw(true);
            }, 80);
        });

        // The compact layout needs its own columns, so the table is rebuilt when the breakpoint is crossed.
        compactQuery.addEventListener('change', function () {
            buildTable();
            resizeDashboard();
        });

        function formatStatusBytes(bytes) {
            if (!Number.isFinite(bytes) || bytes < 0) return '—';
            if (bytes === 0) return '0 B';
            const units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
            const unitIndex = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
            const value = bytes / Math.pow(1024, unitIndex);
            const maximumFractionDigits = unitIndex === 0 ? 0 : 1;
            return `${new Intl.NumberFormat(undefined, { maximumFractionDigits }).format(value)} ${units[unitIndex]}`;
        }

        const statusLevelRank = { normal: 0, unavailable: 1, warning: 2, critical: 3 };

        function setStatusValue(name, metric) {
            const item = document.getElementById(`status${name}`);
            const value = document.getElementById(`status${name}Value`);
            item.classList.toggle('status-unavailable', !metric || metric.available === false);
            value.textContent = metric && metric.available !== false ? formatStatusBytes(metric.bytes) : '—';
            return !metric || metric.available === false ? 'unavailable' : 'normal';
        }

        // The collapsed status button shows the free space and a dot coloured by the worst metric.
        function setStatusSummary(level, text) {
            const toggle = document.getElementById('systemStatusToggle');
            toggle.classList.remove('status-warning', 'status-critical', 'status-unavailable');
            if (level !== 'normal') toggle.classList.add(`status-${level}`);
            document.getElementById('systemStatusSummary').textContent = text;
        }

        function initStatusToggle() {
            const status = document.getElementById('systemStatus');
            const toggle = document.getElementById('systemStatusToggle');
            const setOpen = open => {
                status.classList.toggle('is-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            };

            toggle.addEventListener('click', event => {
                event.stopPropagation();
                setOpen(!status.classList.contains('is-open'));
            });
            document.addEventListener('click', event => {
                if (!status.contains(event.target)) setOpen(false);
            });
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') setOpen(false);
            });
        }

        async function loadSystemStatus() {
            const freeItem = document.getElementById('statusFree');
            const freeValue = document.getElementById('statusFreeValue');
            try {
                const response = await fetch('systemstatus.php', { headers: { 'Accept': 'application/json' } });
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                const status = await response.json();
                if (status.error) throw new Error(status.error);

                const disk = status.disk || {};
                freeItem.classList.remove('status-warning', 'status-critical', 'status-unavailable');
                freeItem.classList.add(`status-${disk.level || 'unavailable'}`);
                const freeText = Number.isFinite(disk.freeBytes) && Number.isFinite(disk.freePercent)
                    ? `${formatStatusBytes(disk.freeBytes)} (${new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 }).format(disk.freePercent)}%)`
                    : '—';
                freeValue.textContent = freeText;

                const levels = [
                    disk.level || 'unavailable',
                    setStatusValue('Database', status.database),
                    setStatusValue('Cache', status.cache),
                    setStatusValue('Logs', status.logs),
                ];
                const worstLevel = levels.reduce((worst, level) =>
                    (statusLevelRank[level] ?? 0) > (statusLevelRank[worst] ?? 0) ? level : worst, 'normal');
                setStatusSummary(worstLevel, disk.freeBytes ? `${formatStatusBytes(disk.freeBytes)} free` : 'System');
            } catch (error) {
                document.querySelectorAll('.system-status-item').forEach(item => item.classList.add('status-unavailable'));
                document.querySelectorAll('.system-status-value').forEach(value => value.textContent = '—');
                document.getElementById('systemStatus').title = `System status unavailable: ${error.message}`;
                setStatusSummary('unavailable', 'System');
            }
        }
    </script>
    <?php include __DIR__ . "/clmnspopup.html" ?>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            initStatusToggle();
            loadSystemStatus();
            refreshCampaignsData();
            document.getElementById("refreshCampaigns").onclick = refreshCampaignsData;
            document.getElementById("newCampaign").onclick = async () => {
                let campName = prompt("Enter new campaign name:");
                if (campName)
                    await campEditor('add', null, campName);
            };

            document.getElementById("downloadCsv").onclick = () => {
                table.download("xlsx", `Campaigns${getDateSuffix()}.xlsx`);
            };
            document.getElementById("resetFilters").onclick = async () => {
                try {
                    await fetch("clmnseditor.php?action=savecolumns&table=campaigns", {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ columns: <?= json_encode(array_map(fn($c) => is_array($c) ? $c['field'] : $c, $gs['statistics']['table'])) ?>, filters: {} })
                    });
                    window.location.reload();
                } catch(e) { alert('Error resetting filters: ' + e.message); }
            };
            document.getElementById("columnsSelect").onclick = async () => {
                let availableClmns = <?= json_encode(AvailableColumns::get_columns_for_type('stats')) ?>;
                let selectedClmns = <?= json_encode($gs['statistics']['table']) ?>;
                let existingFilters = <?= json_encode($savedFilters) ?>;
                addColumnsToList(selectedClmns, availableClmns, existingFilters, {
                    showParamButton: false,
                    filterFields: <?= json_encode(AvailableColumns::get_filter_fields_for_type('campaigns')) ?>
                });
                setSaveButtonHandler("clmnseditor.php?action=savecolumns&table=campaigns");
                $('#columnModal').modal({
                    modalClass: 'ywbmodal',
                    fadeDuration: 250,
                    fadeDelay: 0.80,
                    showClose: false
                });
            }
        });
    </script>
</body>

</html>
