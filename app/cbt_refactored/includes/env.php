<?php
/**
 * Minimal .env loader — no external dependencies required.
 * Loads KEY=VALUE pairs from a .env file (if present) into getenv()/$_ENV,
 * without overwriting variables already set at the OS/webserver level.
 */

function load_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);

        // Strip matching surrounding quotes
        if (strlen($value) >= 2 && (
            ($value[0] === '"' && $value[strlen($value) - 1] === '"') ||
            ($value[0] === "'" && $value[strlen($value) - 1] === "'")
        )) {
            $value = substr($value, 1, -1);
        }

        // Don't clobber variables already set by the environment/webserver
        if (getenv($name) === false) {
            putenv("$name=$value");
            $_ENV[$name] = $value;
        }
    }
}

/**
 * Fetch an environment variable with an optional default.
 */
function env(string $key, $default = null)
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}
