<?php
declare(strict_types=1);

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function text_response(string $body = 'OK'): void
{
    header('Content-Type: text/plain; charset=utf-8');
    echo rtrim($body, "\n") . "\n";
}

function request_json(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function parse_mysql_datetime(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return date('Y-m-d H:i:s');
    }

    foreach (['Y-m-d H:i:s', 'Y/m/d H:i:s', 'Y-m-d\TH:i:s'] as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt instanceof DateTime) {
            return $dt->format('Y-m-d H:i:s');
        }
    }

    return date('Y-m-d H:i:s');
}

function parse_key_value_line(string $line): array
{
    $values = [];
    foreach (explode("\t", trim($line)) as $part) {
        if (str_contains($part, '=')) {
            [$key, $value] = explode('=', $part, 2);
            $values[strtolower(trim($key))] = trim($value);
        }
    }
    return $values;
}

function serve_ui(): void
{
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/templates/index.html');
}
