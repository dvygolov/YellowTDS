import { getFlowDist, redistributeWeights, redistributeWeightsAfterDelete } from 'flows/weights';
import {
    buildFolderRow, buildRedirectRow, buildCurlRow, buildErrorRow,
    buildFlowSection, buildStepSection, buildStepListRow, buildPathListRow, buildPathSection,
    getPathSection, getStepSection, renumberSteps, renumberPaths,
    updateStepListInfo, updateStepControls, updatePathListRow
} from 'flows/templates';
import { openFolderPicker } from 'flows/folder-picker';
import { handleZipUpload } from 'flows/zip-upload';
import { initializeStepSortable, initializePathSortable } from 'flows/reordering';

// ── State ──
var flowCounter = 0;

export function initFlowCounter() {
    flowCounter = document.querySelectorAll('.flow-list-row').length;
}

function getFlowName(fi) {
    var row = document.querySelector('.flow-list-row[data-flow-index="' + fi + '"]');
    var inp = row ? row.querySelector('.flow-name-label') : null;
    return inp ? inp.value : 'Flow';
}

function uniquePathName(fi, base) {
    var existing = [];
    document.querySelectorAll('.path-section[data-flow-index="' + fi + '"] .path-name-input').forEach(function (inp) {
        existing.push(inp.value);
    });
    if (existing.indexOf(base) === -1) return base;
    var n = 2;
    while (existing.indexOf(base + ' (' + n + ')') !== -1) n++;
    return base + ' (' + n + ')';
}

// ═══════════════════════════════════════════
// CHANGE handlers
// ═══════════════════════════════════════════

// ── Toggle step action blocks ──
export function handleStepActionChange(e) {
    var sec = e.target.closest('.step-section');
    if (!sec) return;
    var folders = sec.querySelector('.flow-step-folders');
    var redirects = sec.querySelector('.flow-step-redirects');
    var error = sec.querySelector('.flow-step-error');
    var curls = sec.querySelector('.flow-step-curls');
    if (folders) folders.style.display = e.target.value === 'folder' ? 'block' : 'none';
    if (redirects) redirects.style.display = e.target.value === 'redirect' ? 'block' : 'none';
    if (error) error.style.display = e.target.value === 'error' ? 'block' : 'none';
    if (curls) curls.style.display = e.target.value === 'curl' ? 'block' : 'none';
    if (sec.dataset.flowType === 'offer') {
        updateStepListInfo(sec.dataset.flowIndex, sec.dataset.pathIndex, sec.dataset.stepIndex);
        updateStepControls(sec.dataset.flowIndex, sec.dataset.pathIndex);
    }
}

// ── Toggle flow-level distribution (thompson opts + path weight cols) ──
export function handleDistChange(e) {
    var fi = e.target.dataset.fi;
    var val = e.target.value;
    var opts = document.getElementById('flow-thompson-opts-' + fi);
    if (opts) opts.style.display = val === 'thompson' ? 'block' : 'none';
    var showW = val === 'weighted';
    var sec = document.getElementById('sec-flow-' + fi);
    if (sec) sec.querySelectorAll('.flow-weight-col').forEach(function (col) { col.style.display = showW ? 'block' : 'none'; });
    document.querySelectorAll('.path-section[data-flow-index="' + fi + '"]').forEach(function (pathSec) {
        pathSec.querySelectorAll('.flow-weight-col').forEach(function (col) { col.style.display = showW ? 'block' : 'none'; });
    });
    document.querySelectorAll('.path-list-row[data-flow-index="' + fi + '"] .path-weight-wrap').forEach(function (col) {
        col.style.display = showW ? 'inline-block' : 'none';
    });
}

// ── Path name / weight / active edits ──
export function handlePathNameInput(e) {
    var sec = e.target.closest('.path-section');
    if (!sec) return;
    updatePathListRow(sec.dataset.flowIndex, sec.dataset.pathIndex);
}

export function handlePathWeightInput(e) {
    var sec = e.target.closest('.path-section');
    if (!sec) return;
    updatePathListRow(sec.dataset.flowIndex, sec.dataset.pathIndex);
}

export function handlePathActiveChange(e) {
    var sec = e.target.closest('.path-section');
    if (!sec) return;
    updatePathListRow(sec.dataset.flowIndex, sec.dataset.pathIndex);
}

// ═══════════════════════════════════════════
// CLICK handlers
// ═══════════════════════════════════════════

