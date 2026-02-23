<?php

declare(strict_types=1);

namespace Prism\Vertex\Schemas\Gemini\Maps;

use Prism\Prism\Contracts\ProviderMediaMapper;
use Prism\Prism\Enums\Provider;

class AudioVideoMapper extends ProviderMediaMapper
{
    /**
     * @return array<string,mixed>
     */
    public function toPayload(): array
    {
        return [
            'inline_data' => [
                'mime_type' => $this->media->mimeType(),
                'data' => $this->media->base64(),
            ],
        ];
    }

    protected function provider(): string|Provider
    {
        return 'vertex';
    }

    protected function validateMedia(): bool
    {
        if ($this->media->isUrl()) {
            return false;
        }

        return $this->media->hasRawContent();
    }
}
