<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Formatting\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    /**
     * @return array<string, array{?string, string, string}>
     */
    public static function phones(): array
    {
        return [
            'as WhatsApp shares it' => ['+55 19 97119-3794', '19971193794', '(19) 97119-3794'],
            'with 55, digits only' => ['5519971193794', '19971193794', '(19) 97119-3794'],
            'with a trunk 0' => ['019 97119-3794', '19971193794', '(19) 97119-3794'],
            'landline' => ['(19) 3234-5678', '1932345678', '(19) 3234-5678'],
            'landline with 55' => ['55 19 3234-5678', '1932345678', '(19) 3234-5678'],
            // 55 is also an area code (Santa Maria, RS).
            'area code 55' => ['(55) 99999-0000', '55999990000', '(55) 99999-0000'],
            'incomplete' => ['(19) 9711', '199711', '199711'],
            'empty' => [null, '', ''],
        ];
    }

    #[DataProvider('phones')]
    public function test_phones_drop_the_country_code_and_a_trunk_zero(?string $typed, string $digits, string $formatted): void
    {
        $this->assertSame($digits, Phone::digits($typed));
        $this->assertSame($formatted, Phone::format($typed));
    }
}
