function buildGateRow() {
    var row = document.createElement('div');
    row.className = 'js-gate-list-row';
    row.dataset.jsGate = '';
    row.innerHTML = '<i class="bi bi-lightning-charge flow-type-icon" aria-hidden="true"></i>'
        + '<a href="#sec-js-bot-detection">JS Bot Detection</a>'
        + '<span class="flow-system-badge">Fixed gate</span>';
    return row;
}

function buildGateNav() {
    var item = document.createElement('li');
    item.className = 'js-gate-nav-item';
    var link = document.createElement('a');
    link.href = '#sec-js-bot-detection';
    link.innerHTML = '<i class="bi bi-lightning-charge campaign-nav-icon" aria-hidden="true"></i>JS Bot Detection';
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
}

export function initializeJsGateToggle(onOrderChanged) {
    var toggle = document.querySelector('[data-js-gate-toggle]');
    if (!toggle) return;
    syncJsGate(toggle.checked);
    toggle.addEventListener('change', function () {
        syncJsGate(this.checked);
        onOrderChanged();
        if (window.refreshCampaignNavTree) window.refreshCampaignNavTree();
    });
}
