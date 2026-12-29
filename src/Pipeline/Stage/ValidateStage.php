<?php

declare(strict_types=1);

namespace App\Pipeline\Stage;

use App\Pipeline\OrderImport;
use App\Pipeline\OrderPayloadValidator;
use App\Pipeline\Stage;
use App\Pipeline\ValidationFailed;

final class ValidateStage implements Stage
{
    public function __construct(private readonly OrderPayloadValidator $validator)
    {
    }

    public function process(OrderImport $import): OrderImport
    {
        $errors = $this->validator->validate($import->payload);
        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }

        return $import;
    }
}
