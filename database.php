<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db_connect(bool $with_database = true): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $socket = file_exists(MYSQL_SOCKET) ? MYSQL_SOCKET : null;
    $host = $socket ? 'localhost' : MYSQL_HOST;
    $port = $socket ? null : MYSQL_PORT;
    $database = $with_database ? MYSQL_DATABASE : null;

    $conn = mysqli_connect($host, MYSQL_USER, MYSQL_PASSWORD, $database, $port, $socket);
    mysqli_set_charset($conn, 'utf8mb4');
    return $conn;
}

function db_init(): void
{
    $conn = db_connect(false);
    mysqli_query($conn, 'CREATE DATABASE IF NOT EXISTS ' . MYSQL_DATABASE . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    mysqli_select_db($conn, MYSQL_DATABASE);

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id VARCHAR(255),
            user_name VARCHAR(255),
            punch_time DATETIME,
            verify_type VARCHAR(50),
            status VARCHAR(50),
            work_code VARCHAR(50),
            reserved VARCHAR(255),
            serial_number VARCHAR(100),
            device_ip VARCHAR(50),
            raw_data TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id VARCHAR(255) NOT NULL UNIQUE,
            name VARCHAR(255),
            privilege VARCHAR(50),
            password VARCHAR(255),
            card VARCHAR(255),
            group_id VARCHAR(50),
            timezone VARCHAR(255),
            serial_number VARCHAR(100),
            raw_data TEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS fingerprint_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id VARCHAR(255) NOT NULL,
            finger_id VARCHAR(50),
            template_size INT,
            valid VARCHAR(50),
            template_data LONGTEXT,
            serial_number VARCHAR(100),
            raw_data LONGTEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_template (user_id, finger_id, serial_number)
        )
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS raw_device_pushes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            serial_number VARCHAR(100),
            table_name VARCHAR(100),
            device_ip VARCHAR(50),
            body LONGTEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS device_commands (
            id INT AUTO_INCREMENT PRIMARY KEY,
            command_id INT NOT NULL UNIQUE,
            serial_number VARCHAR(100),
            command_type VARCHAR(100),
            command_text TEXT,
            status VARCHAR(50) DEFAULT 'queued',
            return_code VARCHAR(50),
            response_body TEXT,
            queued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            sent_at TIMESTAMP NULL,
            acknowledged_at TIMESTAMP NULL
        )
    ");

    mysqli_close($conn);
}

function db_fetch_all(string $sql, array $params = []): array
{
    try {
        $conn = db_connect();
        $stmt = mysqli_prepare($conn, $sql);
        if ($params) {
            $types = str_repeat('s', count($params));
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $rows = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
        mysqli_stmt_close($stmt);
        mysqli_close($conn);
        return $rows;
    } catch (Throwable $e) {
        error_log('Fetch error: ' . $e->getMessage());
        return [];
    }
}

function db_execute(string $sql, array $params = []): bool
{
    try {
        $conn = db_connect();
        $stmt = mysqli_prepare($conn, $sql);
        if ($params) {
            $types = str_repeat('s', count($params));
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        mysqli_close($conn);
        return true;
    } catch (Throwable $e) {
        error_log('Write error: ' . $e->getMessage());
        return false;
    }
}
