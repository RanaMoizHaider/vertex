<?php

declare(strict_types=1);

use Prism\Prism\Enums\ToolChoice;
use Prism\Vertex\Schemas\Gemini\Maps\ToolChoiceMap;

it('maps a specific tool name', function (): void {
    $result = ToolChoiceMap::map('get_weather');

    expect($result)->toBe([
        'function_calling_config' => [
            'mode' => 'ANY',
            'allowed_function_names' => ['get_weather'],
        ],
    ]);
});

it('maps ToolChoice::Auto', function (): void {
    $result = ToolChoiceMap::map(ToolChoice::Auto);

    expect($result)->toBe(['function_calling_config' => ['mode' => 'AUTO']]);
});

it('maps ToolChoice::Any', function (): void {
    $result = ToolChoiceMap::map(ToolChoice::Any);

    expect($result)->toBe(['function_calling_config' => ['mode' => 'ANY']]);
});

it('maps ToolChoice::None', function (): void {
    $result = ToolChoiceMap::map(ToolChoice::None);

    expect($result)->toBe(['function_calling_config' => ['mode' => 'NONE']]);
});

it('maps null to null', function (): void {
    expect(ToolChoiceMap::map(null))->toBeNull();
});
