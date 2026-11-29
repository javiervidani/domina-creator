<?php

namespace Tests\Unit;

use App\Ai\PromptBuilder;
use App\Books\BookStats;
use App\Books\Flows;
use App\Books\SourceProfile;
use Tests\TestCase;

class BooksTest extends TestCase
{
    public function test_pages_come_from_words_with_half_a_page_per_chapter(): void
    {
        // 1,000 words is 2.5 pages plus 0.5 for the chapter start.
        $this->assertEqualsWithDelta(3.0, BookStats::pages([1000]), 0.001);
        $this->assertEqualsWithDelta(6.0, BookStats::pages([1000, 1000]), 0.001);
        $summary = BookStats::summary(46.0);
        $this->assertTrue($summary['done']);
        $this->assertSame(100, $summary['percent']);
        $this->assertSame(0, $summary['words_to_go']);
    }

    public function test_target_length_stays_inside_the_chapter_bounds(): void
    {
        $this->assertSame(400, BookStats::targetWords(28, 3));
        $this->assertSame(1500, BookStats::targetWords(900, 5));
        $this->assertSame(450, BookStats::targetWords(150, 3));
    }

    public function test_a_long_text_gets_the_lecture_flow_which_is_not_ready(): void
    {
        $short = SourceProfile::of('שלום עולם, זה פוסט קצר.');
        $long = SourceProfile::of(str_repeat('מילה ', 1800));

        $this->assertSame(5, $short->words);
        $this->assertTrue(Flows::for($short)['ready']);
        $this->assertFalse(Flows::for($long)['ready']);
        $this->assertStringContainsString('not built yet', Flows::opening($long));
    }

    public function test_the_prompt_is_built_in_layers_and_gaps_are_found(): void
    {
        $prompt = app(PromptBuilder::class)->system('expand', ['target_words' => 900], ['guide' => 'Short sentences.', 'examples' => ['One']], 'warm');

        $this->assertStringContainsString('about 900 words', $prompt);
        $this->assertStringContainsString('Short sentences.', $prompt);
        $this->assertStringContainsString('<example 1>', $prompt);
        $this->assertLessThan(strpos($prompt, 'Short sentences.'), strpos($prompt, 'Do not invent facts'));
        $this->assertLessThan(strpos($prompt, 'warm'), strpos($prompt, 'Short sentences.'));
        $this->assertSame(['one', 'two'], PromptBuilder::gaps('a [[one]] b [[two]] c'));
    }

    public function test_the_book_style_rule_is_added_to_the_prompt_only_when_asked(): void
    {
        $on = app(PromptBuilder::class)->system('expand', ['target_words' => 500, 'social_rule' => config('books.social_rule')]);
        $off = app(PromptBuilder::class)->system('expand', ['target_words' => 500, 'social_rule' => '']);

        $this->assertStringContainsString('hook', $on);
        $this->assertStringNotContainsString('hook', $off);
    }
}
