<?php

use dbms\facade\DataBase;
use dbms\facade\Field;
use dbms\provider\sql\IPdoConnection;
use dbms\provider\sql\ISqlSchemaStatements;
use installer\interfaces\package\actions\IPostInstall;
use ThemeEngine\service\Engine;

final class ThemeEngineInstall implements IPostInstall
{
    public function postInstall(int $packageId, string $packageName): bool
    {
        $database = new DataBase();
        $schema = $database->schema();
        $connection = $database->connection();
        $mysql = $connection instanceof IPdoConnection
            && $connection->pdo()?->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $tables = [
            'theme_engine_state' => [Field::INT('id')->primary(), Field::TEXT('payload')],
            'theme_engine_settings' => [Field::INT('package_id')->primary(), Field::TEXT('payload')],
            'theme_engine_presets' => [
                Field::INT('id')->primary()->generated(),
                Field::INT('package_id')->index(),
                Field::VARCHAR('name', 120),
                Field::TEXT('payload'),
            ],
        ];
        foreach ($tables as $name => $fields) {
            if ($schema->sourceExists($name)) {
                continue;
            }
            $table = $schema->define($name)->ownedBy($packageId);
            foreach ($fields as $field) {
                $table->field($field);
            }
            $table->create();
            if ($mysql && $schema instanceof ISqlSchemaStatements) {
                // Theme configuration can exceed MariaDB's TEXT size limit.
                $schema->executeSqlSchemaStatements(["ALTER TABLE `$name` MODIFY `payload` LONGTEXT NOT NULL"]);
            }
        }
        $state = $database->source('theme_engine_state');
        if ($state->whereEquals('id', 1)->first() === null) {
            $state->insert(['id' => 1, 'payload' => json_encode(Engine::defaultState(), JSON_THROW_ON_ERROR)]);
        }
        return true;
    }
}
