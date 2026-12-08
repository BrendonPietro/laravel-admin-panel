<?php

namespace BrendonPietro\AdminPanel\Tests\Livewire;

use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use Livewire\Component;

class OrdersComponent extends Component
{
    use InteractsWithFeedback;

    public function save(): void
    {
        $this->toast('success', 'Order saved.', title: 'Orders');
        $this->closeModal('edit-order');
    }

    public function edit(): void
    {
        $this->openModal('edit-order');
    }

    public function askToDelete(int $id): void
    {
        $this->confirmAction('delete', [$id], message: 'Delete order #'.$id.'?', variant: 'danger');
    }

    public function failWithUnknownType(): void
    {
        $this->toast('fatal', 'Nope');
    }

    public function render(): string
    {
        return '<div>Orders</div>';
    }
}
