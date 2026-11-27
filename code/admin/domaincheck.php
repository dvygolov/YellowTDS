<?php
require_once __DIR__ . '/securitycheck.php';
require_once __DIR__ . '/../bases/ipcountry.php';

header('Content-Type: application/json');

$domain = trim($_GET['domain'] ?? '');
if ($domain === '') {
    echo json_encode(['error' => 'No domain provided']);
    exit;
}

// Strip protocol if user accidentally included it
$domain = preg_replace('#^https?://#i', '', $domain);
$domain = rtrim($domain, '/');

/**
 * Best-effort detection of the public IP of this server.
 *
 * $_SERVER['SERVER_ADDR'] is the address the web server bound to — behind a
 * local reverse proxy (or on local/dev setups) it is 127.0.0.1 or another
 * private address, which cannot be compared with a domain's public A record.
 * Returns null when no public IP could be determined.
 */
function detect_server_public_ip(): ?string
{
    $candidates = [];

    if (!empty($_SERVER['SERVER_ADDR'])) {
        $candidates[] = $_SERVER['SERVER_ADDR'];
    }

    $hostname = gethostname();
    if ($hostname !== false) {
        $resolved = gethostbyname($hostname);
        // gethostbyname() returns the unchanged hostname when lookup fails
        if ($resolved !== $hostname && filter_var($resolved, FILTER_VALIDATE_IP)) {
            $candidates[] = $resolved;
        }
    }

    foreach ($candidates as $candidate) {
        if (is_public_ip($candidate)) {
            return $candidate;
        }
    }

    return null;
}

// Wildcard domains can't be DNS-checked
if (str_contains($domain, '*')) {
    echo json_encode([
        'domain' => $domain,
        'wildcard' => true,
        'resolves' => false,
        'cloudflare' => false,
        'inconclusive' => false,
        'ip' => null,
        'serverIp' => null,
        'error' => null
    ]);
    exit;
}

// Strip port for DNS lookup
$dnsHost = $domain;
if (str_contains($dnsHost, ':')) {
    $dnsHost = explode(':', $dnsHost)[0];
}

$serverIp = detect_server_public_ip();

// Resolve domain
$records = @dns_get_record($dnsHost, DNS_A);
if ($records === false || empty($records)) {
    echo json_encode([
        'domain' => $domain,
        'wildcard' => false,
        'resolves' => false,
        'cloudflare' => false,
        'inconclusive' => false,
        'ip' => null,
        'serverIp' => $serverIp,
        'error' => "DNS lookup failed — no A record found for $dnsHost"
    ]);
    exit;
}

// A domain may have several A records — collect them all
$resolvedIps = [];
foreach ($records as $record) {
    if (!empty($record['ip'])) {
        $resolvedIps[] = $record['ip'];
    }
}
if (empty($resolvedIps)) {
    echo json_encode([
        'domain' => $domain,
        'wildcard' => false,
        'resolves' => false,
        'cloudflare' => false,
        'inconclusive' => false,
        'ip' => null,
        'serverIp' => $serverIp,
        'error' => "DNS lookup failed — no A record found for $dnsHost"
    ]);
    exit;
}
$resolvedIp = $resolvedIps[0];

$isCloudflare = false;
foreach ($resolvedIps as $ip) {
    if (is_cloudflare_ip($ip)) {
        $isCloudflare = true;
        break;
    }
}

// If CloudFlare, domain resolves to CF proxy — that's valid
if ($isCloudflare) {
    $resolves = true;
} elseif ($serverIp === null) {
    // Server public IP unknown (local or reverse-proxy setup) — can't compare
    echo json_encode([
        'domain' => $domain,
        'wildcard' => false,
        'resolves' => false,
        'cloudflare' => false,
        'inconclusive' => true,
        'ip' => $resolvedIp,
        'serverIp' => null,
        'error' => "Domain resolves to $resolvedIp — server public IP could not be detected (local or reverse-proxy setup), match check skipped"
    ]);
    exit;
} else {
    $resolves = in_array($serverIp, $resolvedIps, true);
}

$error = null;
if (!$resolves) {
    $error = "Domain resolves to $resolvedIp, but server IP is $serverIp";
}

echo json_encode([
    'domain' => $domain,
    'wildcard' => false,
    'resolves' => $resolves,
    'cloudflare' => $isCloudflare,
    'inconclusive' => false,
    'ip' => $resolvedIp,
    'serverIp' => $serverIp,
    'error' => $error
]);
