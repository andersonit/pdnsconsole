<?php
/**
 * PDNS Console
 * Copyright (c) 2025 Neowyze LLC
 *
 * Licensed under the PDNS Console License.
 * You may use this file in compliance with the license terms.
 *
 * License details: https://github.com/andersonit/pdnsconsole/blob/main/LICENSE.md
 */

/**
 * Exception carrying an HTTP status and a machine-readable error code
 * for the REST API layer.
 */
class ApiException extends Exception {
    public $httpStatus;
    public $errorCode;
    public $retryAfter;

    public function __construct($httpStatus, $errorCode, $message, $retryAfter = null) {
        parent::__construct($message);
        $this->httpStatus = (int)$httpStatus;
        $this->errorCode = $errorCode;
        $this->retryAfter = $retryAfter;
    }
}

/**
 * PDNS Console - REST API Key Management
 *
 * Per-user API keys for the REST API v1 (see webroot/api/v1.php).
 *
 * Key format: "pdns_" followed by 48 hex characters of random data.
 * Only a SHA-256 hash of the full key is stored; the plaintext is
 * returned exactly once, from create(). A short non-secret prefix is
 * kept for display and candidate lookup.
 *
 * Scopes are hierarchical: read < write < admin. A key inherits its
 * owner's role and tenant assignments — tenant isolation is enforced
 * by the API layer using the owner's tenants, never by the key alone.
 *
 * Rate limiting follows the same fixed-window pattern as the Dynamic
 * DNS tokens: counters live on the key row, and exceeding the window
 * limit throttles the key until the window resets.
 */
class ApiKey {
    private $db;
    private $auditLog;

    /** Scope hierarchy (higher includes lower). */
    const SCOPES = ['read' => 1, 'write' => 2, 'admin' => 3];

    /** Per-key rate limit: requests per window (see checkRateLimit). */
    const RATE_LIMIT_REQUESTS = 300;
    const RATE_LIMIT_WINDOW = 60; // seconds

