<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Création de tables avec contraintes CHECK portables.
 *
 * MySQL 8 supporte ALTER TABLE ... ADD CONSTRAINT ... CHECK (...)
 * SQLite ne supporte PAS ALTER TABLE ... ADD CONSTRAINT : les CHECK doivent figurer
 * dans le CREATE TABLE initial. On compile donc le Blueprint Laravel et on injecte
 * les clauses CHECK dans le statement CREATE TABLE (PostgreSQL inclus).
 */
final class SchemaCheckConstraints
{
    /**
     * @param  array<string, string>  $checks  [nom_contrainte => expression SQL sans guillemets sur colonnes]
     */
    public static function createTableWithChecks(string $tableName, Closure $definition, array $checks, ?string $connectionName = null): void
    {
        $builder = Schema::connection($connectionName);
        $connection = $builder->getConnection();

        if ($connection->getSchemaGrammar() === null) {
            $connection->useDefaultSchemaGrammar();
        }

        if ($connection->getDriverName() === 'mysql') {
            $builder->create($tableName, $definition);

            foreach ($checks as $name => $expression) {
                DB::statement(sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)', $tableName, $name, $expression));
            }

            return;
        }

        $blueprint = new Blueprint($connection, $tableName);
        $blueprint->create();
        $definition($blueprint);
        $clauses = implode(', ', array_map(
            static fn (string $expression): string => 'check ('.$expression.')',
            array_values($checks)
        ));

        foreach ($blueprint->toSql() as $statement) {
            if (str_starts_with(strtolower(ltrim($statement)), 'create table')) {
                $closingParen = strrpos($statement, ')');
                if ($closingParen !== false) {
                    $statement = substr($statement, 0, $closingParen).', '.$clauses.substr($statement, $closingParen);
                }
            }

            $connection->statement($statement);
        }
    }
}
