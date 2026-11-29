import { collectMvt } from 'flows/mvt';

function collectStepData(stepSec) {
    var flowType = stepSec.dataset.flowType || 'offer';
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
            if (inp.value.trim()) {
                var folder = inp.value.trim();
                var item = inp.closest('.flow-path-item');
                var w = item.querySelector('.flow-step-weight');
                var modeBtn = item.querySelector('.flow-step-mode');
                folders.push({
                    name: folder,
                    loadtype: modeBtn ? modeBtn.dataset.mode || 'base' : 'base',
                    weight: parseInt(w ? w.value : 0, 10) || 0,
                    mvt: flowType === 'safe' ? { enabled: false, tests: [] } : collectMvt(item)
                });
            }
        });
    } else if (action === 'redirect') {
        stepSec.querySelectorAll('.flow-step-redirect').forEach(function (inp) {
            if (inp.value.trim()) {
                var url = inp.value.trim();
                var host = '';
                try { host = new URL(url).hostname.replace(/^www\./, ''); } catch (e) { host = 'redirect'; }
                var w = inp.closest('.flow-path-item').querySelector('.flow-step-weight');
                redirectUrls.push({
                    url: url,
                    label: host,
                    weight: parseInt(w ? w.value : 0, 10) || 0
                });
            }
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
        errorcodes: flowType === 'safe' && action === 'error' ? errorCodes : []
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

    var optimizeMode = 'funnels';
    var omRadio = sec.querySelector('.flow-optimize-mode:checked');
    if (omRadio) optimizeMode = omRadio.value;

    return {
        distribution: flowDist,
        optimize_for: optimizeFor,
        optimize_mode: optimizeMode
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

        // Collect steps from separate step sections
        var steps = [];
        document.querySelectorAll('.step-section[data-flow-index="' + fi + '"]').forEach(function (stepSec) {
            steps.push(collectStepData(stepSec));
        });

        var flowData = {
            name: name,
            type: row.dataset.flowType || 'offer',
            filters: filters,
            distribution: dist.distribution,
            optimize_for: dist.optimize_for,
            optimize_mode: dist.optimize_mode,
            steps: steps
        };
        if (row.dataset.system) flowData.system = row.dataset.system;
        flows.push(flowData);
    });
    return JSON.stringify(flows);
}
