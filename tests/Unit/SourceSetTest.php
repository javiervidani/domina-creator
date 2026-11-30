<?php

namespace Tests\Unit;

use App\Books\SourceSet;
use Tests\TestCase;

class SourceSetTest extends TestCase
{
    public function test_ids_keep_the_order_drop_junk_and_duplicates_and_stop_at_the_limit(): void
    {
        $this->assertSame([3, 1, 2], SourceSet::ids('3,1,2'));
        $this->assertSame([5, 7], SourceSet::ids(['5', 'x', '7', '5', '0', '-2']));
        $this->assertSame([], SourceSet::ids(null));
        $this->assertCount(SourceSet::MAX, SourceSet::ids(range(1, 40)));
        $this->assertSame('3,1,2', SourceSet::key([3, 1, 2]));
    }

    public function test_the_label_and_the_join_rule(): void
    {
        $this->assertSame('CNT-12 + CNT-15', SourceSet::label([12, 15]));
        $this->assertSame('', SourceSet::rule([12]));
        $this->assertStringContainsString('3 separate posts', SourceSet::rule([1, 2, 3]));
    }
}
