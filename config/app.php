<?php
declare(strict_types=1);

function env_value(string $key, ?string $default = null): ?string
{
    static $values = null;
    if ($values === null) {
        $values = [];
        $path = dirname(__DIR__) . '/.env';
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$name, $value] = explode('=', $line, 2);
                $values[trim($name)] = trim(trim($value), "\"'");
            }
        }
    }
    return $values[$key] ?? getenv($key) ?: $default;
}

date_default_timezone_set(env_value('APP_TIMEZONE', 'Africa/Nairobi'));
define('APP_NAME', env_value('APP_NAME', 'United in Christ'));
define('APP_URL', rtrim((string) env_value('APP_URL', 'http://localhost/uic'), '/'));
define('APP_ENV', env_value('APP_ENV', 'local'));
