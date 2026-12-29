<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * Runs an order through a fixed list of stages, in order.
 * Adding a step (enrichment, fraud check...) means adding a Stage, not editing the others.
 */
final class Pipeline
{
    /** @var list<Stage> */
    private readonly array $stages;

    public function __construct(Stage ...$stages)
    {
        $this->stages = array_values($stages);
    }

    public function process(OrderImport $import): OrderImport
    {
        foreach ($this->stages as $stage) {
            $import = $stage->process($import);
        }

        return $import;
    }
}
