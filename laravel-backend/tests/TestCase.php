<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * RefreshDatabase drops and rebuilds every table. phpunit.xml points the
     * tests at an in-memory SQLite database, but a cached config
     * (bootstrap/cache/config.php from `php artisan config:cache`) takes
     * precedence over those settings and would aim the tests at the real MySQL
     * database. Refuse to continue before any table is touched.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Refusing to run tests against the \"{$connection}\" database \"{$database}\". "
                . 'Tests must use the in-memory SQLite database from phpunit.xml. '
                . 'If you ran `php artisan config:cache`, run `php artisan config:clear` first.'
            );
        }

        return $app;
    }
}
