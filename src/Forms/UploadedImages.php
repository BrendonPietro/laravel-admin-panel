<?php

namespace BrendonPietro\AdminPanel\Forms;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Reads what an <x-admin-panel::image-upload> sent: the new files, the images
 * that were already saved, the ones removed, and the order chosen by the user.
 *
 *     $images = UploadedImages::fromRequest($request, 'photos');
 *
 *     foreach ($images->items() as $position => $item) {
 *         $item instanceof UploadedFile
 *             ? $product->photos()->create(['path' => $item->store('photos'), 'position' => $position])
 *             : $product->photos()->whereKey($item)->update(['position' => $position]);
 *     }
 *
 *     $product->photos()->whereKey($images->removed())->delete();
 *
 * In Livewire, WithImageUploads::uploadedImages() gives the same object, with
 * Livewire's temporary files as the new files.
 */
final class UploadedImages
{
    /**
     * @param  list<UploadedFile|string>  $items
     * @param  list<string>  $removed
     */
    private function __construct(
        private readonly array $items,
        private readonly array $removed,
    ) {}

    /**
     * @param  list<UploadedFile|string>  $items  New files and ids of saved images, in order.
     * @param  list<string>  $removed  Ids of saved images removed.
     */
    public static function of(array $items, array $removed = []): self
    {
        $items = array_values(array_filter(
            array_map(fn ($item) => $item instanceof UploadedFile ? $item : (string) $item, $items),
            fn ($item) => $item !== '',
        ));

        return new self($items, array_values(array_unique(array_map('strval', $removed))));
    }

    public static function fromRequest(Request $request, string $name): self
    {
        $files = $request->file($name) ?? [];
        $files = array_values(array_filter(
            $files instanceof UploadedFile ? [$files] : (array) $files,
            fn ($file) => $file instanceof UploadedFile,
        ));

        $order = array_map('strval', (array) $request->input($name.'_order', []));
        $removed = array_values(array_unique(array_map('strval', (array) $request->input($name.'_removed', []))));

        $items = [];
        $usedFiles = [];

        foreach ($order as $token) {
            [$kind, $value] = array_pad(explode(':', $token, 2), 2, '');

            if ($kind === 'existing' && $value !== '' && ! in_array($value, $removed, true) && ! in_array($value, $items, true)) {
                $items[] = $value;
            } elseif ($kind === 'new' && ctype_digit($value) && isset($files[(int) $value]) && ! isset($usedFiles[(int) $value])) {
                $items[] = $files[(int) $value];
                $usedFiles[(int) $value] = true;
            }
        }

        // Files the order does not mention (e.g. sent without JavaScript) go last.
        foreach ($files as $index => $file) {
            if (! isset($usedFiles[$index])) {
                $items[] = $file;
            }
        }

        return new self($items, $removed);
    }

    /**
     * Everything to keep, in the order chosen: new files and ids of saved images.
     *
     * @return list<UploadedFile|string>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * @return list<UploadedFile>
     */
    public function newFiles(): array
    {
        return array_values(array_filter($this->items, fn ($item) => $item instanceof UploadedFile));
    }

    /**
     * Ids of saved images that are kept, in the order chosen.
     *
     * @return list<string>
     */
    public function kept(): array
    {
        return array_values(array_filter($this->items, 'is_string'));
    }

    /**
     * Ids of saved images the user removed.
     *
     * @return list<string>
     */
    public function removed(): array
    {
        return $this->removed;
    }
}
