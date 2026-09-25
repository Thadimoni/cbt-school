<?php
/**
 * Admin password-reset token helpers.
 *
 * The raw token is only ever held in memory and in the emailed link — the
 * database stores just its SHA-256 hash, so a leaked database dump can't be
 * used to forge a working reset link.
 */

const PASSWORD_RESET_TTL_SECONDS = 1800; // 30 minutes

/**
 * Create a reset token for the given admin, invalidating any previous
 * outstanding tokens for that account. Returns the raw token (to embed in
 * the emailed link) — callers must not store this anywhere.
 */
function create_password_reset_token(mysqli $conn, int $adminId): string
{
    $del = $conn->prepare("DELETE FROM password_resets WHERE admin_id = ?");
    $del->bind_param("i", $adminId);
    $del->execute();

    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', time() + PASSWORD_RESET_TTL_SECONDS);

    $stmt = $conn->prepare(
        "INSERT INTO password_resets (admin_id, token_hash, expires_at) VALUES (?, ?, ?)"
    );
    $stmt->bind_param("iss", $adminId, $hash, $expiresAt);
    $stmt->execute();

    return $token;
}

/**
 * Look up the admin a (still valid, unused) reset token belongs to.
 * Returns the admin row (id, username, email) or null if the token is
 * missing, expired, or already used.
 */
function find_admin_for_reset_token(mysqli $conn, string $token): ?array
{
    $hash = hash('sha256', $token);

    $stmt = $conn->prepare(
        "SELECT a.id, a.username, a.email
         FROM password_resets pr
         JOIN admins a ON a.id = pr.admin_id
         WHERE pr.token_hash = ?
           AND pr.used_at IS NULL
           AND pr.expires_at > NOW()"
    );
    $stmt->bind_param("s", $hash);
    $stmt->execute();
    $result = $stmt->get_result();

    return $result->num_rows > 0 ? $result->fetch_assoc() : null;
}

/** Marks the token used so it cannot be replayed, and deletes any siblings for that admin. */
function consume_password_reset_token(mysqli $conn, string $token, int $adminId): void
{
    $hash = hash('sha256', $token);
    $stmt = $conn->prepare("UPDATE password_resets SET used_at = NOW() WHERE token_hash = ?");
    $stmt->bind_param("s", $hash);
    $stmt->execute();

    // Invalidate any other outstanding tokens for this admin too.
    $del = $conn->prepare("DELETE FROM password_resets WHERE admin_id = ? AND token_hash != ?");
    $del->bind_param("is", $adminId, $hash);
    $del->execute();
}
