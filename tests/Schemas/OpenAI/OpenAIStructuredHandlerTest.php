<?php

declare(strict_types=1);

namespace Tests\Schemas\OpenAI;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Prism\Prism\Enums\FinishReason;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\BooleanSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;
use Prism\Vertex\Enums\Vertex;
use Tests\Fixtures\FixtureResponse;

it('returns structured output', function (): void {
    FixtureResponse::fakeResponseSequence('*', 'openai/structured');

    $schema = new ObjectSchema(
        'output',
        'the output object',
        [
            new StringSchema('weather', 'The weather forecast', true),
            new BooleanSchema('coat_required', 'whether a coat is required', true),
        ],
        ['weather', 'coat_required']
    );

    $response = Prism::structured()
        ->using(Vertex::Mistral, 'mistral-medium-3')
        ->withSchema($schema)
        ->withPrompt('What is the weather?')
        ->asStructured();

    expect($response->structured)->toBeArray();
    expect($response->structured)->toHaveKeys(['weather', 'coat_required']);
    expect($response->structured['weather'])->toBe('45 degrees and cold');
    expect($response->structured['coat_required'])->toBeTrue();

    expect($response->usage->promptTokens)->toBe(50);
    expect($response->usage->completionTokens)->toBe(20);
    expect($response->finishReason)->toBe(FinishReason::Stop);
});

it('appends JSON schema instruction message', function (): void {
    FixtureResponse::fakeResponseSequence('*', 'openai/structured');

    $schema = new ObjectSchema(
        'output',
        'the output object',
        [
            new StringSchema('weather', 'The weather forecast'),
        ],
        ['weather']
    );

    Prism::structured()
        ->using(Vertex::Mistral, 'mistral-medium-3')
        ->withSchema($schema)
        ->withPrompt('What is the weather?')
        ->asStructured();

    Http::assertSent(function (Request $request): bool {
        $messages = $request->data()['messages'] ?? [];

        // Last user message should contain the JSON schema instruction
        $lastUserMessage = null;
        foreach (array_reverse($messages) as $msg) {
            if ($msg['role'] === 'user') {
                $lastUserMessage = $msg;
                break;
            }
        }

        expect($lastUserMessage)->not->toBeNull();
        expect($lastUserMessage['content'])->toContain('Respond with ONLY JSON');
        expect($lastUserMessage['content'])->toContain('"weather"');

        return true;
    });
});

it('sends response_format json_object in the payload', function (): void {
    FixtureResponse::fakeResponseSequence('*', 'openai/structured');

    $schema = new ObjectSchema(
        'output',
        'the output object',
        [
            new StringSchema('weather', 'The weather forecast'),
        ],
        ['weather']
    );

    Prism::structured()
        ->using(Vertex::Mistral, 'mistral-medium-3')
        ->withSchema($schema)
        ->withPrompt('What is the weather?')
        ->asStructured();

    Http::assertSent(function (Request $request): bool {
        $responseFormat = $request->data()['response_format'] ?? null;

        expect($responseFormat)->toBe(['type' => 'json_object']);

        return true;
    });
});

it('sends structured requests to the correct URL', function (): void {
    FixtureResponse::fakeResponseSequence('*', 'openai/structured');

    $schema = new ObjectSchema(
        'output',
        'the output object',
        [
            new StringSchema('weather', 'The weather forecast'),
        ],
        ['weather']
    );

    Prism::structured()
        ->using(Vertex::Mistral, 'mistral-medium-3')
        ->withSchema($schema)
        ->withPrompt('What is the weather?')
        ->asStructured();

    Http::assertSent(function (Request $request): bool {
        $url = $request->url();

        expect($url)->toContain('publishers/mistralai/models')
            ->and($url)->toContain('mistral-medium-3:rawPredict');

        return true;
    });
});
