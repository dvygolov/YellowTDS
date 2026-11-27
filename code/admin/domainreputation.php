<?php
require_once __DIR__ . '/securitycheck.php';
require_once __DIR__ . '/../requestfunc.php';
require_once __DIR__ . '/domainreputationlib.php';

header('Content-Type: application/json; charset=utf-8');

$domain = trim((string)($_GET['domain'] ?? ''));
$host = reputation_host($domain);
$isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;

if ($host === '' || (!$isIp && preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $host) !== 1)) {
    echo json_encode(['error' => 'Invalid domain']);
    exit;
}

$virustotalKey = trim((string)($cloSettings['virustotalApiKey'] ?? ''));
$safeBrowsingKey = trim((string)($cloSettings['safeBrowsingApiKey'] ?? ''));

$requests = [];
if ($virustotalKey !== '') {
    $requests['virustotal'] = new HttpRequest(
        id: 'virustotal',
        url: 'https://www.virustotal.com/api/v3/' . ($isIp ? 'ip_addresses' : 'domains') . '/' . ($isIp ? $host : rawurlencode($host)),
        headers: ['x-apikey: ' . $virustotalKey, 'Accept: application/json'],
        timeout: 15,
        connectTimeout: 5,
        verifyPeer: true,
        verifyHost: 2,
    );
}
if ($safeBrowsingKey !== '') {
    $requests['safebrowsing'] = new HttpRequest(
        id: 'safebrowsing',
        url: 'https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . rawurlencode($safeBrowsingKey),
        method: 'POST',
        body: json_encode([
            'client' => ['clientId' => 'yellowtds', 'clientVersion' => '1.0'],
            'threatInfo' => [
                'threatTypes' => ['MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE'],
                'platformTypes' => ['ANY_PLATFORM'],
                'threatEntryTypes' => ['URL'],
                'threatEntries' => [['url' => 'http://' . $host . '/'], ['url' => 'https://' . $host . '/']],
            ],
        ], JSON_UNESCAPED_SLASHES),
        headers: ['Content-Type: application/json', 'Accept: application/json'],
        timeout: 15,
        connectTimeout: 5,
        verifyPeer: true,
        verifyHost: 2,
        httpVersion: CURL_HTTP_VERSION_1_1,
    );
}

$responses = HttpClient::sendParallel($requests);

if (!isset($requests['virustotal'])) {
    $virustotal = ['configured' => false, 'status' => 'not_configured', 'error' => null];
} else {
    $response = $responses['virustotal'];
    $payload = json_decode((string)$response->content, true);
    $message = is_array($payload) ? (string)($payload['error']['message'] ?? '') : '';
    $code = $response->httpCode();

    if ($response->errno !== 0) {
        $virustotal = reputation_error('error', $response->error !== '' ? $response->error : 'Request failed');
    } elseif ($code === 200 && is_array($payload['data'] ?? null)) {
        $virustotal = reputation_virustotal($payload['data']);
    } elseif ($code === 404) {
        $virustotal = reputation_error('not_found', 'No data for this host');
    } elseif ($code === 429) {
        $virustotal = reputation_error('rate_limited', 'Quota exceeded — the public API allows 4 requests per minute and 500 per day');
    } elseif ($code === 401 || $code === 403) {
        $virustotal = reputation_error('unauthorized', $message !== '' ? $message : 'API key rejected');
    } else {
        $virustotal = reputation_error('error', $message !== '' ? $message : 'HTTP ' . $code);
    }
}

if (!isset($requests['safebrowsing'])) {
    $safebrowsing = ['configured' => false, 'status' => 'not_configured', 'error' => null];
} else {
    $response = $responses['safebrowsing'];
    $payload = json_decode((string)$response->content, true);
    $message = is_array($payload) ? (string)($payload['error']['message'] ?? '') : '';
    $code = $response->httpCode();

    if ($response->errno !== 0) {
        $safebrowsing = reputation_error('error', $response->error !== '' ? $response->error : 'Request failed');
    } elseif ($code === 200 && is_array($payload)) {
        $safebrowsing = reputation_safebrowsing(array_values((array)($payload['matches'] ?? [])));
    } elseif ($code === 429) {
        $safebrowsing = reputation_error('rate_limited', 'Quota exceeded');
    } elseif ($code === 401 || $code === 403) {
        $safebrowsing = reputation_error('unauthorized', $message !== '' ? $message : 'API key rejected');
    } else {
        $safebrowsing = reputation_error('error', $message !== '' ? $message : 'HTTP ' . $code);
    }
}

echo json_encode([
    'domain' => $domain,
    'host' => $host,
    'virustotal' => $virustotal,
    'safebrowsing' => $safebrowsing,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
