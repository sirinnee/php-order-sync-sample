<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Database\Connection;

final class MysqliNonceStore implements NonceStore
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function rememberOnce(string $deliveryId, \DateTimeImmutable $expiresAt): bool
    {
        try {
            // The primary key makes this check-and-insert atomic, even with parallel requests.
            $this->db->execute(
                'INSERT INTO webhook_deliveries (delivery_id, expires_at) VALUES (?, ?)',
                [$deliveryId, $expiresAt->format('Y-m-d H:i:s.v')],
            );
        } catch (\mysqli_sql_exception $e) {
            if (Connection::isDuplicateKey($e)) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    public function pruneExpired(): int
    {
        return $this->db->execute('DELETE FROM webhook_deliveries WHERE expires_at < NOW(3)');
    }
}
