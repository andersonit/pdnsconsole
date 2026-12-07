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
 * PDNS Console - Database Schema Migrations
 *
 * Implements the agreed migration approach: numbered files in
 * db/migrations/ (NNNN_description.sql, or .php returning a
 * Closure function (Database $db) for migrations that need logic),
 * applied in order at bootstrap when pending, each recorded in the
 * schema_migrations table. Concurrent bootstraps are serialized with
 * a MySQL named lock so two simultaneous requests cannot run the same
 * migration twice.
 *
 * Rules (do not break these):
 * - MySQL DDL is non-transactional: write migrations defensively
 *   (CREATE TABLE IF NOT EXISTS, existence checks) so a migration is
 *   safe to re-run after a crash mid-way.
 * - Never edit a migration that has shipped; add the next number.
 * - Keep bootstrap migrations small and fast.
 * - db/complete-schema.sql is updated in the same commit, so fresh
 *   installs converge to the same schema (and are seeded at the
 *   latest version).
 */
class Migrations {
    /** Named lock serializing migration runs across requests/nodes. */
    private const LOCK_NAME = 'pdnsconsole_migrations';
    private const LOCK_TIMEOUT = 10; // seconds

    /**
     * Apply any pending migrations. Never throws: a migration problem
     * must not take the whole application down; failures are logged.
     *
     * @return int[] Versions applied during this call.
     */
    public static function runPending() {
        $applied = [];
        try {
            $db = Database::getInstance();
            self::ensureTable($db);

            $pending = self::pendingVersions($db);
            if (empty($pending)) {
                return $applied;
            }

            // Serialize concurrent bootstraps (two simultaneous logins
            // must not run the same migration twice).
            $lock = $db->fetch("SELECT GET_LOCK(?, ?) AS got", [self::LOCK_NAME, self::LOCK_TIMEOUT]);
            if (!$lock || (int)$lock['got'] !== 1) {
                error_log('Migrations: could not acquire migration lock; skipping this request');
                return $applied;
            }

            try {
                // Re-check under the lock: another request may have
                // applied the pending set while we waited.
                foreach (self::pendingVersions($db) as $version => $file) {
                    self::apply($db, $version, $file);
                    $db->execute(
                        "INSERT INTO schema_migrations (version) VALUES (?)",
                        [$version]
                    );
                    $applied[] = $version;
                }
            } finally {
                try {
                    $db->execute("SELECT RELEASE_LOCK(?)", [self::LOCK_NAME]);
                } catch (Exception $e) {
                    // Lock is released when the connection closes anyway.
                }
            }
        } catch (Throwable $e) {
            error_log('Migrations: ' . $e->getMessage());
        }
        return $applied;
    }

    /**
     * The schema_migrations table itself. Its absence means version 0
     * (a pre-migration install).
     */
    private static function ensureTable($db) {
        $db->execute(
            "CREATE TABLE IF NOT EXISTS schema_migrations (
                version INT PRIMARY KEY,
                applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /**
     * Highest applied version (0 when none).
     */
    public static function currentVersion($db) {
        self::ensureTable($db);
        $row = $db->fetch("SELECT MAX(version) AS v FROM schema_migrations");
        return (int)($row['v'] ?? 0);
    }

    /**
     * Migration files present on disk, keyed by version.
     *
     * @return array<int,string> version => absolute file path
     */
    public static function migrationFiles() {
        $dir = dirname(__DIR__, 2) . '/db/migrations';
        $files = [];
        if (is_dir($dir)) {
            foreach (scandir($dir) as $entry) {
                if (preg_match('/^(\d{4})_.+\.(sql|php)$/', $entry, $m)) {
                    $files[(int)$m[1]] = $dir . '/' . $entry;
                }
            }
        }
        ksort($files);
        return $files;
    }

    /**
     * Files whose version is above the recorded schema version.
     */
    private static function pendingVersions($db) {
        $current = self::currentVersion($db);
        $pending = [];
        foreach (self::migrationFiles() as $version => $file) {
            if ($version > $current) {
                $pending[$version] = $file;
            }
        }
        return $pending;
    }

    /**
     * Apply one migration file.
     */
    private static function apply($db, $version, $file) {
        if (substr($file, -4) === '.php') {
            // PHP migrations return a Closure function (Database $db).
            $fn = require $file;
            if ($fn instanceof Closure) {
                $fn($db);
            } else {
                throw new Exception("Migration {$version} ({$file}) did not return a Closure");
            }
            return;
        }

        // SQL migrations: execute statement by statement. Files are
        // authored for this runner: one statement per ;-terminated
        // block, no stored procedures or delimiter tricks.
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new Exception("Migration {$version}: cannot read {$file}");
        }
        foreach (self::splitStatements($sql) as $statement) {
            $db->execute($statement);
        }
    }

    /**
     * Split a .sql file into individual statements, dropping comment
     * and blank lines.
     */
    private static function splitStatements($sql) {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $sql) as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '--') === 0) {
                continue;
            }
            $lines[] = $line;
        }
        $statements = [];
        foreach (explode(';', implode("\n", $lines)) as $part) {
            $part = trim($part);
            if ($part !== '') {
                $statements[] = $part;
            }
        }
        return $statements;
    }
}
?>
