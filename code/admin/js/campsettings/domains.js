// ── Domain management ──
function buildDomainRow(domain, statusHtml) {
    return '<div class="form-group-inner domain-item"><div class="row">' +
        '<div class="col-lg-3"><label class="login2 pull-left pull-left-pro">Domain:</label></div>' +
        '<div class="col-lg-3"><input type="text" class="form-control domain-name" value="' + domain + '" placeholder="domain.com" readonly /></div>' +
        '<div class="col-lg-1 domain-status-col">' + statusHtml + '</div>' +
        '<div class="col-lg-2 domain-action-col"><div class="btn-group campaign-icon-group">' +
        '<a href="javascript:void(0)" class="btn btn-outline-secondary campaign-icon-btn check-reputation" title="Check in VirusTotal and Google Safe Browsing" aria-label="Check domain reputation"><i class="bi bi-shield"></i></a>' +
        '<a href="javascript:void(0)" class="btn btn-danger campaign-icon-btn remove-domain-item" title="Delete"><i class="bi bi-trash"></i></a>' +
        '</div></div>' +
        '</div></div>';
}

function domainStatusIcon(data) {
    if (data.wildcard) {
        return '<i class="bi bi-asterisk domain-status" style="color:#f59e0b" title="Wildcard domain \u2014 DNS check skipped"></i>';
    }
    if (data.cloudflare) {
        return '<span class="domain-cf-badge domain-status" title="CloudFlare detected (IP: ' + (data.ip || '?') + ')">CF</span>';
    }
    if (data.resolves) {
        return '<i class="bi bi-check-circle-fill domain-status" style="color:#22c55e" title="Resolves to this server (' + (data.ip || '') + ')"></i>';
    }
    if (data.inconclusive) {
        var infoMsg = data.error || 'Server public IP could not be detected — DNS match check skipped';
        return '<i class="bi bi-question-circle domain-status" style="color:#94a3b8" title="' + infoMsg.replace(/"/g, '&quot;') + '"></i>';
    }
    var errMsg = data.error || 'Domain does not resolve to this server';
    return '<i class="bi bi-exclamation-triangle-fill domain-status" style="color:#f59e0b" title="' + errMsg.replace(/"/g, '&quot;') + '"></i>';
}

function checkDomain(domain) {
    return fetch('domaincheck.php?domain=' + encodeURIComponent(domain))
        .then(function (r) { return r.json(); });
}

function virustotalLine(vt) {
    if (!vt.configured) return 'VirusTotal: API key not set';
    switch (vt.status) {
        case 'ok':
            var line = 'VirusTotal: ' + (vt.malicious || 0) + ' malicious, ' + (vt.suspicious || 0) + ' suspicious of ' + (vt.engines || 0) + ' engines';
            if (vt.reputation) line += ', reputation ' + vt.reputation;
            if (vt.categories && vt.categories.length) line += ' — ' + vt.categories.join(', ');
            return line;
        case 'not_found':
            return 'VirusTotal: no data for this host';
        case 'rate_limited':
            return 'VirusTotal: quota exceeded (4 requests/min, 500/day)';
        case 'unauthorized':
            return 'VirusTotal: API key rejected';
        default:
            return 'VirusTotal: ' + (vt.error || 'check failed');
    }
}

function safeBrowsingLine(sb) {
    if (!sb.configured) return 'Safe Browsing: API key not set';
    switch (sb.status) {
        case 'clean':
            return 'Safe Browsing: clean';
        case 'threat':
            return 'Safe Browsing: ' + sb.threats.join(', ');
        case 'rate_limited':
            return 'Safe Browsing: quota exceeded';
        default:
            return 'Safe Browsing: ' + (sb.error || 'check failed');
    }
}

function applyReputationResult(button, data) {
    var vt = data.virustotal || {};
    var sb = data.safebrowsing || {};
    var flagged = (vt.malicious || 0) + (vt.suspicious || 0);
    var bad = flagged > 0 || sb.status === 'threat';
    var vtClean = vt.status === 'ok' || vt.status === 'not_found' || vt.status === 'not_configured';
    var sbClean = sb.status === 'clean' || sb.status === 'not_configured';
    var clean = !bad && (vt.configured || sb.configured) && vtClean && sbClean;
    var icon = bad ? 'bi-shield-fill-exclamation' : (clean ? 'bi-shield-fill-check' : 'bi-shield');
    var color = bad ? '#ef4444' : (clean ? '#22c55e' : '#94a3b8');
    button.classList.remove('is-checking');
    button.innerHTML = '<i class="bi ' + icon + '" style="color:' + color + '"></i>';
    button.title = virustotalLine(vt) + ' · ' + safeBrowsingLine(sb);
}

function checkReputation(button) {
    var row = button.closest('.domain-item');
    if (!row) return;
    var domain = row.querySelector('.domain-name').value.trim();
    if (!domain || button.classList.contains('is-checking')) return;

    button.classList.add('is-checking');
    button.innerHTML = '<i class="bi bi-hourglass-split" style="color:#94a3b8"></i>';
    button.title = 'Checking VirusTotal and Google Safe Browsing...';

    fetch('domainreputation.php?domain=' + encodeURIComponent(domain))
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.error) throw new Error(data.error);
            applyReputationResult(button, data);
        })
        .catch(function (error) {
            button.classList.remove('is-checking');
            button.innerHTML = '<i class="bi bi-shield" style="color:#94a3b8"></i>';
            button.title = 'Reputation check failed: ' + (error && error.message ? error.message : 'unknown error');
        });
}

