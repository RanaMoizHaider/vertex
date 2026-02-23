<?php

declare(strict_types=1);

use Prism\Prism\Tool;
use Prism\Vertex\Schemas\Gemini\Maps\ToolMap;

it('maps tools to function declarations', function (): void {
    $tools = [
        (new Tool)
            ->as('get_weather')
            ->for('Get weather for a city')
            ->withStringParameter('city', 'The city name')
            ->using(fn (string $city): string => 'sunny'),
    ];

    $result = ToolMap::map($tools);

    expect($result)->toHaveCount(1);
    expect($result[0]['name'])->toBe('get_weather');
    expect($result[0]['description'])->toBe('Get weather for a city');
    expect($result[0]['parameters']['type'])->toBe('object');
    expect($result[0]['parameters']['properties'])->toHaveKey('city');
});

it('returns empty array for no tools', function (): void {
    expect(ToolMap::map([]))->toBe([]);
});

it('maps tools without parameters', function (): void {
    $tools = [
        (new Tool)
            ->as('get_time')
            ->for('Get the current time')
            ->using(fn (): string => 'noon'),
    ];

    $result = ToolMap::map($tools);

    expect($result)->toHaveCount(1);
    expect($result[0]['name'])->toBe('get_time');
    expect($result[0])->not->toHaveKey('parameters');
});
