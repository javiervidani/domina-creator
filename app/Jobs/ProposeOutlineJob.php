<?php

namespace App\Jobs;

use App\Ai\AiException;
use App\Books\Outline\Outliner;
use App\Http\Controllers\BookOutlineController;
use App\Http\Controllers\BooksController;
use RuntimeException;

// Asks the AI for an outline. One try: the result, or the reason it failed, is stored for the screen to show.
class ProposeOutlineJob extends CreatorJob
{
    public int $tries = 1;

    public int $timeout = 300;

    protected function work(): void
    {
        try {
            app(Outliner::class)->propose(BooksController::book());
            BookOutlineController::setState('ready');
        } catch (AiException|RuntimeException $e) {
            BookOutlineController::setState('failed', mb_substr($e->getMessage(), 0, 300));
        }
    }
}
