var sidebar = document.querySelector('.camp-sidebar');
var storageKey = 'yellowtds:campaign-nav:' + (sidebar ? sidebar.dataset.campaignId : 'unknown');

function loadTreeState() {
    try {
        var saved = JSON.parse(localStorage.getItem(storageKey) || '{}');
        return {
            flowsCollapsed: saved.flowsCollapsed === true,
            collapsedFlows: Array.isArray(saved.collapsedFlows) ? saved.collapsedFlows.filter(function (key) { return typeof key === 'string'; }) : []
        };
    } catch (error) {
        return { flowsCollapsed: false, collapsedFlows: [] };
    }
}

var treeState = loadTreeState();

function saveTreeState() {
    try {
        localStorage.setItem(storageKey, JSON.stringify(treeState));
    } catch (error) {
        // Navigation remains functional when browser storage is unavailable.
    }
}

function getFlowKey(flowItem) {
    return flowItem.dataset.flowKey || flowItem.querySelector('a')?.textContent.trim() || flowItem.dataset.flowIndex;
}

function getFlowSteps(flowItem) {
    return Array.from(sidebar.querySelectorAll('.path-nav-item[data-flow-index="' + flowItem.dataset.flowIndex + '"], .step-nav-item[data-flow-index="' + flowItem.dataset.flowIndex + '"]'));
}

function getVisibleFlowSteps(flowItem) {
    return getFlowSteps(flowItem).filter(function (stepItem) {
        return !stepItem.classList.contains('path-nav-item-inactive');
    });
}

function updateToggle(toggle, expanded, hasChildren, label) {
    if (!toggle) return;
    var parent = toggle.closest('.nav-tree-parent');
    if (parent) parent.classList.toggle('has-tree-children', hasChildren);
    toggle.hidden = !hasChildren;
    toggle.disabled = !hasChildren;
    toggle.setAttribute('aria-expanded', hasChildren && expanded ? 'true' : 'false');
    toggle.setAttribute('aria-label', (expanded ? 'Collapse ' : 'Expand ') + label);
    toggle.title = (expanded ? 'Collapse ' : 'Expand ') + label;
    var icon = toggle.querySelector('i');
    if (icon) icon.className = 'bi ' + (expanded ? 'bi-dash-square' : 'bi-plus-square');
}

function applyTreeState() {
    if (!sidebar) return;

    var flowItems = Array.from(sidebar.querySelectorAll('.flow-nav-item'));
    var rootExpanded = !treeState.flowsCollapsed;
    updateToggle(sidebar.querySelector('[data-tree-toggle="flows"]'), rootExpanded, flowItems.length > 0, 'flows');
    var jsGateNav = sidebar.querySelector('.js-gate-nav-item');
    if (jsGateNav) jsGateNav.hidden = !rootExpanded;

    flowItems.forEach(function (flowItem) {
        var flowKey = getFlowKey(flowItem);
        var steps = getFlowSteps(flowItem);
        var flowExpanded = !treeState.collapsedFlows.includes(flowKey);
        flowItem.hidden = !rootExpanded;
        updateToggle(flowItem.querySelector('[data-tree-toggle="paths"]') || flowItem.querySelector('[data-tree-toggle="steps"]'), flowExpanded, getVisibleFlowSteps(flowItem).length > 0, 'paths for ' + flowKey);
        steps.forEach(function (stepItem) {
            stepItem.hidden = !rootExpanded || !flowExpanded;
        });
    });
}

function expandTargetPath(targetId) {
    if (!sidebar) return;
    if (!/^sec-(flow-|path-|step-|js-bot-detection)/.test(targetId)) return;
    treeState.flowsCollapsed = false;
    var stepMatch = targetId.match(/^sec-step-(.+)-(\d+)-(\d+)$/) || targetId.match(/^sec-step-(.+)-(\d+)$/);
    var pathMatch = targetId.match(/^sec-path-(.+)-(\d+)$/);
    var flowIndex = stepMatch ? stepMatch[1] : (pathMatch ? pathMatch[1] : null);
    if (flowIndex !== null) {
        var flowItem = sidebar.querySelector('.flow-nav-item[data-flow-index="' + flowIndex + '"]');
        if (flowItem) {
            var flowKey = getFlowKey(flowItem);
            treeState.collapsedFlows = treeState.collapsedFlows.filter(function (key) { return key !== flowKey; });
        }
    }
    saveTreeState();
    applyTreeState();
}

export function refreshCampaignNavTree() {
    applyTreeState();
}

export function showSection(targetId) {
    expandTargetPath(targetId);
    document.querySelectorAll('.camp-section').forEach(function (s) {
        s.classList.toggle('active', s.id === targetId);
    });
    document.querySelectorAll('.camp-sidebar a').forEach(function (link) {
        link.classList.toggle('active', link.getAttribute('href') === '#' + targetId);
    });
    updateMobileTitle(targetId);
}

// Window export for backward compat
window.showSection = showSection;
window.refreshCampaignNavTree = refreshCampaignNavTree;

/* Mobile drawer: the sidebar slides in over the content and closes after a section is picked. */
var campLayout = document.querySelector('.camp-layout');
var campNavOpen = document.getElementById('campNavOpen');
var campNavClose = document.getElementById('campNavClose');
var campNavBackdrop = document.getElementById('campNavBackdrop');
var campMobileTitle = document.getElementById('campMobileTitle');

function setNavOpen(open) {
    if (!campLayout) return;
    campLayout.classList.toggle('is-nav-open', open);
    document.body.classList.toggle('camp-nav-locked', open);
    if (campNavOpen) campNavOpen.setAttribute('aria-expanded', open ? 'true' : 'false');
}

function updateMobileTitle(targetId) {
    if (!campMobileTitle) return;
    var link = sidebar.querySelector('a[href="#' + targetId + '"]');
    campMobileTitle.textContent = link ? link.textContent.trim() : '';
}

if (campNavOpen) campNavOpen.addEventListener('click', function () { setNavOpen(true); });
if (campNavClose) campNavClose.addEventListener('click', function () { setNavOpen(false); });
if (campNavBackdrop) campNavBackdrop.addEventListener('click', function () { setNavOpen(false); });
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setNavOpen(false);
});

sidebar.addEventListener('click', function (e) {
    var toggle = e.target.closest('.campaign-nav-toggle');
    if (toggle) {
        e.preventDefault();
        e.stopPropagation();
        if (toggle.dataset.treeToggle === 'safe-pages') {
            treeState.safePagesCollapsed = !treeState.safePagesCollapsed;
        } else if (toggle.dataset.treeToggle === 'flows') {
            treeState.flowsCollapsed = !treeState.flowsCollapsed;
        } else {
            var flowItem = toggle.closest('.flow-nav-item');
            if (!flowItem) return;
            var flowKey = getFlowKey(flowItem);
            if (treeState.collapsedFlows.includes(flowKey)) {
                treeState.collapsedFlows = treeState.collapsedFlows.filter(function (key) { return key !== flowKey; });
            } else {
                treeState.collapsedFlows.push(flowKey);
            }
        }
        saveTreeState();
        applyTreeState();
        return;
    }

    var link = e.target.closest('a');
    if (!link) return;
    e.preventDefault();
    var targetId = link.getAttribute('href').substring(1);
    showSection(targetId);
    history.replaceState(null, '', '#' + targetId);
    setNavOpen(false);
});

var hash = location.hash.substring(1);
applyTreeState();
if (hash && document.getElementById(hash)) {
    showSection(hash);
} else {
    var first = document.querySelector('.camp-section');
    if (first) showSection(first.id);
}
