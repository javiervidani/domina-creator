<?php

namespace App\Ai;

use App\Settings\AiProviders;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AnthropicClient extends AiClient
{
    protected function send(string $system, array $messages): Response
    {
        return Http::timeout(90)->withHeaders($this->headers('claude'))->post(AiProviders::ALL['claude']['chat'], [
            'model' => $this->model, 'max_tokens' => 2048,
            // The system prompt is marked cacheable: Claude then reuses it at a lower price when it is long enough (about 1,000 tokens or more).
            'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
            'messages' => $messages,
        ]);
    }

    protected function provider(): string
    {
        return 'claude';
    }

    public function usage(Response $response): array
    {
        $read = (int) $response->json('usage.cache_read_input_tokens');

        return ['input' => (int) $response->json('usage.input_tokens') + $read + (int) $response->json('usage.cache_creation_input_tokens'), 'cached' => $read, 'output' => (int) $response->json('usage.output_tokens')];
    }

    protected function extract(Response $response): ?string
    {
        return $response->json('content.0.text');
    }
}
