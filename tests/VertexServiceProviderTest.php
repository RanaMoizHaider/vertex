<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Facades\Prism;
use Prism\Prism\PrismManager;
use Prism\Vertex\Enums\Vertex;
use Prism\Vertex\Vertex as VertexProvider;

it('registers the vertex-gemini provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::Gemini);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-anthropic provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::Anthropic);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-mistral provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::Mistral);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-meta provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::Meta);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-deepseek provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::DeepSeek);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-ai21 provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::AI21);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-kimi provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::Kimi);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-minimax provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::MiniMax);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-openai provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::OpenAI);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-qwen provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::Qwen);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('registers the vertex-zai provider with PrismManager', function (): void {
    $manager = app(PrismManager::class);

    $provider = $manager->resolve(Vertex::ZAI);

    expect($provider)->toBeInstanceOf(VertexProvider::class);
});

it('resolves Vertex::Gemini as a provider via Prism facade', function (): void {
    $pendingRequest = Prism::text()->using(Vertex::Gemini, 'gemini-2.5-flash');

    expect($pendingRequest->provider())->toBeInstanceOf(VertexProvider::class);
});

it('resolves Vertex::Anthropic as a provider via Prism facade', function (): void {
    $pendingRequest = Prism::text()->using(Vertex::Anthropic, 'claude-3-5-sonnet@20241022');

    expect($pendingRequest->provider())->toBeInstanceOf(VertexProvider::class);
});

it('throws an exception for embeddings with Anthropic apiSchema', function (): void {
    Http::fake();
    Http::preventStrayRequests();

    Prism::embeddings()
        ->using(Vertex::Anthropic, 'claude-3-5-sonnet@20241022')
        ->fromInput('Hello world')
        ->asEmbeddings();
})->throws(PrismException::class, 'Prism Vertex does not support embeddings for the anthropic apiSchema.');

it('throws an exception for embeddings with OpenAI apiSchema', function (): void {
    Http::fake();
    Http::preventStrayRequests();

    Prism::embeddings()
        ->using(Vertex::DeepSeek, 'deepseek-v3.1-maas')
        ->fromInput('Hello world')
        ->asEmbeddings();
})->throws(PrismException::class, 'Prism Vertex does not support embeddings for the openai apiSchema.');
