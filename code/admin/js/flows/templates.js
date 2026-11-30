import { renderMvtPanel } from 'flows/mvt';

// ── Clone a <template> by id, return DocumentFragment ──
export function cloneTemplate(id) {
    var tpl = document.getElementById(id);
    if (!tpl) throw new Error('Template not found: ' + id);
    return tpl.content.cloneNode(true);
}

// ── Fill placeholders in a cloned fragment ──
function fillPlaceholders(fragment, fi, extraReplacements) {
    var walker = document.createTreeWalker(fragment, NodeFilter.SHOW_ELEMENT);
    while (walker.nextNode()) {
        var el = walker.currentNode;
        for (var i = 0; i < el.attributes.length; i++) {
            var attr = el.attributes[i];
            if (attr.value.indexOf('__FI__') !== -1) {
                attr.value = attr.value.replace(/__FI__/g, fi);
            }
        }
    }
    if (extraReplacements) {
        Object.keys(extraReplacements).forEach(function (placeholder) {
            var val = extraReplacements[placeholder];
            var allEls = fragment.querySelectorAll('*');
            allEls.forEach(function (el) {
                for (var i = 0; i < el.attributes.length; i++) {
                    var attr = el.attributes[i];
                    if (attr.value.indexOf(placeholder) !== -1) {
                        attr.value = attr.value.replace(new RegExp(placeholder.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'g'), val);
                    }
                }
                if (el.childNodes.length === 1 && el.childNodes[0].nodeType === 3) {
                    var text = el.childNodes[0].textContent;
                    if (text.indexOf(placeholder) !== -1) {
                        el.childNodes[0].textContent = text.replace(new RegExp(placeholder.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'g'), val);
                    }
                }
            });
        });
    }
    return fragment;
}

// ── Build a folder row from template (Safe Flows) ──
export function buildFolderRow(folderName, showWeight, folderConfig, flowType = 'safe') {
    var frag = cloneTemplate('tpl-folder-row');
    folderConfig = folderConfig || {};
    var item = frag.querySelector('.flow-path-item');
    if (item) {
        item.dataset.mvt = JSON.stringify(
            folderConfig.mvt || { enabled: false, tests: [] }
        );
    }

    var labelEl = frag.querySelector('[data-role="folder-label"]');
    if (labelEl) labelEl.textContent = 'Folder:';

    var folderInput = frag.querySelector('[data-role="folder-input"]');
    if (folderInput) {
        folderInput.value = folderName;
        folderInput.className = 'form-control folder-value-input flow-step-folder';
        folderInput.tabIndex = -1;
    }

    var weightCol = frag.querySelector('.flow-weight-col');
    if (weightCol) weightCol.style.display = showWeight ? 'block' : 'none';

    var weightInput = frag.querySelector('[data-role="weight-input"]');
    if (weightInput) {
        weightInput.className = 'form-control flow-step-weight';
        weightInput.value = folderConfig.weight || '';
    }

    var removeBtn = frag.querySelector('[data-role="remove-btn"]');
    if (removeBtn) removeBtn.className = 'btn btn-danger flow-remove-step-item';

    var modeBtn = frag.querySelector('[data-role="mode-btn"]');
    if (modeBtn) {
        modeBtn.classList.add('flow-step-mode');
        modeBtn.dataset.mode = folderConfig.loadtype || 'base';
        var icon = modeBtn.querySelector('i');
        if (icon && modeBtn.dataset.mode === 'direct') {
            icon.className = 'bi bi-hdd-network';
        } else if (modeBtn.dataset.mode === 'rewrite') {
            icon.className = 'bi bi-arrow-repeat';
        }
        modeBtn.dataset.modes = flowType === 'safe' ? 'base,rewrite,direct' : 'base,direct';
    }

    var mvtPanel = frag.querySelector('.flow-mvt-panel');
    if (mvtPanel && flowType === 'safe') {
        mvtPanel.remove();
    } else if (mvtPanel) {
        renderMvtPanel(
            mvtPanel,
            folderConfig.mvt || { enabled: false, tests: [] }
        );
    }
    return frag;
}

// ── Build a redirect row from template (Safe Flows) ──
export function buildRedirectRow(showWeight) {
    var frag = cloneTemplate('tpl-redirect-row');
    var weightCol = frag.querySelector('.flow-weight-col');
    if (weightCol) weightCol.style.display = showWeight ? 'block' : 'none';
    return frag;
}

