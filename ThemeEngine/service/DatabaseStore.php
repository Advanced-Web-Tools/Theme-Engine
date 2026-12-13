<?php

namespace ThemeEngine\service;

use dbms\facade\DataBase;
use dbms\provider\sql\IPdoConnection;
use dbms\query\Filter;
use PDO;
use ThemeEngine\service\contracts\IStore;

/** JSON persistence for site activation, per-theme configuration and presets. */
final class DatabaseStore implements IStore
{
    private const SITE_APPEARANCE_ID = 2;

    public function __construct(private readonly DataBase $db) {}

    public function state(): array
    {
        $row = $this->db->source('theme_engine_state')->whereEquals('id', 1)->first();
        return $row ? json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR) : Engine::defaultState();
    }

    public function saveState(array $state): void
    {
        $this->db->source('theme_engine_state')->whereEquals('id', 1)->update(['payload' => json_encode($state, JSON_THROW_ON_ERROR)]);
    }

    public function siteAppearance(): array
    {
        return $this->readSiteAppearance();
    }

    public function updateSiteAppearance(array $changes): void
    {
        $this->transaction(function () use ($changes): void {
            $args = [':id' => self::SITE_APPEARANCE_ID];
            $dialect = $this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
            $onConflict = match ($dialect) {
                'sqlite', 'pgsql' => 'ON CONFLICT (id) DO NOTHING',
                default => 'ON DUPLICATE KEY UPDATE id = id',
            };
            $this->write(
                "INSERT INTO theme_engine_state (id, payload) VALUES (:id, '{}') " . $onConflict,
                $args,
            );
            // The insert acquires the write lock on SQLite for the rest of the transaction.
            $appearance = array_replace($this->readSiteAppearance(lock: $dialect !== 'sqlite'), $changes);
            $this->write('UPDATE theme_engine_state SET payload = :payload WHERE id = :id',
                $args + [':payload' => json_encode($appearance, JSON_THROW_ON_ERROR)]);
        });
    }

    private function readSiteAppearance(bool $lock = false): array
    {
        $row = $this->row('SELECT payload FROM theme_engine_state WHERE id = :id' . ($lock ? ' FOR UPDATE' : ''),
            [':id' => self::SITE_APPEARANCE_ID]);
        return $row ? json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public function config(int $packageId): array
    {
        $row = $this->db->source('theme_engine_settings')->whereEquals('package_id', $packageId)->first();
        return $row ? json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR) : ['settings' => [], 'pages' => []];
    }

    public function saveConfig(int $packageId, array $config): void
    {
        $clause = match ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'sqlite', 'pgsql' => 'ON CONFLICT (package_id) DO UPDATE SET payload = excluded.payload',
            default => 'ON DUPLICATE KEY UPDATE payload = VALUES(payload)',
        };
        $this->write(
            'INSERT INTO theme_engine_settings (package_id, payload) VALUES (:id, :payload) ' . $clause,
            [':id' => $packageId, ':payload' => json_encode($config, JSON_THROW_ON_ERROR)],
        );
    }

    public function presets(int $packageId): array
    {
        $rows = $this->db->source('theme_engine_presets')->select(['id', 'name', 'payload'])
            ->whereEquals('package_id', $packageId)->orderByAscending('id')->get();
        foreach ($rows as &$row) {
            $row['payload'] = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
        }
        return $rows;
    }

    public function savePreset(int $packageId, string $name, array $payload): int
    {
        $id = $this->db->source('theme_engine_presets')->insert([
            'package_id' => $packageId, 'name' => $name, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
        if ($id === null) {
            throw new \RuntimeException('Theme preset ID was not returned.');
        }
        return (int) $id;
    }

    public function deletePreset(int $packageId, int $id): void
    {
        $this->db->source('theme_engine_presets')
            ->where(Filter::allOf(Filter::eq('package_id', $packageId), Filter::eq('id', $id)))
            ->delete();
    }

    public function transaction(callable $callback): mixed
    {
        return $this->db->transaction($callback);
    }

    private function row(string $sql, array $args = []): ?array
    {
        $statement = $this->execute($sql, $args);
        try {
            return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
        } finally {
            $statement->closeCursor();
        }
    }

    private function write(string $sql, array $args): void
    {
        $this->execute($sql, $args)->closeCursor();
    }

    private function execute(string $sql, array $arguments): \PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($arguments);
        return $statement;
    }

    private function pdo(): PDO
    {
        $connection = $this->db->connection();
        if (!$connection instanceof IPdoConnection || ($pdo = $connection->pdo()) === null) {
            throw new \LogicException('Atomic theme settings writes require a SQL connection.');
        }
        return $pdo;
    }
}
