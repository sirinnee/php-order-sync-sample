<?php

declare(strict_types=1);

namespace App\Database;

/**
 * Thin wrapper around mysqli.
 *
 * Every query that takes a value goes through a prepared statement with bound
 * parameters. There is deliberately no method that accepts a value to splice into
 * SQL text, so SQL injection cannot be introduced by accident from this layer.
 */
final class Connection
{
    private const DUPLICATE_KEY = 1062;

    private int $transactionDepth = 0;

    public function __construct(private readonly \mysqli $mysqli)
    {
    }

    public static function connect(string $host, int $port, string $database, string $user, string $password): self
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $mysqli = new \mysqli($host, $user, $password, $database, $port);
        $mysqli->set_charset('utf8mb4');
        // Strict mode: invalid or truncated data is an error, never a silent change.
        $mysqli->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        $mysqli->query("SET SESSION time_zone = '+00:00'");

        return new self($mysqli);
    }

    /**
     * Runs a statement and returns the number of affected rows.
     *
     * @param list<int|float|string|null> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->prepare($sql, $params);
        $statement->execute();
        $affected = $statement->affected_rows;
        $statement->close();

        return (int) $affected;
    }

    /**
     * @param list<int|float|string|null> $params
     *
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        $statement = $this->prepare($sql, $params);
        $statement->execute();
        $result = $statement->get_result();
        if ($result === false) {
            $statement->close();

            return [];
        }
        /** @var list<array<string, mixed>> $rows */
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $statement->close();

        return $rows;
    }

    /**
     * @param list<int|float|string|null> $params
     *
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);

        return $rows[0] ?? null;
    }

    public function lastInsertId(): int
    {
        return (int) $this->mysqli->insert_id;
    }

    /**
     * Runs $work inside a transaction. Nested calls join the outer transaction.
     *
     * @template T
     *
     * @param callable(self): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed
    {
        if ($this->transactionDepth > 0) {
            ++$this->transactionDepth;
            try {
                return $work($this);
            } finally {
                --$this->transactionDepth;
            }
        }

        $this->mysqli->begin_transaction();
        $this->transactionDepth = 1;
        try {
            $result = $work($this);
            $this->mysqli->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->mysqli->rollback();
            throw $e;
        } finally {
            $this->transactionDepth = 0;
        }
    }

    /**
     * Only for fixed SQL written in this repository (migrations). Never pass input here.
     */
    public function executeTrustedScript(string $sql): void
    {
        $this->mysqli->multi_query($sql);
        do {
            $result = $this->mysqli->store_result();
            if ($result instanceof \mysqli_result) {
                $result->free();
            }
        } while ($this->mysqli->more_results() && $this->mysqli->next_result());
    }

    public static function isDuplicateKey(\mysqli_sql_exception $e): bool
    {
        return $e->getCode() === self::DUPLICATE_KEY;
    }

    /** @param list<int|float|string|null> $params */
    private function prepare(string $sql, array $params): \mysqli_stmt
    {
        $statement = $this->mysqli->prepare($sql);
        if ($statement === false) {
            throw new \RuntimeException('Could not prepare the statement.');
        }
        if ($params !== []) {
            $types = '';
            foreach ($params as $param) {
                $types .= match (true) {
                    is_int($param) => 'i',
                    is_float($param) => 'd',
                    default => 's',
                };
            }
            $statement->bind_param($types, ...$params);
        }

        return $statement;
    }
}
