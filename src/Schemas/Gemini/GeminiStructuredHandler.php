<?php

declare(strict_types=1);

namespace Prism\Vertex\Schemas\Gemini;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Prism\Prism\Concerns\CallsTools;
use Prism\Prism\Concerns\HandlesStructuredJson;
use Prism\Prism\Concerns\ManagesStructuredSteps;
use Prism\Prism\Enums\FinishReason;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Structured\Request;
use Prism\Prism\Structured\Response as StructuredResponse;
use Prism\Prism\Structured\ResponseBuilder;
use Prism\Prism\Structured\Step;
use Prism\Prism\ValueObjects\Messages\AssistantMessage;
use Prism\Prism\ValueObjects\Messages\ToolResultMessage;
use Prism\Prism\ValueObjects\Meta;
use Prism\Prism\ValueObjects\ToolResult;
use Prism\Prism\ValueObjects\Usage;
use Prism\Vertex\Contracts\VertexStructuredHandler;
use Prism\Vertex\Schemas\Gemini\Concerns\ExtractsContent;
use Prism\Vertex\Schemas\Gemini\Maps\FinishReasonMap;
use Prism\Vertex\Schemas\Gemini\Maps\MessageMap;
use Prism\Vertex\Schemas\Gemini\Maps\SchemaMap;
use Prism\Vertex\Schemas\Gemini\Maps\ToolCallMap;
use Prism\Vertex\Schemas\Gemini\Maps\ToolChoiceMap;
use Prism\Vertex\Schemas\Gemini\Maps\ToolMap;

class GeminiStructuredHandler extends VertexStructuredHandler
{
    use CallsTools;
    use ExtractsContent;
    use HandlesStructuredJson;
    use ManagesStructuredSteps;

    protected ResponseBuilder $responseBuilder;

