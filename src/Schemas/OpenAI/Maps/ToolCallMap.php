<?php

declare(strict_types=1);

namespace Prism\Vertex\Schemas\OpenAI\Maps;

use Prism\Prism\ValueObjects\ToolCall;

class ToolCallMap
{
    /**
     * @param  array<int, array<string, mixed>>  $toolCalls
     * @return array<int, ToolCall>
     */
    public static function map(array $toolCalls): array
    {
        return array_map(fn (array $toolCall): ToolCall => new ToolCall(
            id: data_get($toolCall, 'id', ''),
            name: data_get($toolCall, 'function.name', ''),
            arguments: json_decode((string) data_get($toolCall, 'function.arguments', '{}'), true) ?? [],
        ), $toolCalls);
    }
}
