<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\Livewire\RepeaterComponent;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;

class LivewireRepeaterTest extends TestCase
{
    private function rows(): array
    {
        return [
            ['item' => 'Flour', 'quantity' => 2, 'price' => 5, 'cost' => 10],
            ['item' => 'Sugar', 'quantity' => 1, 'price' => 4, 'cost' => 4],
            ['item' => 'Eggs', 'quantity' => 12, 'price' => 1, 'cost' => 12],
        ];
    }

    private function keys(Testable $test, string $property = 'items'): array
    {
        return array_map('strval', array_keys($test->get($property)));
    }

    private function values(Testable $test, string $column = 'item'): array
    {
        return array_column(array_values($test->get('items')), $column);
    }

    public function test_rows_are_keyed_by_a_stable_uuid_and_filled_to_the_minimum_on_mount(): void
    {
        $test = Livewire::test(RepeaterComponent::class);

        $this->assertCount(1, $test->get('items'), 'min: 1 adds a blank row');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f-]{27}$/', $this->keys($test)[0]);
        $this->assertSame(['item' => '', 'quantity' => null, 'price' => null, 'cost' => null], array_values($test->get('items'))[0]);
        $this->assertCount(1, $test->get('notes'), 'initialRow starts with one blank row');
        $this->assertSame([], $test->get('tags'), 'no minimum and no initial row');

