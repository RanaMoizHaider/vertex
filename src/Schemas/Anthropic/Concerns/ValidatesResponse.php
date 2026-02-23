<?php

declare(strict_types=1);

namespace Prism\Vertex\Schemas\Anthropic\Concerns;

use Illuminate\Http\Client\Response;
use Prism\Prism\Exceptions\PrismException;
use Prism\Vertex\Vertex;

trait ValidatesResponse
{
    protected function validateResponse(Response $response): void
    {
        $data = $response->json();

        if (! $data || data_get($data, 'error') || data_get($data, 'type') === 'error') {
            [$errorType, $errorMessage] = Vertex::extractError($data, $response->body());

            throw PrismException::providerResponseError(vsprintf(
                'Vertex Anthropic Error: [%s] %s',
                [
                    $errorType ?? 'unknown',
                    $errorMessage ?? 'unknown',
                ]
            ));
        }
    }
}
