-- =============================================================================
-- Migration 0001: REST API keys
-- =============================================================================
-- Adds the api_keys table backing the REST API v1 (scoped per-user keys).
-- Keys are stored as a SHA-256 hash of the full key; the plaintext is shown
-- to the user exactly once, at creation time. key_prefix is a short,
-- non-secret prefix used for display and fast candidate lookup.
--
-- Defensive by design (see docs on the migration approach): safe to re-run.
-- =============================================================================

CREATE TABLE IF NOT EXISTS api_keys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    key_prefix VARCHAR(16) NOT NULL,
    key_hash CHAR(64) NOT NULL,
    scope ENUM('read', 'write', 'admin') NOT NULL DEFAULT 'read',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    window_count INT NOT NULL DEFAULT 0,
    window_reset_at DATETIME DEFAULT NULL,
    throttle_until DATETIME DEFAULT NULL,
    last_ip VARCHAR(45) DEFAULT NULL,
    last_used_at DATETIME DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES admin_users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_key_hash (key_hash),
    KEY idx_api_keys_prefix (key_prefix),
    KEY idx_api_keys_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
