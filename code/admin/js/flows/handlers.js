import { getFlowDist, redistributeWeights, redistributeWeightsAfterDelete } from 'flows/weights';
import {
    cloneTemplate,
    buildFolderRow, buildRedirectRow, buildCurlRow, buildErrorRow,
    buildFlowSection, buildStepSection, buildStepListRow, buildPathListRow, buildPathSection,
    getPathSection, renumberSteps, renumberPaths,
    updateStepListInfo, updateStepControls, updatePathListRow
} from 'flows/templates';
import { openFolderPicker } from 'flows/folder-picker';
import { handleZipUpload } from 'flows/zip-upload';
import { initializeStepSortable, initializePathSortable } from 'flows/reordering';
import { openStepModal } from 'flows/step-modal';

// ── State ──
var flowCounter = 0;

export function initFlowCounter() {
    flowCounter = document.querySelectorAll('.flow-list-row').length;
}

// ── Apply terminal rules to every rendered path on page load ──
export function initPathControls() {
    document.querySelectorAll('.path-section').forEach(function (sec) {
        updateStepControls(sec.dataset.flowIndex, sec.dataset.pathIndex);
        updateAllStepListInfoSafe(sec.dataset.flowIndex, sec.dataset.pathIndex);
    });
}

function updateAllStepListInfoSafe(fi, pi) {
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!list) return;
    list.querySelectorAll('.step-list-row').forEach(function (row, idx) {
        updateStepListInfo(fi, pi, idx);
    });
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