// ── Build the Safe Flow action section ──
export function buildStepSection(fi, si, flowName, flowType = 'safe') {
    var safeFrag = cloneTemplate('tpl-step-section');
    var stepNum = parseInt(si, 10) + 1;
    fillPlaceholders(safeFrag, fi, {
        '__SI__': String(si),
        '__FLOWNAME__': flowName,
        '__STEPNUM__': String(stepNum)
    });
    var title = safeFrag.querySelector('.flow-section-title');
    if (title) title.innerHTML = flowName + ' &rsaquo; Safe action';
    var section = safeFrag.querySelector('.step-section');
    if (section) section.dataset.flowType = 'safe';
    var curlAction = safeFrag.querySelector('[data-role="curl-action"]');
    if (curlAction) curlAction.hidden = false;
    var uploadButton = safeFrag.querySelector('.flow-step-upload-zip');
    if (uploadButton) uploadButton.dataset.folderType = 'white';
    var errorAddButton = safeFrag.querySelector('[data-role="safe-error-add"]');
    if (errorAddButton) errorAddButton.hidden = false;
    var inline = document.createElement('div');
    inline.className = 'step-section safe-action-inline';
    inline.dataset.flowIndex = fi;
    inline.dataset.stepIndex = si;
    inline.dataset.flowType = 'safe';
    inline.innerHTML = section.innerHTML;
    safeFrag.replaceChild(inline, section);
    inline.querySelector('.flow-section-title')?.remove();
    return safeFrag;
}

// ── Step chain row: data-step holds the whole step model ──
export function buildStepListRow(fi, pi, si) {
    var div = document.createElement('div');
    div.className = 'step-list-row';
    div.dataset.flowIndex = fi;
    div.dataset.pathIndex = pi;
    div.dataset.stepIndex = si;
    div.dataset.step = '{}';
    var num = parseInt(si, 10) + 1;
    div.innerHTML =
        '<button type="button" class="reorder-handle step-drag-handle" title="Drag to reorder" aria-label="Reorder Step ' + num + '. Drag or use the arrow keys."><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>' +
        '<span class="step-list-label">Step ' + num + '</span>' +
        '<span class="step-list-info">empty</span>' +
        '<a href="javascript:void(0)" class="btn btn-warning campaign-icon-btn flow-edit-step" title="Edit step"><i class="bi bi-pencil-square"></i></a>' +
        '<a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn flow-remove-step" title="Delete"><i class="bi bi-trash"></i></a>';
    return div;
}

export function readStep(row) {
    try { return JSON.parse(row.dataset.step || '{}'); } catch (e) { return {}; }
}

export function stepInfoText(step) {
    if (step.action === 'error') return 'HTTP ' + (step.errorcode || 200);
    if (step.action === 'redirect') {
        var url = step.url || '';
        if (!url) return 'redirect';
        try { return new URL(url).hostname.replace(/^www\./, ''); } catch (e) { return 'redirect'; }
    }
    return step.name || 'empty';
}

// ── Build a path list row (inside flow section), active switch lives here ──
export function buildPathListRow(fi, pi, pathName, weight, active, showWeight) {
    var div = document.createElement('div');
    div.className = 'step-list-row path-list-row';
    div.dataset.flowIndex = fi;
    div.dataset.pathIndex = pi;
    div.innerHTML =
        '<button type="button" class="reorder-handle path-drag-handle" title="Drag to reorder" aria-label="Reorder ' + pathName + '. Drag or use the arrow keys."><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>' +
        '<a class="step-list-label path-list-name" href="#sec-path-' + fi + '-' + pi + '"></a>' +
        '<span class="path-row-controls">' +
        '<span class="flow-weight-col path-weight-wrap" style="display:' + (showWeight ? 'inline-block' : 'none') + '"><input type="number" step="1" min="0" class="form-control path-weight" value="' + weight + '" style="width:70px" aria-label="Path weight" /></span>' +
        '<label class="campaign-switch path-active-switch" for="path-active-' + fi + '-' + pi + '">' +
        '<input type="checkbox" id="path-active-' + fi + '-' + pi + '" class="campaign-switch-input path-active" aria-label="Path active"' + (active ? ' checked' : '') + ' />' +
        '<span class="campaign-switch-track" aria-hidden="true">' +
        '<span class="campaign-switch-option campaign-switch-option-off">Off</span>' +
        '<span class="campaign-switch-option campaign-switch-option-on">On</span>' +
        '<span class="campaign-switch-thumb"></span>' +
        '</span></label>' +
        '<a href="javascript:void(0)" class="btn btn-outline-light campaign-icon-btn path-duplicate" title="Duplicate path"><i class="bi bi-copy"></i></a>' +
        '<a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn path-delete" title="Delete"><i class="bi bi-trash"></i></a>' +
        '</span>';
    div.querySelector('.path-list-name').textContent = pathName;
    return div;
}

