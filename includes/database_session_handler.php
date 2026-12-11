<?php
declare(strict_types=1);

/** Shared PHP session storage for serverless deployments. */
final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private const TABLE = 'dasw_php_sessions';

    private PDO $pdo;
    private string $driver;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->createTable();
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
        $stmt = $this->pdo->prepare(
            'SELECT session_data FROM ' . self::TABLE . ' WHERE session_id = ? AND last_activity >= ?'
        );
        $stmt->execute([$id, time() - $this->maxLifetime()]);
        $data = $stmt->fetchColumn();

        return $data === false ? '' : (string) $data;
    }

    public function write(string $id, string $data): bool
    {
        $sql = $this->driver === 'sqlite'
            ? 'INSERT INTO ' . self::TABLE . ' (session_id, session_data, last_activity) VALUES (?, ?, ?)'
                . ' ON CONFLICT(session_id) DO UPDATE SET session_data = excluded.session_data, last_activity = excluded.last_activity'
            : 'INSERT INTO ' . self::TABLE . ' (session_id, session_data, last_activity) VALUES (?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE session_data = VALUES(session_data), last_activity = VALUES(last_activity)';
        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute([$id, $data, time()]);
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM ' . self::TABLE . ' WHERE session_id = ?');

        return $stmt->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->pdo->prepare('DELETE FROM ' . self::TABLE . ' WHERE last_activity < ?');
        if (!$stmt->execute([time() - $max_lifetime])) {
            return false;
        }

        return $stmt->rowCount();
    }

    public function validateId(string $id): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM ' . self::TABLE . ' WHERE session_id = ? AND last_activity >= ?'
        );
        $stmt->execute([$id, time() - $this->maxLifetime()]);

        return $stmt->fetchColumn() !== false;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $sql = $this->driver === 'sqlite'
            ? 'INSERT INTO ' . self::TABLE . ' (session_id, session_data, last_activity) VALUES (?, ?, ?)'
                . ' ON CONFLICT(session_id) DO UPDATE SET last_activity = excluded.last_activity'
            : 'INSERT INTO ' . self::TABLE . ' (session_id, session_data, last_activity) VALUES (?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE last_activity = VALUES(last_activity)';
        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute([$id, $data, time()]);
    }

    private function createTable(): void
    {
        if ($this->driver === 'sqlite') {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' ('
                . 'session_id TEXT PRIMARY KEY, session_data BLOB NOT NULL, last_activity INTEGER NOT NULL)'
            );
            $this->pdo->exec(
                'CREATE INDEX IF NOT EXISTS idx_dasw_php_sessions_activity ON ' . self::TABLE . ' (last_activity)'
            );
            return;
        }

        if ($this->driver !== 'mysql') {
            throw new RuntimeException('Unsupported PHP session database driver.');
        }

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' ('
            . 'session_id VARCHAR(128) NOT NULL PRIMARY KEY, '
            . 'session_data MEDIUMBLOB NOT NULL, '
            . 'last_activity INT UNSIGNED NOT NULL, '
            . 'KEY idx_dasw_php_sessions_activity (last_activity)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    private function maxLifetime(): int
    {
        return max(1, (int) ini_get('session.gc_maxlifetime'));
    }
}