// ── Delete variant row (Safe Flows only) ──
export function handleRemoveStepItem(e) {
    var removeBtn = e.target.closest('.flow-remove-step-item');
    if (!removeBtn) return;
    var item = removeBtn.closest('.flow-path-item');
    if (!item) return;
    var stepSec = item.closest('.step-section');
    if (!stepSec || stepSec.dataset.flowType === 'offer') return;
    var landingInput = item.querySelector('.flow-step-folder');
    if (landingInput && !window.confirm('Delete landing "' + landingInput.value + '"?')) return;
    var fi = stepSec.dataset.flowIndex;
    var isWeighted = getFlowDist(fi) === 'weighted';
    var removedWeightInp = item.querySelector('input[type="number"]');
    var removedWeight = removedWeightInp ? (parseInt(removedWeightInp.value, 10) || 0) : 0;
    item.remove();
    if (isWeighted) {
        var remaining = stepSec.querySelectorAll('.flow-step-weight');
        redistributeWeightsAfterDelete(remaining, removedWeight);
    }
}

// ── Choose local page(s): offer = single page per step, safe = many ──
export function handleStepAddExisting(e) {
    var btn = e.target.closest('.flow-step-add-existing');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    if (!stepSec) return;
    var fi = stepSec.dataset.flowIndex;
    var container = stepSec.querySelector('.flow-step-folder-items');
    var isOffer = stepSec.dataset.flowType === 'offer';
    var showWeight = !isOffer && getFlowDist(fi) === 'weighted';

    btn.disabled = true;
    fetch('listfolders.php' + (stepSec.dataset.flowType === 'safe' ? '?type=white' : '')).then(function (r) { return r.json(); }).then(function (data) {
        btn.disabled = false;
        if (data.error) { alert(data.result); return; }
        if (!data.folders.length) { alert('No folders found. Upload a ZIP first.'); return; }

        openFolderPicker(data.folders).then(function (choices) {
            if (!choices || !choices.length) return;
            if (isOffer) {
                container.innerHTML = '';
                container.appendChild(buildFolderRow(choices[0], false, {}, 'offer'));
                updateStepListInfo(fi, stepSec.dataset.pathIndex, stepSec.dataset.stepIndex);
                return;
            }
            choices.forEach(function (folder) {
                container.appendChild(buildFolderRow(folder, showWeight, {}, 'safe'));
            });
            if (showWeight) {
                redistributeWeights(container.querySelectorAll('.flow-step-weight'));
            }
        });
    }).catch(function (err) { btn.disabled = false; alert('Error: ' + err); });
}

// ── Upload ZIP into a step ──
export function handleStepUploadZip(e) {
    var btn = e.target.closest('.flow-step-upload-zip');
    if (!btn) return;
    handleZipUpload(btn);
}

// ── Add redirect variant (Safe Flows) ──
export function handleStepAddRedirect(e) {
    var btn = e.target.closest('.flow-step-add-redirect');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    if (!stepSec || stepSec.dataset.flowType === 'offer') return;
    var container = stepSec.querySelector('.flow-step-redirect-items');
    var showWeight = getFlowDist(stepSec.dataset.flowIndex) === 'weighted';
    container.appendChild(buildRedirectRow(showWeight));
    if (showWeight) {
        redistributeWeights(container.querySelectorAll('.flow-step-weight'));
    }
}

// ── Update chain slug when a step value changes ──
export function handleRedirectUrlChange(e) {
    var stepSec = e.target.closest('.step-section');
    if (!stepSec || stepSec.dataset.flowType !== 'offer') return;
    updateStepListInfo(stepSec.dataset.flowIndex, stepSec.dataset.pathIndex, stepSec.dataset.stepIndex);
}

// ── Edit folder files ──
export function handleEditFolder(e) {
    var btn = e.target.closest('.flow-edit-folder');
    if (!btn) return;
    var item = btn.closest('.flow-path-item');
    if (!item) return;
    var folderInput = item.querySelector('.flow-step-folder');
    if (!folderInput || !folderInput.value.trim()) {
        alert('Please enter a folder name first.');
        return;
    }
    var stepSec = item.closest('.step-section');
    if (typeof window.openFileEditor === 'function') {
        window.openFileEditor(folderInput.value.trim(), stepSec && stepSec.dataset.flowType === 'safe' ? 'white' : 'landing');
    } else {
        alert('File editor not loaded.');
    }
}

