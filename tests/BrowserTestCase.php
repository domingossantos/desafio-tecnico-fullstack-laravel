<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class BrowserTestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'queue.default' => 'database',
            'inertia.ssr.enabled' => false,
        ]);
    }
}
