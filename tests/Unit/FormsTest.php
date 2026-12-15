<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Forms\Field;
use BrendonPietro\AdminPanel\Forms\ScaledNumber;
use BrendonPietro\AdminPanel\Forms\UploadedImages;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

class FormsTest extends TestCase
{
    public function test_field_names_are_converted_to_dot_notation(): void
    {
        $this->assertSame('price', Field::dotName('price'));
        $this->assertSame('customer.name', Field::dotName('customer[name]'));
        $this->assertSame('items.0.qty', Field::dotName('items[0][qty]'));
        $this->assertSame('tags', Field::dotName('tags[]'));
        $this->assertNull(Field::dotName(null));
    }

    public function test_field_builds_id_error_and_aria_attributes(): void
    {
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['customer.name' => ['The name is required.']]));
        $field = Field::make('customer[name]', errors: $errors);

        $this->assertSame('ap-field-customer-name', $field->id);
        $this->assertSame('The name is required.', $field->error);
        $this->assertSame([
            'name' => 'customer[name]',
            'id' => 'ap-field-customer-name',
            'aria-invalid' => 'true',
            'aria-describedby' => 'ap-field-customer-name-error ap-field-customer-name-hint',
        ], $field->controlAttributes(hasHint: true));
    }

    public function test_nested_errors_can_be_included(): void
    {
        $errors = (new ViewErrorBag)->put('default', new MessageBag(['photos.1' => ['The file must be an image.']]));

        $this->assertNull(Field::make('photos', errors: $errors)->error);
        $this->assertSame('The file must be an image.', Field::make('photos', errors: $errors, includeNested: true)->error);
    }

    public function test_row_fields_bind_to_the_repeater_on_the_client(): void
    {
        $attributes = Field::make(row: 'qty')->controlAttributes();

        $this->assertSame("fieldName(index, 'qty')", $attributes['x-bind:name']);
        $this->assertSame("fieldId(index, 'qty')", $attributes['x-bind:id']);
        $this->assertSame("row['qty']", $attributes['x-model']);
        $this->assertArrayNotHasKey('name', $attributes);
    }

    public function test_options_are_normalized(): void
    {
        $this->assertSame([['value' => '1', 'label' => 'One', 'disabled' => false]], Field::options(collect([1 => 'One'])));
        $this->assertSame(
            [['value' => 'b', 'label' => 'Two', 'disabled' => true], ['value' => 'c', 'label' => 'c', 'disabled' => false]],
            Field::options([['value' => 'b', 'label' => 'Two', 'disabled' => true], ['value' => 'c']]),
        );
        $this->assertSame(['1', '2'], Field::selectedValues(collect([1, 2, null, ''])));

        // Keywords: more terms to search by, as a list of strings.
        $this->assertSame(
            [
                ['value' => '7', 'label' => 'Ana (Aninha) · (19) 99876-5432', 'disabled' => false, 'keywords' => ['19998765432', '5519998765432']],
                ['value' => '8', 'label' => 'Bia', 'disabled' => false, 'keywords' => ['bee']],
            ],
            Field::options([
                ['value' => 7, 'label' => 'Ana (Aninha) · (19) 99876-5432', 'keywords' => ['19998765432', 5519998765432, '', null]],
                ['value' => 8, 'label' => 'Bia', 'keywords' => 'bee'],
            ]),
        );
    }

    public function test_row_errors_are_grouped_by_row_and_column(): void
    {
        $errors = (new ViewErrorBag)->put('default', new MessageBag([
            'items' => ['Add at least one item.'],
            'items.0.qty' => ['The quantity is required.'],
            'items.2.price' => ['The price must be positive.', 'Another message.'],
            'other.0.qty' => ['Ignored.'],
        ]));

        $this->assertSame(
            [0 => ['qty' => 'The quantity is required.'], 2 => ['price' => 'The price must be positive.']],
            Field::rowErrors($errors, 'items'),
        );
    }

    public function test_scaled_numbers_are_formatted_like_in_the_browser(): void
    {
        $money = new ScaledNumber(2, 2, ',', '.');
        $kg = new ScaledNumber(3, 0, ',', '.');

        $this->assertSame('1.234,56', $money->format(123456));
        $this->assertSame('0,05', $money->format(5));
        $this->assertSame('-10,00', $money->format(-1000));
        $this->assertSame('', $money->format(null));
        $this->assertSame('1,5', $kg->format(1500));
        $this->assertSame('0,25', $kg->format(250));
        $this->assertSame('12', $kg->format(12000));
        $this->assertSame('1.500', (new ScaledNumber(0, 0, ',', '.'))->format(1500));
    }

    public function test_scaled_number_separators_come_from_the_translations(): void
    {
        $this->app->setLocale('pt_BR');

        $this->assertSame(['decimals' => 2, 'minDecimals' => 2, 'decimal' => ',', 'thousands' => '.'], ScaledNumber::fromLang(2)->toArray());
    }

    public function test_uploaded_images_follow_the_chosen_order(): void
    {
        $first = UploadedFile::fake()->image('first.jpg');
        $second = UploadedFile::fake()->image('second.jpg');

        $request = Request::create('/', 'POST', [
            'photos_order' => ['new:1', 'existing:7', 'new:0', 'existing:9'],
            'photos_removed' => ['8', '9'],
        ], files: ['photos' => [$first, $second]]);

        $images = UploadedImages::fromRequest($request, 'photos');

        $this->assertSame([$second, '7', $first], $images->items());
        $this->assertSame([$second, $first], $images->newFiles());
        $this->assertSame(['7'], $images->kept());
        $this->assertSame(['8', '9'], $images->removed());
    }

    public function test_uploaded_images_without_order_keep_the_files(): void
    {
        $photo = UploadedFile::fake()->image('cover.jpg');

        $images = UploadedImages::fromRequest(Request::create('/', 'POST', files: ['cover' => $photo]), 'cover');

        $this->assertSame([$photo], $images->items());
        $this->assertSame([], $images->removed());
    }
}
