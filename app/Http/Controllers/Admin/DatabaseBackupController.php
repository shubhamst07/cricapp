<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use PDO;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatabaseBackupController extends Controller
{
    /**
     * Tables containing purely ephemeral locks/sessions that are not needed for DB migration,
     * though user/application data tables (including cricket_snapshots, match_overs, articles) are all exported.
     */
    protected array $excludedTables = [
        'cache_locks',
        'sessions',
    ];

    public function download(): StreamedResponse
    {
        $connectionName = config('database.default');
        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();
        $databaseName = (string) ($connection->getDatabaseName() ?: 'cricapp');
        $safeDbLabel = preg_replace('/[^a-zA-Z0-9_-]+/', '-', basename($databaseName)) ?: 'database';
        $filename = 'cricapp-backup-' . $safeDbLabel . '-' . now()->format('Y-m-d_H-i-s') . '.sql';

        @set_time_limit(300);

        return response()->streamDownload(function () use ($connection, $driver, $databaseName) {
            $pdo = $connection->getPdo();
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            $write = static function (string $text) use ($out): void {
                fwrite($out, $text);
            };

            $write("-- ============================================================\n");
            $write("-- CricApp Database SQL Backup\n");
            $write("-- Generated at: " . now()->toIso8601String() . "\n");
            $write("-- Driver: {$driver} | Database: " . basename($databaseName) . "\n");
            $write("-- ============================================================\n\n");

            if ($driver === 'mysql' || $driver === 'mariadb') {
                $write("SET NAMES utf8mb4;\n");
                $write("SET FOREIGN_KEY_CHECKS=0;\n\n");
            } elseif ($driver === 'sqlite') {
                $write("PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");
            } elseif ($driver === 'pgsql') {
                $write("BEGIN;\n\n");
            }

            $tables = $this->getTables($connection, $pdo, $driver);
            $tables = $this->sortTablesForRestore($tables);

            foreach ($tables as $table) {
                if (in_array($table, $this->excludedTables, true)) {
                    continue;
                }

                $quotedTable = $this->quoteIdentifier($table, $driver);
                $write("-- ------------------------------------------------------------\n");
                $write("-- Table: {$table}\n");
                $write("-- ------------------------------------------------------------\n");

                $ddl = $this->getCreateTableSql($connection, $pdo, $driver, $table);
                if ($ddl !== '') {
                    $write($ddl . "\n\n");
                }

                $this->streamTableInserts($pdo, $driver, $table, $quotedTable, $write);

                if ($driver === 'pgsql') {
                    $this->writePgsqlSequenceReset($connection, $table, $write);
                }

                $write("\n");
            }

            if ($driver === 'mysql' || $driver === 'mariadb') {
                $write("SET FOREIGN_KEY_CHECKS=1;\n");
            } elseif ($driver === 'sqlite') {
                $write("COMMIT;\nPRAGMA foreign_keys=ON;\n");
            } elseif ($driver === 'pgsql') {
                $write("COMMIT;\n");
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'application/sql; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * List all base tables in the active database connection.
     */
    protected function getTables($connection, PDO $pdo, string $driver): array
    {
        if ($driver === 'pgsql') {
            $rows = $connection->select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");
            return array_values(array_filter(array_map(fn ($r) => (string) ($r->tablename ?? ''), $rows)));
        }

        if ($driver === 'sqlite') {
            $rows = $connection->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            return array_values(array_filter(array_map(fn ($r) => (string) ($r->name ?? ''), $rows)));
        }

        // MySQL / MariaDB
        $stmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        if (!$stmt) {
            return [];
        }
        $tables = [];
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            if (!empty($row[0])) {
                $tables[] = (string) $row[0];
            }
        }
        sort($tables);
        return $tables;
    }

    /**
     * Place core parent tables before child tables for clean foreign-key ordering on restore.
     */
    protected function sortTablesForRestore(array $tables): array
    {
        $priorityOrder = [
            'migrations', 'users', 'teams', 'grounds', 'tournaments',
            'umpire_profiles', 'cricket_circles', 'articles', 'matches',
            'scores', 'match_players', 'match_overs', 'match_posts',
            'post_comments', 'follows', 'ground_bookings', 'umpire_bookings',
            'circle_members', 'match_meetups', 'meetup_participants',
            'tournament_fixtures', 'social_connections', 'contact_inquiries',
            'cricket_snapshots', 'cache', 'jobs', 'failed_jobs',
        ];

        $rank = array_flip($priorityOrder);
        usort($tables, static function (string $a, string $b) use ($rank): int {
            $ra = $rank[$a] ?? 999;
            $rb = $rank[$b] ?? 999;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            return strcmp($a, $b);
        });

        return $tables;
    }

    protected function getCreateTableSql($connection, PDO $pdo, string $driver, string $table): string
    {
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $quoted = $this->quoteIdentifier($table, $driver);
            $stmt = $pdo->query("SHOW CREATE TABLE {$quoted}");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
            $createSql = (string) ($row['Create Table'] ?? '');
            if ($createSql !== '') {
                $createSql = preg_replace('/^CREATE TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $createSql, 1);
                return rtrim($createSql, ';') . ';';
            }
            return '';
        }

        if ($driver === 'sqlite') {
            $row = $connection->selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
            $sql = trim((string) ($row->sql ?? ''));
            if ($sql !== '') {
                $sql = preg_replace('/^CREATE TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $sql, 1);
                return rtrim($sql, ';') . ';';
            }
            return '';
        }

        if ($driver === 'pgsql') {
            $cols = $connection->select(
                "SELECT column_name, data_type, udt_name, character_maximum_length,
                        numeric_precision, numeric_scale, is_nullable, column_default
                 FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = ?
                 ORDER BY ordinal_position",
                [$table]
            );
            if (empty($cols)) {
                return '';
            }

            $pkRows = $connection->select(
                "SELECT a.attname
                 FROM pg_constraint c
                 JOIN pg_class t ON c.conrelid = t.oid
                 JOIN pg_namespace n ON t.relnamespace = n.oid
                 JOIN unnest(c.conkey) WITH ORDINALITY AS k(attnum, ord) ON true
                 JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum
                 WHERE c.contype = 'p' AND n.nspname = 'public' AND t.relname = ?
                 ORDER BY k.ord",
                [$table]
            );
            $pkCols = array_map(fn ($r) => $this->quoteIdentifier((string) $r->attname, 'pgsql'), $pkRows);

            $lines = [];
            foreach ($cols as $col) {
                $colName = $this->quoteIdentifier((string) $col->column_name, 'pgsql');
                $default = (string) ($col->column_default ?? '');
                $dataType = strtolower((string) ($col->data_type ?? 'text'));
                $udtName = strtolower((string) ($col->udt_name ?? ''));
                $isSerial = str_contains($default, 'nextval(');

                if ($isSerial && ($dataType === 'bigint' || $udtName === 'int8')) {
                    $typeSql = 'BIGSERIAL';
                } elseif ($isSerial && ($dataType === 'integer' || $udtName === 'int4')) {
                    $typeSql = 'SERIAL';
                } elseif ($dataType === 'character varying') {
                    $maxLen = (int) ($col->character_maximum_length ?? 0);
                    $typeSql = $maxLen > 0 ? "VARCHAR({$maxLen})" : 'TEXT';
                } elseif ($dataType === 'character') {
                    $maxLen = (int) ($col->character_maximum_length ?? 1);
                    $typeSql = "CHAR({$maxLen})";
                } elseif ($dataType === 'numeric' && !empty($col->numeric_precision)) {
                    $scale = (int) ($col->numeric_scale ?? 0);
                    $typeSql = "NUMERIC({$col->numeric_precision}, {$scale})";
                } elseif ($dataType === 'timestamp without time zone') {
                    $typeSql = 'TIMESTAMP';
                } elseif ($dataType === 'timestamp with time zone') {
                    $typeSql = 'TIMESTAMPTZ';
                } elseif ($dataType === 'double precision') {
                    $typeSql = 'DOUBLE PRECISION';
                } elseif ($dataType === 'array') {
                    $typeSql = 'TEXT';
                } else {
                    $typeSql = strtoupper($dataType);
                }

                $line = "    {$colName} {$typeSql}";
                if (strtoupper((string) ($col->is_nullable ?? 'YES')) === 'NO') {
                    $line .= ' NOT NULL';
                }
                if (!$isSerial && $default !== '') {
                    $line .= ' DEFAULT ' . $default;
                }
                $lines[] = $line;
            }

            if (!empty($pkCols)) {
                $lines[] = '    PRIMARY KEY (' . implode(', ', $pkCols) . ')';
            }

            $qTable = $this->quoteIdentifier($table, 'pgsql');
            $ddl = "CREATE TABLE IF NOT EXISTS {$qTable} (\n" . implode(",\n", $lines) . "\n);";

            $indexes = $connection->select(
                "SELECT indexdef FROM pg_indexes WHERE schemaname = 'public' AND tablename = ? AND indexname NOT LIKE '%_pkey'",
                [$table]
            );
            foreach ($indexes as $idx) {
                $def = trim((string) ($idx->indexdef ?? ''));
                if ($def !== '') {
                    $def = preg_replace('/^CREATE\s+(UNIQUE\s+)?INDEX\s+/i', 'CREATE $1INDEX IF NOT EXISTS ', $def, 1);
                    $ddl .= "\n" . rtrim($def, ';') . ';';
                }
            }

            return $ddl;
        }

        return '';
    }

    protected function streamTableInserts(PDO $pdo, string $driver, string $table, string $quotedTable, callable $write): void
    {
        $stmt = $pdo->query("SELECT * FROM {$quotedTable}");
        if (!$stmt) {
            return;
        }

        $batch = [];
        $batchCols = null;
        $batchSize = 100;

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($batchCols === null) {
                $batchCols = implode(', ', array_map(fn ($col) => $this->quoteIdentifier((string) $col, $driver), array_keys($row)));
            }

            $vals = [];
            foreach ($row as $val) {
                $vals[] = $this->formatSqlValue($pdo, $driver, $val);
            }
            $batch[] = '(' . implode(', ', $vals) . ')';

            if (count($batch) >= $batchSize) {
                $write("INSERT INTO {$quotedTable} ({$batchCols}) VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }

        if (!empty($batch) && $batchCols !== null) {
            $write("INSERT INTO {$quotedTable} ({$batchCols}) VALUES\n" . implode(",\n", $batch) . ";\n");
        }
    }

    protected function writePgsqlSequenceReset($connection, string $table, callable $write): void
    {
        try {
            $col = $connection->selectOne(
                "SELECT column_name
                 FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = ? AND column_default LIKE 'nextval(%'
                 LIMIT 1",
                [$table]
            );
            if ($col && !empty($col->column_name)) {
                $cName = (string) $col->column_name;
                $qTable = $this->quoteIdentifier($table, 'pgsql');
                $qCol = $this->quoteIdentifier($cName, 'pgsql');
                $write(
                    "SELECT setval(pg_get_serial_sequence('\"{$table}\"', '{$cName}'), COALESCE((SELECT MAX({$qCol}) FROM {$qTable}), 1), (SELECT COUNT(*) > 0 FROM {$qTable}));\n"
                );
            }
        } catch (\Throwable $e) {
            // ignore sequence reset lookup errors
        }
    }

    protected function quoteIdentifier(string $identifier, string $driver): string
    {
        if ($driver === 'mysql' || $driver === 'mariadb') {
            return '`' . str_replace('`', '``', $identifier) . '`';
        }

        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    protected function formatSqlValue(PDO $pdo, string $driver, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            if ($driver === 'pgsql') {
                return $value ? 'TRUE' : 'FALSE';
            }
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            if (is_float($value) && (!is_finite($value))) {
                return 'NULL';
            }
            return (string) $value;
        }

        $str = str_replace("\0", '', (string) $value);
        $quoted = $pdo->quote($str);
        if ($quoted === false) {
            return "'" . str_replace("'", "''", $str) . "'";
        }

        return $quoted;
    }
}
