<?php

namespace Tests\Feature;

use App\Support\Mojibake;
use Tests\TestCase;

class MojibakeTest extends TestCase
{
    public function test_garbled_text_is_repaired_and_good_text_is_left_alone(): void
    {
        $this->assertSame('Baby Walking Assistant Harness – Adjustable', Mojibake::fix('Baby Walking Assistant Harness â€“ Adjustable'));
        $this->assertSame('Café “Oak”', Mojibake::fix("CafÃ© â€œOakâ€\u{009d}"));
        foreach (['Plain name', 'Baby Harness – Adjustable', 'Ça va? Âge', 'Â'] as $ok) {
            $this->assertSame($ok, Mojibake::fix($ok));
        }
        $this->assertNull(Mojibake::fix(null));
    }
}
