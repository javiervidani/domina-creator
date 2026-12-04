<?php

namespace App\Books\Memory;

use App\Ai\AiClient;
use App\Ai\AiException;
use App\Ai\Embedder;
use App\Ai\PromptBuilder;
use App\Books\PostIndex;
use App\Books\SourceSet;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookChapter;
use App\Models\BookMemory;
use App\Models\Content;
use App\Settings\AiProviders;
use RuntimeException;

// Makes (or refreshes) the memory row of one chapter: one AI call that returns the notes as JSON. The creator's own comments are
// kept when the notes are made again. A failure is stored on the row, never thrown at the page.
class Digester
{
    public function run(BookChapter $chapter): BookMemory
    {
        $memory = BookMemory::firstOrNew(['chapter_id' => $chapter->id], ['book_id' => $chapter->book_id]);
        $content = Content::withTrashed()->find($chapter->content_id);
        try {
            $content ?? throw new RuntimeException('The chapter text is gone.');
            $key = AiKey::usable() ?? throw new RuntimeException('Add an AI key first: Settings, AI keys.');
            $model = $key->default_model ?: AiProviders::ALL[$key->provider]['model'];
            $reply = AiClient::for($key->provider, $key->api_key, $model)->complete(
                app(PromptBuilder::class)->system('digest', [], null, null, Book::typeOf($chapter->book_id)),
                "Chapter title: {$content->title}\n<chapter>\n".mb_substr($content->master_text, 0, 12000)."\n</chapter>");
            $notes = self::parse($reply);
        } catch (AiException|RuntimeException $e) {
            $memory->fill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();

            return $memory;
        }
        $meta = (array) $memory->meta;
        $memory->fill(['status' => 'ready', 'error' => null, 'summary' => $notes['summary'], 'text_hash' => sha1($content->master_text),
            'meta' => ['posts' => SourceSet::ids($chapter->source_ids ?: (string) $chapter->source_content_id), 'concepts' => $notes['concepts'], 'threads' => $notes['threads'],
                'comments' => $meta['comments'] ?? [], 'digest' => ['model' => $model, 'at' => now()->toIso8601String()]]]);
        $this->embed($memory, $notes['summary'], $content->master_text);
        $memory->save();
        app(Chunks::class)->index($chapter, $content->master_text);

        return $memory;
    }

    /** @return array{summary: string, concepts: array<array{term: string, note: string}>, threads: array<string>} @throws RuntimeException when the answer is not usable */
    public static function parse(string $reply): array
    {
        $json = json_decode(trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($reply))), true);
        if (! is_array($json) || trim((string) ($json['summary'] ?? '')) === '') {
            throw new RuntimeException('The AI did not return notes in the expected form. Press Refresh to try again.');
        }
        $concepts = collect($json['concepts'] ?? [])->filter(fn ($c) => is_array($c) && trim((string) ($c['term'] ?? '')) !== '')
            ->map(fn ($c) => ['term' => mb_substr(trim($c['term']), 0, 80), 'note' => mb_substr(trim((string) ($c['note'] ?? '')), 0, 200)])->take(6)->values()->all();
        $threads = collect($json['threads'] ?? [])->filter(fn ($t) => is_string($t) && trim($t) !== '')->map(fn ($t) => mb_substr(trim($t), 0, 200))->take(3)->values()->all();

        return ['summary' => mb_substr(trim($json['summary']), 0, 800), 'concepts' => $concepts, 'threads' => $threads];
    }

    // Only when "Similar posts" is on: the same switch and key that allow the posts to be sent to OpenAI.
    private function embed(BookMemory $memory, string $summary, string $text): void
    {
        $memory->emb_summary = $memory->emb_text = null;
        if (! PostIndex::enabled()) {
            return;
        }
        try {
            [$memory->emb_summary, $memory->emb_text] = app(Embedder::class)->embed([$summary, mb_substr($text, 0, 2000)]);
        } catch (AiException) {
            // the notes are still useful without them
        }
    }
}
