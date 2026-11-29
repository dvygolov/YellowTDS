import { renumberSteps } from 'flows/templates';

var flowSortable = null;
var stepSortables = new Map();
var keyboardListenerBound = false;

function getPointerOptions() {
    return {
        forceFallback: true,
        fallbackOnBody: true,
        fallbackTolerance: 3,
        fallbackClass: 'flow-order-fallback'
    };
}

function getStepSection(row) {
    return document.getElementById('sec-step-' + row.dataset.flowIndex + '-' + row.dataset.stepIndex);
}

function isTerminalRow(row) {
    var section = getStepSection(row);
    var action = section ? section.querySelector('.flow-step-action:checked') : null;
    return !!action && action.value !== 'folder';
}

function getStepBoundary(flowSection, fi) {
    var boundary = flowSection ? flowSection.nextElementSibling : null;
    while (boundary && boundary.classList.contains('step-section') && boundary.dataset.flowIndex === String(fi)) {
        boundary = boundary.nextElementSibling;
    }
    return boundary;
}

export function syncStepOrder(fi) {
    var list = document.getElementById('steps-list-' + fi);
    var flowSection = document.getElementById('sec-flow-' + fi);
    if (!list || !flowSection) return;

    var rows = Array.from(list.querySelectorAll('.step-list-row'));
    var boundary = getStepBoundary(flowSection, fi);
    var parent = flowSection.parentNode;
    rows.forEach(function (row) {
        var section = getStepSection(row);
        if (section) parent.insertBefore(section, boundary);
    });

    var flowNav = document.querySelector('.flow-nav-item[data-flow-index="' + fi + '"]');
    if (flowNav) {
        var navBoundary = flowNav.nextElementSibling;
        while (navBoundary && navBoundary.classList.contains('step-nav-item') && navBoundary.dataset.flowIndex === String(fi)) {
            navBoundary = navBoundary.nextElementSibling;
        }
        rows.forEach(function (row) {
            var nav = document.querySelector('.step-nav-item[data-flow-index="' + fi + '"][data-step-index="' + row.dataset.stepIndex + '"]');
            if (nav) flowNav.parentNode.insertBefore(nav, navBoundary);
        });
    }

    renumberSteps(fi);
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
            if (row.dataset.flowType === 'offer') document.querySelectorAll('.step-section[data-flow-index="' + fi + '"]').forEach(function (section) {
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
            document.querySelectorAll('.step-nav-item[data-flow-index="' + fi + '"]').forEach(function (stepNav) {
                navBoundary.parentNode.insertBefore(stepNav, navBoundary);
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

export function initializeStepSortable(fi) {
    var list = document.getElementById('steps-list-' + fi);
    if (!list || typeof Sortable === 'undefined' || stepSortables.has(String(fi))) return;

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
            if (evt.oldIndex !== evt.newIndex) syncStepOrder(fi);
        }
    }));
    stepSortables.set(String(fi), sortable);
}

function moveRowByKeyboard(handle, direction) {
    if (handle.classList.contains('is-disabled')) return;
    var stepRow = handle.closest('.step-list-row');
    if (stepRow) {
        if (handle.classList.contains('is-disabled')) return;
        var targetStep = direction < 0 ? stepRow.previousElementSibling : stepRow.nextElementSibling;
        if (!targetStep || !targetStep.classList.contains('step-list-row')) return;
        if (direction > 0 && isTerminalRow(targetStep)) return;
        if (direction < 0) {
            stepRow.parentNode.insertBefore(stepRow, targetStep);
        } else {
            stepRow.parentNode.insertBefore(targetStep, stepRow);
        }
        syncStepOrder(stepRow.dataset.flowIndex);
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

    document.querySelectorAll('.steps-list').forEach(function (stepList) {
        initializeStepSortable(stepList.id.replace('steps-list-', ''));
    });
    if (!keyboardListenerBound) {
        document.addEventListener('keydown', handleReorderKeydown);
        keyboardListenerBound = true;
    }
}
