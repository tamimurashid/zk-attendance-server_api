<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/api.php';
require_once __DIR__ . '/device.php';

function route_dispatch(): bool
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

    if (PHP_SAPI === 'cli-server') {
        $file = __DIR__ . $path;
        if ($path !== '/' && is_file($file)) {
            return false;
        }
    }

    try {
        if ($path === '/' || $path === '/register-user') {
            serve_ui();
        } elseif ($path === '/api/status') {
            api_status();
        } elseif ($path === '/iclock/cdata') {
            device_cdata();
        } elseif ($path === '/iclock/getrequest') {
            device_getrequest();
        } elseif ($path === '/iclock/devicecmd') {
            device_devicecmd();
        } elseif ($path === '/iclock/ping') {
            device_ping();
        } elseif ($path === '/users') {
            api_users();
        } elseif ($path === '/fingerprints') {
            api_fingerprints();
        } elseif (preg_match('#^/db/([A-Za-z0-9_]+)$#', $path, $matches)) {
            api_table($matches[1]);
        } elseif ($path === '/device/register-user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            api_register_user();
        } elseif ($path === '/device/request-sync' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            api_request_sync();
        } elseif ($path === '/device/commands') {
            api_commands();
        } elseif ($path === '/device/command-responses') {
            api_command_responses();
        } elseif ($path === '/attendance/latest') {
            api_latest_attendance();
        } elseif ($path === '/attendance') {
            api_attendance();
        } else {
            json_response(['success' => false, 'message' => 'Not found'], 404);
        }
    } catch (Throwable $e) {
        error_log($e->getMessage());
        json_response(['success' => false, 'message' => $e->getMessage()], 500);
    }

    return true;
}
