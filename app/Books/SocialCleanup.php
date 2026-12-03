<?php

namespace App\Books;

// A post is written to stop the scroll: a hook, hashtags, emojis, "share in the comments". A book chapter is not. The mechanical
// parts (hashtags, mentions, emojis, link-in-bio lines) are removed here before the AI sees the text; the hook and the calls to
// action are the AI's job (see social_rule in config/books.php) because they need understanding.
class SocialCleanup
{
    private const EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{1F1E6}-\x{1F1FF}\x{FE0F}\x{200D}]/u';
    private const TAGS = '/(^|[\s(])[#＃][\p{L}\p{N}_]+/u';
    private const MENTIONS = '/(^|[\s(])@[\p{L}\p{N}_.]+/u';

    public static function strip(string $text): string
    {
        $text = preg_replace(self::TAGS, '$1', $text);
        $text = preg_replace(self::MENTIONS, '$1', $text);
        $text = preg_replace(self::EMOJI, '', $text);
        $text = preg_replace('/^.*(link in bio|לינק בביו|הקישור בביו|קישור בביו).*$/miu', '', $text);
        $text = preg_replace('/[ \t]+$/m', '', preg_replace('/[ \t]{2,}/u', ' ', $text));

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /** What is still left of the post's devices in a text. @return array<string> at most five, for the Check step to show */
    public static function leftovers(string $text): array
    {
        preg_match_all('/[#＃][\p{L}\p{N}_]+/u', $text, $tags);
        preg_match_all(self::EMOJI, $text, $emoji);
        $cta = array_filter((array) config('books.cta_phrases'), fn ($p) => mb_stripos($text, $p) !== false);

        return array_slice(array_values(array_unique(array_merge($cta, $tags[0], $emoji[0]))), 0, 5);
    }
}
