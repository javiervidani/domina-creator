<?php

namespace App\Books\Steps;

use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;

// One step of a flow. It does its work and stores its output on the step; it throws a RuntimeException with a message
// written for the creator when it cannot. It never saves a chapter or changes the source post.
abstract class Step
{
    abstract public function run(BookRun $run, BookRunStep $step, Content $source): void;
}
