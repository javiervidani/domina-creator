<?php

namespace App\Books\Steps;

use App\Ai\AiClient;
use App\Ai\PromptBuilder;
use App\Books\SocialCleanup;
use App\Models\AiKey;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;
use App\Settings\AiProviders;
use RuntimeException;

// The AI proposes a short plan for the chapter. The creator can edit it before the draft step uses it.
class PlanStep extends Step
{
    public function run(BookRun $run, BookRunStep $step, Content $source): void
    {
        $key = AiKey::usable() ?? throw new RuntimeException('Add an AI key first: Settings, AI keys.');
        $model = $key->default_model ?: AiProviders::ALL[$key->provider]['model'];

        $plan = AiClient::for($key->provider, $key->api_key, $model)->converse(
            app(PromptBuilder::class)->system('plan', ['points' => 5, 'social_rule' => $run->strip_social ? config('books.social_rule') : '']),
            [['role' => 'user', 'content' => "Source post:\n<source>\n".($run->strip_social ? SocialCleanup::strip($source->master_text) : $source->master_text)."\n</source>\n\nRequest: ".$run->prompt]]);

        $step->update(['output' => $plan]);
    }
}
