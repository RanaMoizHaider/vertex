<?php

declare(strict_types=1);

namespace Prism\Vertex\Contracts;

use Illuminate\Http\Client\PendingRequest;
use Prism\Prism\Embeddings\Request;
use Prism\Prism\Embeddings\Response;
use Prism\Vertex\Vertex;

abstract class VertexEmbeddingsHandler
{
    public function __construct(
        protected Vertex $provider,
        protected PendingRequest $client
    ) {}

    abstract public function handle(Request $request): Response;
}
