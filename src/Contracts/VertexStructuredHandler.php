<?php

declare(strict_types=1);

namespace Prism\Vertex\Contracts;

use Illuminate\Http\Client\PendingRequest;
use Prism\Prism\Structured\Request;
use Prism\Prism\Structured\Response as StructuredResponse;
use Prism\Vertex\Vertex;

abstract class VertexStructuredHandler
{
    public function __construct(
        protected Vertex $provider,
        protected PendingRequest $client
    ) {}

    abstract public function handle(Request $request): StructuredResponse;
}
