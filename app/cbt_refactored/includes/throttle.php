<?php
/**
 * Lightweight login attempt throttling (session + short-lived lock file, keyed by IP).
 * This is a basic mitigation, not a replacement for a proper WAF / fail2ban / rate limiter
 * at the infrastructure level, which is recommended for production deployments.
 */

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCKOUT_SECONDS = 300; // 5 minutes

function throttle_storage_path(string $key): string
{
    $dir = sys_get_temp_dir() . '/cbt_login_throttle';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir . '/' . hash('sha256', $key) . '.json';
}

function throttle_key(string $scope): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return $scope . ':' . $ip;
}

/** Returns true (and the seconds remaining) if this scope/IP is currently locked out. */
function is_locked_out(string $scope): int
{
    $file = throttle_storage_path(throttle_key($scope));
    if (!is_file($file)) {
        return 0;
    }

    $data = json_decode((string) file_get_contents($file), true);
    if (!$data || !isset($data['locked_until'])) {
        return 0;
    }

    $remaining = $data['locked_until'] - time();
    return $remaining > 0 ? $remaining : 0;
}

function record_failed_attempt(string $scope): void
{
    $file = throttle_storage_path(throttle_key($scope));
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($data)) {
        $data = ['attempts' => 0, 'locked_until' => 0];
    }

    $data['attempts'] = ($data['attempts'] ?? 0) + 1;

    if ($data['attempts'] >= LOGIN_MAX_ATTEMPTS) {
        $data['locked_until'] = time() + LOGIN_LOCKOUT_SECONDS;
        $data['attempts'] = 0;
    }

    file_put_contents($file, json_encode($data), LOCK_EX);
}

function clear_attempts(string $scope): void
{
    $file = throttle_storage_path(throttle_key($scope));
    if (is_file($file)) {
        @unlink($file);
    }
}

// --- Cross-identifier scan detection ---------------------------------------
// record_failed_attempt() above locks out one identifier (e.g. one student's
// reg_no) at a time, by design — a shared lab/school IP must never be able
// to lock every student out because of one person's mistyped PIN. But that
// means nothing stops someone from trying many DIFFERENT identifiers from
// the same IP without ever tripping a lockout. This doesn't block that —
// it just logs it, so an admin can notice the pattern.
//
// IMPORTANT CAVEAT: a real exam hall full of students very often shares one
// public IP address (ordinary NAT), so "many different identifiers failing
// from one IP" is also what a normal exam session can look like — this is
// a signal worth a look, not proof of an attack. If it fires during normal
// exams, raise SCAN_DISTINCT_THRESHOLD and/or SCAN_WINDOW_SECONDS to match
// your typical lab size and exam start pattern.

const SCAN_WINDOW_SECONDS = 600;    // 10 minutes
const SCAN_DISTINCT_THRESHOLD = 12; // distinct failed identifiers from one IP before logging

/**
 * Call this alongside record_failed_attempt() on every failed login,
 * passing the identifier that failed (e.g. the reg_no or username tried).
 * Once an IP has failed with SCAN_DISTINCT_THRESHOLD or more DIFFERENT
 * identifiers within SCAN_WINDOW_SECONDS, writes one line to the PHP error
 * log and then stays quiet for the rest of that window (so it can't be used
 * to flood the log).
 */
function record_failed_identifier_attempt(string $scope, string $identifier): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $file = throttle_storage_path('idscan:' . $scope . ':' . $ip);

    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($data) || !isset($data['window_started']) || (time() - $data['window_started']) > SCAN_WINDOW_SECONDS) {
        $data = ['window_started' => time(), 'identifiers' => [], 'warned' => false];
    }

    $data['identifiers'][$identifier] = true; // associative array de-duplicates automatically
    $distinctCount = count($data['identifiers']);

    if ($distinctCount >= SCAN_DISTINCT_THRESHOLD && empty($data['warned'])) {
        error_log(sprintf(
            'Possible login scanning: IP %s failed login with %d different %s identifiers within %d seconds. ' .
            'This can also happen during normal busy exam starts on a shared school IP — worth a look, not a confirmed attack.',
            $ip,
            $distinctCount,
            $scope,
            SCAN_WINDOW_SECONDS
        ));
        $data['warned'] = true;
    }

    file_put_contents($file, json_encode($data), LOCK_EX);
}
