<?php

declare(strict_types=1);

namespace Prism\Vertex;

use Illuminate\Support\ServiceProvider;
use Prism\Prism\PrismManager;
use Prism\Vertex\Enums\Vertex as VertexProvider;
use Prism\Vertex\Enums\VertexSchema;

class VertexServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerWithPrism();
    }

    protected function registerWithPrism(): void
    {
        $this->app->extend(PrismManager::class, function (PrismManager $prismManager): PrismManager {
            $this->registerProvider($prismManager, VertexProvider::Gemini, VertexSchema::Gemini);
            $this->registerProvider($prismManager, VertexProvider::Anthropic, VertexSchema::Anthropic);
            $this->registerProvider($prismManager, VertexProvider::Mistral, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::Meta, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::DeepSeek, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::AI21, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::Kimi, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::MiniMax, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::OpenAI, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::Qwen, VertexSchema::OpenAI);
            $this->registerProvider($prismManager, VertexProvider::ZAI, VertexSchema::OpenAI);

            return $prismManager;
        });
    }

    protected function registerProvider(PrismManager $prismManager, string $key, VertexSchema $schema): void
    {
        $prismManager->extend($key, function ($app, array $config) use ($schema): Vertex {
            $config = array_merge(config('prism.providers.vertex', []), $config);

            return new Vertex(
                apiKey: $config['api_key'] ?? null,
                projectId: $config['project_id'] ?? null,
                location: $config['location'] ?? null,
                credentials: $config['credentials'] ?? null,
                apiSchema: $schema,
            );
        });
    }
}
