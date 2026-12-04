<?php

namespace Tests\Feature;

use App\Ai\AiClient;
use App\Ai\AiException;
use App\Ai\Prompts;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Fake providers only: no real key and no real post text.
class AiClientTest extends TestCase
{
    public function test_each_provider_family_returns_plain_text(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => '  Better  ']]]),
            'api.x.ai/*' => Http::response(['choices' => [['message' => ['content' => 'Hi']]]]),
        ]);

        $this->assertSame('Better', AiClient::for('claude', 'k', 'm')->complete('s', 'u'));
        $this->assertSame('Hi', AiClient::for('grok', 'k', 'm')->complete('s', 'u'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'anthropic') && $r->hasHeader('x-api-key') && $r['system'][0]['text'] === 's');
    }

    public function test_errors_explain_what_to_do_and_never_echo_the_key(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Bad key sk-secret']], 401)]);

        try {
            AiClient::for('openai', 'sk-secret', 'gpt')->complete('s', 'u');
            $this->fail('expected an AiException');
        } catch (AiException $e) {
            $this->assertStringContainsString('Test key', $e->getMessage());
            $this->assertStringNotContainsString('sk-secret', $e->getMessage());
        }
    }

    public function test_shorten_aims_at_the_limit_when_over_it_and_otherwise_a_shorter_text(): void
    {
        $this->assertSame(4096, Prompts::maxLength(5000, 4096));
        $this->assertSame(600, Prompts::maxLength(1000, null));
        $this->assertStringContainsString('at most 600 characters', Prompts::system('shorten', 600));
    }

    public function test_a_conversation_sends_the_earlier_turns_back(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'revised']]]])]);

        $out = AiClient::for('openai', 'k', 'm')->converse('sys', [['role' => 'user', 'content' => 'first'], ['role' => 'assistant', 'content' => 'draft'], ['role' => 'user', 'content' => 'shorter']]);

        $this->assertSame('revised', $out);
        Http::assertSent(fn ($r) => array_column($r['messages'], 'role') === ['system', 'user', 'assistant', 'user']);
    }

    public function test_cached_tokens_are_read_from_each_providers_answer_and_claude_gets_a_cache_marker(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'ok']]], 'usage' => ['prompt_tokens' => 1500, 'completion_tokens' => 200, 'prompt_tokens_details' => ['cached_tokens' => 1280]]]),
            'api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'ok']], 'usage' => ['input_tokens' => 100, 'cache_read_input_tokens' => 1200, 'cache_creation_input_tokens' => 0, 'output_tokens' => 150]]),
        ]);

        $openai = new \App\Ai\ChatClient('k', 'm', 'openai');
        $claude = new \App\Ai\AnthropicClient('k', 'm');
        $answer = fn (array $json) => new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], json_encode($json)));
        $this->assertSame(['input' => 1500, 'cached' => 1280, 'output' => 200], $openai->usage($answer(['usage' => ['prompt_tokens' => 1500, 'completion_tokens' => 200, 'prompt_tokens_details' => ['cached_tokens' => 1280]]])));
        $this->assertSame(['input' => 1300, 'cached' => 1200, 'output' => 150], $claude->usage($answer(['usage' => ['input_tokens' => 100, 'cache_read_input_tokens' => 1200, 'cache_creation_input_tokens' => 0, 'output_tokens' => 150]])));

        $claude->complete('system text', 'hello');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'anthropic') && ($r['system'][0]['cache_control']['type'] ?? null) === 'ephemeral' && $r['system'][0]['text'] === 'system text');
    }
}
