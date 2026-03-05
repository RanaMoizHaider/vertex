<?php

declare(strict_types=1);

namespace Prism\Vertex;

use Google\Auth\ApplicationDefaultCredentials;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Prism\Prism\Concerns\InitializesClient;
use Prism\Prism\Contracts\PrismRequest;
use Prism\Prism\Embeddings\Request as EmbeddingRequest;
use Prism\Prism\Embeddings\Response as EmbeddingResponse;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Exceptions\PrismProviderOverloadedException;
use Prism\Prism\Exceptions\PrismRateLimitedException;
use Prism\Prism\Exceptions\PrismRequestTooLargeException;
use Prism\Prism\Providers\Provider;
use Prism\Prism\Structured\Request as StructuredRequest;
use Prism\Prism\Structured\Response as StructuredResponse;
use Prism\Prism\Text\Request as TextRequest;
use Prism\Prism\Text\Response as TextResponse;
use Prism\Vertex\Enums\VertexSchema;

class Vertex extends Provider
{
    use InitializesClient;

    /**
     * Express mode: only `api_key` is set, no `project_id`/`location`.
     * Standard mode: `project_id` + `location` are set, auth via `api_key` query param or service account Bearer token.
     */
    public function __construct(
        #[\SensitiveParameter] public readonly ?string $apiKey = null,
        public readonly ?string $projectId = null,
        public readonly ?string $location = null,
        #[\SensitiveParameter] public readonly ?string $credentials = null,
        public readonly ?VertexSchema $apiSchema = null,
    ) {}

    #[\Override]
    public function text(TextRequest $request): TextResponse
    {
        $schema = $this->schema($request);
        $handlerClass = $schema->textHandler();

        $client = $this->client(
            $request,
            $request->clientOptions(),
            $request->clientRetry()
        );

        $handler = new $handlerClass($this, $client);

        return $handler->handle($request);
    }

    #[\Override]
    public function structured(StructuredRequest $request): StructuredResponse
    {
        $schema = $this->schema($request);
        $handlerClass = $schema->structuredHandler();

        $client = $this->client(
            $request,
            $request->clientOptions(),
            $request->clientRetry()
        );

        $handler = new $handlerClass($this, $client);

        return $handler->handle($request);
    }

    #[\Override]
    public function embeddings(EmbeddingRequest $request): EmbeddingResponse
    {
        $schema = $this->schema($request);

        $handler = $schema->embeddingsHandler();

        if ($handler === null) {
            throw new PrismException("Prism Vertex does not support embeddings for the {$schema->value} apiSchema.");
        }

        $client = $this->client(
            $request,
            $request->clientOptions(),
            $request->clientRetry()
        );

        $handler = new $handler($this, $client);

        return $handler->handle($request);
    }

    public function schema(PrismRequest $request): VertexSchema
    {
        $override = data_get($request->providerOptions(), 'apiSchema');

        return $override ?? $this->apiSchema ?? VertexSchema::fromModelString($request->model());
    }

    public function apiVersion(PrismRequest $request): ?string
    {
        return $this->schema($request)->defaultApiVersion();
    }

    #[\Override]
    public function handleRequestException(string $model, RequestException $e): never
    {
        match ($e->response->getStatusCode()) {
            413 => throw PrismRequestTooLargeException::make(class_basename($this)),
            429 => throw PrismRateLimitedException::make([]),
            503, 529 => throw PrismProviderOverloadedException::make(class_basename($this)),
            default => $this->handleResponseErrors($e),
        };
    }

    /**
     * Returns true when only an API key is configured (no project_id/location),
     * which selects the Vertex AI Express Mode endpoints.
     */
    public function isExpressMode(): bool
    {
        return ($this->projectId === null || $this->projectId === '')
            && ($this->location === null || $this->location === '');
    }

