<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $config = $app['config'];

        if (! $app->environment('testing')
            || $config->get('database.default') !== 'pgsql'
            || $config->get('database.connections.pgsql.database') !== 'reembolsos_teste'
            || $config->get('database.connections.pgsql.url')) {
            throw new LogicException('Os testes devem utilizar a base PostgreSQL isolada reembolsos_teste.');
        }

        return $app;
    }

    protected function skipUnlessFortifyFeature(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
