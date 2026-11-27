<?php

/**
 * Pure helpers for the domain reputation check (VirusTotal + Google Safe Browsing).
 * Kept out of the endpoint so the response mapping can be tested directly.
 */

/**
 * Reduces a campaign domain entry to the host used by reputation APIs:
 * scheme, credentials, wildcard prefix, path and port are removed.
 */
function reputation_host(string $value): string
{
    $host = trim($value);
    $host = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $host) ?? $host;
    $host = explode('/', $host, 2)[0];
    $host = explode('?', $host, 2)[0];
    $host = explode('#', $host, 2)[0];
    $host = explode('@', $host, 2)[1] ?? $host;

    if (str_starts_with($host, '*.')) {
        $host = substr($host, 2);
    }

    if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $host, $match) === 1) {
        $host = $match[1];
    } elseif (substr_count($host, ':') === 1 && preg_match('/^(.+):(\d+)$/', $host, $match) === 1) {
        $host = $match[1];
    }

    return strtolower(trim($host, '. '));
}

/** @param array<string, mixed> $body VirusTotal `data` object of a domain or IP report */
function reputation_virustotal(array $body): array
{
    $attributes = is_array($body['attributes'] ?? null) ? $body['attributes'] : [];
    $stats = is_array($attributes['last_analysis_stats'] ?? null) ? $attributes['last_analysis_stats'] : [];
    $categories = [];
    foreach ((array)($attributes['categories'] ?? []) as $category) {
        if (is_string($category) && $category !== '') {
            $categories[strtolower($category)] = true;
        }
    }

    return [
        'configured' => true,
        'status' => 'ok',
        'malicious' => (int)($stats['malicious'] ?? 0),
        'suspicious' => (int)($stats['suspicious'] ?? 0),
        'engines' => array_sum(array_map('intval', $stats)),
        'reputation' => (int)($attributes['reputation'] ?? 0),
        'categories' => array_keys($categories),
        'error' => null,
    ];
}

/** @param list<array<string, mixed>> $matches Safe Browsing `matches` array */
function reputation_safebrowsing(array $matches): array
{
    $threats = [];
    foreach ($matches as $match) {
        $threat = (string)($match['threatType'] ?? '');
        if ($threat !== '') {
            $threats[$threat] = true;
        }
    }

    return [
        'configured' => true,
        'status' => $threats === [] ? 'clean' : 'threat',
        'threats' => array_keys($threats),
        'error' => null,
    ];
}

function reputation_error(string $status, string $message): array
{
    return ['configured' => true, 'status' => $status, 'error' => $message];
}