        $keys = $this->keys($test);
        $test->call('$refresh');
        $this->assertSame($keys, $this->keys($test), 'keys survive the next requests');
    }

    public function test_a_plain_list_given_on_mount_keeps_its_values_and_order(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);

        $this->assertSame(['Flour', 'Sugar', 'Eggs'], $this->values($test));
        $this->assertCount(3, array_unique($this->keys($test)));
    }

    public function test_adding_keeps_the_keys_and_values_of_the_other_rows(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => array_slice($this->rows(), 0, 2)]);
        $keys = $this->keys($test);

        $test->call('repeaterAdd', 'items');

        $this->assertSame(['Flour', 'Sugar', ''], $this->values($test));
        $this->assertSame($keys, array_slice($this->keys($test), 0, 2));
        $new = $this->keys($test)[2];
        $this->assertNotContains($new, $keys);
        $this->assertSame([['items', $new, null]], $test->get('hookCalls'), 'the hook runs for the new row');
    }

    public function test_adding_stops_at_the_maximum(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);

        $test->call('repeaterAdd', 'items');

        $this->assertCount(3, $test->get('items'));
        $this->assertStringContainsString('x-ref="add" disabled', $test->html());
    }

    public function test_removing_by_key_keeps_the_other_rows(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);
        [$flour, $sugar, $eggs] = $this->keys($test);

        $test->call('repeaterRemove', 'items', $sugar);

        $this->assertSame(['Flour', 'Eggs'], $this->values($test));
        $this->assertSame([$flour, $eggs], $this->keys($test));
        $this->assertSame(12, $test->get('items')[$eggs]['quantity'], 'the paths of the other rows do not change');
    }

    public function test_removing_stops_at_the_minimum(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => [$this->rows()[0]]]);

        $test->call('repeaterRemove', 'items', $this->keys($test)[0]);

        $this->assertSame(['Flour'], $this->values($test));
        $this->assertMatchesRegularExpression('/ap-repeater__remove" disabled/', $test->html());
    }

    public function test_moving_and_dragging_keep_keys_and_values_together(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);
        [$flour, $sugar, $eggs] = $this->keys($test);

        $test->call('repeaterMove', 'items', $eggs, -1);
        $this->assertSame(['Flour', 'Eggs', 'Sugar'], $this->values($test));
        $this->assertSame([$flour, $eggs, $sugar], $this->keys($test));

        $test->call('repeaterSort', 'items', $sugar, 0);
        $this->assertSame(['Sugar', 'Flour', 'Eggs'], $this->values($test));
        $this->assertSame([$sugar, $flour, $eggs], $this->keys($test));
        $this->assertSame(4, $test->get('items')[$sugar]['cost']);

        // Out of the list, or an unknown key: nothing changes.
        $test->call('repeaterMove', 'items', $sugar, -1)
            ->call('repeaterSort', 'items', $eggs, 9)
            ->call('repeaterRemove', 'items', 'unknown');
        $this->assertSame([$sugar, $flour, $eggs], $this->keys($test));

        // The rendered rows follow the new order.
        $html = $test->html();
        $this->assertTrue(strpos($html, 'ap-repeater-items-'.$sugar) < strpos($html, 'ap-repeater-items-'.$flour));
        $this->assertTrue(strpos($html, 'ap-repeater-items-'.$flour) < strpos($html, 'ap-repeater-items-'.$eggs));
    }

    public function test_changing_a_field_calls_the_row_hook_to_recalculate(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);
        $sugar = $this->keys($test)[1];

        $test->set("items.{$sugar}.quantity", 3);

        $this->assertSame([['items', $sugar, 'quantity']], $test->get('hookCalls'));
        $this->assertSame(12, $test->get('items')[$sugar]['cost']);
        $test->assertSee('Line cost: 12')->assertSee('Total: 34');
    }

    public function test_other_properties_do_not_call_the_row_hook(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);

        $test->set('saved', ['x']);

        $this->assertSame([], $test->get('hookCalls'));
    }

    public function test_the_browser_cannot_add_replace_or_drop_rows_directly(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);
        $flour = $this->keys($test)[0];

        foreach (['items' => [], 'items.'.$flour => ['item' => 'x'], 'items.ghost-row-key.item' => 'x'] as $path => $value) {
            try {
                $test->set($path, $value);
                $this->fail("[{$path}] was changed from the browser.");
            } catch (LogicException $exception) {
                $this->assertStringContainsString('repeater actions only', $exception->getMessage());
            }
        }

        $this->assertSame(['Flour', 'Sugar', 'Eggs'], $this->values($test));
    }

    public function test_validation_errors_are_shown_on_each_row_and_stay_with_it(): void
    {
        $rows = $this->rows();
        $rows[1]['quantity'] = 0;
        $rows[2]['item'] = '';

        $test = Livewire::test(RepeaterComponent::class, ['items' => $rows]);
        [$flour, $sugar, $eggs] = $this->keys($test);

        $test->call('save')->assertHasErrors(["items.{$sugar}.quantity", "items.{$eggs}.item"])->assertHasNoErrors(["items.{$flour}.quantity"]);
        $this->assertMatchesRegularExpression('/name="items\.'.$sugar.'\.quantity"[^>]*aria-invalid="true"/', $test->html());

        // Moving rows keeps each error on its row.
        $test->call('repeaterSort', 'items', $eggs, 0);
        $test->assertHasErrors(["items.{$sugar}.quantity", "items.{$eggs}.item"]);
        $this->assertMatchesRegularExpression('/name="items\.'.$eggs.'\.item"[^>]*aria-invalid="true"/', $test->html());

        // A removed row takes its errors away.
        $test->call('repeaterRemove', 'items', $sugar);
        $test->assertHasErrors(["items.{$eggs}.item"])->assertHasNoErrors(["items.{$sugar}.quantity"]);
    }

    public function test_fields_keep_their_declared_type_after_editing_moving_and_adding(): void
    {
        // The app gave ints; the browser sends strings.
        $test = Livewire::test(RepeaterComponent::class, ['items' => [
            ['item' => 'Flour', 'quantity' => '2', 'price' => 5, 'cost' => 10],
            ['item' => 'Sugar', 'quantity' => 1, 'price' => '4', 'cost' => 4],
        ]]);
        [$flour, $sugar] = $this->keys($test);

        $types = function () use ($test): array {
            return array_map(fn (array $row) => array_map('get_debug_type', $row), array_values($test->get('items')));
        };
        $typed = ['item' => 'string', 'quantity' => 'int', 'price' => 'int', 'cost' => 'int'];

        $this->assertSame([$typed, $typed], $types(), 'mount casts what the app gave');

        $test->set("items.{$sugar}.quantity", '10');
        $this->assertSame(10, $test->get('items')[$sugar]['quantity']);
        $this->assertSame(40, $test->get('items')[$sugar]['cost'], 'the row hook already sees an int');
        $this->assertSame([$typed, $typed], $types(), 'an edited field has the same type as one that was not edited');

        $test->call('repeaterMove', 'items', $sugar, -1);
        $this->assertSame([$typed, $typed], $types(), 'after moving');

        $test->call('repeaterAdd', 'items');
        $blank = ['item' => 'string', 'quantity' => 'null', 'price' => 'null', 'cost' => 'null'];
        $this->assertSame([$typed, $typed, $blank], $types(), 'after adding');

        $new = $this->keys($test)[2];
        $test->set("items.{$new}.item", 'Eggs')->set("items.{$new}.quantity", ' 12 ')->set("items.{$new}.price", '1');
        $this->assertSame([$typed, $typed, $typed], $types(), 'a new row typed in the browser');

        $test->set("items.{$flour}.quantity", '');
        $this->assertNull($test->get('items')[$flour]['quantity'], 'a cleared field is null, not 0 or ""');

        $test->set("items.{$flour}.quantity", '3')->call('save')->assertHasNoErrors();
        $this->assertSame([
            ['item' => 'Sugar', 'quantity' => 10, 'price' => 4, 'cost' => 40],
            ['item' => 'Flour', 'quantity' => 3, 'price' => 5, 'cost' => 15],
            ['item' => 'Eggs', 'quantity' => 12, 'price' => 1, 'cost' => 12],
        ], $test->get('saved'), 'repeaterRows() gives the same types for every row');
    }

    public function test_a_value_that_is_not_of_the_type_is_left_for_validation(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => array_slice($this->rows(), 0, 1)]);
        $flour = $this->keys($test)[0];

        $test->set("items.{$flour}.quantity", '2.5');
        $this->assertSame('2.5', $test->get('items')[$flour]['quantity'], 'not rounded or cut to 2');

        $test->set("items.{$flour}.quantity", 'abc')->call('save')->assertHasErrors(["items.{$flour}.quantity"]);
    }

    public function test_the_app_gets_the_rows_as_a_plain_list(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => array_slice($this->rows(), 0, 2)]);

        $test->call('repeaterMove', 'items', $this->keys($test)[1], -1)->call('save');

        $this->assertSame([
            ['item' => 'Sugar', 'quantity' => 1, 'price' => 4, 'cost' => 4],
            ['item' => 'Flour', 'quantity' => 2, 'price' => 5, 'cost' => 10],
        ], $test->get('saved'));
    }

    public function test_only_repeater_properties_can_be_changed_by_the_row_actions(): void
    {
        Livewire::test(RepeaterComponent::class)->call('repeaterAdd', 'hookCalls')->assertStatus(404);
    }

    public function test_rows_render_with_their_key_texts_summary_and_footer(): void
    {
        $test = Livewire::test(RepeaterComponent::class, ['items' => array_slice($this->rows(), 0, 2)]);
        [$flour, $sugar] = $this->keys($test);
        $html = $test->html();

        $this->assertStringContainsString('wire:key="ap-repeater-items-'.$flour.'"', $html);
        $this->assertMatchesRegularExpression('/x-sort:item="(&#039;|\')'.$sugar.'(&#039;|\')"/', $html, 'the key as a JS string');
        $this->assertStringContainsString('x-sort="sort($key, $position)"', $html);
        $this->assertStringContainsString('wire:model.live="items.'.$sugar.'.quantity"', $html);
        $this->assertStringContainsString('Line 2', $html);
        $this->assertStringContainsString('aria-label="Remove line 2"', $html);
        $this->assertStringContainsString('Add line', $html);
        $this->assertStringContainsString('<div class="ap-repeater__summary">Line cost: 4</div>', $html);
        $this->assertStringContainsString('<div class="ap-repeater__total">Total: 14</div>', $html);
        $this->assertMatchesRegularExpression('/data-action="up" disabled[^>]*Move item 1 up/', $html);
        $this->assertMatchesRegularExpression('/data-action="down" disabled[^>]*Move item 2 down/', $html);

        // An empty list says so; a list that can't be sorted has no move buttons.
        $this->assertStringContainsString('No items yet.', $html);
        $test->call('repeaterAdd', 'tags');
        $this->assertSame(2, substr_count($test->html(), 'data-action="up"'), 'only the two item rows have move buttons');
        $this->assertStringContainsString('wire:key="ap-repeater-tags-'.$this->keys($test, 'tags')[0].'"', $test->html());
    }

    public function test_livewire_morph_markers_stay_balanced(): void
    {
        // Each opening marker needs its closing one, or Livewire's morph stops halfway
        // (rows update, the footer total doesn't).
        $test = Livewire::test(RepeaterComponent::class, ['items' => $this->rows()]);
        $test->call('repeaterAdd', 'tags')->call('repeaterRemove', 'items', $this->keys($test)[0]);

        $html = $test->html();
        $this->assertSame(substr_count($html, '<!--[if BLOCK]>'), substr_count($html, '<!--[if ENDBLOCK]>'));
        $this->assertStringContainsString('Total: 16', $html);
    }

    public function test_the_texts_of_the_row_buttons_are_translated(): void
    {
        $this->app->setLocale('pt_BR');

        $html = Livewire::test(RepeaterComponent::class)->html();

        $this->assertStringContainsString('Mover item 1 para cima', $html);
    }
}
