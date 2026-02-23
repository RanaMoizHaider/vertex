<?php

declare(strict_types=1);

namespace Prism\Vertex\Schemas\OpenAI;

use Illuminate\Support\Collection;
use Prism\Prism\Concerns\HandlesStructuredJson;
use Prism\Prism\Structured\Request;
use Prism\Prism\Structured\Response as StructuredResponse;
use Prism\Prism\Structured\ResponseBuilder;
use Prism\Prism\Structured\Step;
use Prism\Prism\ValueObjects\Messages\AssistantMessage;
use Prism\Prism\ValueObjects\Messages\UserMessage;
use Prism\Prism\ValueObjects\Meta;
use Prism\Prism\ValueObjects\Usage;
use Prism\Vertex\Contracts\VertexStructuredHandler;
use Prism\Vertex\Schemas\OpenAI\Concerns\ValidatesResponse;
use Prism\Vertex\Schemas\OpenAI\Maps\FinishReasonMap;
use Prism\Vertex\Schemas\OpenAI\Maps\MessageMap;

class OpenAIStructuredHandler extends VertexStructuredHandler
{
    use HandlesStructuredJson, ValidatesResponse;

    protected StructuredResponse $tempResponse;

    protected ResponseBuilder $responseBuilder;

    public function __construct(mixed ...$args)
    {
        parent::__construct(...$args);

        $this->responseBuilder = new ResponseBuilder;
    }

    #[\Override]
    public function handle(Request $request): StructuredResponse
    {
        $this->appendMessageForJsonMode($request);

        $this->sendRequest($request);

        $this->prepareTempResponse();

        $responseMessage = new AssistantMessage(
            content: $this->tempResponse->text,
            toolCalls: [],
        );

        $request->addMessage($responseMessage);

        $this->responseBuilder->addStep(new Step(
            text: $this->tempResponse->text,
            finishReason: $this->tempResponse->finishReason,
            usage: $this->tempResponse->usage,
            meta: $this->tempResponse->meta,
            messages: $request->messages(),
            systemPrompts: $request->systemPrompts(),
            structured: $this->extractStructuredData($this->tempResponse->text),
        ));

        return $this->responseBuilder->toResponse();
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
            'response_format' => ['type' => 'json_object'],
        ], fn (mixed $value): bool => $value !== null);

        if ($endpointAction === 'chatCompletions') {
            $payload['model'] = $schema->modelForBody($request->model());

            $httpResponse = $this->client->send(
                'POST',
                $this->provider->chatCompletionsUrl(),
                ['json' => $payload]
            );
        } else {
            $httpResponse = $this->client->post(
                "{$request->model()}:rawPredict",
                $payload
            );
        }

        $this->validateResponse($httpResponse);

        $this->tempResponse = $this->buildTempResponse($httpResponse->json());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function buildTempResponse(array $data): StructuredResponse
    {
        return new StructuredResponse(
            steps: new Collection,
            text: data_get($data, 'choices.0.message.content', '') ?? '',
            structured: [],
            finishReason: FinishReasonMap::map(data_get($data, 'choices.0.finish_reason', '')),
            usage: new Usage(
                promptTokens: data_get($data, 'usage.prompt_tokens', 0),
                completionTokens: data_get($data, 'usage.completion_tokens', 0),
            ),
            meta: new Meta(
                id: data_get($data, 'id', ''),
                model: data_get($data, 'model', ''),
            ),
        );
    }

    protected function prepareTempResponse(): void
    {
        // Already prepared in sendRequest
    }

    protected function appendMessageForJsonMode(Request $request): void
    {
        $request->addMessage(new UserMessage(sprintf(
            "%s\n\n%s",
            $request->providerOptions('jsonModeMessage') ?? 'Respond with ONLY JSON (i.e. not in backticks or a code block, with NO CONTENT outside the JSON) that matches the following schema:',
            json_encode($request->schema()->toArray(), JSON_PRETTY_PRINT)
        )));
    }
}
