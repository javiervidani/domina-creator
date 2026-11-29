<?php

namespace Tests\Unit;

use App\Books\Refiner;
use PHPUnit\Framework\TestCase;

class RefinerParagraphsTest extends TestCase
{
    public function test_a_text_is_split_into_paragraphs_on_blank_lines(): void
    {
        $this->assertSame(['one', 'two', 'three'], Refiner::paragraphs("one\n\n  two  \n \n\nthree\n"));
        $this->assertSame([], Refiner::paragraphs("  \n\n "));
    }

    public function test_every_action_has_a_scope_and_says_whether_it_uses_the_ai(): void
    {
        $this->assertSame(['paragraph', false], Refiner::ACTIONS['remove']);
        $this->assertSame(['end', true], Refiner::ACTIONS['continue']);
        $this->assertSame(['whole', true], Refiner::ACTIONS['grammar']);
    }
}
