<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\Livewire\OrdersComponent;
use BrendonPietro\AdminPanel\Tests\TestCase;
use InvalidArgumentException;
use Livewire\Livewire;

class LivewireFeedbackTest extends TestCase
{
    public function test_toast_and_close_modal_are_dispatched_to_the_browser(): void
    {
        Livewire::test(OrdersComponent::class)
            ->call('save')
            ->assertDispatched('toast', type: 'success', message: 'Order saved.', title: 'Orders')
            ->assertDispatched('close-modal', name: 'edit-order');
    }

    public function test_open_modal_is_dispatched(): void
    {
        Livewire::test(OrdersComponent::class)
            ->call('edit')
            ->assertDispatched('open-modal', name: 'edit-order');
    }

    public function test_confirm_action_carries_the_component_method_to_call(): void
    {
        $component = Livewire::test(OrdersComponent::class);

        $component->call('askToDelete', 7)->assertDispatched('confirm-action', function (string $event, array $params) use ($component) {
            return $params['message'] === 'Delete order #7?'
                && $params['variant'] === 'danger'
                && $params['livewire'] === ['id' => $component->id(), 'method' => 'delete', 'params' => [7]]
                && ! array_key_exists('title', $params);
        });
    }

    public function test_unknown_toast_types_fail_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Livewire::test(OrdersComponent::class)->call('failWithUnknownType');
    }
}
