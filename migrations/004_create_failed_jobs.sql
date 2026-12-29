-- Dead-letter table: jobs that failed permanently or ran out of attempts.
-- Kept for inspection and manual replay (bin/replay-failed.php).
CREATE TABLE failed_jobs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id      BIGINT UNSIGNED NOT NULL,
    queue       VARCHAR(32)     NOT NULL,
    type        VARCHAR(64)     NOT NULL,
    payload     JSON            NOT NULL,
    attempts    INT UNSIGNED    NOT NULL,
    reason      VARCHAR(32)     NOT NULL,
    error       TEXT            NOT NULL,
    failed_at   DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    KEY idx_failed_jobs_type (type, failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
