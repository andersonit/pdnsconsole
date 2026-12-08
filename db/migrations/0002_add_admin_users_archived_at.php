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

// =============================================================================
// Migration 0002: admin_users.archived_at (user archiving / soft delete)
// =============================================================================
// Adds the archived_at timestamp backing User::archive(). Archived users
// are deactivated and hidden from user lists; the row is kept so audit
// history and record attribution stay intact.
//
// Written as a PHP migration so the column check makes it safe to re-run
// against a database that already has the column (e.g. one created from a
// newer complete-schema.sql).
// =============================================================================

return function (Database $db) {
    $column = $db->fetch(
        "SELECT COUNT(*) AS c
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'admin_users'
           AND COLUMN_NAME = 'archived_at'"
    );

    if (intval($column['c'] ?? 0) === 0) {
        $db->execute(
            "ALTER TABLE admin_users ADD COLUMN archived_at TIMESTAMP NULL DEFAULT NULL AFTER last_login"
        );
    }
};
