<?php

namespace BrendonPietro\AdminPanel\Tests\Livewire;

use BrendonPietro\AdminPanel\Livewire\Attributes\ImageUpload;
use BrendonPietro\AdminPanel\Livewire\Concerns\WithImageUploads;
use Illuminate\Http\UploadedFile;
use Livewire\Component;

class GalleryComponent extends Component
{
    use WithImageUploads;

    #[ImageUpload(max: 3, maxSize: 100)]
    public array $photos = [];

    #[ImageUpload(max: 1)]
    public array $cover = [];

    public array $result = [];

    public function mount(array $saved = []): void
    {
        $this->fillImages('photos', $saved);
    }

    public function save(): void
    {
        $images = $this->uploadedImages('photos');

        $this->result = [
            'items' => array_map(fn ($item) => $item instanceof UploadedFile ? 'new:'.$item->getClientOriginalName() : 'existing:'.$item, $images->items()),
            'kept' => $images->kept(),
            'removed' => $images->removed(),
            'new' => count($images->newFiles()),
        ];
    }

    public function done(): void
    {
        $this->resetImages('photos');
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-admin-panel::image-upload model="photos" label="Photos" />
                <x-admin-panel::image-upload model="cover" label="Cover" />
            </div>
            BLADE;
    }
}
