<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Facades\Prism;
use Prism\Vertex\Enums\Vertex;
use Prism\Vertex\Enums\VertexSchema;
use Tests\Fixtures\FixtureResponse;

describe('Express mode URL routing', function (): void {
    it('uses Express mode base URL when only api_key is configured', function (): void {
        FixtureResponse::fakeResponseSequence('*', 'gemini/generate-text-with-a-prompt');

        Prism::text()
            ->using(Vertex::Gemini, 'gemini-2.5-flash')
            ->withPrompt('Who are you?')
            ->asText();

        Http::assertSent(function (Request $request): bool {
            $url = $request->url();

            expect($url)->toContain('https://aiplatform.googleapis.com/v1/publishers/google/models')
                ->and($url)->not->toContain('projects/')
                ->and($url)->not->toContain('locations/')
                ->and($url)->toContain('gemini-2.5-flash:generateContent');

            return true;
        });
    });

    it('sends the api_key as a query parameter in Express mode', function (): void {
        FixtureResponse::fakeResponseSequence('*', 'gemini/generate-text-with-a-prompt');

        Prism::text()
            ->using(Vertex::Gemini, 'gemini-2.5-flash')
            ->withPrompt('Who are you?')
            ->asText();

        Http::assertSent(function (Request $request): bool {
            expect($request->url())->toContain('key=test-express-key-5678');

            return true;
        });
    });

    it('uses Express mode base URL for embeddings when only api_key is configured', function (): void {
        FixtureResponse::fakeResponseSequence('*', 'gemini/embeddings-input');

        Prism::embeddings()
            ->using(Vertex::Gemini, 'text-embedding-005')
            ->fromInput('Embed this sentence.')
            ->asEmbeddings();

        Http::assertSent(function (Request $request): bool {
            $url = $request->url();

            expect($url)->toContain('https://aiplatform.googleapis.com/v1/publishers/google/models')
                ->and($url)->not->toContain('projects/')
                ->and($url)->not->toContain('locations/')
                ->and($url)->toContain('text-embedding-005:predict');

            return true;
        });
    });

    it('throws an exception when using Anthropic models in Express mode', function (): void {
        Prism::text()
            ->using(Vertex::Anthropic, 'claude-3-5-sonnet@20241022')
            ->withPrompt('Who are you?')
            ->asText();
    })->throws(PrismException::class, 'Vertex AI Express mode only supports Google models');

    it('throws an exception when using Anthropic apiSchema override in Express mode', function (): void {
        Prism::text()
            ->using(Vertex::Gemini, 'some-custom-model')
            ->withProviderOptions(['apiSchema' => VertexSchema::Anthropic])
            ->withPrompt('Who are you?')
            ->asText();
    })->throws(PrismException::class, 'Vertex AI Express mode only supports Google models');
});
