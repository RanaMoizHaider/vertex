<?php

declare(strict_types=1);

namespace Prism\Vertex\Enums;

/**
 * Provider key constants for Vertex AI.
 *
 * Each constant represents a distinct provider key registered with PrismManager,
 * routing to the correct API schema and publisher endpoint.
 *
 * Usage:
 *   Prism::text()->using(Vertex::Gemini, 'gemini-2.5-flash')->...
 *   Prism::text()->using(Vertex::Anthropic, 'claude-3-5-sonnet@20241022')->...
 *   Prism::text()->using(Vertex::Mistral, 'mistral-medium-3')->...
 *   Prism::text()->using(Vertex::Meta, 'llama-4-scout-17b-16e-instruct-maas')->...
 *   Prism::text()->using(Vertex::DeepSeek, 'deepseek-v3.1-maas')->...
 *   Prism::text()->using(Vertex::AI21, 'jamba-1.5-large@001')->...
 *   Prism::text()->using(Vertex::Kimi, 'kimi-k2-0711-maas')->...
 *   Prism::text()->using(Vertex::MiniMax, 'minimax-m1-40k-0709-maas')->...
 *   Prism::text()->using(Vertex::OpenAI, 'gpt-oss-4o-mini-maas')->...
 *   Prism::text()->using(Vertex::Qwen, 'qwen2.5-72b-instruct-maas')->...
 *   Prism::text()->using(Vertex::ZAI, 'glm-4-plus-maas')->...
 *
 * Config (config/prism.php):
 *   'providers' => [
 *       'vertex' => ['project_id' => '...', 'location' => '...', 'credentials' => '...'],
 *   ]
 *
 * Note: This is a class with string constants (not a backed enum) because prism core's
 * using() method currently type-hints string|ProviderEnum where ProviderEnum is the
 * specific Prism\Prism\Enums\Provider enum. When prism core widens this to
 * string|BackedEnum, this class can be converted to a backed enum with no changes
 * required at call sites.
 */
class Vertex
{
    /** Google Gemini models — generateContent / predict endpoints */
    public const Gemini = 'vertex-gemini';

    /** Anthropic Claude models — rawPredict with Anthropic Messages API format */
    public const Anthropic = 'vertex-anthropic';

    /** Mistral AI models — rawPredict with OpenAI-compatible format (publisher: mistralai) */
    public const Mistral = 'vertex-mistral';

    /** Meta Llama models — OpenAI-compatible Chat Completions format (publisher: meta) */
    public const Meta = 'vertex-meta';

    /** DeepSeek models — OpenAI-compatible Chat Completions format (publisher: deepseek) */
    public const DeepSeek = 'vertex-deepseek';

    /** AI21 Labs Jamba models — rawPredict with OpenAI-compatible format (publisher: ai21) */
    public const AI21 = 'vertex-ai21';

    /** Kimi (Moonshot AI) models — rawPredict with OpenAI-compatible format (publisher: kimi) */
    public const Kimi = 'vertex-kimi';

    /** MiniMax models — rawPredict with OpenAI-compatible format (publisher: minimax) */
    public const MiniMax = 'vertex-minimax';

    /** OpenAI open-source models — rawPredict with OpenAI-compatible format (publisher: openai) */
    public const OpenAI = 'vertex-openai';

    /** Qwen (Alibaba) models — rawPredict with OpenAI-compatible format (publisher: qwen) */
    public const Qwen = 'vertex-qwen';

    /** ZAI.org (Zhipu AI) GLM models — rawPredict with OpenAI-compatible format (publisher: zaiorg) */
    public const ZAI = 'vertex-zai';
}
