<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Tests\Unit\Import\Fixtures;

use BrainAppeal\CampusMailsConnector\Import\ApiConnector;

/**
 * Records the waiting times instead of sleeping
 */
final class TestableApiConnector extends ApiConnector
{
    /**
     * @var list<float>
     */
    public array $waits = [];

    protected function wait(float $seconds): void
    {
        $this->waits[] = $seconds;
    }
}
