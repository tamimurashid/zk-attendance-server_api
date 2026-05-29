<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/models.php';
require_once __DIR__ . '/zkteco.php';

function api_status(): void
{
    json_response([
        'service' => APP_NAME,
        'status' => 'running',
        'runtime' => APP_RUNTIME,
        'endpoints' => [
            'GET /' => 'Web console',
            'GET /api/status' => 'Server info',
            'GET /attendance' => 'List all records',
            'GET /attendance/latest' => 'Get latest record',
            'GET /users' => 'List known users from MySQL',
            'GET /fingerprints' => 'List stored fingerprint template metadata',
            'GET /db/<table>' => 'List rows from an allowed database table',
            'POST /device/register-user' => 'Create a user on the device',
            'POST /device/request-sync' => 'Ask device to send users/templates',
            'GET /device/commands' => 'List device command tracking',
            'GET /device/command-responses' => 'List command acknowledgements',
            'GET /iclock/cdata' => 'ZKTeco HTTP device options',
            'POST /iclock/cdata' => 'ZKTeco HTTP attendance push',
            'GET /iclock/getrequest' => 'ZKTeco HTTP command poll',
        ],
    ]);
}

function api_table(string $table): void
{
    $queries = [
        'attendance' => "
            SELECT a.id, a.user_id, COALESCE(NULLIF(a.user_name, ''), u.name) AS user_name,
                a.punch_time, a.verify_type, a.status, a.work_code, a.serial_number,
                a.device_ip, a.raw_data, a.created_at
            FROM attendance a
            LEFT JOIN users u ON u.user_id = a.user_id
            ORDER BY a.punch_time DESC, a.id DESC
            LIMIT 500
        ",
        'users' => "
            SELECT user_id, name, privilege, card, group_id, serial_number, updated_at, created_at
            FROM users
            ORDER BY updated_at DESC, user_id
            LIMIT 500
        ",
        'fingerprint_templates' => "
            SELECT id, user_id, finger_id, template_size, valid, serial_number, updated_at, created_at
            FROM fingerprint_templates
            ORDER BY updated_at DESC, user_id, finger_id
            LIMIT 500
        ",
        'raw_device_pushes' => "
            SELECT id, serial_number, table_name, device_ip, body, created_at
            FROM raw_device_pushes
            ORDER BY id DESC
            LIMIT 500
        ",
        'device_commands' => "
            SELECT command_id, serial_number, command_type, status, return_code, command_text,
                response_body, queued_at, sent_at, acknowledged_at
            FROM device_commands
            ORDER BY id DESC
            LIMIT 500
        ",
    ];

    if (!isset($queries[$table])) {
        json_response([
            'success' => false,
            'message' => 'Unknown table',
            'allowed_tables' => array_keys($queries),
        ], 404);
        return;
    }

    $rows = db_fetch_all($queries[$table]);
    json_response(['success' => true, 'table' => $table, 'count' => count($rows), 'rows' => $rows]);
}

function api_register_user(): void
{
    $data = request_json();
    $user_id = trim((string) ($data['user_id'] ?? $data['pin'] ?? ''));
    if ($user_id === '') {
        json_response(['success' => false, 'message' => 'user_id is required'], 400);
        return;
    }

    $serial_number = (string) ($data['serial_number'] ?? DEFAULT_DEVICE_SERIAL);
    $payload = build_userinfo_payload(array_merge($data, ['user_id' => $user_id]));
    $command_id = next_command_id();
    $user_command = "C:{$command_id}:DATA UPDATE USERINFO {$payload}";
    queue_device_command($user_command, $serial_number);

    $queued = [$user_command];
    if (!empty($data['enroll_fingerprint'])) {
        $finger_id = trim((string) ($data['finger_id'] ?? '6'));
        $retry = trim((string) ($data['retry'] ?? '3'));
        $overwrite = !empty($data['overwrite']) ? '1' : '0';
        $enroll_id = next_command_id();
        $enroll_command = "C:{$enroll_id}:ENROLL_FP PIN={$user_id}\tFID={$finger_id}\tRETRY={$retry}\tOVERWRITE={$overwrite}";
        queue_device_command($enroll_command, $serial_number);
        $queued[] = $enroll_command;
    }

    save_user([
        'user_id' => $user_id,
        'name' => (string) ($data['name'] ?? ''),
        'privilege' => (string) ($data['privilege'] ?? '0'),
        'password' => (string) ($data['password'] ?? ''),
        'card' => (string) ($data['card'] ?? ''),
        'group_id' => (string) ($data['group_id'] ?? '1'),
        'timezone' => (string) ($data['timezone'] ?? DEFAULT_TIMEZONE),
        'serial_number' => $serial_number,
        'raw_data' => $payload,
    ]);

    json_response([
        'success' => true,
        'message' => 'Queued device user registration command.',
        'serial_number' => $serial_number,
        'commands' => $queued,
    ]);
}

