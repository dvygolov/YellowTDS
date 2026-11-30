import { renderMvtPanel, collectMvt } from 'flows/mvt';
import { cloneTemplate, buildStepListRow, renumberSteps, updateStepListInfo, updateStepControls } from 'flows/templates';

var overlay = null;
var ctx = null;

function modal() {
    if (overlay) return overlay;
    overlay = cloneTemplate('tpl-step-modal').querySelector('.step-modal-overlay');
    (document.querySelector('.camp-content') || document.body).appendChild(overlay);

    overlay.querySelector('.step-modal-cancel').addEventListener('click', closeStepModal);
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay) closeStepModal();
    });
    overlay.querySelector('.step-modal-save').addEventListener('click', saveStep);
    overlay.querySelectorAll('.step-modal-action').forEach(function (radio) {
        radio.addEventListener('change', syncActionBlocks);
    });
    overlay.querySelector('.step-modal-upload').addEventListener('click', uploadZip);
    return overlay;
}

function syncActionBlocks() {
    var action = overlay.querySelector('.step-modal-action:checked').value;
    overlay.querySelector('.step-modal-folder').hidden = action !== 'folder';
    overlay.querySelector('.step-modal-redirect').hidden = action !== 'redirect';
    overlay.querySelector('.step-modal-error').hidden = action !== 'error';
}

function loadFolders(selected) {
    var select = overlay.querySelector('.step-modal-folder-select');
    return fetch('listfolders.php').then(function (r) { return r.json(); }).then(function (data) {
        var folders = data.error ? [] : (data.folders || []);
        if (selected && folders.indexOf(selected) === -1) folders.unshift(selected);
        select.innerHTML = '';
        var empty = document.createElement('option');
        empty.value = '';
        empty.textContent = folders.length ? '— choose folder —' : 'No folders. Upload a ZIP first.';
        select.appendChild(empty);
        folders.forEach(function (folder) {
            var opt = document.createElement('option');
            opt.value = folder;
            opt.textContent = folder;
            opt.selected = folder === selected;
            select.appendChild(opt);
        });
    });
}

function uploadZip() {
    var input = document.createElement('input');
    input.type = 'file';
    input.accept = '.zip';
    input.style.display = 'none';
    document.body.appendChild(input);
    input.addEventListener('change', function () {
        if (!input.files.length) { input.remove(); return; }
        var file = input.files[0];
        var folderName = prompt('Enter folder name for uploaded files:');
        if (!folderName || !folderName.trim()) { input.remove(); return; }
        folderName = folderName.trim();
        if (!/^[a-zA-Z0-9_\-\.]+$/.test(folderName)) {
            alert('Invalid folder name. Use only letters, numbers, hyphens, underscores, dots.');
            input.remove();
            return;
        }
        var fd = new FormData();
        fd.append('zipfile', file);
        fd.append('folder', folderName);
        var btn = overlay.querySelector('.step-modal-upload');
        btn.style.pointerEvents = 'none';
        fetch('zipupload.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.error) {
                    alert('Upload error: ' + data.result);
                } else {
                    return loadFolders(data.folder);
                }
            })
            .catch(function (err) { alert('Upload failed: ' + err); })
            .finally(function () {
                btn.style.pointerEvents = '';
                input.remove();
            });
    });
    input.click();
}

// si === null → append a new step; otherwise edit the existing row.
export function openStepModal(fi, pi, si) {
    var m = modal();
    var list = document.getElementById('steps-list-' + fi + '-' + pi);
    if (!list) return;
    var rows = list.querySelectorAll('.step-list-row');
    var row = si === null ? null : list.querySelector('.step-list-row[data-step-index="' + si + '"]');
    var isLast = si === null ? true : (parseInt(si, 10) === rows.length - 1);
    var isSystem = (document.querySelector('.camp-sidebar')?.dataset.campaignId || '') === '0';
    var data = { action: 'folder', name: '', loadtype: 'base', mvt: { enabled: false, tests: [] } };
    if (row) {
        try { data = Object.assign(data, JSON.parse(row.dataset.step || '{}')); } catch (e) {}
    }
    ctx = { fi: fi, pi: pi, si: si, row: row, isLast: isLast, isSystem: isSystem };

    m.querySelector('.step-modal-title').textContent = si === null ? 'Add step' : 'Edit step ' + (parseInt(si, 10) + 1);
    m.querySelectorAll('.step-modal-action').forEach(function (radio) {
        radio.checked = radio.value === data.action;
        if (radio.value !== 'folder') radio.disabled = !isLast;
    });
    m.querySelector('.step-modal-error-option').hidden = !(isSystem || data.action === 'error');
    m.querySelector('.step-modal-hint').hidden = isLast;

    var modeBtn = m.querySelector('.step-modal-mode');
    modeBtn.dataset.mode = data.loadtype === 'direct' ? 'direct' : 'base';
    modeBtn.querySelector('i').className = 'bi ' + (modeBtn.dataset.mode === 'direct' ? 'bi-hdd-network' : 'bi-house-door');
    renderMvtPanel(m.querySelector('.step-modal-mvt'), data.mvt || { enabled: false, tests: [] });

    m.querySelector('.step-modal-url').value = data.url || '';
    m.querySelector('.step-modal-redirect-type').value = String(data.type || 302);
    m.querySelector('.step-modal-code').value = data.errorcode || 200;

    syncActionBlocks();
    m.style.display = 'flex';
    loadFolders(data.name || '');
}

export function closeStepModal() {
    if (overlay) overlay.style.display = 'none';
    ctx = null;
}

function saveStep() {
    if (!ctx) return;
    var m = overlay;
    var action = m.querySelector('.step-modal-action:checked').value;
    if (action !== 'folder' && !ctx.isLast) {
        alert('Only the last step of a path can be a redirect or HTTP response.');
        return;
    }
    var step;
    if (action === 'folder') {
        var name = m.querySelector('.step-modal-folder-select').value;
        if (!name) {
            alert('Choose a local page folder or upload a ZIP first.');
            return;
        }
        step = {
            action: 'folder',
            name: name,
            loadtype: m.querySelector('.step-modal-mode').dataset.mode === 'direct' ? 'direct' : 'base',
            mvt: collectMvt(m.querySelector('.step-modal-mvt'))
        };
    } else if (action === 'redirect') {
        var url = m.querySelector('.step-modal-url').value.trim();
        try { new URL(url); } catch (e) {
            alert('Redirect URL must be a valid absolute URL.');
            return;
        }
        step = {
            action: 'redirect',
            url: url,
            type: parseInt(m.querySelector('.step-modal-redirect-type').value, 10) || 302
        };
    } else {
        if (!ctx.isSystem) {
            alert('HTTP response steps are available only in the Traffic Back campaign.');
            return;
        }
        var code = parseInt(m.querySelector('.step-modal-code').value, 10);
        if (!(code >= 100 && code <= 599)) {
            alert('HTTP code must be between 100 and 599.');
            return;
        }
        step = { action: 'error', errorcode: code };
    }

    var row = ctx.row;
    if (!row) {
        var list = document.getElementById('steps-list-' + ctx.fi + '-' + ctx.pi);
        row = buildStepListRow(ctx.fi, ctx.pi, list.querySelectorAll('.step-list-row').length);
        list.appendChild(row);
    }
    row.dataset.step = JSON.stringify(step);
    var si = parseInt(row.dataset.stepIndex, 10);
    renumberSteps(ctx.fi, ctx.pi);
    updateStepListInfo(ctx.fi, ctx.pi, si);
    updateStepControls(ctx.fi, ctx.pi);
    closeStepModal();
}
