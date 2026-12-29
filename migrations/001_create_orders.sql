CREATE TABLE orders (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    channel         VARCHAR(32)     NOT NULL,
    external_id     VARCHAR(64)     NOT NULL,
    status          VARCHAR(16)     NOT NULL,
    currency        CHAR(3)         NOT NULL,
    total_cents     BIGINT          NOT NULL,
    customer_email  VARCHAR(255)    NULL,
    placed_at       DATETIME        NOT NULL,
    content_hash    CHAR(64)        NOT NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_channel_external (channel, external_id),
    KEY idx_orders_placed_at (placed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