// ── Safe Flow action radios ──
export function handleStepActionChange(e) {
    var sec = e.target.closest('.step-section');
    if (!sec || sec.dataset.flowType !== 'safe') return;
    var folders = sec.querySelector('.flow-step-folders');
    var redirects = sec.querySelector('.flow-step-redirects');
    var error = sec.querySelector('.flow-step-error');
    var curls = sec.querySelector('.flow-step-curls');
    if (folders) folders.style.display = e.target.value === 'folder' ? 'block' : 'none';
    if (redirects) redirects.style.display = e.target.value === 'redirect' ? 'block' : 'none';
    if (error) error.style.display = e.target.value === 'error' ? 'block' : 'none';
    if (curls) curls.style.display = e.target.value === 'curl' ? 'block' : 'none';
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

// ── Path name / weight edits ──
export function handlePathNameInput(e) {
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
    if (!stepSec || stepSec.dataset.flowType !== 'safe') return;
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

// ── Choose local safe pages (Safe Flows) ──
export function handleStepAddExisting(e) {
    var btn = e.target.closest('.flow-step-add-existing');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    if (!stepSec || stepSec.dataset.flowType !== 'safe') return;
    var fi = stepSec.dataset.flowIndex;
    var container = stepSec.querySelector('.flow-step-folder-items');
    var showWeight = getFlowDist(fi) === 'weighted';

    btn.disabled = true;
    fetch('listfolders.php?type=white').then(function (r) { return r.json(); }).then(function (data) {
        btn.disabled = false;
        if (data.error) { alert(data.result); return; }
        if (!data.folders.length) { alert('No folders found. Upload a ZIP first.'); return; }

        openFolderPicker(data.folders).then(function (choices) {
            if (!choices || !choices.length) return;
            choices.forEach(function (folder) {
                container.appendChild(buildFolderRow(folder, showWeight, {}, 'safe'));
            });
            if (showWeight) {
                redistributeWeights(container.querySelectorAll('.flow-step-weight'));
            }
        });
    }).catch(function (err) { btn.disabled = false; alert('Error: ' + err); });
}

// ── Upload ZIP into a Safe Flow action ──
export function handleStepUploadZip(e) {
    var btn = e.target.closest('.flow-step-upload-zip');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    if (!stepSec || stepSec.dataset.flowType !== 'safe') return;
    handleZipUpload(btn);
}

// ── Add redirect variant (Safe Flows) ──
export function handleStepAddRedirect(e) {
    var btn = e.target.closest('.flow-step-add-redirect');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    if (!stepSec || stepSec.dataset.flowType !== 'safe') return;
    var container = stepSec.querySelector('.flow-step-redirect-items');
    var showWeight = getFlowDist(stepSec.dataset.flowIndex) === 'weighted';
    container.appendChild(buildRedirectRow(showWeight));
    if (showWeight) {
        redistributeWeights(container.querySelectorAll('.flow-step-weight'));
    }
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

// ── Add step: popup with action + value ──
export function handleAddStep(e) {
    var btn = e.target.closest('.flow-add-step');
    if (!btn) return;
    openStepModal(btn.dataset.fi, btn.dataset.pi, null);
}

// ── Edit step: same popup prefilled ──
export function handleEditStep(e) {
    var btn = e.target.closest('.flow-edit-step');
    if (!btn) return;
    var row = btn.closest('.step-list-row');
    if (!row) return;
    openStepModal(row.dataset.flowIndex, row.dataset.pathIndex, row.dataset.stepIndex);
}

// ── Remove step from a path ──
export function handleRemoveStep(e) {
    var btn = e.target.closest('.flow-remove-step');
    if (!btn) return;
    var listRow = btn.closest('.step-list-row');
    if (!listRow) return;
    var fi = listRow.dataset.flowIndex;
    var pi = listRow.dataset.pathIndex;
    listRow.remove();
    renumberSteps(fi, pi);
}

// ── Add path: name popup first, path exists only after Create ──
var pathOverlay = null;
var pathCtx = null;

export function handleAddPath(e) {
    var btn = e.target.closest('.flow-add-path');
    if (!btn) return;
    var fi = btn.dataset.fi;
    if (!pathOverlay) {
        pathOverlay = cloneTemplate('tpl-path-modal').querySelector('.step-modal-overlay');
        (document.querySelector('.camp-content') || document.body).appendChild(pathOverlay);
        pathOverlay.querySelector('.path-modal-cancel').addEventListener('click', closePathModal);
        pathOverlay.addEventListener('click', function (ev) {
            if (ev.target === pathOverlay) closePathModal();
        });
        pathOverlay.querySelector('.path-modal-save').addEventListener('click', savePathModal);
        pathOverlay.querySelector('.path-modal-name').addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') savePathModal();
        });
    }
    pathCtx = { fi: fi };
    pathOverlay.querySelector('.path-modal-name').value = '';
    pathOverlay.style.display = 'flex';
    pathOverlay.querySelector('.path-modal-name').focus();
}

function closePathModal() {
    if (pathOverlay) pathOverlay.style.display = 'none';
    pathCtx = null;
}

function savePathModal() {
    if (!pathCtx) return;
    var fi = pathCtx.fi;
    var name = (pathOverlay.querySelector('.path-modal-name').value || '').trim();
    if (!name) {
        alert('Path name cannot be empty.');
        return;
    }
    var existing = [];
    document.querySelectorAll('.path-section[data-flow-index="' + fi + '"] .path-name-input').forEach(function (inp) {
        existing.push(inp.value);
    });
    if (existing.indexOf(name) !== -1) {
        alert('Path "' + name + '" already exists in this flow.');
        return;
    }
    var sec = createPath(fi, name, null, false);
    closePathModal();
    if (sec && window.showSection) window.showSection(sec.id);
}

// ── Open path editor from the list name link ──
export function handlePathOpen(e) {
    var link = e.target.closest('.path-list-name');
    if (!link) return;
    e.preventDefault();
    var target = (link.getAttribute('href') || '').substring(1);
    if (target && window.showSection) window.showSection(target);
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
    var stepsList = sec.querySelector('.steps-list');
    if (stepsList) stepsList.id = 'steps-list-' + fi + '-' + pi;
    sec.querySelectorAll('[data-pi]').forEach(function (el) { el.dataset.pi = pi; });
    var title = sec.querySelector('.path-title-name');
    if (title) title.textContent = pathName;

    var boundary = flowSec.nextElementSibling;
    while (boundary && boundary.classList.contains('path-section') && boundary.dataset.flowIndex === String(fi)) {
        boundary = boundary.nextElementSibling;
    }
    flowSec.parentNode.insertBefore(sec, boundary);

    var sourceRow = sourceSec
        ? document.querySelector('.path-list-row[data-flow-index="' + fi + '"][data-path-index="' + sourceSec.dataset.pathIndex + '"]')
        : null;
    var sourceWeight = sourceRow ? sourceRow.querySelector('.path-weight') : null;
    var weight = sourceWeight ? (parseInt(sourceWeight.value, 10) || 0) : 0;
    var sourceActive = sourceRow ? sourceRow.querySelector('.path-active') : null;
    var isActive = sourceActive ? sourceActive.checked : true;
    list.appendChild(buildPathListRow(fi, pi, pathName, weight, isActive, showWeight));

    var nav = document.createElement('li');
    nav.className = 'path-nav-item';
    nav.dataset.flowIndex = fi;
    nav.dataset.pathIndex = pi;
    var navLink = document.createElement('a');
    navLink.href = '#sec-path-' + fi + '-' + pi;
    navLink.textContent = pathName;
    nav.appendChild(navLink);
    if (!isActive) nav.classList.add('path-nav-item-inactive');
    var existingNavs = document.querySelectorAll('.path-nav-item[data-flow-index="' + fi + '"]');
    if (existingNavs.length > 0) {
        existingNavs[existingNavs.length - 1].insertAdjacentElement('afterend', nav);
    } else {
        var flowNav = document.querySelector('.flow-nav-item[data-flow-index="' + fi + '"]');
        if (flowNav) flowNav.insertAdjacentElement('afterend', nav);
    }

    renumberSteps(fi, pi);
    initializeStepSortable(fi, pi);
    if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();
    return sec;
}

// ── Path on/off toggle: hide the sidebar entry, keep its position in the tree ──
function syncPathNavActive(fi, pi, active) {
    var nav = document.querySelector('.path-nav-item[data-flow-index="' + fi + '"][data-path-index="' + pi + '"]');
    if (nav) nav.classList.toggle('path-nav-item-inactive', !active);
    if (!active) {
        var sec = document.getElementById('sec-path-' + fi + '-' + pi);
        if (sec && sec.classList.contains('active') && window.showSection) window.showSection('sec-flow-' + fi);
    }
    if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();
}

export function handlePathActiveChange(e) {
    var input = e.target.closest('.path-active');
    if (!input) return;
    var row = input.closest('.path-list-row');
    if (!row) return;
    syncPathNavActive(row.dataset.flowIndex, row.dataset.pathIndex, input.checked);
}

// ── Duplicate path (button lives in the paths list row) ──
export function handleDuplicatePath(e) {
    var btn = e.target.closest('.path-duplicate');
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
    var sourceSec = getPathSection(fi, pi);
    if (!sourceSec) return;
    var nameInp = sourceSec.querySelector('.path-name-input');
    var base = nameInp ? nameInp.value : 'Path';
    var copy = createPath(fi, uniquePathName(fi, base + ' copy'), sourceSec);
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
    if (!stepSec || !container || stepSec.dataset.flowType !== 'safe') return;
    container.appendChild(buildCurlRow());
}

export function handleStepAddError(e) {
    var btn = e.target.closest('.flow-step-add-error');
    if (!btn) return;
    var stepSec = btn.closest('.step-section');
    var container = stepSec?.querySelector('.flow-step-error-items');
    if (!stepSec || !container || stepSec.dataset.flowType !== 'safe') return;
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

    var ofSelect = document.querySelector('#sec-flow-' + fi + ' select.flow-optimize-for');
    if (ofSelect) {
        (window.campaignConversionStatuses || ['Lead', 'Purchase']).forEach(function (name) {
            var opt = document.createElement('option');
            opt.value = name;
            opt.textContent = name;
            ofSelect.appendChild(opt);
        });
        ofSelect.value = 'Lead';
    }

    if (flowType === 'safe') {
        var stepFrag = buildStepSection(fi, 0, flowName, 'safe');
        document.getElementById('sec-flow-' + fi).appendChild(stepFrag);
    } else {
        createPath(fi, 'Path 1', null);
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
