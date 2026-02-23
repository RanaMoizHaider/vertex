<?php

declare(strict_types=1);

namespace Prism\Vertex\Schemas\OpenAI\Maps;

use Prism\Prism\Contracts\Message;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\ValueObjects\Messages\AssistantMessage;
use Prism\Prism\ValueObjects\Messages\SystemMessage;
use Prism\Prism\ValueObjects\Messages\ToolResultMessage;
use Prism\Prism\ValueObjects\Messages\UserMessage;
use Prism\Prism\ValueObjects\ToolCall;
use Prism\Prism\ValueObjects\ToolResult;

class MessageMap
{
    /**
     * @param  Message[]  $messages
     * @param  SystemMessage[]  $systemPrompts
     * @return array<int, array<string, mixed>>
     */
    public static function map(array $messages, array $systemPrompts = []): array
    {
        $mapped = [];

        foreach ($systemPrompts as $systemMessage) {
            $mapped[] = [
                'role' => 'system',
                'content' => $systemMessage->content,
            ];
        }

        foreach ($messages as $message) {
            $mapped = array_merge($mapped, self::mapMessage($message));
        }

        return $mapped;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected static function mapMessage(Message $message): array
    {
        return match ($message::class) {
            UserMessage::class => [self::mapUserMessage($message)],
            AssistantMessage::class => [self::mapAssistantMessage($message)],
            ToolResultMessage::class => self::mapToolResultMessage($message),
            default => throw new PrismException('OpenAI: Could not map message type '.$message::class),
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected static function mapUserMessage(UserMessage $message): array
    {
        return [
            'role' => 'user',
            'content' => $message->text(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function mapAssistantMessage(AssistantMessage $message): array
    {
        $mapped = [
            'role' => 'assistant',
        ];

        if ($message->content !== '' && $message->content !== '0') {
            $mapped['content'] = $message->content;
        }

        if ($message->toolCalls !== []) {
            $mapped['tool_calls'] = array_map(fn (ToolCall $toolCall): array => [
                'id' => $toolCall->id,
                'type' => 'function',
                'function' => [
                    'name' => $toolCall->name,
                    'arguments' => json_encode($toolCall->arguments()) ?: '{}',
                ],
            ], $message->toolCalls);
        }

        return $mapped;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected static function mapToolResultMessage(ToolResultMessage $message): array
    {
        return array_map(fn (ToolResult $toolResult): array => [
            'role' => 'tool',
            'tool_call_id' => $toolResult->toolCallId,
            'content' => $toolResult->result,
        ], $message->toolResults);
    }
}
