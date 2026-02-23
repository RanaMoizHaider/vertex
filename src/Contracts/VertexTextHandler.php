<?php

declare(strict_types=1);

namespace Prism\Vertex\Contracts;

use Illuminate\Http\Client\PendingRequest;
use Prism\Prism\Text\Request;
use Prism\Prism\Text\Response;
use Prism\Vertex\Vertex;

abstract class VertexTextHandler
{
    public function __construct(
        protected Vertex $provider,
        protected PendingRequest $client
    ) {}

    abstract public function handle(Request $request): Response;
}
