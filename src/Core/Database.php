<?php
declare(strict_types=1);

namespace CineBook\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static ?PDO $pdo = null;
    private static string $activeDriver = DB_DRIVER;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        if (DB_DRIVER === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                DB_HOST,
                DB_PORT,
                DB_NAME
            );
            try {
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                self::$activeDriver = 'mysql';
                return self::$pdo;
            } catch (PDOException $e) {
                throw new RuntimeException('MySQL connection failed: ' . $e->getMessage(), 500, $e);
            }
        }

        $sqliteDir = dirname(DB_SQLITE_PATH);
        if (!is_dir($sqliteDir) && !mkdir($sqliteDir, 0775, true) && !is_dir($sqliteDir)) {
            throw new RuntimeException('Unable to create SQLite database directory.');
        }

        $isNew = !is_file(DB_SQLITE_PATH) || filesize(DB_SQLITE_PATH) === 0;
        self::$pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        self::$pdo->exec('PRAGMA foreign_keys = ON;');
        self::$pdo->exec('PRAGMA journal_mode = WAL;');
        self::$activeDriver = 'sqlite';

        if ($isNew || !self::tableExists('users')) {
            self::bootstrapSqliteSchema();
        }

        return self::$pdo;
    }

    public static function driver(): string
    {
        self::pdo();
        return self::$activeDriver;
    }

    private static function tableExists(string $table): bool
    {
        $stmt = self::$pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
        $stmt->execute([$table]);
        return $stmt->fetchColumn() !== false;
    }

    private static function bootstrapSqliteSchema(): void
    {
        $schemaPath = APP_ROOT . '/database/cinebook_sqlite.sql';
        if (!is_file($schemaPath)) {
            throw new RuntimeException('SQLite schema file not found.');
        }
        $sql = file_get_contents($schemaPath);
        if ($sql === false) {
            throw new RuntimeException('Unable to read SQLite schema file.');
        }
        self::$pdo->exec($sql);
    }

    public static function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * Portable insert-ignore helper for MySQL and SQLite.
     */
    public static function insertIgnoreClause(): string
    {
        return self::driver() === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
    }
}
