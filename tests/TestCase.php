<?php

namespace Tests;

use Illuminate\Contracts\Config\Repository;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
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
                'project_id' => env('PRISM_VERTEX_PROJECT_ID', 'test-project'),
                'location' => env('PRISM_VERTEX_LOCATION', 'us-central1'),
                'api_key' => env('PRISM_VERTEX_API_KEY', 'test-key-1234'),
            ]);
        });
    }
}
