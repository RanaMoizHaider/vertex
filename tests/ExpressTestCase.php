<?php

namespace Tests;

use Illuminate\Contracts\Config\Repository;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as BaseTestCase;

/**
 * Base test case for Vertex AI Express mode (api_key only, no project_id/location).
 */
abstract class ExpressTestCase extends BaseTestCase
{
    use WithWorkbench;

    /**
     * @param  \Illuminate\Foundation\Application  $app
     * @return void
     */
    #[\Override]
    protected function defineEnvironment($app)
    {
        tap($app['config'], function (Repository $config): void {
            $config->set('prism.providers.vertex', [
                'api_key' => env('PRISM_VERTEX_API_KEY', 'test-express-key-5678'),
            ]);
        });
    }
}
