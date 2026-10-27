<?php
/**
 * Database-backed PHP sessions.
 *
 * Vercel runs the portal on short-lived serverless instances that do NOT share a disk, so PHP's
 * default file-based sessions would log people out at random. Storing the session in the
 * `php_sessions` table (in the same MySQL database) makes logins work on every instance.
 *
 * The table is created by the SQL file you import into Aiven; as a safety net it is also
 * created automatically the first time it is found missing.
 */
class PortalDbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    private function ensureTable(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `php_sessions` (
            `session_id`    VARCHAR(128) NOT NULL,
            `session_data`  MEDIUMTEXT NOT NULL,
            `last_activity` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`session_id`),
            KEY `idx_sessions_last_activity` (`last_activity`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->db->prepare('SELECT session_data FROM php_sessions WHERE session_id = ? AND last_activity > ?');
        } catch (Throwable $e) {
            $this->ensureTable();
            $stmt = $this->db->prepare('SELECT session_data FROM php_sessions WHERE session_id = ? AND last_activity > ?');
        }
        $oldest = time() - (int) ini_get('session.gc_maxlifetime');
        $stmt->bind_param('si', $id, $oldest);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return '';
        }
        $decoded = base64_decode($row['session_data'], true);
        return $decoded === false ? '' : $decoded;
    }

    public function write(string $id, string $data): bool
    {
        $encoded = base64_encode($data);
        $now = time();
        $stmt = $this->db->prepare('INSERT INTO php_sessions (session_id, session_data, last_activity) VALUES (?, ?, ?)
                                    ON DUPLICATE KEY UPDATE session_data = VALUES(session_data), last_activity = VALUES(last_activity)');
        $stmt->bind_param('ssi', $id, $encoded, $now);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM php_sessions WHERE session_id = ?');
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $stmt->close();
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $oldest = time() - $max_lifetime;
        $stmt = $this->db->prepare('DELETE FROM php_sessions WHERE last_activity < ?');
        $stmt->bind_param('i', $oldest);
        $stmt->execute();
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    // --- Used by session.use_strict_mode and lazy_write -------------------------------------

    public function validateId(string $id): bool
    {
        try {
            $stmt = $this->db->prepare('SELECT 1 FROM php_sessions WHERE session_id = ? AND last_activity > ?');
        } catch (Throwable $e) {
            $this->ensureTable();
            return false;
        }
        $oldest = time() - (int) ini_get('session.gc_maxlifetime');
        $stmt->bind_param('si', $id, $oldest);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $found;
    }

    /** Called instead of write() when the session data did not change during the request. */
    public function updateTimestamp(string $id, string $data): bool
    {
        $now = time();
        $recent = $now - 60; // no need to touch the row more than once a minute
        $stmt = $this->db->prepare('UPDATE php_sessions SET last_activity = ? WHERE session_id = ? AND last_activity < ?');
        $stmt->bind_param('isi', $now, $id, $recent);
        $stmt->execute();
        $stmt->close();
        return true;
    }
}