    /**
     * Full URL for the OpenAI-compatible chatCompletions endpoint (v1beta1).
     *
     * Standard mode: https://{location}-aiplatform.googleapis.com/v1beta1/projects/{project}/locations/{location}/endpoints/openapi/chat/completions
     */
    public function chatCompletionsUrl(): string
    {
        if (($this->projectId === null || $this->projectId === '') || ($this->location === null || $this->location === '')) {
            throw new PrismException(
                'Vertex AI chatCompletions endpoint requires both project_id and location to be configured.'
            );
        }

        return sprintf(
            'https://%s-aiplatform.googleapis.com/v1beta1/projects/%s/locations/%s/endpoints/openapi/chat/completions',
            $this->location,
            $this->projectId,
            $this->location
        );
    }

    /**
     * Extract error type and message from a Vertex AI response.
     *
     * Handles all known Google API error shapes:
     *  - Standard google.rpc.Status: {"error": {"code": 400, "message": "...", "status": "INVALID_ARGUMENT"}}
     *  - Array-wrapped (non-SSE streaming): [{"error": {"code": 400, "message": "..."}}]
     *  - Anthropic partner errors via rawPredict: {"type": "error", "error": {"type": "...", "message": "..."}}
     *  - Flat string error: {"error": "some string"}
     *
     * @param  array<array-key, mixed>|null  $data
     * @return array{0: ?string, 1: ?string}
     */
    public static function extractError(?array $data, ?string $rawBody = null): array
    {
        if ($data === null || $data === []) {
            return [null, $rawBody ?: null];
        }

        // Array-wrapped response: [{"error": {...}}]
        if (array_is_list($data) && isset($data[0])) {
            $data = $data[0];
        }

        // Anthropic partner model errors via rawPredict: {"type": "error", "error": {"type": "...", "message": "..."}}
        if (data_get($data, 'type') === 'error') {
            return [
                data_get($data, 'error.type'),
                data_get($data, 'error.message'),
            ];
        }

        $error = data_get($data, 'error');

        if ($error === null) {
            return [null, $rawBody ?: null];
        }

        // Flat string error: {"error": "some string"}
        if (is_string($error)) {
            return [null, $error];
        }

        // Standard google.rpc.Status: {"error": {"code": ..., "message": "...", "status": "..."}}
        // Also covers OpenAI-compatible partner errors: {"error": {"type": "...", "message": "..."}}
        $errorType = data_get($error, 'status') ?? data_get($error, 'type');
        $errorMessage = data_get($error, 'message');

        // Append field violation details when present (google.rpc.BadRequest)
        $details = data_get($error, 'details', []);
        if (is_array($details)) {
            foreach ($details as $detail) {
                if (data_get($detail, '@type') === 'type.googleapis.com/google.rpc.BadRequest') {
                    $violations = data_get($detail, 'fieldViolations', []);
                    if (is_array($violations) && $violations !== []) {
                        $parts = [];
                        foreach ($violations as $v) {
                            $field = data_get($v, 'field', '');
                            $desc = data_get($v, 'description', '');
                            $parts[] = $field !== '' ? "{$field}: {$desc}" : $desc;
                        }
                        $errorMessage = ($errorMessage ?? '').'. Field violations: '.implode('; ', $parts);
                    }
                }
            }
        }

        // Fall back to raw body if we still have no message
        if ($errorMessage === null || $errorMessage === '') {
            $errorMessage = $rawBody ?: null;
        }

        return [$errorType, $errorMessage];
    }

