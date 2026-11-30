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

// ── Build a folder row from template ──
export function buildFolderRow(folderName, showWeight, folderConfig, flowType = 'offer') {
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
    if (removeBtn) {
        if (flowType === 'offer') {
            // A path step holds exactly one page; the step itself is deleted from the chain.
            removeBtn.remove();
        } else {
            removeBtn.className = 'btn btn-danger flow-remove-step-item';
        }
    }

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

// ── Build a step editor: offer path step card or safe action section ──
export function buildStepSection(fi, si, flowName, flowType = 'offer', pi = 0) {
    if (flowType === 'offer') {
        var frag = cloneTemplate('tpl-offer-step-card');
        fillPlaceholders(frag, fi, {
            '__PI__': String(pi),
            '__SI__': String(si),
            '__STEPNUM__': String(parseInt(si, 10) + 1)
        });
        return frag;
    }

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

// ── Build a step chain row ──
export function buildStepListRow(fi, pi, si, flowType = 'offer') {
    var div = document.createElement('div');
    div.className = 'step-list-row';
    div.dataset.flowIndex = fi;
    if (flowType === 'offer') div.dataset.pathIndex = pi;
    div.dataset.stepIndex = si;
    var num = parseInt(si, 10) + 1;
    div.innerHTML =
        '<button type="button" class="reorder-handle step-drag-handle' + (flowType === 'safe' ? ' is-disabled' : '') + '" title="Drag to reorder" aria-label="Reorder Step ' + num + '. Drag or use the arrow keys."><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>' +
        '<span class="step-list-label">' + (flowType === 'safe' ? 'Safe action' : 'Step ' + num) + '</span>' +
        '<span class="step-list-info">empty</span>' +
        (flowType === 'safe' ? '' : '<a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn flow-remove-step" title="Delete"><i class="bi bi-trash"></i></a>');
    return div;
}

// ── Build a path list row (inside flow section) ──
export function buildPathListRow(fi, pi, pathName, weight, active, showWeight) {
    var div = document.createElement('div');
    div.className = 'step-list-row path-list-row';
    div.dataset.flowIndex = fi;
    div.dataset.pathIndex = pi;
    div.innerHTML =
        '<button type="button" class="reorder-handle path-drag-handle" title="Drag to reorder" aria-label="Reorder ' + pathName + '. Drag or use the arrow keys."><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>' +
        '<a class="step-list-label path-list-name" href="#sec-path-' + fi + '-' + pi + '"></a>' +
        '<span class="flow-weight-col path-weight-wrap" style="display:' + (showWeight ? 'inline-block' : 'none') + '"><span class="path-weight-label">' + weight + '</span>%</span>' +
        '<span class="path-active-badge flow-system-badge"' + (active ? ' hidden' : '') + '>Inactive</span>' +
        '<a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn path-delete" title="Delete"><i class="bi bi-trash"></i></a>';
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

// ── Path section helpers ──
export function getPathSection(fi, pi) {
    return document.getElementById('sec-path-' + fi + '-' + pi);
}

export function getStepSection(fi, pi, si) {
    return document.getElementById('sec-step-' + fi + '-' + pi + '-' + si);
}

function getFlowName(fi) {
    var row = document.querySelector('.flow-list-row[data-flow-index="' + fi + '"]');
    var inp = row ? row.querySelector('.flow-name-label') : null;
    return inp ? inp.value : 'Flow';
}

// ── Renumber steps inside one path (or the single safe action) ──
export function renumberSteps(fi, pi) {
    if (pi === undefined || pi === null) {
        // Safe flow: single inline action, nothing to renumber beyond indexes.
        document.querySelectorAll('.step-section[data-flow-index="' + fi + '"]').forEach(function (sec, idx) {
            sec.dataset.stepIndex = idx;
        });
        return;
    }
    var pathSec = getPathSection(fi, pi);
    if (!pathSec) return;
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (list) {
        list.querySelectorAll('.step-list-row').forEach(function (row, idx) {
            row.dataset.stepIndex = idx;
            var label = row.querySelector('.step-list-label');
            if (label) label.textContent = 'Step ' + (idx + 1);
            var handle = row.querySelector('.step-drag-handle');
            if (handle) handle.setAttribute('aria-label', 'Reorder Step ' + (idx + 1) + '. Drag or use the arrow keys.');
        });
    }
    var container = pathSec.querySelector('.path-steps-container');
    if (container) {
        container.querySelectorAll('.step-section').forEach(function (sec, idx) {
            sec.id = 'sec-step-' + fi + '-' + pi + '-' + idx;
            sec.dataset.stepIndex = idx;
            var groupTitle = sec.querySelector('.flow-group-title');
            if (groupTitle) groupTitle.textContent = 'Step ' + (idx + 1) + ' action';
            sec.querySelectorAll('.flow-step-action').forEach(function (radio) {
                radio.name = 'flow_' + fi + '_path_' + pi + '_step_' + idx + '_action';
                radio.dataset.si = idx;
            });
            sec.querySelectorAll('[data-si]').forEach(function (el) {
                el.dataset.si = idx;
            });
        });
    }
    updateLastStepToggle(fi, pi);
    updateStepControls(fi, pi);
    updateAllStepListInfo(fi, pi);
}

// ── Renumber paths inside one flow ──
export function renumberPaths(fi) {
    var list = document.getElementById('paths-list-' + fi);
    if (!list) return;
    var flowName = getFlowName(fi);
    var sections = [];
    list.querySelectorAll('.path-list-row').forEach(function (row, idx) {
        var oldPi = row.dataset.pathIndex;
        var sec = getPathSection(fi, oldPi);
        row.dataset.pathIndex = idx;
        var link = row.querySelector('.path-list-name');
        if (link) link.setAttribute('href', '#sec-path-' + fi + '-' + idx);
        var nav = document.querySelector('.path-nav-item[data-flow-index="' + fi + '"][data-path-index="' + oldPi + '"]');
        if (nav) {
            nav.dataset.pathIndex = idx;
            var a = nav.querySelector('a');
            if (a) a.setAttribute('href', '#sec-path-' + fi + '-' + idx);
        }
        if (sec) {
            sec.id = 'sec-path-' + fi + '-' + idx;
            sec.dataset.pathIndex = idx;
            var active = sec.querySelector('.path-active');
            if (active) active.id = 'path-active-' + fi + '-' + idx;
            var activeLabel = active ? active.closest('label') : null;
            if (activeLabel) activeLabel.setAttribute('for', 'path-active-' + fi + '-' + idx);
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
    // Reorder sections in DOM to match list order, then fix step ids.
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

// ── Enable terminal actions only on the last step of a path ──
export function updateLastStepToggle(fi, pi) {
    var pathSec = getPathSection(fi, pi);
    if (!pathSec) return;
    var cards = pathSec.querySelectorAll('.path-steps-container .step-section');
    var lastIdx = cards.length - 1;
    cards.forEach(function (sec, idx) {
        var isLast = (idx === lastIdx);
        sec.querySelectorAll('.flow-step-action').forEach(function (radio) {
            radio.disabled = !isLast;
        });
        if (!isLast) {
            var checkedRadio = sec.querySelector('.flow-step-action:checked');
            if (checkedRadio && checkedRadio.value !== 'folder') {
                var folderRadio = sec.querySelector('.flow-step-action[value="folder"]');
                if (folderRadio) folderRadio.checked = true;
                var folders = sec.querySelector('.flow-step-folders');
                var redirects = sec.querySelector('.flow-step-redirects');
                var error = sec.querySelector('.flow-step-error');
                if (folders) folders.style.display = 'block';
                if (redirects) redirects.style.display = 'none';
                if (error) error.style.display = 'none';
            }
        }
        var hint = sec.querySelector('.step-action-hint');
        if (hint) hint.style.display = isLast ? 'none' : 'block';
    });
}

// ── Update one chain row slug from its step card ──
export function updateStepListInfo(fi, pi, si) {
    var listRow = document.querySelector('.step-list-row[data-flow-index="' + fi + '"][data-path-index="' + pi + '"][data-step-index="' + si + '"]');
    var stepSec = getStepSection(fi, pi, si);
    if (!listRow || !stepSec) return;
    var infoEl = listRow.querySelector('.step-list-info');
    if (!infoEl) return;

    var checkedRadio = stepSec.querySelector('.flow-step-action:checked');
    var action = checkedRadio ? checkedRadio.value : 'folder';

    if (action === 'error') {
        var codeInp = stepSec.querySelector('.flow-step-error-code');
        infoEl.textContent = 'HTTP ' + (codeInp ? codeInp.value : 200);
    } else if (action === 'redirect') {
        var inp = stepSec.querySelector('.flow-step-redirect');
        var url = inp ? inp.value.trim() : '';
        var host = 'redirect';
        if (url) {
            try { host = new URL(url).hostname.replace(/^www\./, ''); } catch (e) { host = 'redirect'; }
        }
        infoEl.textContent = url ? host : 'redirect';
    } else {
        var folderInp = stepSec.querySelector('.flow-step-folder');
        infoEl.textContent = folderInp && folderInp.value.trim() ? folderInp.value.trim() : 'empty';
    }
}

export function updateAllStepListInfo(fi, pi) {
    var pathSec = getPathSection(fi, pi);
    if (!pathSec) return;
    pathSec.querySelectorAll('.path-steps-container .step-section').forEach(function (sec, idx) {
        updateStepListInfo(fi, pi, idx);
    });
}

// ── Terminal steps stay last: lock drag handles and Add Step ──
export function updateStepControls(fi, pi) {
    var pathSec = getPathSection(fi, pi);
    if (!pathSec) return;
    var cards = pathSec.querySelectorAll('.path-steps-container .step-section');
    var hasTerminalStep = false;
    cards.forEach(function (sec) {
        var checked = sec.querySelector('.flow-step-action:checked');
        if (checked && checked.value !== 'folder') hasTerminalStep = true;
    });

    var addBtn = pathSec.querySelector('.flow-add-step');
    if (addBtn) {
        if (hasTerminalStep) {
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

    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!list) return;
    list.querySelectorAll('.step-list-row').forEach(function (row) {
        var sec = getStepSection(fi, pi, row.dataset.stepIndex);
        var isTerminal = false;
        if (sec) {
            var checked = sec.querySelector('.flow-step-action:checked');
            isTerminal = checked && checked.value !== 'folder';
        }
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
}

// ── Sync path list row (name/weight/active) from its section ──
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
    var weightInp = sec.querySelector('.path-weight');
    var weightLabel = row.querySelector('.path-weight-label');
    if (weightLabel && weightInp) weightLabel.textContent = parseInt(weightInp.value, 10) || 0;
    var activeInp = sec.querySelector('.path-active');
    var badge = row.querySelector('.path-active-badge');
    if (badge && activeInp) badge.hidden = activeInp.checked;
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
