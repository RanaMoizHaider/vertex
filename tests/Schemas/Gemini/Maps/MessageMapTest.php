<?php

declare(strict_types=1);

use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\ValueObjects\Messages\AssistantMessage;
use Prism\Prism\ValueObjects\Messages\SystemMessage;
use Prism\Prism\ValueObjects\Messages\ToolResultMessage;
use Prism\Prism\ValueObjects\Messages\UserMessage;
use Prism\Prism\ValueObjects\ToolCall;
use Prism\Prism\ValueObjects\ToolResult;
use Prism\Vertex\Schemas\Gemini\Maps\MessageMap;

it('maps a user message', function (): void {
    $messages = [new UserMessage('Hello world')];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result['contents'])->toHaveCount(1);
    expect($result['contents'][0]['role'])->toBe('user');
    expect($result['contents'][0]['parts'][0]['text'])->toBe('Hello world');
});

it('maps an assistant message', function (): void {
    $messages = [new AssistantMessage('I am an assistant')];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result['contents'])->toHaveCount(1);
    expect($result['contents'][0]['role'])->toBe('model');
    expect($result['contents'][0]['parts'][0]['text'])->toBe('I am an assistant');
});

it('maps a system message', function (): void {
    $messages = [];
    $systemPrompts = [new SystemMessage('You are helpful')];

    $map = new MessageMap($messages, $systemPrompts);
    $result = $map();

    expect($result['system_instruction']['parts'][0]['text'])->toBe('You are helpful');
});

it('throws on multiple system messages', function (): void {
    $messages = [];
    $systemPrompts = [
        new SystemMessage('First'),
        new SystemMessage('Second'),
    ];

    $map = new MessageMap($messages, $systemPrompts);
    $map();
})->throws(PrismException::class, 'Vertex only supports one system instruction.');

it('maps tool result messages', function (): void {
    $messages = [
        new ToolResultMessage([
            new ToolResult(
                toolCallId: 'test-id',
                toolName: 'get_weather',
                args: ['city' => 'Detroit'],
                result: 'sunny',
            ),
        ]),
    ];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result['contents'])->toHaveCount(1);
    expect($result['contents'][0]['role'])->toBe('user');
    expect($result['contents'][0]['parts'][0]['functionResponse']['name'])->toBe('get_weather');
});

it('maps assistant messages with tool calls', function (): void {
    $messages = [
        new AssistantMessage('', [
            new ToolCall(
                id: 'get_weather',
                name: 'get_weather',
                arguments: ['city' => 'Detroit'],
            ),
        ]),
    ];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result['contents'])->toHaveCount(1);
    expect($result['contents'][0]['role'])->toBe('model');
    expect($result['contents'][0]['parts'][0]['functionCall']['name'])->toBe('get_weather');
    expect($result['contents'][0]['parts'][0]['functionCall']['args'])->toBe(['city' => 'Detroit']);
});

it('skips user messages with empty content and no media', function (): void {
    $messages = [
        new UserMessage(''),
        new UserMessage('Hello world'),
    ];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result['contents'])->toHaveCount(1);
    expect($result['contents'][0]['role'])->toBe('user');
    expect($result['contents'][0]['parts'][0]['text'])->toBe('Hello world');
});

it('skips assistant messages with empty content and no tool calls', function (): void {
    $messages = [
        new AssistantMessage(''),
        new AssistantMessage('I am here'),
    ];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result['contents'])->toHaveCount(1);
    expect($result['contents'][0]['role'])->toBe('model');
    expect($result['contents'][0]['parts'][0]['text'])->toBe('I am here');
});

it('produces no contents when all messages are empty', function (): void {
    $messages = [
        new UserMessage(''),
        new AssistantMessage(''),
    ];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result)->not->toHaveKey('contents');
});

it('preserves non-empty messages in a mixed conversation with empty entries', function (): void {
    $messages = [
        new UserMessage('Hi'),
        new AssistantMessage(''),
        new UserMessage(''),
        new UserMessage('Follow up question'),
    ];

    $map = new MessageMap($messages);
    $result = $map();

    expect($result['contents'])->toHaveCount(2);
    expect($result['contents'][0]['parts'][0]['text'])->toBe('Hi');
    expect($result['contents'][1]['parts'][0]['text'])->toBe('Follow up question');
});
