import { renumberSteps, renumberPaths, getStepSection } from 'flows/templates';

var flowSortable = null;
var stepSortables = new Map();
var pathSortables = new Map();
var keyboardListenerBound = false;

function getPointerOptions() {
    return {
        forceFallback: true,
        fallbackOnBody: true,
        fallbackTolerance: 3,
        fallbackClass: 'flow-order-fallback'
    };
}

function rowStepSection(row) {
    if (row.dataset.pathIndex !== undefined) {
        return getStepSection(row.dataset.flowIndex, row.dataset.pathIndex, row.dataset.stepIndex);
    }
    return document.getElementById('sec-step-' + row.dataset.flowIndex + '-' + row.dataset.stepIndex);
}

function isTerminalRow(row) {
    var section = rowStepSection(row);
    var action = section ? section.querySelector('.flow-step-action:checked') : null;
    return !!action && action.value !== 'folder';
}

export function syncStepOrder(fi, pi) {
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    var pathSec = document.getElementById('sec-path-' + fi + '-' + pi);
    if (!list || !pathSec) return;
    var container = pathSec.querySelector('.path-steps-container');
    if (!container) return;
    Array.from(list.querySelectorAll('.step-list-row')).forEach(function (row) {
        var section = rowStepSection(row);
        if (section) container.appendChild(section);
    });
    renumberSteps(fi, pi);
}

export function syncPathOrder(fi) {
    var list = document.getElementById('paths-list-' + fi);
    var flowSec = document.getElementById('sec-flow-' + fi);
    if (!list || !flowSec) return;
    var boundary = flowSec.nextElementSibling;
    while (boundary && boundary.classList.contains('path-section') && boundary.dataset.flowIndex === String(fi)) {
        boundary = boundary.nextElementSibling;
    }
    var rows = Array.from(list.querySelectorAll('.path-list-row'));
    rows.forEach(function (row) {
        var sec = document.getElementById('sec-path-' + fi + '-' + row.dataset.pathIndex);
        if (sec) flowSec.parentNode.insertBefore(sec, boundary);
    });
    var flowNav = document.querySelector('.flow-nav-item[data-flow-index="' + fi + '"]');
    if (flowNav) {
        var navBoundary = flowNav.nextElementSibling;
        while (navBoundary && navBoundary.classList.contains('path-nav-item') && navBoundary.dataset.flowIndex === String(fi)) {
            navBoundary = navBoundary.nextElementSibling;
        }
        rows.forEach(function (row) {
            var nav = document.querySelector('.path-nav-item[data-flow-index="' + fi + '"][data-path-index="' + row.dataset.pathIndex + '"]');
            if (nav) flowNav.parentNode.insertBefore(nav, navBoundary);
        });
    }
    renumberPaths(fi);
}

export function syncFlowOrder() {
    var list = document.getElementById('flows-list');
    if (!list) return;

    var rows = Array.from(list.querySelectorAll('.flow-list-row'));
    var scriptsSection = document.getElementById('sec-scripts');
    var jsGateSection = document.getElementById('sec-js-bot-detection');
    var jsGateMoved = false;
    if (scriptsSection) {
        rows.forEach(function (row) {
            var fi = row.dataset.flowIndex;
            if (!jsGateMoved && row.dataset.flowType === 'offer' && jsGateSection) {
                scriptsSection.parentNode.insertBefore(jsGateSection, scriptsSection);
                jsGateMoved = true;
            }
            var flowSection = document.getElementById('sec-flow-' + fi);
            if (flowSection) scriptsSection.parentNode.insertBefore(flowSection, scriptsSection);
            document.querySelectorAll('.path-section[data-flow-index="' + fi + '"]').forEach(function (section) {
                scriptsSection.parentNode.insertBefore(section, scriptsSection);
            });
            document.querySelectorAll('.step-section[data-flow-index="' + fi + '"][data-flow-type="safe"]').forEach(function (section) {
                scriptsSection.parentNode.insertBefore(section, scriptsSection);
            });
        });
    }

    var conversionsNav = document.querySelector('a[href="#sec-conversions"]');
    var navBoundary = conversionsNav ? conversionsNav.closest('li') : null;
    var jsGateNav = document.querySelector('.js-gate-nav-item');
    var jsGateNavMoved = false;
    if (navBoundary) {
        rows.forEach(function (row) {
            var fi = row.dataset.flowIndex;
            if (!jsGateNavMoved && row.dataset.flowType === 'offer' && jsGateNav) {
                navBoundary.parentNode.insertBefore(jsGateNav, navBoundary);
                jsGateNavMoved = true;
            }
            var flowNav = document.querySelector('.flow-nav-item[data-flow-index="' + fi + '"]');
            if (flowNav) navBoundary.parentNode.insertBefore(flowNav, navBoundary);
            document.querySelectorAll('.path-nav-item[data-flow-index="' + fi + '"]').forEach(function (pathNav) {
                navBoundary.parentNode.insertBefore(pathNav, navBoundary);
            });
        });
    }
}

function canMoveFlow(evt) {
    var draggedType = evt.dragged.dataset.flowType;
    if (evt.related.hasAttribute('data-js-gate')) {
        return draggedType === 'safe' && !evt.willInsertAfter;
    }
    if (evt.related.dataset.system && evt.willInsertAfter) return false;
    return !evt.related.dataset.flowType || evt.related.dataset.flowType === draggedType;
}

function canMoveStep(evt) {
    if (isTerminalRow(evt.dragged)) return false;
    if (isTerminalRow(evt.related) && evt.willInsertAfter) return false;
    return true;
}

