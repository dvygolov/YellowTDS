<?php

require_once __DIR__ . '/debug.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/htmlprocessing.php';
require_once __DIR__ . '/db/db.php';
require_once __DIR__ . '/redirect.php';
require_once __DIR__ . '/cookies.php';
require_once __DIR__ . '/campaign.php';
require_once __DIR__ . '/experiments.php';

$clickid = (string)($_GET['clickid'] ?? '');
$stepRaw = (string)($_GET['step'] ?? '');

if ($clickid === '' || $stepRaw === '' || !preg_match('/^\d+$/', $stepRaw)) {
    die('INVALID NEXT CONTEXT!');
}

$currentStep = (int)$stepRaw;

global $db;
$click = $db->get_click_by_clickid($clickid);
if (empty($click)) {
    die('CLICK NOT FOUND!');
}

set_clickid($clickid);

$campId = (int)$click['campaign_id'];
$settings = $db->get_campaign_settings($campId);
$c = new Campaign($campId, $settings);

$flowName = (string)($click['flow'] ?? '');
$flow = null;
foreach ($c->offerFlows() as $f) {
    if ($f->name === $flowName) {
        $flow = $f;
        break;
    }
}
if ($flow === null) {
    die('FLOW NOT FOUND!');
}

$pathName = (string)($click['path'] ?? '');
$path = $pathName !== '' ? $flow->findPath($pathName) : null;
if ($path === null) {
    die('PATH NOT FOUND!');
}

$steps = $path->steps;
$maxReachedStep = (int)($click['step'] ?? 0);
if ($currentStep > $maxReachedStep) {
    die('INVALID STEP CONTEXT!');
}

$nextStep = $currentStep + 1;
if ($nextStep >= count($steps)) {
    die('NO MORE STEPS IN FUNNEL!');
}

$stepSettings = $steps[$nextStep];
$expectedVariant = $stepSettings->label();

if ($maxReachedStep >= $nextStep) {
    $chosenVariant = $db->get_click_step_variant($clickid, $nextStep);
    if ($chosenVariant === null) {
        die('RECORDED STEP NOT FOUND!');
    }
} else {
    if (!$stepSettings->isExecutable()) {
        die('PLANNED STEP NO LONGER EXECUTABLE FOR STEP ' . $nextStep);
    }
    $chosenVariant = $expectedVariant;
    $mvtAssignment = $stepSettings->isFolder()
        ? select_mvt_assignment($c, $flow, $path, $nextStep)
        : [];
    if (!$db->add_click_step($clickid, $nextStep, $chosenVariant, $mvtAssignment)) {
        die('FAILED TO RECORD STEP ENTRY!');
    }
    // If two requests advanced the same click concurrently, the row that
    // actually won is authoritative for both rendered HTML and event identity.
    $chosenVariant = $db->get_click_step_variant($clickid, $nextStep);
    if ($chosenVariant === null) {
        die('RECORDED STEP NOT FOUND AFTER INSERT!');
    }
}

if ($chosenVariant !== $expectedVariant) {
    die('RECORDED STEP NO LONGER MATCHES PATH FOR STEP ' . $nextStep);
}

if ($stepSettings->isError()) {
    http_response_code($stepSettings->errorCode);
    return;
}

if ($stepSettings->isRedirect()) {
    $mp = new MacrosProcessor($c, null, $clickid, $click['userid'] ?? null);
    $url = $mp->replace_url_macros($stepSettings->url);
    redirect($url, $stepSettings->redirectType, false);
    return;
}

if ($stepSettings->isDirectLoad()) {
    redirect(get_directload_step_url($clickid, $nextStep), 302, false);
    return;
}

echo load_step($c, $flow, $path, $nextStep, $clickid, false);
