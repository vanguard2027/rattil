<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

class DatabaseSyncService
{
    /**
     * Tables that must never be overwritten by a sync: per-server runtime
     * state (sessions, cache, queues), migration history (managed by
     * deploys), and API tokens (issued per endpoint).
     */
    public const EXCLUDED_TABLES = [
        'cache',
        'cache_locks',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'personal_access_tokens',
        'sessions',
    ];

    /**
     * Export every syncable table as plain row arrays.
     *
     * @return array{exported_at: string, tables: array<string, array<int, array<string, mixed>>>}
     */
    public function export(?ConnectionInterface $connection = null): array
    {
        $connection ??= DB::connection();
        $schema = $connection->getSchemaBuilder();

        $tables = [];

        foreach ($this->syncableTableNames($connection) as $name) {
            $query = $connection->table($name);

            if ($schema->hasColumn($name, 'id')) {
                $query->orderBy('id');
            }

            $tables[$name] = $query->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        return [
            'exported_at' => now()->toIso8601String(),
            'tables' => $tables,
        ];
    }

    /**
     * Names of the real tables belonging to the connection's own database.
     * Schema::getTables() is not scoped to the current database on every
     * driver (on MariaDB it returns tables from all schemas on the server),
     * so list them explicitly and verify each one.
     *
     * @return array<int, string>
     */
    private function syncableTableNames(ConnectionInterface $connection): array
    {
        $schema = $connection->getSchemaBuilder();
        $driver = $connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = $connection->select(
                "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'",
                [$connection->getDatabaseName()]
            );
            $names = array_map(fn ($row) => $row->name, $rows);
        } elseif ($driver === 'sqlite') {
            $rows = $connection->select(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            );
            $names = array_map(fn ($row) => $row->name, $rows);
        } else {
            $names = array_map(
                fn ($table) => $table['name'],
                $schema->getTables($connection->getDatabaseName())
            );
        }

        return array_values(array_filter(
            $names,
            fn ($name) => ! in_array($name, self::EXCLUDED_TABLES, true)
                && ! str_starts_with($name, 'sqlite_')
                && $schema->hasTable($name)
        ));
    }

    /**
     * Replace the contents of the given tables with the supplied rows.
     * Unknown tables (schema skew between copies) are ignored.
     *
     * @param  array<string, mixed>  $tables
     * @return array<string, int> imported row counts per table
     */
    public function import(array $tables, ?ConnectionInterface $connection = null): array
    {
        $connection ??= DB::connection();
        $schema = $connection->getSchemaBuilder();
        $counts = [];

        $driver = $connection->getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);
        $isSqlite = $driver === 'sqlite';

        if ($isMysql) {
            $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        } elseif ($isSqlite) {
            $connection->statement('PRAGMA foreign_keys=OFF');
        }

        try {
            $connection->transaction(function () use ($connection, $schema, $tables, &$counts) {
                foreach ($tables as $name => $rows) {
                    if (
                        !is_string($name)
                        || in_array($name, self::EXCLUDED_TABLES, true)
                        || str_starts_with($name, 'sqlite_')
                        || !is_array($rows)
                        || !$schema->hasTable($name)
                    ) {
                        continue;
                    }

                    $columns = array_flip($schema->getColumnListing($name));

                    $normalized = [];
                    foreach ($rows as $row) {
                        if (is_array($row)) {
                            $normalized[] = array_intersect_key($row, $columns);
                        }
                    }

                    $connection->table($name)->delete();

                    foreach (array_chunk($normalized, 500) as $chunk) {
                        if ($chunk !== []) {
                            $connection->table($name)->insert($chunk);
                        }
                    }

                    $counts[$name] = count($normalized);
                }
            });
        } finally {
            if ($isMysql) {
                $connection->statement('SET FOREIGN_KEY_CHECKS=1');
            } elseif ($isSqlite) {
                $connection->statement('PRAGMA foreign_keys=ON');
            }
        }

        return $counts;
    }
}
