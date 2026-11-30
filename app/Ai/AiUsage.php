<?php

namespace App\Ai;

use Illuminate\Support\Facades\DB;

// Counts what the creator's key was used for (calls and tokens, no text), so the Settings page can show how much of the
// input the provider billed at the cached price. Recording must never break a request, so every failure is swallowed.
class AiUsage
{
    /** @param array{input: int, cached: int, output: int} $usage */
    public static function record(string $provider, string $model, array $usage): void
    {
        try {
            DB::statement('insert into ai_usage (day, provider, model, calls, input_tokens, cached_tokens, output_tokens) values (current_date, ?, ?, 1, ?, ?, ?)
                on conflict (day, provider, model) do update set calls = ai_usage.calls + 1, input_tokens = ai_usage.input_tokens + excluded.input_tokens,
                cached_tokens = ai_usage.cached_tokens + excluded.cached_tokens, output_tokens = ai_usage.output_tokens + excluded.output_tokens',
                [$provider, mb_substr($model, 0, 80), $usage['input'], $usage['cached'], $usage['output']]);
        } catch (\Throwable) {
            // not inside a workspace (or no table yet): nothing to count
        }
    }

    /** The last days, newest first. @return \Illuminate\Support\Collection<int, object> */
    public static function recent(int $days = 7)
    {
        return DB::table('ai_usage')->where('day', '>=', now()->subDays($days - 1)->toDateString())->orderByDesc('day')->orderBy('provider')->get();
    }
}
