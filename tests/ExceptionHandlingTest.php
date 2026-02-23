<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Exceptions\PrismProviderOverloadedException;
use Prism\Prism\Exceptions\PrismRateLimitedException;
use Prism\Prism\Exceptions\PrismRequestTooLargeException;
use Prism\Vertex\Vertex;

beforeEach(function (): void {
    $this->provider = new Vertex(
        apiKey: 'test-key',
        projectId: 'test-project',
        location: 'us-central1',
    );
});

function createVertexMockResponse(int $statusCode, array $json = [], ?string $rawBody = null): Response
{
    $mockResponse = Mockery::mock(Response::class);
    $mockResponse->shouldReceive('getStatusCode')->andReturn($statusCode);
    $mockResponse->shouldReceive('status')->andReturn($statusCode);
    $mockResponse->shouldReceive('json')->andReturn($json);
    $mockResponse->shouldReceive('body')->andReturn($rawBody ?? json_encode($json));
    $mockResponse->shouldReceive('toPsrResponse')->andReturn(new PsrResponse($statusCode));

    return $mockResponse;
}

// --- handleRequestException: status code routing ---

it('handles rate limit errors (429)', function (): void {
    $mockResponse = createVertexMockResponse(429, [
        'error' => ['status' => 'RESOURCE_EXHAUSTED', 'message' => 'Rate limit exceeded'],
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismRateLimitedException::class);
});

it('handles request too large errors (413)', function (): void {
    $mockResponse = createVertexMockResponse(413);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismRequestTooLargeException::class);
});

it('handles provider overloaded errors (503)', function (): void {
    $mockResponse = createVertexMockResponse(503);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismProviderOverloadedException::class);
});

it('handles provider overloaded errors (529) for partner models', function (): void {
    $mockResponse = createVertexMockResponse(529);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('claude-3-5-sonnet@20241022', $exception))
        ->toThrow(PrismProviderOverloadedException::class);
});

// --- handleResponseErrors: standard google.rpc.Status format ---

