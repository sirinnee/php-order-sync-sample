CREATE TABLE order_lines (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id          BIGINT UNSIGNED NOT NULL,
    line_no           SMALLINT UNSIGNED NOT NULL,
    sku               VARCHAR(64)     NOT NULL,
    quantity          INT UNSIGNED    NOT NULL,
    unit_price_cents  BIGINT          NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_order_lines_order_line (order_id, line_no),
    KEY idx_order_lines_sku (sku),
    CONSTRAINT fk_order_lines_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
