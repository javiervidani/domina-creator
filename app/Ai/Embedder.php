<?php

namespace App\Ai;

use App\Models\AiKey;
use Illuminate\Support\Facades\Http;
use Throwable;

// Turns texts into number lists with the creator's own OpenAI key. Only OpenAI is used: the other providers here do not offer it.
class Embedder
{
    public static function key(): ?AiKey
    {
        return AiKey::where('provider', 'openai')->where('enabled', true)->first();
    }

    /** @param array<string> $texts at most 50 @return array<array<float>> same order as the texts @throws AiException */
    public function embed(array $texts): array
    {
        $key = self::key() ?? throw new AiException('Add and turn on an OpenAI key in Settings to find similar posts.');
        $model = config('books.embedding_model');
        try {
            $r = Http::timeout(60)->withToken($key->api_key)->post('https://api.openai.com/v1/embeddings', ['model' => $model, 'input' => array_values($texts), 'dimensions' => (int) config('books.embedding_dims')]);
        } catch (Throwable) {
            throw new AiException('Could not reach OpenAI. Try again in a moment.');
        }
        if (! $r->successful()) {
            throw new AiException('OpenAI said: '.($r->json('error.message') ?? 'error '.$r->status()));
        }
        $tokens = (int) $r->json('usage.prompt_tokens');
        AiUsage::record('openai', $model, ['input' => $tokens, 'cached' => 0, 'output' => 0]);

        return collect($r->json('data'))->sortBy('index')->map(fn ($d) => array_map('floatval', $d['embedding']))->values()->all();
    }
}
