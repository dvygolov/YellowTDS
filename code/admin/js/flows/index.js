import { collectFlowsData } from 'flows/collectors';
import { openFolderPicker } from 'flows/folder-picker';
import {
    initFlowCounter,
    handleStepActionChange,
    handleDistChange,
    handleRemoveStepItem,
    handleStepAddExisting,
    handleStepUploadZip,
    handleStepAddRedirect,
    handleStepAddCurl,
    handleStepAddError,
    handleEditFolder,
    handleAddStep,
    handleRemoveStep,
    handleDeleteFlow,
    handleAddFlow,
    handleAddPath,
    handleDuplicatePath,
    handleRemovePath,
    handlePathNameInput,
    handlePathWeightInput,
    handlePathActiveChange,
    handleRedirectUrlChange
} from 'flows/handlers';
import { initializeFlowReordering } from 'flows/reordering';
import { initializeJsGateToggle } from 'flows/gate';
import { initializeMvtPanels, handleMvtClick, handleMvtChange } from 'flows/mvt';

// ── Window exports for backward compat with inline scripts ──
window.collectFlowsData = collectFlowsData;
window.openFolderPicker = openFolderPicker;

// ── Event dispatch maps ──
var clickSelectors = [
    { sel: '.flow-remove-step-item', fn: handleRemoveStepItem },
    { sel: '.flow-step-add-existing', fn: handleStepAddExisting },
    { sel: '.flow-step-upload-zip', fn: handleStepUploadZip },
    { sel: '.flow-step-add-curl', fn: handleStepAddCurl },
    { sel: '.flow-step-add-error', fn: handleStepAddError },
    { sel: '.flow-step-add-redirect', fn: handleStepAddRedirect },
    { sel: '.flow-edit-folder', fn: handleEditFolder },
    { sel: '.flow-add-step', fn: handleAddStep },
    { sel: '.flow-remove-step', fn: handleRemoveStep },
    { sel: '.flow-add-path', fn: handleAddPath },
    { sel: '.path-duplicate', fn: handleDuplicatePath },
    { sel: '.path-delete', fn: handleRemovePath },
    { sel: '.flow-delete', fn: handleDeleteFlow }
];

var changeSelectors = [
    { sel: '.flow-step-action', fn: handleStepActionChange },
    { sel: '.flow-dist', fn: handleDistChange },
    { sel: '.path-active', fn: handlePathActiveChange }
];

// ── Single delegated click listener ──
document.addEventListener('click', function (e) {
    if (handleMvtClick(e)) return;
    for (var i = 0; i < clickSelectors.length; i++) {
        if (e.target.closest(clickSelectors[i].sel)) {
            clickSelectors[i].fn(e);
            return;
        }
    }
});

// ── Single delegated change listener ──
document.addEventListener('change', function (e) {
    if (handleMvtChange(e)) return;
    for (var i = 0; i < changeSelectors.length; i++) {
        if (e.target.matches(changeSelectors[i].sel)) {
            changeSelectors[i].fn(e);
            return;
        }
    }
});

// ── Delegated input listener (slugs and path metadata) ──
document.addEventListener('input', function (e) {
    if (e.target.classList.contains('flow-step-redirect')
        || e.target.classList.contains('flow-step-error-code')) {
        handleRedirectUrlChange(e);
        return;
    }
    if (e.target.classList.contains('path-name-input')) {
        handlePathNameInput(e);
        return;
    }
    if (e.target.classList.contains('path-weight')) {
        handlePathWeightInput(e);
    }
});

// ── Init ──
initFlowCounter();
initializeFlowReordering();
initializeMvtPanels();
initializeJsGateToggle();

// ── Add Flow button ──
var addFlowBtn = document.getElementById('add-flow-btn');
if (addFlowBtn) addFlowBtn.addEventListener('click', function () { handleAddFlow('offer'); });
var addSafeFlowBtn = document.getElementById('add-safe-flow-btn');
if (addSafeFlowBtn) addSafeFlowBtn.addEventListener('click', function () { handleAddFlow('safe'); });