// ── Add step to a path ──
export function handleAddStep(e) {
    var btn = e.target.closest('.flow-add-step');
    if (!btn) return;
    var fi = btn.dataset.fi;
    var pi = btn.dataset.pi;
    var pathSec = getPathSection(fi, pi);
    var listContainer = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!pathSec || !listContainer) return;
    var si = listContainer.querySelectorAll('.step-list-row').length;

    listContainer.appendChild(buildStepListRow(fi, pi, si));
    pathSec.querySelector('.path-steps-container').appendChild(buildStepSection(fi, si, getFlowName(fi), 'offer', pi));
    renumberSteps(fi, pi);
}

// ── Remove step from a path ──
export function handleRemoveStep(e) {
    var btn = e.target.closest('.flow-remove-step');
    if (!btn) return;
    var listRow = btn.closest('.step-list-row');
    if (!listRow) return;
    var fi = listRow.dataset.flowIndex;
    var pi = listRow.dataset.pathIndex;
    var si = listRow.dataset.stepIndex;

    var stepSec = getStepSection(fi, pi, si);
    if (stepSec) stepSec.remove();
    listRow.remove();
    renumberSteps(fi, pi);
}

// ── Add path to a flow ──
export function handleAddPath(e) {
    var btn = e.target.closest('.flow-add-path');
    if (!btn) return;
    var fi = btn.dataset.fi;
    createPath(fi, uniquePathName(fi, 'Path ' + (document.querySelectorAll('.path-section[data-flow-index="' + fi + '"]').length + 1)));
}

export function createPath(fi, pathName, sourceSec) {
    var list = document.getElementById('paths-list-' + fi);
    var flowSec = document.getElementById('sec-flow-' + fi);
    if (!list || !flowSec) return null;
    var pi = list.querySelectorAll('.path-list-row').length;
    var showWeight = getFlowDist(fi) === 'weighted';

    var sec;
    if (sourceSec) {
        sec = sourceSec.cloneNode(true);
        sec.querySelectorAll('.path-name-input').forEach(function (inp) { inp.value = pathName; });
    } else {
        var frag = buildPathSection(fi, pi, getFlowName(fi), pathName);
        sec = frag.querySelector('.path-section');
    }
    sec.id = 'sec-path-' + fi + '-' + pi;
    sec.dataset.pathIndex = pi;
    var active = sec.querySelector('.path-active');
    if (active) {
        active.id = 'path-active-' + fi + '-' + pi;
        var label = active.closest('label');
        if (label) label.setAttribute('for', active.id);
    }
    var stepsList = sec.querySelector('.steps-list');
    if (stepsList) stepsList.id = 'steps-list-' + fi + '-' + pi;
    sec.querySelectorAll('[data-pi]').forEach(function (el) { el.dataset.pi = pi; });
    var title = sec.querySelector('.path-title-name');
    if (title) title.textContent = pathName;

    // Insert section after the last path section of this flow.
    var boundary = flowSec.nextElementSibling;
    while (boundary && boundary.classList.contains('path-section') && boundary.dataset.flowIndex === String(fi)) {
        boundary = boundary.nextElementSibling;
    }
    flowSec.parentNode.insertBefore(sec, boundary);

    var weightInp = sec.querySelector('.path-weight');
    var weight = weightInp ? (parseInt(weightInp.value, 10) || 0) : 0;
    var isActive = active ? active.checked : true;
    list.appendChild(buildPathListRow(fi, pi, pathName, weight, isActive, showWeight));

    var nav = document.createElement('li');
    nav.className = 'path-nav-item';
    nav.dataset.flowIndex = fi;
    nav.dataset.pathIndex = pi;
    var navLink = document.createElement('a');
    navLink.href = '#sec-path-' + fi + '-' + pi;
    navLink.textContent = pathName;
    nav.appendChild(navLink);
    var existingNavs = document.querySelectorAll('.path-nav-item[data-flow-index="' + fi + '"]');
    if (existingNavs.length > 0) {
        existingNavs[existingNavs.length - 1].insertAdjacentElement('afterend', nav);
    } else {
        var flowNav = document.querySelector('.flow-nav-item[data-flow-index="' + fi + '"]');
        if (flowNav) flowNav.insertAdjacentElement('afterend', nav);
    }

    if (!sourceSec) {
        stepsList.appendChild(buildStepListRow(fi, pi, 0));
        sec.querySelector('.path-steps-container').appendChild(buildStepSection(fi, 0, getFlowName(fi), 'offer', pi));
    }
    renumberSteps(fi, pi);
    initializeStepSortable(fi, pi);
    if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();
    return sec;
}