function api_request_sync(): void
{
    $data = request_json();
    $serial_number = (string) ($data['serial_number'] ?? DEFAULT_DEVICE_SERIAL);

    $user_command_id = next_command_id();
    queue_device_command("C:{$user_command_id}:DATA QUERY USERINFO", $serial_number);
    $template_command_id = next_command_id();
    queue_device_command("C:{$template_command_id}:DATA QUERY FINGERTMP", $serial_number);

    json_response([
        'success' => true,
        'message' => 'Queued USERINFO and FINGERTMP sync commands. The device will pick them up on /iclock/getrequest.',
    ]);
}

function api_commands(): void
{
    $rows = db_fetch_all("
        SELECT command_id, serial_number, command_type, status, return_code,
            command_text AS command, queued_at, sent_at, acknowledged_at
        FROM device_commands
        ORDER BY id DESC
        LIMIT 100
    ");
    json_response(['success' => true, 'count' => count($rows), 'commands' => $rows]);
}

function api_command_responses(): void
{
    $rows = db_fetch_all("
        SELECT id, serial_number, body, created_at
        FROM raw_device_pushes
        WHERE table_name = 'DEVICECMD'
        ORDER BY id DESC
        LIMIT 100
    ");

    $responses = [];
    foreach ($rows as $row) {
        $parsed = parse_device_command_response((string) ($row['body'] ?? ''));
        $responses[] = [
            'id' => $row['id'] ?? null,
            'serial_number' => $row['serial_number'] ?? '',
            'command_id' => $parsed['ID'] ?? '',
            'command' => $parsed['CMD'] ?? '',
            'return_code' => $parsed['Return'] ?? '',
            'created_at' => $row['created_at'] ?? '',
            'raw' => $row['body'] ?? '',
        ];
    }

    json_response(['success' => true, 'count' => count($responses), 'responses' => $responses]);
}

function api_attendance(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = request_json();
        $record = [
            'user_id' => (string) ($data['user_id'] ?? ''),
            'timestamp' => date('Y-m-d H:i:s'),
            'user_name' => (string) ($data['user_name'] ?? ''),
            'verify_type' => (string) ($data['verify_type'] ?? 'manual'),
            'status' => (string) ($data['status'] ?? ''),
            'work_code' => (string) ($data['work_code'] ?? ''),
            'device_ip' => (string) ($data['device_ip'] ?? 'manual'),
            'serial_number' => (string) ($data['serial_number'] ?? 'manual'),
            'raw_data' => (string) ($data['raw_data'] ?? ''),
        ];
        save_attendance($record);
        json_response(['success' => true, 'record' => $record]);
        return;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        db_execute('DELETE FROM attendance');
        json_response(['success' => true, 'message' => 'All records cleared']);
        return;
    }

    $rows = get_attendance_rows();
    json_response(['success' => true, 'count' => count($rows), 'records' => $rows]);
}

function api_latest_attendance(): void
{
    $rows = get_attendance_rows(1);
    if (!$rows) {
        json_response(['success' => false, 'message' => 'No records']);
        return;
    }
    json_response(['success' => true, 'record' => $rows[0]]);
}

function api_users(): void
{
    $rows = db_fetch_all("
        SELECT user_id, name, privilege, card, group_id, serial_number, updated_at
        FROM users
        ORDER BY user_id
    ");
    json_response(['success' => true, 'count' => count($rows), 'users' => $rows]);
}

function api_fingerprints(): void
{
    $rows = db_fetch_all("
        SELECT user_id, finger_id, template_size, valid, serial_number, updated_at
        FROM fingerprint_templates
        ORDER BY user_id, finger_id
    ");
    json_response(['success' => true, 'count' => count($rows), 'fingerprints' => $rows]);
}
