<?php

declare(strict_types=1);

namespace Prism\Vertex\Schemas\OpenAI;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Prism\Prism\Concerns\CallsTools;
use Prism\Prism\Enums\FinishReason;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Text\Request;
use Prism\Prism\Text\Response as TextResponse;
use Prism\Prism\Text\ResponseBuilder;
use Prism\Prism\Text\Step;
use Prism\Prism\ValueObjects\Messages\AssistantMessage;
use Prism\Prism\ValueObjects\Messages\ToolResultMessage;
use Prism\Prism\ValueObjects\Meta;
use Prism\Prism\ValueObjects\ToolResult;
use Prism\Prism\ValueObjects\Usage;
use Prism\Vertex\Contracts\VertexTextHandler;
use Prism\Vertex\Schemas\OpenAI\Concerns\ValidatesResponse;
use Prism\Vertex\Schemas\OpenAI\Maps\FinishReasonMap;
use Prism\Vertex\Schemas\OpenAI\Maps\MessageMap;
use Prism\Vertex\Schemas\OpenAI\Maps\ToolCallMap;
use Prism\Vertex\Schemas\OpenAI\Maps\ToolChoiceMap;
use Prism\Vertex\Schemas\OpenAI\Maps\ToolMap;

class OpenAITextHandler extends VertexTextHandler
{
    use CallsTools, ValidatesResponse;

    protected TextResponse $tempResponse;

    protected Response $httpResponse;

    protected ResponseBuilder $responseBuilder;

    public function __construct(mixed ...$args)
    {
        parent::__construct(...$args);

        $this->responseBuilder = new ResponseBuilder;
    }

    #[\Override]
    public function handle(Request $request): TextResponse
    {
        $this->sendRequest($request);

        $this->validateResponse($this->httpResponse);

        $this->prepareTempResponse();

        $responseMessage = new AssistantMessage(
            $this->tempResponse->text,
            $this->tempResponse->toolCalls,
        );

        $request->addMessage($responseMessage);

        return match ($this->tempResponse->finishReason) {
            FinishReason::ToolCalls => $this->handleToolCalls($request),
            FinishReason::Stop, FinishReason::Length => $this->handleStop($request),
            default => throw new PrismException('Vertex OpenAI: unknown finish reason'),
        };
    }

    protected function sendRequest(Request $request): void
    {
        $schema = $this->provider->schema($request);
        $endpointAction = $schema->endpointAction($request->model());

        $payload = array_filter([
            'messages' => MessageMap::map($request->messages(), $request->systemPrompts()),
            'max_tokens' => $request->maxTokens(),
            'temperature' => $request->temperature(),
            'top_p' => $request->topP(),
            'tools' => $request->tools() !== [] ? ToolMap::map($request->tools()) : null,
            'tool_choice' => $request->toolChoice() ? ToolChoiceMap::map($request->toolChoice()) : null,
        ], fn (mixed $value): bool => $value !== null);

        if ($endpointAction === 'chatCompletions') {
            $payload['model'] = $schema->modelForBody($request->model());

            $this->httpResponse = $this->client->send(
                'POST',
                $this->provider->chatCompletionsUrl(),
                ['json' => $payload]
            );
        } else {
            $this->httpResponse = $this->client->post(
                "{$request->model()}:rawPredict",
                $payload
            );
        }
    }

    protected function prepareTempResponse(): void
    {
        $data = $this->httpResponse->json();

        $toolCalls = data_get($data, 'choices.0.message.tool_calls', []);

        $this->tempResponse = new TextResponse(
            steps: new Collection,
            text: data_get($data, 'choices.0.message.content', '') ?? '',
            finishReason: FinishReasonMap::map(data_get($data, 'choices.0.finish_reason', '')),
            toolCalls: $toolCalls !== [] ? ToolCallMap::map($toolCalls) : [],
            toolResults: [],
            usage: new Usage(
                promptTokens: data_get($data, 'usage.prompt_tokens', 0),
                completionTokens: data_get($data, 'usage.completion_tokens', 0),
            ),
            meta: new Meta(
                id: data_get($data, 'id', ''),
                model: data_get($data, 'model', ''),
            ),
            messages: new Collection,
        );
    }

    protected function handleToolCalls(Request $request): TextResponse
    {
        $toolResults = $this->callTools($request->tools(), $this->tempResponse->toolCalls);
        $message = new ToolResultMessage($toolResults);

        $request->addMessage($message);

        $this->addStep($request, $toolResults);

        if ($this->shouldContinue($request)) {
            return $this->handle($request);
        }

        return $this->responseBuilder->toResponse();
    }

    protected function handleStop(Request $request): TextResponse
    {
        $this->addStep($request);

        return $this->responseBuilder->toResponse();
    }

    protected function shouldContinue(Request $request): bool
    {
        return $this->responseBuilder->steps->count() < $request->maxSteps();
    }

    /**
     * @param  ToolResult[]  $toolResults
     */
    protected function addStep(Request $request, array $toolResults = []): void
    {
        $this->responseBuilder->addStep(new Step(
            text: $this->tempResponse->text,
            finishReason: $this->tempResponse->finishReason,
            toolCalls: $this->tempResponse->toolCalls,
            toolResults: $toolResults,
            providerToolCalls: [],
            usage: $this->tempResponse->usage,
            meta: $this->tempResponse->meta,
            messages: $request->messages(),
            systemPrompts: $request->systemPrompts(),
        ));
    }
}