    #[\Override]
    public function handle(Request $request): StructuredResponse
    {
        $this->responseBuilder = new ResponseBuilder;

        $data = $this->sendRequest($request);

        $this->validateResponse($data);

        $isToolCall = $this->hasToolCalls($data);

        $responseMessage = new AssistantMessage(
            $this->extractTextContent($data),
            $isToolCall ? ToolCallMap::map(data_get($data, 'candidates.0.content.parts', [])) : [],
        );

        $request->addMessage($responseMessage);

        $finishReason = FinishReasonMap::map(
            data_get($data, 'candidates.0.finishReason'),
            $isToolCall
        );

        return match ($finishReason) {
            FinishReason::ToolCalls => $this->handleToolCalls($data, $request),
            FinishReason::Stop, FinishReason::Length => $this->handleStop($data, $request, $finishReason),
            default => throw new PrismException('Vertex: unhandled finish reason'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function sendRequest(Request $request): array
    {
        $providerOptions = $request->providerOptions();

        $tools = [];

        if ($request->tools() !== []) {
            $tools = [
                [
                    'function_declarations' => ToolMap::map($request->tools()),
                ],
            ];
        }

        $thinkingConfig = $providerOptions['thinkingConfig'] ?? null;

        if (isset($providerOptions['thinkingBudget'])) {
            $thinkingConfig = Arr::whereNotNull([
                'thinkingBudget' => $providerOptions['thinkingBudget'],
                'includeThoughts' => $providerOptions['includeThoughts'] ?? null,
            ]);
        }

        if (isset($providerOptions['thinkingLevel'])) {
            $thinkingConfig = Arr::whereNotNull([
                'thinkingLevel' => $providerOptions['thinkingLevel'],
                'includeThoughts' => $providerOptions['includeThoughts'] ?? null,
            ]);
        }

        /** @var Response $response */
        $response = $this->client->post(
            "{$request->model()}:generateContent",
            Arr::whereNotNull([
                ...(new MessageMap($request->messages(), $request->systemPrompts()))(),
                'generationConfig' => Arr::whereNotNull([
                    'response_mime_type' => 'application/json',
                    'response_schema' => (new SchemaMap($request->schema()))->toArray(),
                    'temperature' => $request->temperature(),
                    'topP' => $request->topP(),
                    'maxOutputTokens' => $request->maxTokens(),
                    'thinkingConfig' => $thinkingConfig,
                ]),
                'tools' => $tools !== [] ? $tools : null,
                'tool_config' => $request->toolChoice() ? ToolChoiceMap::map($request->toolChoice()) : null,
                'safetySettings' => $providerOptions['safetySettings'] ?? null,
            ])
        );

        return $response->json();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function validateResponse(array $data): void
    {
        if (! $data || data_get($data, 'error') || data_get($data, 'type') === 'error') {
            [$errorType, $errorMessage] = \Prism\Vertex\Vertex::extractError($data);

            throw PrismException::providerResponseError(vsprintf(
                'Vertex Error: [%s] %s',
                [
                    $errorType ?? 'unknown',
                    $errorMessage ?? 'unknown',
                ]
            ));
        }

        $finishReason = data_get($data, 'candidates.0.finishReason');
        $content = $this->extractTextContent($data);
        $thoughtTokens = data_get($data, 'usageMetadata.thoughtsTokenCount', 0);

        if ($finishReason === 'MAX_TOKENS') {
            $promptTokens = data_get($data, 'usageMetadata.promptTokenCount', 0);
            $candidatesTokens = data_get($data, 'usageMetadata.candidatesTokenCount', 0);
            $totalTokens = data_get($data, 'usageMetadata.totalTokenCount', 0);
            $outputTokens = $candidatesTokens - $thoughtTokens;

            $isEmpty = in_array(trim($content), ['', '0'], true);
            $isInvalidJson = $content !== '' && $content !== '0' && json_decode($content) === null;
            $contentLength = strlen($content);

            if (($isEmpty || $isInvalidJson) && $thoughtTokens > 0) {
                $errorDetail = $isEmpty
                    ? 'no tokens remained for structured output'
                    : "output was truncated at {$contentLength} characters resulting in invalid JSON";

                throw PrismException::providerResponseError(
                    'Vertex hit token limit with high thinking token usage. '.
                    "Token usage: {$promptTokens} prompt + {$thoughtTokens} thinking + {$outputTokens} output = {$totalTokens} total. ".
                    "The {$errorDetail}. ".
                    'Try increasing maxTokens to at least '.($totalTokens + 1000).' (suggested: '.($totalTokens * 2).' for comfortable margin).'
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleStop(array $data, Request $request, FinishReason $finishReason): StructuredResponse
    {
        $this->addStep($data, $request, $finishReason);

        return $this->responseBuilder->toResponse();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleToolCalls(array $data, Request $request): StructuredResponse
    {
        $toolResults = $this->callTools(
            $request->tools(),
            ToolCallMap::map(data_get($data, 'candidates.0.content.parts', []))
        );

        $request->addMessage(new ToolResultMessage($toolResults));
        $request->resetToolChoice();

        $this->addStep($data, $request, FinishReason::ToolCalls, $toolResults);

        if ($this->shouldContinue($request)) {
            return $this->handle($request);
        }

        return $this->responseBuilder->toResponse();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  ToolResult[]  $toolResults
     */
    protected function addStep(array $data, Request $request, FinishReason $finishReason, array $toolResults = []): void
    {
        $isStructuredStep = $finishReason !== FinishReason::ToolCalls;
        $thoughtSummaries = $this->extractThoughtSummaries($data);
        $textContent = $this->extractTextContent($data);

        $this->responseBuilder->addStep(
            new Step(
                text: $textContent,
                finishReason: $finishReason,
                usage: new Usage(
                    promptTokens: data_get($data, 'usageMetadata.promptTokenCount', 0),
                    completionTokens: data_get($data, 'usageMetadata.candidatesTokenCount', 0),
                    cacheReadInputTokens: data_get($data, 'usageMetadata.cachedContentTokenCount'),
                    thoughtTokens: data_get($data, 'usageMetadata.thoughtsTokenCount'),
                ),
                meta: new Meta(
                    id: data_get($data, 'id', ''),
                    model: data_get($data, 'modelVersion', ''),
                ),
                messages: $request->messages(),
                systemPrompts: $request->systemPrompts(),
                additionalContent: Arr::whereNotNull([
                    'thoughtSummaries' => $thoughtSummaries !== [] ? $thoughtSummaries : null,
                ]),
                structured: $isStructuredStep ? $this->extractStructuredData(data_get($data, 'candidates.0.content.parts.0.text') ?? '') : [],
                toolCalls: $finishReason === FinishReason::ToolCalls ? ToolCallMap::map(data_get($data, 'candidates.0.content.parts', [])) : [],
                toolResults: $toolResults,
                raw: $data,
            )
        );
    }
}