    /** Display/lookup prefix length (includes the "pdns_" marker). */
    const PREFIX_LENGTH = 12;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
    }

    /**
     * Generate a new plaintext key. The plaintext is never stored.
     */
    public static function generatePlaintext() {
        return 'pdns_' . bin2hex(random_bytes(24));
    }

    /**
     * Whether $keyScope satisfies the $required scope.
     */
    public static function scopeAllows($keyScope, $required) {
        $have = self::SCOPES[$keyScope] ?? 0;
        $need = self::SCOPES[$required] ?? PHP_INT_MAX;
        return $have >= $need;
    }

    /**
     * Create a key for a user. Returns the stored row plus the
     * one-time plaintext under 'plaintext'.
     */
    public function create($userId, $name, $scope = 'read', $expiresAt = null) {
        if (!isset(self::SCOPES[$scope])) {
            throw new Exception('Invalid API key scope: ' . $scope);
        }

        $plaintext = self::generatePlaintext();
        $prefix = substr($plaintext, 0, self::PREFIX_LENGTH);
        $hash = hash('sha256', $plaintext);

        $id = $this->db->insert(
            "INSERT INTO api_keys (user_id, name, key_prefix, key_hash, scope, expires_at)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$userId, $name, $prefix, $hash, $scope, $expiresAt]
        );

        $row = $this->db->fetch("SELECT * FROM api_keys WHERE id = ?", [$id]);
        $row['plaintext'] = $plaintext;
        return $row;
    }

    /**
     * Keys belonging to one user (hashes never leave this class's
     * callers in a usable form; rows include metadata only).
     */
    public function listForUser($userId) {
        return $this->db->fetchAll(
            "SELECT id, user_id, name, key_prefix, scope, is_active, last_ip,
                    last_used_at, expires_at, created_at
             FROM api_keys
             WHERE user_id = ?
             ORDER BY created_at DESC",
            [$userId]
        );
    }

    /**
     * All keys, with owner identity (super admin views).
     */
    public function listAll() {
        return $this->db->fetchAll(
            "SELECT k.id, k.user_id, k.name, k.key_prefix, k.scope, k.is_active,
                    k.last_ip, k.last_used_at, k.expires_at, k.created_at,
                    u.username AS owner_username, u.email AS owner_email, u.role AS owner_role
             FROM api_keys k
             JOIN admin_users u ON u.id = k.user_id
             ORDER BY k.created_at DESC"
        );
    }

    /**
     * Revoke a key (soft delete: the row stays for audit/history).
     * When $ownerUserId is given, the key must belong to that user.
     * Returns false when no matching active key was found.
     */
    public function revoke($keyId, $ownerUserId = null) {
        if ($ownerUserId !== null) {
            $affected = $this->db->execute(
                "UPDATE api_keys SET is_active = 0 WHERE id = ? AND user_id = ? AND is_active = 1",
                [$keyId, $ownerUserId]
            );
        } else {
            $affected = $this->db->execute(
                "UPDATE api_keys SET is_active = 0 WHERE id = ? AND is_active = 1",
                [$keyId]
            );
        }
        return $affected > 0;
    }

    /**
     * Authenticate the current request's Bearer key.
     *
     * Reads the token from "Authorization: Bearer <key>" (preferred)
     * or the X-API-Key header. On success returns a context array:
     *   ['key' => api_keys row, 'user' => admin_users row,
     *    'is_super_admin' => bool, 'tenant_ids' => int[]]
     * On failure throws ApiException with the proper HTTP status.
     */
    public function authenticate() {
        $token = $this->extractToken();
        if ($token === '') {
            throw new ApiException(401, 'missing_api_key', 'An API key is required. Send it as "Authorization: Bearer <key>".');
        }

        $prefix = substr($token, 0, self::PREFIX_LENGTH);
        $hash = hash('sha256', $token);

        $candidates = $this->db->fetchAll(
            "SELECT * FROM api_keys WHERE key_prefix = ? AND is_active = 1",
            [$prefix]
        );

        $keyRow = null;
        foreach ($candidates as $candidate) {
            if (hash_equals((string)$candidate['key_hash'], $hash)) {
                $keyRow = $candidate;
                break;
            }
        }

        if (!$keyRow) {
            $this->auditLog->logAction(null, 'API_AUTH_FAILED', 'api_keys', null, null, null, null, [
                'reason' => 'invalid_or_revoked_key',
                'key_prefix' => $prefix
            ]);
            throw new ApiException(401, 'invalid_api_key', 'The API key is invalid or has been revoked.');
        }

        if (!empty($keyRow['expires_at']) && new DateTimeImmutable($keyRow['expires_at']) < new DateTimeImmutable('now')) {
            $this->auditLog->logAction((int)$keyRow['user_id'], 'API_AUTH_FAILED', 'api_keys', (int)$keyRow['id'], null, null, null, [
                'reason' => 'key_expired'
            ]);
            throw new ApiException(401, 'api_key_expired', 'The API key has expired.');
        }

        $user = $this->db->fetch(
            "SELECT id, username, email, role, is_active FROM admin_users WHERE id = ?",
            [$keyRow['user_id']]
        );
        if (!$user || (int)$user['is_active'] !== 1) {
            throw new ApiException(403, 'account_disabled', 'The account that owns this API key is disabled.');
        }

        // Per-key rate limiting (throws ApiException 429 when exceeded)
        $this->checkRateLimit($keyRow);

        // Usage tracking
        $this->db->execute(
            "UPDATE api_keys SET last_used_at = NOW(), last_ip = ? WHERE id = ?",
            [$_SERVER['REMOTE_ADDR'] ?? null, $keyRow['id']]
        );

        $isSuperAdmin = $user['role'] === 'super_admin';
        $tenantIds = [];
        if (!$isSuperAdmin) {
            $rows = $this->db->fetchAll(
                "SELECT tenant_id FROM user_tenants WHERE user_id = ?",
                [$user['id']]
            );
            foreach ($rows as $row) {
                $tenantIds[] = (int)$row['tenant_id'];
            }
        }

        return [
            'key' => $keyRow,
            'user' => $user,
            'is_super_admin' => $isSuperAdmin,
            'tenant_ids' => $tenantIds
        ];
    }

    /**
     * Fixed-window rate limiting on the key row, mirroring the
     * Dynamic DNS token approach: RATE_LIMIT_REQUESTS requests per
     * RATE_LIMIT_WINDOW seconds; exceeding the limit throttles the
     * key until the window resets and returns 429 + Retry-After.
     */
    private function checkRateLimit($keyRow) {
        $now = new DateTimeImmutable('now');
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? null;

        if (!empty($keyRow['throttle_until'])) {
            $until = new DateTimeImmutable($keyRow['throttle_until']);
            if ($now < $until) {
                $retry = max(1, $until->getTimestamp() - $now->getTimestamp());
                throw new ApiException(429, 'rate_limited', 'Too many requests for this API key.', $retry);
            }
        }

        $windowCount = (int)($keyRow['window_count'] ?? 0);
        $resetAt = !empty($keyRow['window_reset_at']) ? new DateTimeImmutable($keyRow['window_reset_at']) : null;
        if (!$resetAt || $now >= $resetAt) {
            $windowCount = 0;
            $resetAt = $now->modify('+' . self::RATE_LIMIT_WINDOW . ' seconds');
        }
        $windowCount++;

        if ($windowCount > self::RATE_LIMIT_REQUESTS) {
            $this->db->execute(
                "UPDATE api_keys SET window_count = ?, window_reset_at = ?, throttle_until = ?, last_ip = ? WHERE id = ?",
                [$windowCount, $resetAt->format('Y-m-d H:i:s'), $resetAt->format('Y-m-d H:i:s'), $clientIp, $keyRow['id']]
            );
            $this->auditLog->logAction((int)$keyRow['user_id'], 'API_RATE_LIMIT', 'api_keys', (int)$keyRow['id'], null, null, $clientIp, [
                'limit' => self::RATE_LIMIT_REQUESTS,
                'window_seconds' => self::RATE_LIMIT_WINDOW
            ]);
            $retry = max(1, $resetAt->getTimestamp() - $now->getTimestamp());
            throw new ApiException(429, 'rate_limited', 'Too many requests for this API key.', $retry);
        }

        $this->db->execute(
            "UPDATE api_keys SET window_count = ?, window_reset_at = ?, last_ip = ? WHERE id = ?",
            [$windowCount, $resetAt->format('Y-m-d H:i:s'), $clientIp, $keyRow['id']]
        );
    }

    /**
     * Extract the Bearer token from the request headers.
     */
    private function extractToken() {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (is_string($auth) && preg_match('/^Bearer\s+(.+)$/i', trim($auth), $m)) {
            return trim($m[1]);
        }
        if (!empty($_SERVER['HTTP_X_API_KEY'])) {
            return trim((string)$_SERVER['HTTP_X_API_KEY']);
        }
        return '';
    }

    /**
     * Require a scope on an auth context (throws ApiException 403).
     */
    public static function requireScope($auth, $required) {
        if (!self::scopeAllows($auth['key']['scope'], $required)) {
            throw new ApiException(403, 'insufficient_scope',
                "This endpoint requires the '{$required}' scope; the key has '{$auth['key']['scope']}'.");
        }
    }

    /**
     * Require an admin endpoint caller: admin-scope key owned by a
     * super admin. Scope alone is not enough — a tenant admin must
     * never reach installation-wide endpoints.
     */
    public static function requireAdmin($auth) {
        self::requireScope($auth, 'admin');
        if (!$auth['is_super_admin']) {
            throw new ApiException(403, 'super_admin_required',
                'This endpoint requires an admin-scope key owned by a super admin.');
        }
    }
}
?>
