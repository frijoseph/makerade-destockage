<?php

namespace Tests\Unit;

use App\Support\Phone;
use Tests\TestCase;

class PhoneFormatTest extends TestCase
{
    public function test_a_number_stored_with_spaces_is_formatted_like_one_without(): void
    {
        $this->assertSame('+225 07 00 00 00 00', Phone::format('+2250700000000'));
        $this->assertSame('+225 07 00 00 00 00', Phone::format('+225 07 00 00 00 00'));
        $this->assertSame('+225 07 00 00 00 00', Phone::format('+225-07.00.00.00.00'));
    }
}
