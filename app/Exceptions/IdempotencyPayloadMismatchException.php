<?php

declare(strict_types=1);

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class IdempotencyPayloadMismatchException extends HttpException
{
    public function __construct()
    {
        parent::__construct(
            409,
            'Idempotency-Key was already used with a different request payload.',
        );
    }
}
