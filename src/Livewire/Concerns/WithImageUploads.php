<?php

namespace BrendonPietro\AdminPanel\Livewire\Concerns;

use BrendonPietro\AdminPanel\Forms\UploadedImages;
use BrendonPietro\AdminPanel\Livewire\Attributes\ImageUpload;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;
use ReflectionClass;
use ReflectionProperty;

/**
 * Images of an <x-admin-panel::image-upload model="…"> kept in an array property.
 * Files go up one at a time to Livewire's temporary storage (WithFileUploads).
 *
 *     use WithImageUploads;
 *
 *     #[ImageUpload(max: 6, maxSize: 4096)]
 *     public array $photos = [];
 *
 *     public function mount(Product $product): void
 *     {
 *         $this->fillImages('photos', $product->photos->map(fn ($photo) => ['id' => $photo->id, 'url' => $photo->url]));
 *     }
 *
 *     public function save(): void
 *     {
 *         $images = $this->uploadedImages('photos'); // new files, kept ids, removed ids, in order
 *         // … store them …
 *         $this->resetImages('photos');
 *     }
 *
 * The property is changed only on the server (uploads and the image* actions):
 * the browser can't set it directly.
 *
 * @mixin Component
 */
trait WithImageUploads
{
    use WithFileUploads {
        _finishUpload as private finishLivewireUpload;
    }

    /**
     * Ids of saved images the user removed, by property.
     *
     * @var array<string, list<string>>
     */
    #[Locked]
    public array $removedImages = [];

    private bool $receivingImageUpload = false;

    /** @var array<class-string, array<string, ImageUpload>> */
    private static array $imageUploadDefinitions = [];

    /**
     * @return array<string, ImageUpload>
     */
    public static function imageUploadDefinitions(): array
    {
        return self::$imageUploadDefinitions[static::class] ??= collect((new ReflectionClass(static::class))->getProperties(ReflectionProperty::IS_PUBLIC))
            ->mapWithKeys(function (ReflectionProperty $property) {
                $attribute = $property->getAttributes(ImageUpload::class)[0] ?? null;

                return $attribute ? [$property->getName() => $attribute->newInstance()] : [];
            })
            ->all();
    }

    public function imageUploadDefinition(string $property): ImageUpload
    {
        $definition = static::imageUploadDefinitions()[$property] ?? null;

        abort_if($definition === null, 404);

        return $definition;
    }

    /**
     * Saved images to show when editing: items with id, url and (optional) alt.
     *
     * @param  iterable<array{id: int|string, url: string, alt?: string|null}|object>  $images
     */
    public function fillImages(string $property, iterable $images): void
    {
        $this->imageUploadDefinition($property);

        $items = [];

        foreach ($images as $image) {
            $id = (string) data_get($image, 'id');
            $url = (string) data_get($image, 'url');

            if ($id !== '' && $url !== '') {
                $items[] = ['key' => (string) Str::uuid(), 'id' => $id, 'url' => $url, 'alt' => (string) (data_get($image, 'alt') ?? '')];
            }
        }

        $this->{$property} = $items;
        $this->removedImages[$property] = [];
    }

    /**
     * What the user chose, for the app to store: the new files (TemporaryUploadedFile)
     * and the kept ids in the final order, plus the removed ids.
     */
    public function uploadedImages(string $property): UploadedImages
    {
        $this->imageUploadDefinition($property);

        $items = array_map(
            fn (array $item) => isset($item['file']) ? $item['file'] : $item['id'],
            $this->imageItems($property),
        );

        return UploadedImages::of($items, $this->removedImages[$property] ?? []);
    }

    /**
     * Empties the list after saving and deletes the temporary files still there.
     */
    public function resetImages(string $property): void
    {
        $this->imageUploadDefinition($property);

        foreach ($this->imageItems($property) as $item) {
            if (isset($item['file']) && $item['file']->exists()) {
                $item['file']->delete();
            }
        }

        $this->{$property} = [];
        $this->removedImages[$property] = [];
    }

    public function imageRemove(string $property, string $key): void
    {
        $this->imageUploadDefinition($property);
        $items = $this->imageItems($property);
        $index = $this->imageIndex($items, $key);

        if ($index === null) {
            return;
        }

        $this->discardImage($property, $items[$index]);
        array_splice($items, $index, 1);
        $this->{$property} = $items;
    }

    public function imageMove(string $property, string $key, int $step): void
    {
        $this->imageUploadDefinition($property);
        $index = $this->imageIndex($this->imageItems($property), $key);

        if ($index !== null) {
            $this->imageSort($property, $key, $index + $step);
        }
    }

