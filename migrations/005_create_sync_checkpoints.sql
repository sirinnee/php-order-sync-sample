-- Where each channel's import stopped, so a crashed or retried run resumes instead of starting over.
CREATE TABLE sync_checkpoints (
    channel     VARCHAR(32)  NOT NULL,
    cursor_value VARCHAR(255) NULL,
    updated_at  DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (channel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
