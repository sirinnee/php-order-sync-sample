-- Database-backed job queue. Workers claim rows with SELECT ... FOR UPDATE SKIP LOCKED,
-- so several workers can run in parallel without taking the same job.
CREATE TABLE jobs (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    queue         VARCHAR(32)     NOT NULL,
    type          VARCHAR(64)     NOT NULL,
    payload       JSON            NOT NULL,
    dedupe_key    VARCHAR(128)    NULL,
    attempts      INT UNSIGNED    NOT NULL DEFAULT 0,
    max_attempts  INT UNSIGNED    NOT NULL DEFAULT 5,
    available_at  DATETIME(3)     NOT NULL,
    reserved_by   VARCHAR(64)     NULL,
    reserved_at   DATETIME(3)     NULL,
    last_error    TEXT            NULL,
    created_at    DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY uq_jobs_dedupe (dedupe_key),
    KEY idx_jobs_claim (queue, reserved_at, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
