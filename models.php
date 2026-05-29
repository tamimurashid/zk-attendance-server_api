<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/helpers.php';

function save_attendance(array $record): bool
{
    return db_execute("
        INSERT INTO attendance (
            user_id, user_name, punch_time, verify_type, status, work_code,
            reserved, serial_number, device_ip, raw_data
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ", [
        (string) ($record['user_id'] ?? ''),
        (string) ($record['user_name'] ?? ''),
        parse_mysql_datetime((string) ($record['timestamp'] ?? $record['punch_time'] ?? '')),
        (string) ($record['verify_type'] ?? ''),
        (string) ($record['status'] ?? ''),
        (string) ($record['work_code'] ?? ''),
        (string) ($record['reserved'] ?? ''),
        (string) ($record['serial_number'] ?? ''),
        (string) ($record['device_ip'] ?? ''),
        (string) ($record['raw_data'] ?? ''),
    ]);
}

function save_user(array $user): bool
{
    return db_execute("
        INSERT INTO users (
            user_id, name, privilege, password, card, group_id,
            timezone, serial_number, raw_data
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            privilege = VALUES(privilege),
            password = VALUES(password),
            card = VALUES(card),
            group_id = VALUES(group_id),
            timezone = VALUES(timezone),
            serial_number = VALUES(serial_number),
            raw_data = VALUES(raw_data)
    ", [
        (string) ($user['user_id'] ?? ''),
        (string) ($user['name'] ?? ''),
        (string) ($user['privilege'] ?? ''),
        (string) ($user['password'] ?? ''),
        (string) ($user['card'] ?? ''),
        (string) ($user['group_id'] ?? ''),
        (string) ($user['timezone'] ?? ''),
        (string) ($user['serial_number'] ?? ''),
        (string) ($user['raw_data'] ?? ''),
    ]);
}

function save_template(array $template): bool
{
    return db_execute("
        INSERT INTO fingerprint_templates (
            user_id, finger_id, template_size, valid, template_data,
            serial_number, raw_data
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            template_size = VALUES(template_size),
            valid = VALUES(valid),
            template_data = VALUES(template_data),
            raw_data = VALUES(raw_data)
    ", [
        (string) ($template['user_id'] ?? ''),
        (string) ($template['finger_id'] ?? ''),
        (string) ($template['template_size'] ?? ''),
        (string) ($template['valid'] ?? ''),
        (string) ($template['template_data'] ?? ''),
        (string) ($template['serial_number'] ?? ''),
        (string) ($template['raw_data'] ?? ''),
    ]);
}

function save_raw_push(string $serial_number, string $table, string $device_ip, string $body): void
{
    db_execute("
        INSERT INTO raw_device_pushes (serial_number, table_name, device_ip, body)
        VALUES (?, ?, ?, ?)
    ", [$serial_number, $table, $device_ip, $body]);
}

function get_attendance_rows(int $limit = 500): array
{
    return db_fetch_all("
        SELECT a.id, a.user_id, COALESCE(NULLIF(a.user_name, ''), u.name) AS user_name,
            a.punch_time, a.verify_type, a.status, a.work_code, a.serial_number,
            a.device_ip, a.raw_data, a.created_at
        FROM attendance a
        LEFT JOIN users u ON u.user_id = a.user_id
        ORDER BY a.punch_time DESC, a.id DESC
        LIMIT {$limit}
    ");
}

function get_users_rows(int $limit = 500): array
{
    return db_fetch_all("
        SELECT user_id, name, privilege, card, group_id, serial_number, updated_at, created_at
        FROM users
        ORDER BY updated_at DESC, user_id
        LIMIT {$limit}
    ");
}

function get_fingerprint_rows(int $limit = 500): array
{
    return db_fetch_all("
        SELECT id, user_id, finger_id, template_size, valid, serial_number, updated_at, created_at
        FROM fingerprint_templates
        ORDER BY updated_at DESC, user_id, finger_id
        LIMIT {$limit}
    ");
}
