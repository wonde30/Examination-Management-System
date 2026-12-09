<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        // Executed before RefreshDatabase can run destructive migration operations.
        if ($app['config']->get('app.env') !== 'testing'
            || $app['config']->get('database.default') !== 'mysql'
            || $app['config']->get('database.connections.mysql.database') !== 'wu_examination_test') {
            throw new RuntimeException('Tests require testing environment and the dedicated MySQL database wu_examination_test. Clear cached configuration before testing.');
        }

        return $app;
    }
}
