<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/models.php';
require_once __DIR__ . '/zkteco.php';

function device_options(string $serial_number): string
{
    return implode("\n", [
        'GET OPTION FROM: ' . $serial_number,
        'Stamp=9999',
        'OpStamp=9999',
        'ErrorDelay=60',
        'Delay=10',
        'TransTimes=00:00;14:05',
        'TransInterval=1',
        'TransFlag=1111000000',
        'Realtime=1',
        'Encrypt=0',
        'ServerVer=3.0.1',
        'Table=ATTLOG,USERINFO,FINGERTMP',
    ]);
}

function device_cdata(): void
{
    $serial_number = (string) ($_GET['SN'] ?? 'UNKNOWN');
    $table = strtoupper((string) ($_GET['table'] ?? ''));

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        text_response(device_options($serial_number));
        return;
    }

    $body = file_get_contents('php://input') ?: '';
    $device_ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $saved = 0;

    save_raw_push($serial_number, $table, $device_ip, $body);
    $body_upper = strtoupper($body);

    if ($table === 'ATTLOG' || str_contains($body_upper, 'ATTLOG')) {
        foreach (preg_split('/\R/', $body) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $record = parse_attlog_line($line, $device_ip);
            if ($record !== null) {
                $record['serial_number'] = $serial_number;
                $saved += save_attendance($record) ? 1 : 0;
            }
        }
    } elseif (in_array($table, ['USERINFO', 'USER'], true) || str_contains($body_upper, 'USER PIN=')) {
        foreach (preg_split('/\R/', $body) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $user = parse_userinfo_line($line, $serial_number);
            if (($user['user_id'] ?? '') !== '') {
                $saved += save_user($user) ? 1 : 0;
            }
        }
    } elseif (in_array($table, ['FINGERTMP', 'TEMPLATE', 'BIODATA', 'OPERLOG'], true) || str_contains($body_upper, 'FP PIN=')) {
        foreach (preg_split('/\R/', $body) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $template = parse_template_line($line, $serial_number);
            if (($template['user_id'] ?? '') !== '') {
                $saved += save_template($template) ? 1 : 0;
            }
        }
    }

    error_log("HTTP push from {$serial_number} ({$device_ip}), saved {$saved} records");
    text_response('OK: ' . $saved);
}

function device_getrequest(): void
{
    $serial_number = (string) ($_GET['SN'] ?? '');
    $rows = db_fetch_all("
        SELECT command_id, command_text
        FROM device_commands
        WHERE status = 'queued' AND (serial_number IS NULL OR serial_number = '' OR serial_number = ?)
        ORDER BY id ASC
        LIMIT 1
    ", [$serial_number]);

    if (!$rows) {
        text_response('OK');
        return;
    }

    $command_id = (int) $rows[0]['command_id'];
    $command = (string) $rows[0]['command_text'];
    mark_command_sent($command_id);
    error_log("Sending command to {$serial_number}: {$command}");
    text_response($command);
}

function device_devicecmd(): void
{
    $serial_number = (string) ($_GET['SN'] ?? 'UNKNOWN');
    $body = file_get_contents('php://input') ?: '';

    if (trim($body) !== '') {
        save_raw_push($serial_number, 'DEVICECMD', $_SERVER['REMOTE_ADDR'] ?? '', $body);
        $response = parse_device_command_response($body);
        mark_command_acknowledged($response);
        error_log('Device command response from ' . $serial_number . ': ' . json_encode($response));
    }

    text_response('OK');
}

function device_ping(): void
{
    text_response('OK');
}
