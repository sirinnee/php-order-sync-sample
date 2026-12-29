<?php

declare(strict_types=1);

namespace App\Pipeline\Stage;

use App\Persistence\OrderRepository;
use App\Pipeline\OrderImport;
use App\Pipeline\Stage;

final class PersistStage implements Stage
{
    public function __construct(private readonly OrderRepository $orders)
    {
    }

    public function process(OrderImport $import): OrderImport
    {
        return $import->withOutcome($this->orders->upsert($import->requireOrder()));
    }
}
