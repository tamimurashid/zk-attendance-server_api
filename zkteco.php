<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/helpers.php';

function parse_attlog_line(string $line, string $device_ip): ?array
{
    $parts = explode("\t", trim($line));
    if (count($parts) < 2) {
        return null;
    }

    return [
        'user_id' => $parts[0] ?? '',
        'timestamp' => $parts[1] ?? '',
        'status' => $parts[2] ?? '',
        'verify_type' => $parts[3] ?? '',
        'work_code' => $parts[4] ?? '',
        'reserved' => count($parts) > 5 ? implode("\t", array_slice($parts, 5)) : '',
        'device_ip' => $device_ip,
        'raw_data' => trim($line),
    ];
}

function parse_userinfo_line(string $line, string $serial_number): array
{
    $line = trim($line);
    if (str_starts_with(strtoupper($line), 'USER ')) {
        $line = substr($line, 5);
    }

    $values = parse_key_value_line($line);
    $pin = $values['pin'] ?? $values['userid'] ?? $values['uid'] ?? '';
    if ($pin === '') {
        $parts = explode("\t", $line);
        $pin = $parts[0] ?? '';
    }

    return [
        'user_id' => $pin,
        'name' => $values['name'] ?? '',
        'privilege' => $values['pri'] ?? '',
        'password' => $values['passwd'] ?? '',
        'card' => $values['card'] ?? '',
        'group_id' => $values['grp'] ?? '',
        'timezone' => $values['tz'] ?? '',
        'serial_number' => $serial_number,
        'raw_data' => $line,
    ];
}

function parse_template_line(string $line, string $serial_number): array
{
    $line = trim($line);
    if (str_starts_with(strtoupper($line), 'FP ')) {
        $line = substr($line, 3);
    }

    $values = parse_key_value_line($line);
    return [
        'user_id' => $values['pin'] ?? $values['userid'] ?? $values['uid'] ?? '',
        'finger_id' => $values['fid'] ?? $values['fingerid'] ?? $values['finger_id'] ?? '',
        'template_size' => isset($values['size']) ? (string) ((int) $values['size']) : '',
        'valid' => $values['valid'] ?? '',
        'template_data' => $values['tmp'] ?? $values['template'] ?? $values['template_data'] ?? '',
        'serial_number' => $serial_number,
        'raw_data' => $line,
    ];
}

function build_userinfo_payload(array $data): string
{
    $fields = [
        'PIN' => trim((string) ($data['user_id'] ?? $data['pin'] ?? '')),
        'Name' => trim((string) ($data['name'] ?? '')),
        'Pri' => trim((string) ($data['privilege'] ?? '0')),
        'Passwd' => trim((string) ($data['password'] ?? '')),
        'Card' => trim((string) ($data['card'] ?? '')),
        'Grp' => trim((string) ($data['group_id'] ?? '1')),
        'TZ' => trim((string) ($data['timezone'] ?? DEFAULT_TIMEZONE)),
        'Verify' => trim((string) ($data['verify'] ?? '0')),
        'ViceCard' => trim((string) ($data['vice_card'] ?? '')),
        'StartDatetime' => trim((string) ($data['start_datetime'] ?? '0')),
        'EndDatetime' => trim((string) ($data['end_datetime'] ?? '0')),
    ];

    $parts = [];
    foreach ($fields as $key => $value) {
        $parts[] = $key . '=' . $value;
    }
    return implode("\t", $parts);
}

function parse_device_command_response(string $body): array
{
    parse_str(trim($body), $parsed);
    return is_array($parsed) ? $parsed : [];
}

function next_command_id(): int
{
    $rows = db_fetch_all("
        SELECT MAX(command_id) AS max_id
        FROM (
            SELECT command_id FROM device_commands
            UNION ALL
            SELECT CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(body, 'ID=', -1), '&', 1) AS UNSIGNED)
            FROM raw_device_pushes
            WHERE table_name = 'DEVICECMD' AND body LIKE 'ID=%'
        ) ids
    ");
    $max_id = (int) ($rows[0]['max_id'] ?? 2000);
    return max($max_id, time() % 1000000) + 1;
}

function parse_command_id(string $command): ?int
{
    return preg_match('/^C:(\d+):/', $command, $matches) ? (int) $matches[1] : null;
}

function parse_command_type(string $command): string
{
    return preg_match('/^C:\d+:([A-Z_]+)(?:\s+([A-Z]+))?/', $command, $matches)
        ? trim(($matches[1] ?? '') . ' ' . ($matches[2] ?? ''))
        : '';
}

function queue_device_command(string $command, ?string $serial_number = null): void
{
    $command_id = parse_command_id($command);
    $command_type = parse_command_type($command);
    db_execute("
        INSERT INTO device_commands (command_id, serial_number, command_type, command_text, status)
        VALUES (?, ?, ?, ?, 'queued')
        ON DUPLICATE KEY UPDATE
            serial_number = VALUES(serial_number),
            command_type = VALUES(command_type),
            command_text = VALUES(command_text),
            status = 'queued',
            return_code = NULL,
            response_body = NULL,
            queued_at = CURRENT_TIMESTAMP,
            sent_at = NULL,
            acknowledged_at = NULL
    ", [(string) $command_id, (string) $serial_number, $command_type, $command]);
}

function mark_command_sent(int $command_id): void
{
    db_execute("
        UPDATE device_commands
        SET status = 'sent', sent_at = CURRENT_TIMESTAMP
        WHERE command_id = ? AND status = 'queued'
    ", [(string) $command_id]);
}

function mark_command_acknowledged(array $response): void
{
    $command_id = (string) ($response['ID'] ?? '');
    if ($command_id === '') {
        return;
    }

    $status = (string) ($response['Return'] ?? '') === '0' ? 'acknowledged' : 'failed';
    db_execute("
        UPDATE device_commands
        SET status = ?, return_code = ?, response_body = ?, acknowledged_at = CURRENT_TIMESTAMP
        WHERE command_id = ?
    ", [
        $status,
        (string) ($response['Return'] ?? ''),
        http_build_query($response),
        $command_id,
    ]);
}