// ── Duplicate path ──
export function handleDuplicatePath(e) {
    var btn = e.target.closest('.path-duplicate');
    if (!btn) return;
    var sec = btn.closest('.path-section');
    if (!sec) return;
    var fi = sec.dataset.flowIndex;
    var nameInp = sec.querySelector('.path-name-input');
    var base = nameInp ? nameInp.value : 'Path';
    var copy = createPath(fi, uniquePathName(fi, base + ' copy'), sec);
    if (copy && window.showSection) window.showSection(copy.id);
}

// ── Delete path ──
export function handleRemovePath(e) {
    var btn = e.target.closest('.path-delete');
    if (!btn) return;
    var row = btn.closest('.path-list-row');
    var sec = btn.closest('.path-section');
    var fi, pi;
    if (row) {
        fi = row.dataset.flowIndex;
        pi = row.dataset.pathIndex;
    } else if (sec) {
        fi = sec.dataset.flowIndex;
        pi = sec.dataset.pathIndex;
    } else {
        return;
    }
    if (!confirm('Delete this path?')) return;
    var target = getPathSection(fi, pi);
    if (target) target.remove();
    var listRow = document.querySelector('.path-list-row[data-flow-index="' + fi + '"][data-path-index="' + pi + '"]');
    if (listRow) listRow.remove();
    var nav = document.querySelector('.path-nav-item[data-flow-index="' + fi + '"][data-path-index="' + pi + '"]');
    if (nav) nav.remove();
    renumberPaths(fi);
    if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();
}

// ── Flow list: Delete ──
export function handleDeleteFlow(e) {
    var btn = e.target.closest('.flow-delete');
    if (!btn) return;
    if (!confirm('Delete this flow?')) return;
    var row = btn.closest('.flow-list-row');
    var fi = row.dataset.flowIndex;
    document.querySelectorAll('.path-section[data-flow-index="' + fi + '"]').forEach(function (s) { s.remove(); });
    document.querySelectorAll('.path-nav-item[data-flow-index="' + fi + '"]').forEach(function (s) { s.remove(); });
    document.querySelectorAll('.step-section[data-flow-index="' + fi + '"]').forEach(function (s) { s.remove(); });
    var sec = document.getElementById('sec-flow-' + fi);
    if (sec) sec.remove();
    var nav = document.querySelector('.flow-nav-item[data-flow-index="' + fi + '"]');
    if (nav) nav.remove();
    row.remove();
    if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();
}

export function handleStepAddCurl(e) {
    var btn = e.target.closest('.flow-step-add-curl');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    var container = stepSec?.querySelector('.flow-step-curl-items');
    if (!stepSec || !container || stepSec.dataset.flowType === 'offer') return;
    container.appendChild(buildCurlRow());
}

export function handleStepAddError(e) {
    var btn = e.target.closest('.flow-step-add-error');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    var container = stepSec?.querySelector('.flow-step-error-items');
    if (!stepSec || !container || stepSec.dataset.flowType === 'offer') return;
    container.appendChild(buildErrorRow());
}

