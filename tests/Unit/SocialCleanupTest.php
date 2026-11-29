<?php

namespace Tests\Unit;

use App\Books\SocialCleanup;
use Tests\TestCase;

class SocialCleanupTest extends TestCase
{
    private const POST = "מתי בפעם האחרונה הרשית לעצמך לעצור? 🌿\n\nשוכחות שגם למנוחה צריך לתת מקום ✨\n\nשתפי בתגובות 👇\n\nלינק בביו לעוד תרגילים\n\n#מיינדפולנס #שקט @osnatmaor";

    public function test_hashtags_mentions_emojis_and_link_in_bio_lines_are_removed(): void
    {
        $clean = SocialCleanup::strip(self::POST);

        $this->assertStringNotContainsString('#', $clean);
        $this->assertStringNotContainsString('@', $clean);
        $this->assertStringNotContainsString('🌿', $clean);
        $this->assertStringNotContainsString('ביו', $clean);
        $this->assertStringContainsString('מתי בפעם האחרונה הרשית לעצמך לעצור?', $clean); // the words stay
        $this->assertStringNotContainsString("\n\n\n", $clean);
    }

    public function test_calls_to_action_are_not_guessed_by_strip_but_are_reported(): void
    {
        $this->assertStringContainsString('שתפי בתגובות', SocialCleanup::strip(self::POST)); // that is the AI's job
        $this->assertContains('שתפי', SocialCleanup::leftovers(self::POST));
        $this->assertSame([], SocialCleanup::leftovers('A clean paragraph about stopping.'));
    }
}
