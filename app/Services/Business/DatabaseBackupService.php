<?php

namespace App\Services\Business;

use App\Facades\Timezone;
use App\Models\Business;
use App\Models\DatabaseBackup;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Streams a complete SQL dump (structure and rows) of the application
 * database, credentials included, so the file can rebuild an install.
 */
class DatabaseBackupService
{
    /** Framework tables whose rows are disposable; only their structure is exported. */
    private const STRUCTURE_ONLY = ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'sessions'];

    private const SUPPORTED_DRIVERS = ['mysql', 'mariadb', 'sqlite'];

    private const ROWS_PER_INSERT = 200;

    /** Null when an export may run, otherwise the reason shown to the owner. */
    public function unavailableReason(): ?string
    {
        if (! in_array(DB::connection()->getDriverName(), self::SUPPORTED_DRIVERS, true)) {
            return 'Backup SQL belum mendukung jenis database server ini.';
        }

        // A full dump would hand this owner every other business's data and password hashes.
        if (Business::withTrashed()->count() > 1) {
            return 'Database ini menyimpan data lebih dari satu bisnis, jadi backup lengkap tidak dapat diunduh dari halaman toko.';
        }

        return null;
    }

    public function start(User $user): DatabaseBackup
    {
        $stamp = Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Ymd-His');

        return DatabaseBackup::create([
            'business_id' => $user->business_id,
            'created_by' => $user->id,
            'file_name' => "primapos-backup-{$stamp}.sql",
        ]);
    }

    /**
     * Writes the dump through [$write] and marks [$backup] complete. A client
     * that disconnects mid-download leaves the record without `completed_at`.
     *
     * @param  callable(string): void  $write
     */
    public function stream(DatabaseBackup $backup, callable $write): void
    {
        set_time_limit(0);
        $connection = DB::connection();
        $bytes = 0;
        $rows = 0;
        $emit = function (string $sql) use ($write, &$bytes): void {
            $bytes += strlen($sql);
            $write($sql);
        };
        $tables = $this->tables($connection);

        // MySQL TIMESTAMP values are read in UTC so the file restores the same instants on a
        // server in any time zone. InnoDB serves every read from one snapshot without blocking
        // writers; a SQLite read transaction would lock out the POS for the whole download.
        $mysql = $connection->getDriverName() !== 'sqlite';
        $sessionTimeZone = null;
        if ($mysql) {
            $sessionTimeZone = (string) $connection->scalar('select @@session.time_zone');
            $connection->statement("set time_zone = '+00:00'");
            $connection->beginTransaction();
        }

        try {
            $emit($this->header($backup, $connection));
            foreach ($tables as $table) {
                $emit($this->structure($connection, $table));
                if (! in_array($table, self::STRUCTURE_ONLY, true)) {
                    $rows += $this->data($connection, $table, $emit);
                }
            }
            $emit($this->footer($connection));
        } finally {
            if ($mysql) {
                $connection->rollBack();
                $connection->statement('set time_zone = '.$connection->getPdo()->quote((string) $sessionTimeZone));
            }
        }

        $backup->update([
            'table_count' => count($tables),
            'row_count' => $rows,
            'size_bytes' => $bytes,
            'completed_at' => now(),
        ]);
    }

    /** @return list<string> */
    private function tables(Connection $connection): array
    {
        $schema = $connection->getSchemaBuilder();
        $tables = array_filter(
            $schema->getTableListing($schema->getCurrentSchemaName(), false),
            fn (string $table): bool => ! str_starts_with($table, 'sqlite_'),
        );
        sort($tables);

        return array_values($tables);
    }

    private function header(DatabaseBackup $backup, Connection $connection): string
    {
        $lines = [
            '-- PrimaPOS backup database',
            '-- Bisnis   : '.($backup->business?->name ?? '-'),
            '-- Dibuat   : '.$backup->formatLocalTime('created_at', 'd M Y H:i', false),
            '-- Database : '.$connection->getDriverName(),
            '-- Migrasi  : '.$connection->table(config('database.migrations.table', 'migrations'))->orderByDesc('id')->value('migration'),
            '-- Berisi seluruh tabel dan data, termasuk hash kata sandi staf dan kredensial Mesin POS.',
            '-- Simpan file ini di tempat yang aman.',
            '',
        ];

        if ($connection->getDriverName() === 'sqlite') {
            $lines[] = 'PRAGMA foreign_keys = OFF;';
            $lines[] = 'BEGIN TRANSACTION;';
        } else {
            $lines[] = 'SET NAMES utf8mb4;';
            $lines[] = "SET time_zone = '+00:00';";
            $lines[] = 'SET FOREIGN_KEY_CHECKS = 0;';
            $lines[] = 'SET UNIQUE_CHECKS = 0;';
            $lines[] = "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';";
        }

        return implode("\n", $lines)."\n";
    }

    private function footer(Connection $connection): string
    {
        return $connection->getDriverName() === 'sqlite'
            ? "\nCOMMIT;\n"
            : "\nSET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n";
    }

    private function structure(Connection $connection, string $table): string
    {
        $wrapped = $connection->getQueryGrammar()->wrapTable($table);

        if ($connection->getDriverName() === 'sqlite') {
            $statements = array_column($connection->select(
                "select sql from sqlite_master where tbl_name = ? and sql is not null order by type = 'table' desc",
                [$table],
            ), 'sql');
        } else {
            $statements = [((array) $connection->selectOne("show create table {$wrapped}"))['Create Table']];
        }

        return "\n-- Tabel {$table}\nDROP TABLE IF EXISTS {$wrapped};\n".implode(";\n", $statements).";\n";
    }

    /** @param  callable(string): void  $emit */
    private function data(Connection $connection, string $table, callable $emit): int
    {
        $grammar = $connection->getQueryGrammar();
        $pdo = $connection->getPdo();
        $columns = $connection->getSchemaBuilder()->getColumnListing($table);
        $prefix = 'INSERT INTO '.$grammar->wrapTable($table).' ('.$grammar->columnize($columns).') VALUES'."\n";

        $query = $connection->table($table);
        if (in_array('id', $columns, true)) {
            $rows = $query->lazyById(500);
        } else {
            foreach ($columns as $column) {
                $query->orderBy($column);
            }
            $rows = $query->lazy(500);
        }

        $count = 0;
        $batch = [];
        foreach ($rows as $row) {
            $batch[] = '('.implode(', ', array_map(fn (string $column): string => $this->literal($pdo, $row->{$column}), $columns)).')';
            $count++;
            if (count($batch) === self::ROWS_PER_INSERT) {
                $emit($prefix.implode(",\n", $batch).";\n");
                $batch = [];
            }
        }
        if ($batch !== []) {
            $emit($prefix.implode(",\n", $batch).";\n");
        }

        return $count;
    }

    private function literal(PDO $pdo, mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value) => (string) $value,
            default => $pdo->quote((string) $value),
        };
    }
}
