<?php

declare(strict_types=1);

namespace App;

use App\Config\Config;
use App\Database\Connection;
use App\Database\Migrator;
use App\Http\CurlTransport;
use App\Http\RetryingTransport;
use App\Logging\JsonLogger;
use App\Logging\Logger;
use App\Marketplace\HttpMarketplaceClient;
use App\Persistence\MysqliCheckpointStore;
use App\Persistence\MysqliOrderRepository;
use App\Pipeline\OrderPayloadValidator;
use App\Pipeline\Pipeline;
use App\Pipeline\Stage\PersistStage;
use App\Pipeline\Stage\TransformStage;
use App\Pipeline\Stage\ValidateStage;
use App\Queue\MysqliJobQueue;
use App\Queue\Worker;
use App\Support\BackoffPolicy;
use App\Support\SystemClock;
use App\Support\SystemSleeper;
use App\Sync\SyncOrdersHandler;
use App\Webhook\MysqliNonceStore;
use App\Webhook\WebhookController;
use App\Webhook\WebhookVerifier;

/**
 * Wires the object graph by hand. No container: every dependency is visible here.
 */
final class Application
{
    public readonly Logger $logger;
    public readonly Connection $db;
    public readonly MysqliJobQueue $queue;

    public function __construct(public readonly Config $config)
    {
        $this->logger = new JsonLogger(STDERR, new SystemClock());
        $this->db = Connection::connect($config->dbHost, $config->dbPort, $config->dbName, $config->dbUser, $config->dbPassword);
        $this->queue = new MysqliJobQueue($this->db);
    }

    public static function fromEnvironment(): self
    {
        /** @var array<string, string> $env */
        $env = getenv();

        return new self(Config::fromEnvironment($env));
    }

    public function migrator(): Migrator
    {
        return new Migrator($this->db, dirname(__DIR__) . '/migrations', $this->logger);
    }

    public function worker(): Worker
    {
        $transport = new RetryingTransport(new CurlTransport(), new BackoffPolicy(1, 30), new SystemSleeper());
        $pipeline = new Pipeline(
            new ValidateStage(new OrderPayloadValidator()),
            new TransformStage(),
            new PersistStage(new MysqliOrderRepository($this->db)),
        );
        $sync = new SyncOrdersHandler(
            new HttpMarketplaceClient($transport, $this->config->marketplaceBaseUrl, $this->config->marketplaceToken),
            $pipeline,
            new MysqliCheckpointStore($this->db),
            $this->queue,
            $this->logger,
        );

        return new Worker($this->queue, new BackoffPolicy(), $this->logger, $sync);
    }

    public function webhookController(): WebhookController
    {
        $clock = new SystemClock();

        return new WebhookController(
            new WebhookVerifier($this->config->webhookSecret, $clock, new MysqliNonceStore($this->db)),
            $this->queue,
            $this->logger,
        );
    }
}