export function initializeStepSortable(fi, pi) {
    var key = String(fi) + '-' + String(pi);
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!list || typeof Sortable === 'undefined' || stepSortables.has(key)) return;

    var sortable = new Sortable(list, Object.assign(getPointerOptions(), {
        animation: 160,
        draggable: '.step-list-row',
        handle: '.step-drag-handle:not(.is-disabled)',
        ghostClass: 'flow-order-ghost',
        chosenClass: 'flow-order-chosen',
        dragClass: 'flow-order-drag',
        onMove: canMoveStep,
        onStart: function (evt) {
            evt.item.querySelector('.step-drag-handle')?.setAttribute('aria-grabbed', 'true');
        },
        onEnd: function (evt) {
            evt.item.querySelector('.step-drag-handle')?.removeAttribute('aria-grabbed');
            if (evt.oldIndex !== evt.newIndex) syncStepOrder(fi, pi);
        }
    }));
    stepSortables.set(key, sortable);
}

export function initializePathSortable(fi) {
    var list = document.getElementById('paths-list-' + fi);
    if (!list || typeof Sortable === 'undefined' || pathSortables.has(String(fi))) return;

    var sortable = new Sortable(list, Object.assign(getPointerOptions(), {
        animation: 160,
        draggable: '.path-list-row',
        handle: '.path-drag-handle:not(.is-disabled)',
        ghostClass: 'flow-order-ghost',
        chosenClass: 'flow-order-chosen',
        dragClass: 'flow-order-drag',
        onStart: function (evt) {
            evt.item.querySelector('.path-drag-handle')?.setAttribute('aria-grabbed', 'true');
        },
        onEnd: function (evt) {
            evt.item.querySelector('.path-drag-handle')?.removeAttribute('aria-grabbed');
            if (evt.oldIndex !== evt.newIndex) syncPathOrder(fi);
        }
    }));
    pathSortables.set(String(fi), sortable);
}

function moveRowByKeyboard(handle, direction) {
    if (handle.classList.contains('is-disabled')) return;

    var stepRow = handle.closest('.step-list-row:not(.path-list-row)');
    if (stepRow) {
        var targetStep = direction < 0 ? stepRow.previousElementSibling : stepRow.nextElementSibling;
        if (!targetStep || !targetStep.classList.contains('step-list-row')) return;
        if (direction > 0 && isTerminalRow(targetStep)) return;
        if (direction < 0) {
            stepRow.parentNode.insertBefore(stepRow, targetStep);
        } else {
            stepRow.parentNode.insertBefore(targetStep, stepRow);
        }
        syncStepOrder(stepRow.dataset.flowIndex, stepRow.dataset.pathIndex);
        handle.focus();
        return;
    }

    var pathRow = handle.closest('.path-list-row');
    if (pathRow) {
        var targetPath = direction < 0 ? pathRow.previousElementSibling : pathRow.nextElementSibling;
        if (!targetPath || !targetPath.classList.contains('path-list-row')) return;
        if (direction < 0) {
            pathRow.parentNode.insertBefore(pathRow, targetPath);
        } else {
            pathRow.parentNode.insertBefore(targetPath, pathRow);
        }
        syncPathOrder(pathRow.dataset.flowIndex);
        handle.focus();
        return;
    }

    var flowRow = handle.closest('.flow-list-row');
    if (!flowRow) return;
    var targetFlow = direction < 0 ? flowRow.previousElementSibling : flowRow.nextElementSibling;
    if (!targetFlow || !targetFlow.classList.contains('flow-list-row')) return;
    if (direction > 0 && (targetFlow.dataset.system || targetFlow.dataset.flowType !== flowRow.dataset.flowType)) return;
    if (direction < 0 && targetFlow.dataset.flowType !== flowRow.dataset.flowType) return;
    if (direction < 0) {
        flowRow.parentNode.insertBefore(flowRow, targetFlow);
    } else {
        flowRow.parentNode.insertBefore(targetFlow, flowRow);
    }
    syncFlowOrder();
    handle.focus();
}

function handleReorderKeydown(event) {
    var handle = event.target.closest('.reorder-handle');
    if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
    event.preventDefault();
    moveRowByKeyboard(handle, event.key === 'ArrowUp' ? -1 : 1);
}

export function initializeFlowReordering() {
    var list = document.getElementById('flows-list');
    if (list && typeof Sortable !== 'undefined' && !flowSortable) {
        flowSortable = new Sortable(list, Object.assign(getPointerOptions(), {
            animation: 160,
            draggable: '.flow-list-row',
            handle: '.flow-drag-handle:not(.is-disabled)',
            ghostClass: 'flow-order-ghost',
            chosenClass: 'flow-order-chosen',
            dragClass: 'flow-order-drag',
            onMove: canMoveFlow,
            onStart: function (evt) {
                evt.item.querySelector('.flow-drag-handle')?.setAttribute('aria-grabbed', 'true');
            },
            onEnd: function (evt) {
                evt.item.querySelector('.flow-drag-handle')?.removeAttribute('aria-grabbed');
                if (evt.oldIndex !== evt.newIndex) syncFlowOrder();
            }
        }));
    }

    document.querySelectorAll('.paths-list').forEach(function (pathList) {
        initializePathSortable(pathList.id.replace('paths-list-', ''));
    });
    document.querySelectorAll('.steps-list:not(.paths-list)').forEach(function (stepList) {
        var parts = stepList.id.replace('steps-list-', '').split('-');
        if (parts.length === 2) {
            initializeStepSortable(parts[0], parts[1]);
        }
    });
    if (!keyboardListenerBound) {
        document.addEventListener('keydown', handleReorderKeydown);
        keyboardListenerBound = true;
    }
}
