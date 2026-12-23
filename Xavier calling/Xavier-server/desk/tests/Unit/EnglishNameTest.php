<?php

namespace Tests\Unit;

use App\Support\Desk;
use PHPUnit\Framework\TestCase;

class EnglishNameTest extends TestCase
{
    public function test_odia_ritesh_becomes_english_letters(): void
    {
        $this->assertSame('Ritesh', Desk::englishName('ରିତେଶ'));
        $this->assertSame('Dibya', Desk::englishName('ଦିବ୍ୟ'));
        $this->assertSame('Rahul Sharma', Desk::englishName('राहुल शर्मा'));
        $this->assertSame('Ravi', Desk::englishName('Ravi'));
        $this->assertSame('', Desk::englishName(null));
    }
}
