<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Livewire\Attributes\Repeater;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RepeaterCastTest extends TestCase
{
    public static function values(): array
    {
        return [
            'int from string' => ['10000', 'int', 10000],
            'int with spaces' => [' 7 ', 'int', 7],
            'negative int' => ['-3', 'int', -3],
            'int stays' => [2500, 'int', 2500],
            'whole float to int' => [3.0, 'int', 3],
            'int keeps a fraction for validation' => ['2.5', 'int', '2.5'],
            'int keeps text for validation' => ['abc', 'int', 'abc'],
            'empty int is null' => ['', 'int', null],
            'null int is null' => [null, 'int', null],
            'float from string' => ['1.25', 'float', 1.25],
            'float from int' => [2, 'float', 2.0],
            'empty float is null' => ['  ', 'float', null],
            'float keeps text' => ['1,25', 'float', '1,25'],
            'bool from string' => ['1', 'bool', true],
            'bool false' => ['false', 'bool', false],
            'empty bool is null' => ['', 'bool', null],
            'string from int' => [12, 'string', '12'],
            'empty string stays' => ['', 'string', ''],
            'null string stays null' => [null, 'string', null],
        ];
    }

    #[DataProvider('values')]
    public function test_values_are_cast(mixed $value, string $cast, mixed $expected): void
    {
        $this->assertSame($expected, Repeater::castValue($value, $cast));
    }

    public function test_only_declared_fields_present_in_the_row_are_cast(): void
    {
        $repeater = new Repeater(casts: ['quantity' => 'int', 'missing' => 'int']);

        $this->assertSame(['quantity' => 4, 'note' => '4'], $repeater->cast(['quantity' => '4', 'note' => '4']));
    }

    public function test_an_unknown_cast_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown repeater cast [money] for [price]');

        new Repeater(casts: ['price' => 'money']);
    }
}