// ── Build a path section ──
export function buildPathSection(fi, pi, flowName, pathName) {
    var frag = cloneTemplate('tpl-path-section');
    fillPlaceholders(frag, fi, {
        '__PI__': String(pi),
        '__FLOWNAME__': flowName,
        '__PATHNAME__': pathName
    });
    return frag;
}

export function getPathSection(fi, pi) {
    return document.getElementById('sec-path-' + fi + '-' + pi);
}

function getFlowName(fi) {
    var row = document.querySelector('.flow-list-row[data-flow-index="' + fi + '"]');
    var inp = row ? row.querySelector('.flow-name-label') : null;
    return inp ? inp.value : 'Flow';
}

// ── Renumber step rows inside one path ──
export function renumberSteps(fi, pi) {
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!list) return;
    list.querySelectorAll('.step-list-row').forEach(function (row, idx) {
        row.dataset.stepIndex = idx;
        var label = row.querySelector('.step-list-label');
        if (label) label.textContent = 'Step ' + (idx + 1);
        var handle = row.querySelector('.step-drag-handle');
        if (handle) handle.setAttribute('aria-label', 'Reorder Step ' + (idx + 1) + '. Drag or use the arrow keys.');
    });
    updateStepControls(fi, pi);
    updateAllStepListInfo(fi, pi);
}

// ── Renumber paths inside one flow ──
export function renumberPaths(fi) {
    var list = document.getElementById('paths-list-' + fi);
    if (!list) return;
    var sections = [];
    list.querySelectorAll('.path-list-row').forEach(function (row, idx) {
        var oldPi = row.dataset.pathIndex;
        var sec = getPathSection(fi, oldPi);
        row.dataset.pathIndex = idx;
        var link = row.querySelector('.path-list-name');
        if (link) link.setAttribute('href', '#sec-path-' + fi + '-' + idx);
        var active = row.querySelector('.path-active');
        if (active) {
            active.id = 'path-active-' + fi + '-' + idx;
            var label = active.closest('label');
            if (label) label.setAttribute('for', active.id);
        }
        var nav = document.querySelector('.path-nav-item[data-flow-index="' + fi + '"][data-path-index="' + oldPi + '"]');
        if (nav) {
            nav.dataset.pathIndex = idx;
            var a = nav.querySelector('a');
            if (a) a.setAttribute('href', '#sec-path-' + fi + '-' + idx);
        }
        if (sec) {
            sec.id = 'sec-path-' + fi + '-' + idx;
            sec.dataset.pathIndex = idx;
            var stepsList = sec.querySelector('.steps-list');
            if (stepsList) stepsList.id = 'steps-list-' + fi + '-' + idx;
            sec.querySelectorAll('[data-pi]').forEach(function (el) {
                el.dataset.pi = idx;
            });
            var title = sec.querySelector('.path-title-name');
            var nameInp = sec.querySelector('.path-name-input');
            if (title && nameInp) title.textContent = nameInp.value;
            sections.push({ sec: sec, pi: idx });
        }
    });
    var flowSec = document.getElementById('sec-flow-' + fi);
    if (flowSec) {
        var boundary = flowSec.nextElementSibling;
        while (boundary && boundary.classList.contains('path-section') && boundary.dataset.flowIndex === String(fi)) {
            boundary = boundary.nextElementSibling;
        }
        sections.forEach(function (entry) {
            flowSec.parentNode.insertBefore(entry.sec, boundary);
        });
    }
    sections.forEach(function (entry) {
        renumberSteps(fi, entry.pi);
    });
}

// ── Update one chain row slug from its data-step ──
export function updateStepListInfo(fi, pi, si) {
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!list) return;
    var row = list.querySelector('.step-list-row[data-step-index="' + si + '"]');
    if (!row) return;
    var infoEl = row.querySelector('.step-list-info');
    if (infoEl) infoEl.textContent = stepInfoText(readStep(row));
}

export function updateAllStepListInfo(fi, pi) {
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!list) return;
    list.querySelectorAll('.step-list-row').forEach(function (row, idx) {
        updateStepListInfo(fi, pi, idx);
    });
}

