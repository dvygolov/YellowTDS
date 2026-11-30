function buildGateRow() {
    var row = document.createElement('div');
    row.className = 'flow-list-row js-gate-list-row';
    row.dataset.jsGate = '';
    row.innerHTML = '<span class="flow-handle-spacer" aria-hidden="true"></span>'
        + '<i class="bi bi-lightning-charge flow-type-icon" aria-hidden="true"></i>'
        + '<input type="text" class="form-control flow-name-label" value="JS Checks" readonly aria-label="JS Checks" />'
        + '<span class="flow-type-badge">Gate</span>'
        + '<a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn js-gate-remove" data-js-gate-remove title="Remove JS Checks" aria-label="Remove JS Checks"><i class="bi bi-trash" aria-hidden="true"></i></a>';
    return row;
}

function buildGateNav() {
    var item = document.createElement('li');
    item.className = 'js-gate-nav-item';
    var link = document.createElement('a');
    link.href = '#sec-js-bot-detection';
    link.innerHTML = '<i class="bi bi-lightning-charge campaign-nav-icon" aria-hidden="true"></i>JS Checks';
    item.appendChild(link);
    return item;
}

function syncJsGate(enabled) {
    var list = document.getElementById('flows-list');
    var row = list?.querySelector('[data-js-gate]');
    if (list && enabled && !row) {
        var firstOffer = list.querySelector('.flow-list-row[data-flow-type="offer"]');
        list.insertBefore(buildGateRow(), firstOffer);
    } else if (!enabled && row) {
        row.remove();
    }

    var sidebar = document.querySelector('.camp-sidebar');
    var nav = sidebar?.querySelector('.js-gate-nav-item');
    if (sidebar && enabled && !nav) {
        var firstOfferNav = sidebar.querySelector('.flow-nav-item[data-flow-type="offer"]');
        var conversionsNav = sidebar.querySelector('a[href="#sec-conversions"]')?.closest('li');
        var boundary = firstOfferNav || conversionsNav;
        if (boundary) boundary.insertAdjacentElement('beforebegin', buildGateNav());
    } else if (!enabled && nav) {
        nav.remove();
    }

    var section = document.getElementById('sec-js-bot-detection');
    if (section) {
        section.hidden = !enabled;
        if (!enabled && section.classList.contains('active') && window.showSection) {
            window.showSection('sec-flows');
        }
    }

    var addBtn = document.getElementById('add-js-checks-btn');
    if (addBtn) addBtn.disabled = enabled;
}

function setGateEnabled(enabled) {
    var input = document.getElementById('js-bot-detection-value');
    if (input) input.value = enabled ? 'true' : 'false';
    syncJsGate(enabled);
    if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();
}

export function initializeJsGateControls() {
    var input = document.getElementById('js-bot-detection-value');
    syncJsGate(input ? input.value === 'true' : false);

    var addBtn = document.getElementById('add-js-checks-btn');
    if (addBtn) {
        addBtn.addEventListener('click', function () {
            if (this.disabled) return;
            setGateEnabled(true);
        });
    }

    var list = document.getElementById('flows-list');
    if (list) {
        list.addEventListener('click', function (evt) {
            if (!evt.target.closest('[data-js-gate-remove]')) return;
            evt.preventDefault();
            setGateEnabled(false);
        });
    }
}