    /**
     * Puts an image at a position (drag and drop, wire:sort). The first one is the cover.
     */
    public function imageSort(string $property, string $key, int $position): void
    {
        $this->imageUploadDefinition($property);
        $items = $this->imageItems($property);
        $index = $this->imageIndex($items, $key);

        if ($index === null || $position < 0 || $position >= count($items) || $position === $index) {
            return;
        }

        [$item] = array_splice($items, $index, 1);
        array_splice($items, $position, 0, [$item]);
        $this->{$property} = $items;
    }

    /**
     * Clears the messages about rejected files (before a new batch is sent).
     */
    public function imageClearErrors(string $property): void
    {
        $this->imageUploadDefinition($property);
        $this->resetErrorBag($property);
    }

    /**
     * Livewire's upload entry point, wrapped so only an upload can change the property.
     */
    public function _finishUpload($name, $tmpPath, $isMultiple, $append = true)
    {
        $this->receivingImageUpload = isset(static::imageUploadDefinitions()[$name]);

        try {
            $this->finishLivewireUpload($name, $tmpPath, $isMultiple, $append);
        } finally {
            $this->receivingImageUpload = false;
        }
    }

    public function updatingWithImageUploads($path, $value = null): void
    {
        $property = Str::before((string) $path, '.');

        if (isset(static::imageUploadDefinitions()[$property]) && ! $this->receivingImageUpload) {
            throw new LogicException("The images in [{$property}] are changed by uploads and the image actions only.");
        }
    }

    public function updatedWithImageUploads($path, $value = null): void
    {
        $property = Str::before((string) $path, '.');

        if (isset(static::imageUploadDefinitions()[$property])) {
            $this->acceptImages($property);
        }
    }

    /**
     * Turns the files Livewire just appended into items, rejecting the ones of the
     * wrong type or size and the ones over the limit (each with its own message).
     */
    protected function acceptImages(string $property): void
    {
        $definition = $this->imageUploadDefinition($property);
        $items = [];
        $arrived = [];

        foreach ((array) $this->{$property} as $item) {
            if ($item instanceof TemporaryUploadedFile) {
                $arrived[] = $item;
            } elseif (is_array($item) && isset($item['key'])) {
                $items[] = $item;
            }
        }

        if (! $definition->multiple() && $arrived !== []) {
            // A single image: the new one takes the place of the current one.
            foreach ($items as $item) {
                $this->discardImage($property, $item);
            }

            $items = [];
            $arrived = array_slice($arrived, -1);
        }

        foreach ($arrived as $file) {
            $problem = $this->imageProblem($file, $definition, count($items));

            if ($problem !== null) {
                $file->delete();
                $this->addError($property, $problem);

                continue;
            }

            $items[] = ['key' => (string) Str::uuid(), 'file' => $file];
        }

        $this->{$property} = $items;
    }

    protected function imageProblem(TemporaryUploadedFile $file, ImageUpload $definition, int $count): ?string
    {
        $name = $file->getClientOriginalName();
        $mimes = array_map('strtolower', $definition->mimes);
        $extensions = array_filter([strtolower((string) $file->guessExtension()), strtolower($file->getClientOriginalExtension())]);
        $jpeg = array_intersect($mimes, ['jpg', 'jpeg']) !== [] && array_intersect($extensions, ['jpg', 'jpeg']) !== [];

        if (! $jpeg && array_intersect($extensions, $mimes) === []) {
            return __('admin-panel::messages.upload_error_type', ['name' => $name, 'types' => Str::upper(implode(', ', $mimes))]);
        }

        if (! str_starts_with((string) $file->getMimeType(), 'image/')) {
            return __('admin-panel::messages.upload_error_type', ['name' => $name, 'types' => Str::upper(implode(', ', $mimes))]);
        }

        if ($file->getSize() > $definition->maxSize * 1024) {
            return __('admin-panel::messages.upload_error_size', ['name' => $name, 'size' => Number::fileSize($definition->maxSize * 1024)]);
        }

        if ($definition->multiple() && $definition->max !== null && $count >= $definition->max) {
            return __('admin-panel::messages.upload_error_count', ['name' => $name, 'max' => $definition->max]);
        }

        return null;
    }

    /**
     * The images as items: saved ones (key, id, url, alt) and new ones (key, file).
     *
     * @return list<array<string, mixed>>
     */
    protected function imageItems(string $property): array
    {
        return array_values(array_filter((array) $this->{$property}, fn ($item) => is_array($item) && isset($item['key'])));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function imageIndex(array $items, string $key): ?int
    {
        foreach ($items as $index => $item) {
            if ($item['key'] === $key) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function discardImage(string $property, array $item): void
    {
        if (isset($item['file']) && $item['file'] instanceof TemporaryUploadedFile) {
            $item['file']->delete();
        } elseif (isset($item['id'])) {
            $removed = $this->removedImages[$property] ?? [];
            $removed[] = (string) $item['id'];
            $this->removedImages[$property] = array_values(array_unique($removed));
        }
    }
}
