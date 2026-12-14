<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Writes a portable SQL dump (schema and data) without needing mysqldump,
 * so it works on shared hosting. Supports MySQL/MariaDB and SQLite.
 */
class DatabaseBackup
{
    private const BATCH = 500;

    public function __construct(private ?Connection $connection = null)
    {
        $this->connection ??= DB::connection();
    }

    /**
     * @return array{tables: int, rows: int}
     */
    public function dumpTo(string $gzipPath): array
    {
        $driver = $this->connection->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException("Backups support MySQL, MariaDB and SQLite, not {$driver}.");
        }
        $out = gzopen($gzipPath, 'wb6');
        if ($out === false) {
            throw new RuntimeException("Cannot write {$gzipPath}.");
        }

        $isSqlite = $driver === 'sqlite';
        $quote = fn (string $name): string => $isSqlite ? '"'.str_replace('"', '""', $name).'"' : '`'.str_replace('`', '``', $name).'`';
        $pdo = $this->connection->getPdo();
        $tables = 0;
        $rows = 0;

        gzwrite($out, '-- Hazri database backup, '.now()->toIso8601String()." ({$driver})\n");
        gzwrite($out, $isSqlite ? "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n" : "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");

        foreach ($this->tables($isSqlite) as $table) {
            $tables++;
            gzwrite($out, "\nDROP TABLE IF EXISTS {$quote($table)};\n".$this->createStatement($table, $isSqlite).";\n");

            $statement = $pdo->query('SELECT * FROM '.$quote($table));
            $batch = [];
            $columns = null;
            while (($row = $statement->fetch(\PDO::FETCH_ASSOC)) !== false) {
                $columns ??= implode(', ', array_map($quote, array_keys($row)));
                $batch[] = '('.implode(', ', array_map(fn ($value) => $value === null ? 'NULL' : (is_int($value) || is_float($value) ? (string) $value : $pdo->quote((string) $value)), $row)).')';
                $rows++;
                if (count($batch) === self::BATCH) {
                    gzwrite($out, "INSERT INTO {$quote($table)} ({$columns}) VALUES\n".implode(",\n", $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch !== []) {
                gzwrite($out, "INSERT INTO {$quote($table)} ({$columns}) VALUES\n".implode(",\n", $batch).";\n");
            }
        }

        if ($isSqlite) {
            foreach ($this->connection->select("SELECT sql FROM sqlite_master WHERE type IN ('index', 'trigger') AND sql IS NOT NULL") as $index) {
                gzwrite($out, $index->sql.";\n");
            }
        }
        gzwrite($out, $isSqlite ? "COMMIT;\n" : "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($out);

        return ['tables' => $tables, 'rows' => $rows];
    }

    /**
     * @return list<string>
     */
    private function tables(bool $isSqlite): array
    {
        $names = $isSqlite
            ? array_map(fn ($row) => $row->name, $this->connection->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"))
            : array_map(fn ($row) => array_values((array) $row)[0], $this->connection->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
        sort($names);

        return $names;
    }

    private function createStatement(string $table, bool $isSqlite): string
    {
        if ($isSqlite) {
            return (string) $this->connection->selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table])->sql;
        }
        $row = (array) $this->connection->selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');

        return (string) ($row['Create Table'] ?? array_values($row)[1]);
    }
}
