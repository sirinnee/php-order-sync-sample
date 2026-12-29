-- Replay protection for incoming webhooks: each delivery id is accepted once.
CREATE TABLE webhook_deliveries (
    delivery_id  VARCHAR(64)  NOT NULL,
    received_at  DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    expires_at   DATETIME(3)  NOT NULL,
    PRIMARY KEY (delivery_id),
    KEY idx_webhook_deliveries_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
