<?php

declare(strict_types=1);

namespace Prism\Vertex\Enums;

use Illuminate\Support\Str;
use Prism\Vertex\Contracts\VertexEmbeddingsHandler;
use Prism\Vertex\Contracts\VertexStructuredHandler;
use Prism\Vertex\Contracts\VertexTextHandler;
use Prism\Vertex\Schemas\Anthropic\AnthropicStructuredHandler;
use Prism\Vertex\Schemas\Anthropic\AnthropicTextHandler;
use Prism\Vertex\Schemas\Gemini\GeminiEmbeddingsHandler;
use Prism\Vertex\Schemas\Gemini\GeminiStructuredHandler;
use Prism\Vertex\Schemas\Gemini\GeminiTextHandler;
use Prism\Vertex\Schemas\OpenAI\OpenAIStructuredHandler;
use Prism\Vertex\Schemas\OpenAI\OpenAITextHandler;

enum VertexSchema: string
{
    case Gemini = 'gemini';
    case Anthropic = 'anthropic';
    case OpenAI = 'openai';

    /**
     * @return class-string<VertexTextHandler>
     */
    public function textHandler(): string
    {
        return match ($this) {
            self::Anthropic => AnthropicTextHandler::class,
            self::Gemini => GeminiTextHandler::class,
            self::OpenAI => OpenAITextHandler::class,
        };
    }

    /**
     * @return class-string<VertexStructuredHandler>
     */
    public function structuredHandler(): string
    {
        return match ($this) {
            self::Anthropic => AnthropicStructuredHandler::class,
            self::Gemini => GeminiStructuredHandler::class,
            self::OpenAI => OpenAIStructuredHandler::class,
        };
    }

    /**
     * @return null|class-string<VertexEmbeddingsHandler>
     */
    public function embeddingsHandler(): ?string
    {
        return match ($this) {
            self::Gemini => GeminiEmbeddingsHandler::class,
            default => null,
        };
    }

    public function defaultApiVersion(): ?string
    {
        return match ($this) {
            self::Anthropic => 'vertex-2023-10-16',
            default => null,
        };
    }

    /**
     * Returns the Vertex AI publisher for this schema's models.
     *
     * Gemini schema: always 'google'.
     * Anthropic schema: always 'anthropic'.
     * OpenAI schema: publisher varies by model string (mistralai, meta, deepseek, ai21, kimi, minimax, openai, qwen, zaiorg).
     */
    public function publisher(string $model): string
    {
        return match ($this) {
            self::Anthropic => 'anthropic',
            self::Gemini => $this->geminiPublisher($model),
            self::OpenAI => $this->openAIPublisher($model),
        };
    }

    /**
     * Detect the correct schema from a model string.
     *
     * Claude models → Anthropic schema (rawPredict with Anthropic Messages API).
     * Mistral/Meta/DeepSeek/AI21/Kimi/MiniMax/OpenAI/Qwen/ZAI models → OpenAI schema (rawPredict with OpenAI-compatible format).
     * Everything else → Gemini schema (generateContent).
     */
    public static function fromModelString(string $string): self
    {
        // Anthropic: claude-* or versioned models with @
        if (Str::startsWith($string, 'claude-') || Str::contains($string, '@')) {
            return self::Anthropic;
        }

        // Mistral AI: mistral-*, mixtral-*, codestral-*
        if (Str::startsWith($string, 'mistral') || Str::startsWith($string, 'mixtral') || Str::startsWith($string, 'codestral')) {
            return self::OpenAI;
        }

        // Meta: llama-*, meta/*
        if (Str::startsWith($string, 'llama') || Str::startsWith($string, 'meta/')) {
            return self::OpenAI;
        }

        // DeepSeek: deepseek-*, deepseek/*
        if (Str::startsWith($string, 'deepseek')) {
            return self::OpenAI;
        }

        // AI21 Labs: jamba-*, ai21/*
        if (Str::startsWith($string, 'jamba') || Str::startsWith($string, 'ai21/')) {
            return self::OpenAI;
        }

        // Kimi (Moonshot AI): kimi-*
        if (Str::startsWith($string, 'kimi')) {
            return self::OpenAI;
        }

        // MiniMax: minimax-*
        if (Str::startsWith($string, 'minimax')) {
            return self::OpenAI;
        }

        // OpenAI open-source: gpt-oss-*
        if (Str::startsWith($string, 'gpt-oss')) {
            return self::OpenAI;
        }

        // Qwen (Alibaba): qwen*
        if (Str::startsWith($string, 'qwen')) {
            return self::OpenAI;
        }

        // ZAI.org (Zhipu AI): glm-*
        if (Str::startsWith($string, 'glm')) {
            return self::OpenAI;
        }

        return self::Gemini;
    }

    /**
     * Determine the endpoint action for OpenAI-schema models.
     *
     * rawPredict: Mistral, AI21 — model is in the URL path.
     * chatCompletions: Meta, DeepSeek, Kimi, MiniMax, OpenAI-OSS, Qwen, ZAI — model is in the request body.
     */
    public function endpointAction(string $model): string
    {
        $publisher = $this->openAIPublisher($model);

        return match ($publisher) {
            'mistralai', 'ai21' => 'rawPredict',
            default => 'chatCompletions',
        };
    }

    /**
     * For chatCompletions endpoint, the model field in the body must be
     * prefixed with the publisher: "{publisher}/{model}".
     */
    public function modelForBody(string $model): string
    {
        $publisher = $this->openAIPublisher($model);

        return "{$publisher}/{$model}";
    }

    private function geminiPublisher(string $model): string
    {
        return 'google';
    }

    /**
     * Determine the publisher for OpenAI-compatible models.
     */
    private function openAIPublisher(string $model): string
    {
        if (Str::startsWith($model, 'mistral') || Str::startsWith($model, 'mixtral') || Str::startsWith($model, 'codestral')) {
            return 'mistralai';
        }

        if (Str::startsWith($model, 'llama') || Str::startsWith($model, 'meta/')) {
            return 'meta';
        }

        if (Str::startsWith($model, 'deepseek') || Str::startsWith($model, 'deepseek/')) {
            return 'deepseek';
        }

        if (Str::startsWith($model, 'jamba') || Str::startsWith($model, 'ai21/')) {
            return 'ai21';
        }

        if (Str::startsWith($model, 'kimi')) {
            return 'kimi';
        }

        if (Str::startsWith($model, 'minimax')) {
            return 'minimax';
        }

        if (Str::startsWith($model, 'gpt-oss')) {
            return 'openai';
        }

        if (Str::startsWith($model, 'qwen')) {
            return 'qwen';
        }

        if (Str::startsWith($model, 'glm')) {
            return 'zaiorg';
        }

        // Fallback for unknown OpenAI-schema models
        return 'google';
    }
}
