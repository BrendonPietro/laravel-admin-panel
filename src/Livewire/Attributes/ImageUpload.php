<?php

namespace BrendonPietro\AdminPanel\Livewire\Attributes;

use Attribute;

/**
 * Marks an array property of a Livewire component as the images of an
 * <x-admin-panel::image-upload model="…">. Used with the WithImageUploads trait.
 *
 *     #[ImageUpload(max: 6, maxSize: 4096)]
 *     public array $photos = [];
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class ImageUpload
{
    /**
     * @param  int|null  $max  Most images, saved ones included (null: no limit). 1 means a single image.
     * @param  int  $maxSize  Largest file, in kilobytes.
     * @param  list<string>  $mimes  Accepted file extensions.
     */
    public function __construct(
        public readonly ?int $max = null,
        public readonly int $maxSize = 4096,
        public readonly array $mimes = ['jpg', 'jpeg', 'png', 'gif', 'webp'],
    ) {}

    public function multiple(): bool
    {
        return $this->max !== 1;
    }

    /**
     * The file input's accept attribute.
     */
    public function accept(): string
    {
        return implode(',', array_map(fn ($mime) => '.'.$mime, $this->mimes));
    }
}