    protected function handleResponseErrors(RequestException $e): never
    {
        [$errorType, $errorMessage] = self::extractError($e->response->json(), $e->response->body());

        throw PrismException::providerRequestErrorWithDetails(
            provider: 'Vertex',
            statusCode: $e->response->getStatusCode(),
            errorType: $errorType,
            errorMessage: $errorMessage,
            previous: $e
        );
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<mixed>  $retry
     */
    protected function client(
        TextRequest|StructuredRequest|EmbeddingRequest $request,
        array $options = [],
        array $retry = []
    ): PendingRequest {
        $schema = $this->schema($request);
        $publisher = $schema->publisher($request->model());

        if ($this->isExpressMode() && $schema !== VertexSchema::Gemini) {
            throw new PrismException(
                "Vertex AI Express mode only supports Google models. The {$schema->value} apiSchema requires Standard mode with project_id and location."
            );
        }

        $baseUrl = $this->isExpressMode()
            ? $this->expressBaseUrl($publisher)
            : $this->standardBaseUrl($publisher);

        $client = $this->baseClient()
            ->withOptions($options)
            ->when($retry !== [], fn ($client) => $client->retry(...$retry))
            ->baseUrl($baseUrl);

        if ($this->apiKey !== null && $this->apiKey !== '') {
            $client = $client->withQueryParameters(['key' => $this->apiKey]);
        }

        if ($this->credentials !== null && $this->credentials !== '') {
            return $client->withToken($this->resolveAccessToken());
        }

        // No explicit credentials: use ADC for Standard mode (GCE, gcloud, GOOGLE_APPLICATION_CREDENTIALS)
        if (($this->apiKey === null || $this->apiKey === '') && ! $this->isExpressMode()) {
            return $client->withToken($this->resolveAccessToken());
        }

        return $client;
    }

    /**
     * Standard Vertex AI endpoint.
     * Requires project_id + location + service account auth (or api_key query param).
     * URL: https://{location}-aiplatform.googleapis.com/v1/projects/{project}/locations/{location}/publishers/{publisher}/models
     */
    protected function standardBaseUrl(string $publisher): string
    {
        if (($this->projectId === null || $this->projectId === '') || ($this->location === null || $this->location === '')) {
            throw new PrismException(
                'Vertex AI Standard mode requires both project_id and location to be configured. '.
                'For API-key-only access, omit project_id and location to use Express mode.'
            );
        }

        return sprintf(
            'https://%s-aiplatform.googleapis.com/v1/projects/%s/locations/%s/publishers/%s/models',
            $this->location,
            $this->projectId,
            $this->location,
            $publisher
        );
    }

    /**
     * Vertex AI Express Mode endpoint.
     * Requires only an API key — no project/location needed in URL.
     * URL: https://aiplatform.googleapis.com/v1/publishers/{publisher}/models
     */
    protected function expressBaseUrl(string $publisher): string
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            throw new PrismException(
                'Vertex AI Express mode requires an api_key. '.
                'Set api_key in your Vertex provider configuration, or configure project_id and location to use Standard mode.'
            );
        }

        return sprintf('https://aiplatform.googleapis.com/v1/publishers/%s/models', $publisher);
    }

    protected function resolveAccessToken(): string
    {
        if (! class_exists(ServiceAccountCredentials::class)) {
            throw new PrismException(
                'The google/auth package is required for service account authentication. Install it with: composer require google/auth'
            );
        }

        if ($this->credentials !== null && $this->credentials !== '') {
            if (! is_file($this->credentials)) {
                throw new PrismException(
                    "Vertex AI credentials file not found: {$this->credentials}"
                );
            }

            $credentials = new ServiceAccountCredentials(
                scope: 'https://www.googleapis.com/auth/cloud-platform',
                jsonKey: json_decode((string) file_get_contents($this->credentials), true),
            );
        } else {
            try {
                $credentials = ApplicationDefaultCredentials::getCredentials(
                    'https://www.googleapis.com/auth/cloud-platform'
                );
            } catch (\DomainException $e) {
                throw new PrismException('Vertex AI: No credentials configured. Either set a credentials file path, set the GOOGLE_APPLICATION_CREDENTIALS environment variable, '
                .'run "gcloud auth application-default login", or deploy on Google Cloud with an attached service account. '
                .'See https://cloud.google.com/docs/authentication/external/set-up-adc', $e->getCode(), previous: $e);
            }
        }

        $token = $credentials->fetchAuthToken();

        if (! isset($token['access_token']) || $token['access_token'] === '') {
            throw new PrismException(
                'Vertex AI: Failed to obtain access token from credentials. The token response did not contain an access_token.'
            );
        }

        return $token['access_token'];
    }
}
