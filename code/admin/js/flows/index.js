import { collectFlowsData } from './collectors.js?v=16072602';
import { openFolderPicker } from './folder-picker.js?v=16072603';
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
    handleRedirectUrlChange
} from './handlers.js?v=16072603';
import { initializeFlowReordering, syncFlowOrder } from './reordering.js?v=16072602';
import { initializeJsGateToggle } from './gate.js';
import { initializeMvtPanels, handleMvtClick, handleMvtChange } from './mvt.js';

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
    { sel: '.flow-delete', fn: handleDeleteFlow }
];

var changeSelectors = [
    { sel: '.flow-step-action', fn: handleStepActionChange },
    { sel: '.flow-dist', fn: handleDistChange }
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

// ── Delegated input listener (for redirect URL slug updates) ──
document.addEventListener('input', function (e) {
    if (e.target.classList.contains('flow-step-redirect')
        || e.target.classList.contains('flow-step-curl')
        || e.target.classList.contains('flow-step-error-code')) {
        handleRedirectUrlChange(e);
    }
});

// ── Init ──
initFlowCounter();
initializeFlowReordering();
initializeMvtPanels();
initializeJsGateToggle(syncFlowOrder);

// ── Add Flow button ──
var addFlowBtn = document.getElementById('add-flow-btn');
if (addFlowBtn) addFlowBtn.addEventListener('click', function () { handleAddFlow('offer'); });
var addSafeFlowBtn = document.getElementById('add-safe-flow-btn');
if (addSafeFlowBtn) addSafeFlowBtn.addEventListener('click', function () { handleAddFlow('safe'); });
