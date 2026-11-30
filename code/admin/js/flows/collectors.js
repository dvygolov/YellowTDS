import { collectMvt } from 'flows/mvt';

// ── Safe Flow step: one terminal action with variants ──
function collectSafeStepData(stepSec) {
    var action = 'folder';
    var actionRadio = stepSec.querySelector('input.flow-step-action:checked');
    if (actionRadio) action = actionRadio.value;

    var folders = [];
    var redirectUrls = [];
    var curlUrls = [];
    var redirectType = 302;
    var errorCode = 200;
    var errorCodes = [];

    if (action === 'folder') {
        stepSec.querySelectorAll('.flow-step-folder').forEach(function (inp) {
            if (!inp.value.trim()) return;
            var item = inp.closest('.flow-path-item');
            var w = item.querySelector('.flow-step-weight');
            var modeBtn = item.querySelector('.flow-step-mode');
            folders.push({
                name: inp.value.trim(),
                loadtype: modeBtn ? modeBtn.dataset.mode || 'base' : 'base',
                weight: parseInt(w ? w.value : 0, 10) || 0,
                mvt: { enabled: false, tests: [] }
            });
        });
    } else if (action === 'redirect') {
        stepSec.querySelectorAll('.flow-step-redirect').forEach(function (inp) {
            if (!inp.value.trim()) return;
            var url = inp.value.trim();
            var host = '';
            try { host = new URL(url).hostname.replace(/^www\./, ''); } catch (e) { host = 'redirect'; }
            var w = inp.closest('.flow-path-item').querySelector('.flow-step-weight');
            redirectUrls.push({
                url: url,
                label: host,
                weight: parseInt(w ? w.value : 0, 10) || 0
            });
        });
        var rtSel = stepSec.querySelector('select.flow-step-redirect-type');
        if (rtSel) redirectType = parseInt(rtSel.value);
    } else if (action === 'curl') {
        stepSec.querySelectorAll('.flow-step-curl').forEach(function (inp) {
            if (!inp.value.trim()) return;
            var item = inp.closest('.flow-path-item');
            var modeBtn = item.querySelector('.flow-step-curl-mode');
            curlUrls.push({
                url: inp.value.trim(),
                label: inp.value.trim(),
                loadtype: modeBtn ? modeBtn.dataset.mode || 'rewrite' : 'rewrite',
                weight: 0
            });
        });
    } else {
        stepSec.querySelectorAll('.flow-step-error-code').forEach(function (input) {
            var code = parseInt(input.value, 10) || 200;
            if (errorCodes.length === 0) errorCode = code;
            errorCodes.push(code);
        });
    }

    return {
        action: action,
        folders: folders,
        redirect: { urls: redirectUrls, type: redirectType },
        curls: curlUrls,
        errorcode: errorCode,
        errorcodes: action === 'error' ? errorCodes : []
    };
}

// ── Offer path step: one concrete action, no variants ──
function collectOfferStepData(stepSec) {
    var action = 'folder';
    var radio = stepSec.querySelector('input.flow-step-action:checked');
    if (radio) action = radio.value;

    if (action === 'folder') {
        var inp = stepSec.querySelector('.flow-step-folder');
        var item = inp ? inp.closest('.flow-path-item') : null;
        var modeBtn = item ? item.querySelector('.flow-step-mode') : null;
        return {
            action: 'folder',
            name: inp ? inp.value.trim() : '',
            loadtype: modeBtn ? modeBtn.dataset.mode || 'base' : 'base',
            mvt: item ? collectMvt(item) : { enabled: false, tests: [] }
        };
    }
    if (action === 'redirect') {
        var urlInp = stepSec.querySelector('.flow-step-redirect');
        var rtSel = stepSec.querySelector('select.flow-step-redirect-type');
        return {
            action: 'redirect',
            url: urlInp ? urlInp.value.trim() : '',
            type: rtSel ? parseInt(rtSel.value, 10) || 302 : 302
        };
    }
    var codeInp = stepSec.querySelector('.flow-step-error-code');
    return {
        action: 'error',
        errorcode: codeInp ? parseInt(codeInp.value, 10) || 200 : 200
    };
}

// ── Collect distribution settings from a flow section ──
function collectDistributionData(sec) {
    var flowDist = 'equal';
    var flowDistSel = sec.querySelector('.flow-dist');
    if (flowDistSel) flowDist = flowDistSel.value;

    var optimizeFor = 'Lead';
    var ofRadio = sec.querySelector('.flow-optimize-for:checked');
    if (ofRadio) optimizeFor = ofRadio.value;

    return {
        distribution: flowDist,
        optimize_for: optimizeFor
    };
}

// ── Collect all flows data as JSON for form submit ──
export function collectFlowsData() {
    var flows = [];
    var rows = document.querySelectorAll('.flow-list-row');
    rows.forEach(function (row) {
        var fi = row.dataset.flowIndex;
        var sec = document.getElementById('sec-flow-' + fi);
        if (!sec) return;

        var name = row.querySelector('.flow-name-label').value || 'Flow';

        // Flow filters from QueryBuilder
        var fb = $('#flow-filters-' + fi);
        var filters = {};
        try { filters = fb.queryBuilder('getRules') || {}; } catch (e) {}

        var dist = collectDistributionData(sec);
        var flowType = row.dataset.flowType || 'offer';

        var flowData = {
            name: name,
            type: flowType,
            filters: filters,
            distribution: dist.distribution,
            optimize_for: dist.optimize_for
        };

        if (flowType === 'safe') {
            var steps = [];
            document.querySelectorAll('.step-section[data-flow-index="' + fi + '"]').forEach(function (stepSec) {
                steps.push(collectSafeStepData(stepSec));
            });
            flowData.steps = steps;
        } else {
            var paths = [];
            document.querySelectorAll('.path-section[data-flow-index="' + fi + '"]').forEach(function (pathSec) {
                var pathSteps = [];
                pathSec.querySelectorAll('.step-section').forEach(function (stepSec) {
                    pathSteps.push(collectOfferStepData(stepSec));
                });
                var weightInp = pathSec.querySelector('.path-weight');
                var activeInp = pathSec.querySelector('.path-active');
                paths.push({
                    name: (pathSec.querySelector('.path-name-input').value || '').trim(),
                    weight: parseInt(weightInp ? weightInp.value : 0, 10) || 0,
                    active: activeInp ? activeInp.checked : true,
                    steps: pathSteps
                });
            });
            flowData.paths = paths;
        }
        if (row.dataset.system) flowData.system = row.dataset.system;
        flows.push(flowData);
    });
    return JSON.stringify(flows);
}
