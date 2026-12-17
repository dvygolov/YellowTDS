<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../settings.php';
require_once __DIR__ . '/../bases/geobases.php';

if (empty($cloSettings['geoBasesAutoUpdate'])) {
    echo "GeoBases auto-update is disabled in Settings.\n";
    exit(0);
}

try {
    echo download_geo_bases(dirname(__DIR__) . '/bases');
    exit(0);
} catch (Throwable $e) {
    echo 'GeoBases update failed: ' . $e->getMessage() . "\n";
    exit(1);
}