// ── Terminal step stays last: lock its handle and disable Add Step ──
export function updateStepControls(fi, pi) {
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    var pathSec = getPathSection(fi, pi);
    if (!list || !pathSec) return;
    var rows = list.querySelectorAll('.step-list-row');
    var hasTerminal = false;
    rows.forEach(function (row, idx) {
        var step = readStep(row);
        var isTerminal = step.action === 'redirect' || step.action === 'error';
        if (isTerminal) hasTerminal = true;
        var handle = row.querySelector('.step-drag-handle');
        if (handle) {
            handle.classList.toggle('is-disabled', isTerminal);
            handle.title = isTerminal ? 'Terminal action must remain the last step' : 'Drag to reorder';
            if (isTerminal) {
                handle.setAttribute('aria-disabled', 'true');
            } else {
                handle.removeAttribute('aria-disabled');
            }
        }
    });
    var addBtn = pathSec.querySelector('.flow-add-step');
    if (addBtn) {
        if (hasTerminal) {
            addBtn.classList.add('disabled');
            addBtn.setAttribute('aria-disabled', 'true');
            addBtn.style.pointerEvents = 'none';
            addBtn.style.opacity = '0.5';
        } else {
            addBtn.classList.remove('disabled');
            addBtn.removeAttribute('aria-disabled');
            addBtn.style.pointerEvents = '';
            addBtn.style.opacity = '';
        }
    }
}

// ── Sync path list row name/weight from its section (active lives in the row) ──
export function updatePathListRow(fi, pi) {
    var sec = getPathSection(fi, pi);
    var row = document.querySelector('.path-list-row[data-flow-index="' + fi + '"][data-path-index="' + pi + '"]');
    if (!sec || !row) return;
    var nameInp = sec.querySelector('.path-name-input');
    var name = nameInp ? nameInp.value : '';
    var link = row.querySelector('.path-list-name');
    if (link) link.textContent = name;
    var title = sec.querySelector('.path-title-name');
    if (title) title.textContent = name;
    var nav = document.querySelector('.path-nav-item[data-flow-index="' + fi + '"][data-path-index="' + pi + '"] a');
    if (nav) nav.textContent = name;
}

// ── Build a full flow section from template ──
export function buildFlowSection(fi, flowName, flowType = 'offer') {
    var frag = cloneTemplate('tpl-flow-section');
    fillPlaceholders(frag, fi, { '__FLOWNAME__': flowName });

    var section = frag.querySelector('.flow-section');
    if (section) section.dataset.flowType = flowType;
    var title = frag.querySelector('.flow-section-title');
    if (title) title.innerHTML = '<i class="bi ' + (flowType === 'safe' ? 'bi-shield-check' : 'bi-diagram-2') + '" aria-hidden="true"></i> ' + flowName;
    if (flowType === 'safe') {
        frag.querySelector('.flow-distribution-group')?.remove();
        frag.querySelector('.flow-paths-group')?.remove();
    }
    return frag;
}

export function buildCurlRow() {
    var item = document.createElement('div');
    item.className = 'form-group-inner flow-path-item';
    item.innerHTML = '<div class="row">' +
        '<div class="col-lg-3"><label class="login2 pull-left pull-left-pro">CURL URL:</label></div>' +
        '<div class="col-lg-4"><input type="text" class="form-control flow-step-curl" value="" placeholder="https://..." /></div>' +
        '<div class="col-lg-2"><a href="javascript:void(0)" class="btn btn-outline-secondary load-mode-btn flow-step-curl-mode" data-mode="rewrite" data-modes="rewrite,direct" title="Loading mode"><i class="bi bi-arrow-repeat"></i></a></div>' +
        '<div class="col-lg-1"><a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn flow-remove-step-item" title="Delete"><i class="bi bi-trash"></i></a></div>' +
        '</div>';
    return item;
}

export function buildErrorRow() {
    var item = document.createElement('div');
    item.className = 'form-group-inner flow-path-item';
    item.innerHTML = '<div class="row">' +
        '<div class="col-lg-3"><label class="login2 pull-left pull-left-pro">HTTP code:</label></div>' +
        '<div class="col-lg-3"><input type="number" min="100" max="599" step="1" class="form-control flow-step-error-code" value="200" required /></div>' +
        '<div class="col-lg-1"><a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn flow-remove-step-item" title="Delete"><i class="bi bi-trash"></i></a></div>' +
        '</div>';
    return item;
}
