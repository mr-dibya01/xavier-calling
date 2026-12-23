<?php

namespace Tests\Feature;

use App\Services\ContactName;
use Tests\TestCase;

class ContactNameTest extends TestCase
{
    public function test_only_accepts_direct_answers_or_introductions(): void
    {
        $this->assertSame('Ananya Das', ContactName::answer('Mera naam Ananya Das hai'));
        $this->assertSame('Ravi Kumar', ContactName::answer('Ravi Kumar', true));
        $this->assertNull(ContactName::answer('Ravi Kumar'));
        foreach (['hello', 'no', 'skip', 'course fees', 'Good morning', 'call me', 'not interested'] as $text) {
            $this->assertNull(ContactName::answer($text, true));
        }
    }

    public function test_only_caller_can_supply_a_name_and_conflicts_are_ignored(): void
    {
        $turns = [
            ['speaker' => 'agent', 'text' => 'May I have your full name?'],
            ['speaker' => 'user', 'text' => 'Ananya Das'],
        ];
        $this->assertSame('Ananya Das', ContactName::fromCall($turns));
        $turns[] = ['speaker' => 'user', 'text' => 'My name is Ravi Kumar'];
        $this->assertNull(ContactName::fromCall($turns));
    }
}
