<?php

require_once __DIR__ . "/../debug.php";
require_once __DIR__ . "/../paths.php";
require_once get_admin_dir() . "/password.php";
require_once get_admin_dir() . "/accesscontrol.php";
require_once __DIR__ . "/geobases.php";

function send_update_result($msg, $error = false): void
{
    $res = ["result" => $msg, "error" => $error];
    header('Content-type: application/json');
    http_response_code(200);
    echo json_encode($res);
}

$passOk = check_password(false);
if (!$passOk) {
    send_admin_unauthorized();
}

try {
    $result = download_geo_bases(__DIR__);
    send_update_result($result, false);
} catch (Throwable $exception) {
    send_update_result($exception->getMessage(), true);
}