it('handles standard google.rpc.Status errors with status and message', function (): void {
    $mockResponse = createVertexMockResponse(400, [
        'error' => [
            'code' => 400,
            'status' => 'INVALID_ARGUMENT',
            'message' => 'Invalid value at \'contents\'',
        ],
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [400]: INVALID_ARGUMENT - Invalid value at \'contents\'');
});

it('handles errors with message but no status', function (): void {
    $mockResponse = createVertexMockResponse(500, [
        'error' => ['message' => 'Internal server error'],
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [500]: Internal server error');
});

it('handles errors without any error details', function (): void {
    $mockResponse = createVertexMockResponse(500, [], '');
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [500]: Unknown error');
});

it('handles minimal google.rpc.Status errors with only code and message', function (): void {
    $mockResponse = createVertexMockResponse(400, [
        'error' => [
            'code' => 400,
            'message' => 'Request payload size exceeds the limit: 20971520 bytes.',
        ],
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [400]: Request payload size exceeds the limit: 20971520 bytes.');
});

// --- handleResponseErrors: partner model error formats ---

it('handles Anthropic partner model errors via rawPredict', function (): void {
    $mockResponse = createVertexMockResponse(400, [
        'type' => 'error',
        'error' => [
            'type' => 'invalid_request_error',
            'message' => 'messages: text content blocks must be non-empty',
        ],
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('claude-3-5-sonnet@20241022', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [400]: invalid_request_error - messages: text content blocks must be non-empty');
});

it('handles OpenAI-compatible partner model errors', function (): void {
    $mockResponse = createVertexMockResponse(400, [
        'error' => [
            'type' => 'invalid_request_error',
            'message' => 'Invalid model specified',
        ],
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('mistral-medium-3', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [400]: invalid_request_error - Invalid model specified');
});

// --- handleResponseErrors: edge case formats ---

it('handles flat string error format', function (): void {
    $mockResponse = createVertexMockResponse(400, [
        'error' => 'Some plain text error',
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [400]: Some plain text error');
});

it('handles array-wrapped error responses', function (): void {
    $json = [
        ['error' => [
            'code' => 500,
            'status' => 'INTERNAL',
            'message' => 'An internal error has occurred.',
        ]],
    ];
    $mockResponse = createVertexMockResponse(500, $json);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [500]: INTERNAL - An internal error has occurred.');
});

it('falls back to raw body when JSON has no error details', function (): void {
    $rawBody = 'Unexpected HTML error page from load balancer';
    $mockResponse = createVertexMockResponse(502, ['some_key' => 'some_value'], $rawBody);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [502]: Unexpected HTML error page from load balancer');
});

it('handles google.rpc.BadRequest field violations in error details', function (): void {
    $mockResponse = createVertexMockResponse(400, [
        'error' => [
            'code' => 400,
            'status' => 'INVALID_ARGUMENT',
            'message' => 'Invalid request',
            'details' => [
                [
                    '@type' => 'type.googleapis.com/google.rpc.BadRequest',
                    'fieldViolations' => [
                        ['field' => 'contents[0].parts[0]', 'description' => 'Part must have content'],
                        ['field' => 'generationConfig.temperature', 'description' => 'Value must be between 0 and 2'],
                    ],
                ],
            ],
        ],
    ]);
    $exception = new RequestException($mockResponse);

    expect(fn () => $this->provider->handleRequestException('gemini-2.5-flash', $exception))
        ->toThrow(PrismException::class, 'Vertex Error [400]: INVALID_ARGUMENT - Invalid request. Field violations: contents[0].parts[0]: Part must have content; generationConfig.temperature: Value must be between 0 and 2');
});

// --- extractError: unit tests for the static extraction method ---

it('extractError handles null data', function (): void {
    [$type, $message] = Vertex::extractError(null, 'raw body fallback');

    expect($type)->toBeNull();
    expect($message)->toBe('raw body fallback');
});

it('extractError handles empty array', function (): void {
    [$type, $message] = Vertex::extractError([], 'raw body');

    expect($type)->toBeNull();
    expect($message)->toBe('raw body');
});

it('extractError handles standard google.rpc.Status', function (): void {
    [$type, $message] = Vertex::extractError([
        'error' => [
            'code' => 403,
            'status' => 'PERMISSION_DENIED',
            'message' => 'Permission denied on resource project',
        ],
    ]);

    expect($type)->toBe('PERMISSION_DENIED');
    expect($message)->toBe('Permission denied on resource project');
});

it('extractError handles Anthropic type:error format', function (): void {
    [$type, $message] = Vertex::extractError([
        'type' => 'error',
        'error' => [
            'type' => 'authentication_error',
            'message' => 'Invalid API key',
        ],
    ]);

    expect($type)->toBe('authentication_error');
    expect($message)->toBe('Invalid API key');
});

it('extractError handles flat string error', function (): void {
    [$type, $message] = Vertex::extractError([
        'error' => 'Something went wrong',
    ]);

    expect($type)->toBeNull();
    expect($message)->toBe('Something went wrong');
});

it('extractError handles array-wrapped response', function (): void {
    [$type, $message] = Vertex::extractError([
        ['error' => [
            'status' => 'UNAVAILABLE',
            'message' => 'Service temporarily unavailable',
        ]],
    ]);

    expect($type)->toBe('UNAVAILABLE');
    expect($message)->toBe('Service temporarily unavailable');
});

it('extractError falls back to raw body when error object has no message', function (): void {
    [$type, $message] = Vertex::extractError(
        ['error' => ['code' => 500]],
        'Raw body content'
    );

    expect($type)->toBeNull();
    expect($message)->toBe('Raw body content');
});

it('extractError prefers status over type for google errors', function (): void {
    [$type, $message] = Vertex::extractError([
        'error' => [
            'status' => 'INVALID_ARGUMENT',
            'type' => 'some_legacy_type',
            'message' => 'Test message',
        ],
    ]);

    expect($type)->toBe('INVALID_ARGUMENT');
    expect($message)->toBe('Test message');
});

it('extractError uses type when status is absent (OpenAI-compatible)', function (): void {
    [$type, $message] = Vertex::extractError([
        'error' => [
            'type' => 'invalid_request_error',
            'message' => 'Invalid model',
        ],
    ]);

    expect($type)->toBe('invalid_request_error');
    expect($message)->toBe('Invalid model');
});