// ── Add Flow ──
export function handleAddFlow(flowType = 'offer') {
    var typeLabel = flowType === 'safe' ? 'Safe Flow' : 'flow';
    var flowName = prompt('Enter ' + typeLabel + ' name (cannot be changed later):');
    if (!flowName || !flowName.trim()) return;
    flowName = flowName.trim();

    var existing = document.querySelectorAll('.flow-name-label');
    for (var i = 0; i < existing.length; i++) {
        if (existing[i].value === flowName) {
            alert('Flow name "' + flowName + '" already exists. Choose a different name.');
            return;
        }
    }

    var fi = 'new_' + flowCounter;
    flowCounter++;
    var row = document.createElement('div');
    row.className = 'flow-list-row';
    row.dataset.flowIndex = fi;
    row.dataset.flowType = flowType;
    row.innerHTML =
        '<button type="button" class="reorder-handle flow-drag-handle" title="Drag to reorder"><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>' +
        '<i class="bi ' + (flowType === 'safe' ? 'bi-shield-check' : 'bi-diagram-2') + ' flow-type-icon" aria-hidden="true"></i>' +
        '<input type="text" class="form-control flow-name-label" readonly />' +
        '<span class="flow-type-badge">' + (flowType === 'safe' ? 'Safe' : 'Flow') + '</span>' +
        '<a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn flow-delete" title="Delete"><i class="bi bi-trash"></i></a>';
    row.querySelector('.flow-name-label').value = flowName;
    row.querySelector('.flow-drag-handle').setAttribute('aria-label', 'Reorder ' + flowName + '. Drag or use the arrow keys.');

    var flowsList = document.getElementById('flows-list');
    var defaultFlowRow = flowsList.querySelector('.flow-list-row[data-system]');
    var gateRow = flowsList.querySelector('[data-js-gate]');
    var firstOfferRow = flowsList.querySelector('.flow-list-row[data-flow-type="offer"]');
    flowsList.insertBefore(row, flowType === 'safe' ? (gateRow || firstOfferRow || defaultFlowRow) : defaultFlowRow);

    var flowNavItem = document.createElement('li');
    flowNavItem.className = 'flow-nav-item nav-tree-parent';
    flowNavItem.dataset.flowIndex = fi;
    flowNavItem.dataset.flowKey = flowName;
    flowNavItem.dataset.flowType = flowType;
    var flowToggle = document.createElement('button');
    flowToggle.type = 'button';
    flowToggle.className = 'campaign-nav-toggle';
    flowToggle.dataset.treeToggle = 'paths';
    flowToggle.setAttribute('aria-expanded', 'true');
    flowToggle.setAttribute('aria-label', 'Collapse paths for ' + flowName);
    flowToggle.title = 'Collapse paths';
    flowToggle.innerHTML = '<i class="bi bi-dash-square" aria-hidden="true"></i>';
    var flowNavLink = document.createElement('a');
    flowNavLink.href = '#sec-flow-' + fi;
    flowNavLink.innerHTML = '<i class="bi ' + (flowType === 'safe' ? 'bi-shield-check' : 'bi-diagram-2') + ' campaign-nav-icon" aria-hidden="true"></i>';
    flowNavLink.appendChild(document.createTextNode(flowName));
    flowNavItem.appendChild(flowToggle);
    flowNavItem.appendChild(flowNavLink);

    var defaultFlowNav = defaultFlowRow
        ? document.querySelector('.flow-nav-item[data-flow-index="' + defaultFlowRow.dataset.flowIndex + '"]')
        : null;
    var gateNav = document.querySelector('.js-gate-nav-item');
    var firstOfferNav = document.querySelector('.flow-nav-item[data-flow-type="offer"]');
    var conversionsNav = document.querySelector('a[href="#sec-conversions"]')?.closest('li');
    var navBoundary = flowType === 'safe'
        ? (gateNav || firstOfferNav || conversionsNav)
        : (defaultFlowNav || conversionsNav);
    if (navBoundary) {
        navBoundary.insertAdjacentElement('beforebegin', flowNavItem);
    } else {
        document.querySelector('a[href="#sec-flows"]')?.closest('li').insertAdjacentElement('afterend', flowNavItem);
    }

    var sectionFrag = buildFlowSection(fi, flowName, flowType);
    var defaultFlowSection = defaultFlowRow
        ? document.getElementById('sec-flow-' + defaultFlowRow.dataset.flowIndex)
        : null;
    var gateSection = document.getElementById('sec-js-bot-detection');
    var scriptsSection = document.getElementById('sec-scripts');
    var sectionBoundary = flowType === 'safe'
        ? (gateSection || defaultFlowSection || scriptsSection)
        : (defaultFlowSection || scriptsSection);
    if (sectionBoundary) {
        sectionBoundary.parentNode.insertBefore(sectionFrag, sectionBoundary);
    } else {
        document.querySelector('.camp-content').appendChild(sectionFrag);
    }

    if (flowType === 'safe') {
        var stepFrag = buildStepSection(fi, 0, flowName, 'safe');
        document.getElementById('sec-flow-' + fi).appendChild(stepFrag);
    } else {
        createPath(fi, 'Path 1');
        initializePathSortable(fi);
    }

    if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();

    if (typeof $ !== 'undefined' && typeof $.fn.queryBuilder !== 'undefined') {
        try {
            if (typeof initFlowFilterBuilder === 'function') {
                initFlowFilterBuilder('#flow-filters-' + fi, {}, flowType);
            } else {
                $('#flow-filters-' + fi).queryBuilder({
                    operators: $.fn.queryBuilder.constructor.DEFAULTS.operators.concat(typeof paramOperators !== 'undefined' ? paramOperators : []),
                    filters: typeof tdsFilters !== 'undefined' ? tdsFilters : []
                });
            }
        } catch (e) { console.warn('Could not init QueryBuilder for flow ' + fi, e); }
    }

    if (window.showSection) window.showSection('sec-flow-' + fi);
}
