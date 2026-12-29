# php-order-sync-sample

A small, framework-free PHP 8 service that imports marketplace orders into MariaDB.
It is a code sample: the business case is simple on purpose so the engineering is easy to read.

**What it shows**

- **Staged pipeline:** every order goes through `fetch -> validate -> transform -> persist`, one class per stage.
- **Database-backed job queue:** jobs live in MariaDB; several workers can run in parallel
  (`SELECT ... FOR UPDATE SKIP LOCKED`), failures are retried with exponential backoff and jitter,
  and jobs that cannot succeed land in a dead-letter table that can be replayed.
- **Signed webhooks:** HMAC-SHA256 signature, timestamp window and one-time delivery ids against
  forged and replayed requests.
- **Idempotent imports:** re-importing an unchanged order is a no-op (content hash); a crashed sync
  resumes from its saved cursor.
- **Quality gates:** PHPUnit unit and integration tests, PHPStan level 8, `composer audit`, and a
  GitHub Actions pipeline that runs everything against a real MariaDB.

Plain PHP with `mysqli`, no framework and no runtime dependencies. Everything runs with free tools.

## How it fits together

```
 marketplace webhook ──> public/index.php ──> WebhookController ──┐
                         (verify signature, replay, size)          │ push "orders.sync"
 cron: bin/schedule-sync.php ──────────────────────────────────────┤ (deduplicated per channel)
                                                                   v
                                                        jobs table (MariaDB)
                                                                   │ reserve (SKIP LOCKED)
                                                                   v
                                     bin/worker.php ──> Worker ──> SyncOrdersHandler
                                                                   │  for each page (cursor saved):
                                                                   │    Validate -> Transform -> Persist
                                                                   v
                                             orders, order_lines      failed_jobs (dead letter)
```

| Folder | What is in it |
| --- | --- |
| `src/Pipeline` | the stages and the allow-list validator |
| `src/Queue` | job queue, worker, retry and dead-letter logic |
| `src/Sync` | the `orders.sync` job: pagination, checkpoints, continuation jobs |
| `src/Webhook` | signature verification, replay protection, the HTTP controller |
| `src/Marketplace`, `src/Http` | REST client, curl transport, retrying decorator |
| `src/Database`, `src/Persistence` | prepared-statement wrapper, migrator, repositories |
| `migrations/` | plain SQL, applied once each by `bin/migrate.php` |

## Run it locally

Needs PHP 8.2+ with `mysqli` and `curl`, Composer and Docker.

```bash
composer install
docker compose up -d                     # MariaDB 11.4 on port 3306
cp .env.example .env && set -a && . ./.env && set +a
php bin/migrate.php

php -S 127.0.0.1:8081 dev/mock-marketplace.php &    # fake marketplace API
php bin/schedule-sync.php shopify                  # queue a sync
php bin/worker.php --once                          # process the queue, then exit
```

The mock marketplace returns two valid orders and one hostile one
(`NT-50003'; DROP TABLE orders; --`). You should see two orders imported and one row in `failed_jobs`.

To try the webhook: `php -S 127.0.0.1:8080 -t public &` then `php dev/send-webhook.php shopify`.

In production, run several `bin/worker.php` processes under systemd or supervisord
(they stop cleanly on SIGTERM) and `bin/schedule-sync.php` from cron.

## Checks

```bash
composer analyse                     # PHPStan level 8
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit --testsuite integration   # needs the MariaDB from docker compose and the DB_* variables
composer audit
```

## Security

- **SQL injection:** every query that takes a value uses a prepared statement with bound parameters.
  `Connection` has no method that splices a value into SQL. An integration test stores
  `x'); DROP TABLE orders; --` and checks that it is saved as plain text and the table is intact.
- **Input validation:** marketplace data is untrusted. Identifiers, SKUs, currency and cursors are
  checked against strict allow-lists; amounts must be integers in a range; totals must match the
  lines. Invalid orders are rejected, never "cleaned", and kept in `failed_jobs` for review.
- **Webhooks:** `X-Signature: t=<unix>,v1=<hmac>` over `"<t>.<raw body>"`, compared with
  `hash_equals` (constant time). Requests older than 5 minutes are refused, and each
  `X-Delivery-Id` is accepted once (primary key), so a captured request cannot be replayed.
  The body is limited to 256 KB and JSON depth is limited.
- **Errors:** callers only get short error codes such as `invalid_signature`. Stack traces, SQL and
  file paths go to the log, never to the response. `display_errors` is off.
- **Output:** the service only returns JSON, encoded with `JSON_HEX_TAG` and friends and served with
  `X-Content-Type-Options: nosniff`, so nothing it returns can be run as HTML or script.
- **Secrets:** only from environment variables, never in the repository. The webhook secret must be
  at least 32 characters, the API token is sent in a header and never in a URL, and the logger
  redacts keys such as `token`, `password` and `secret`.
- **Outgoing HTTP:** TLS verification on, redirects off (a token cannot be sent to another host),
  only http/https, timeouts and a 5 MB response limit.
- **Least privilege:** the application user needs no DDL rights at run time:

  ```sql
  CREATE USER 'order_sync'@'%' IDENTIFIED BY '<long random password>';
  GRANT SELECT, INSERT, UPDATE, DELETE ON order_sync.* TO 'order_sync'@'%';
  -- migrations run with a separate account that also has CREATE, ALTER, INDEX, REFERENCES
  ```

## How AI was used

This sample was written with Claude Code as a pair programmer: I described the design, reviewed
each change, and ran the tests and an end-to-end smoke test against the mock marketplace before
committing. That smoke test caught a real bug the unit tests had missed: log redaction threw an
error on lists in the log context, which made the sync job fail on the first rejected order. The
fix and a regression test are in `JsonLogger` and `JsonLoggerTest`.

## License

MIT
