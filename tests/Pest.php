<?php

declare(strict_types=1);

use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit', 'Integration');

/**
 * @return array<string, string>
 */
function idempotencyHeaders(?string $key = null): array
{
    return ['Idempotency-Key' => $key ?? 'test-'.uniqid('', true)];
}