// Reputation check (delegated)
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.check-reputation');
    if (btn) checkReputation(btn);
});

function checkDomainStatus(row) {
    var domain = row.querySelector('.domain-name').value.trim();
    if (!domain) return;
    var col = row.querySelector('.domain-status-col');
    col.innerHTML = '<i class="bi bi-hourglass-split domain-status" style="color:#94a3b8" title="Checking..."></i>';
    checkDomain(domain).then(function (data) {
        col.innerHTML = domainStatusIcon(data);
    }).catch(function () {
        col.innerHTML = '<i class="bi bi-question-circle domain-status" style="color:#94a3b8" title="Check failed"></i>';
    });
}

// Delete domain row (delegated)
document.addEventListener('click', function (e) {
    var delBtn = e.target.closest('.remove-domain-item');
    if (!delBtn) return;
    var row = delBtn.closest('.domain-item');
    if (row) row.remove();
    if (window.syncDomainWhiteSections) window.syncDomainWhiteSections();
});

// Add domain
document.getElementById('add-domain-item')?.addEventListener('click', function () {
    var domain = prompt('Enter domain (without http(s)://):');
    if (!domain || !domain.trim()) return;
    domain = domain.trim().replace(/^https?:\/\//i, '').replace(/\/+$/, '');
    if (!domain) return;

    // Check for duplicates
    var existing = document.querySelectorAll('#domains_container .domain-name');
    for (var i = 0; i < existing.length; i++) {
        if (existing[i].value.trim().toLowerCase() === domain.toLowerCase()) {
            alert('Domain "' + domain + '" is already added.');
            return;
        }
    }

    var loadingHtml = '<i class="bi bi-hourglass-split domain-status" style="color:#94a3b8" title="Checking..."></i>';
    var container = document.getElementById('domains_container');
    container.insertAdjacentHTML('beforeend', buildDomainRow(domain, loadingHtml));
    var newRow = container.querySelector('.domain-item:last-child');
    checkDomainStatus(newRow);
    if (window.syncDomainWhiteSections) window.syncDomainWhiteSections();
});

// Check all existing domains on page load
document.querySelectorAll('#domains_container .domain-item').forEach(function (row) {
    checkDomainStatus(row);
});

// Collect domains for save
window.collectDomainsData = function () {
    var domains = [];
    document.querySelectorAll('#domains_container .domain-name').forEach(function (inp) {
        var name = inp.value.trim();
        if (name) domains.push(name);
    });
    return domains;
};
