<?php
/**
 * CSRF protection helpers.
 * Requires an active session (config.php starts one before this is used).
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Echoes a hidden input field carrying the current CSRF token. */
function csrf_field(): void
{
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/** Returns the token as a URL query fragment, e.g. for links that trigger POST via JS forms. */
function csrf_token_raw(): string
{
    return csrf_token();
}

/**
 * Verifies the CSRF token submitted in $_POST['csrf_token'].
 * On failure, stops the request with a 403 response.
 */
function csrf_verify(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    if ($expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(403);
        die('Security check failed (invalid or expired form token). Please go back, refresh the page, and try again.');
    }
}
