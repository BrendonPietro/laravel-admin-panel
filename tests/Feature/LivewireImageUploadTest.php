<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\Livewire\GalleryComponent;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

class LivewireImageUploadTest extends TestCase
{
    private function saved(): array
    {
        return [
            ['id' => 10, 'url' => 'https://example.test/10.jpg', 'alt' => 'Front'],
            ['id' => 11, 'url' => 'https://example.test/11.jpg'],
        ];
    }

    private function keys(Testable $test, string $property = 'photos'): array
    {
        return array_column($test->get($property), 'key');
    }

    /**
     * What each item is: "existing:<id>" or "new:<file name>".
     */
    private function summary(Testable $test, string $property = 'photos'): array
    {
        return array_map(
            fn (array $item) => isset($item['file']) ? 'new:'.$item['file']->getClientOriginalName() : 'existing:'.$item['id'],
            $test->get($property),
        );
    }

    public function test_saved_images_are_listed_when_editing(): void
    {
        $test = Livewire::test(GalleryComponent::class, ['saved' => $this->saved()]);

        $this->assertSame(['existing:10', 'existing:11'], $this->summary($test));
        $this->assertCount(2, array_unique($this->keys($test)));
        $test->assertSeeHtml('src="https://example.test/10.jpg" alt="Front"')
            ->assertSeeHtml('alt="Image 2"')
            ->assertSeeHtml('wire:key="ap-upload-photos-'.$this->keys($test)[0].'"')
            ->assertSee('Cover')
            ->assertSee('Up to 3 images')
            ->assertSee('up to 100 KB each');
    }

    public function test_a_valid_image_is_kept_with_a_preview(): void
    {
        $test = Livewire::test(GalleryComponent::class, ['saved' => $this->saved()])
            ->upload('photos', [UploadedFile::fake()->image('cake.jpg', 40, 40)->size(50)]);

        $test->assertHasNoErrors();
        $this->assertSame(['existing:10', 'existing:11', 'new:cake.jpg'], $this->summary($test));
        $this->assertInstanceOf(TemporaryUploadedFile::class, $test->get('photos')[2]['file']);
        $this->assertStringContainsString('livewire', $this->previewUrl($test, 2));
    }

    public function test_a_file_of_another_type_is_refused_with_its_own_message(): void
    {
        $test = Livewire::test(GalleryComponent::class)
            ->upload('photos', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]);

        $test->assertHasErrors('photos');
        $this->assertSame([], $test->get('photos'));
        $this->assertSame(['notes.pdf: this file type is not accepted (JPG, JPEG, PNG, GIF, WEBP).'], $test->errors()->get('photos'));
        $test->assertSeeHtml('<li data-server-error>notes.pdf: this file type is not accepted (JPG, JPEG, PNG, GIF, WEBP).</li>');
    }

    public function test_a_file_renamed_to_look_like_an_image_is_refused(): void
    {
        $test = Livewire::test(GalleryComponent::class)
            ->upload('photos', [UploadedFile::fake()->create('fake.jpg', 10, 'text/plain')]);

        $this->assertSame([], $test->get('photos'));
        $this->assertSame(['fake.jpg: this file type is not accepted (JPG, JPEG, PNG, GIF, WEBP).'], $test->errors()->get('photos'));
    }

    public function test_a_file_too_large_is_refused(): void
    {
        $test = Livewire::test(GalleryComponent::class)
            ->upload('photos', [UploadedFile::fake()->image('big.png')->size(150)]);

        $this->assertSame([], $test->get('photos'));
        $this->assertSame(['big.png: the file is larger than 100 KB.'], $test->errors()->get('photos'));
    }

    public function test_files_over_the_limit_are_refused_one_by_one(): void
    {
        $test = Livewire::test(GalleryComponent::class, ['saved' => $this->saved()])
            ->upload('photos', [UploadedFile::fake()->image('third.jpg')])
            ->upload('photos', [UploadedFile::fake()->image('fourth.jpg')]);

        $this->assertSame(['existing:10', 'existing:11', 'new:third.jpg'], $this->summary($test));
        $this->assertSame(['fourth.jpg: the limit is 3 images.'], $test->errors()->get('photos'));
        $this->assertMatchesRegularExpression('/class="ap-upload__drop"\s+hidden/', $test->html(), 'the drop zone hides when full');

        $test->call('imageClearErrors', 'photos')->assertHasNoErrors();
    }

    public function test_the_messages_of_each_refused_file_add_up(): void
    {
        $test = Livewire::test(GalleryComponent::class)
            ->upload('photos', [UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')])
            ->upload('photos', [UploadedFile::fake()->image('ok.webp')])
            ->upload('photos', [UploadedFile::fake()->image('b.gif')->size(500)]);

        $this->assertSame(['new:ok.webp'], $this->summary($test));
        $this->assertCount(2, $test->errors()->get('photos'));
    }

    public function test_removing_and_reordering_give_the_app_the_final_list(): void
    {
        $test = Livewire::test(GalleryComponent::class, ['saved' => $this->saved()])
            ->upload('photos', [UploadedFile::fake()->image('new.jpg')]);
        [$front, $back, $new] = $this->keys($test);

        $test->call('imageMove', 'photos', $new, -1)      // 10, new, 11
            ->call('imageSort', 'photos', $back, 0)       // 11, 10, new
            ->call('imageRemove', 'photos', $front)       // 11, new
            ->call('save');

        $this->assertSame([
            'items' => ['existing:11', 'new:new.jpg'],
            'kept' => ['11'],
            'removed' => ['10'],
            'new' => 1,
        ], $test->get('result'));
        $this->assertSame([$back, $new], $this->keys($test));
    }

    public function test_removing_a_new_image_deletes_its_temporary_file(): void
    {
        $test = Livewire::test(GalleryComponent::class)
            ->upload('photos', [UploadedFile::fake()->image('gone.jpg')]);
        $file = $test->get('photos')[0]['file'];

        $this->assertTrue($file->exists());

        $test->call('imageRemove', 'photos', $this->keys($test)[0])->call('save');

        $this->assertFalse($file->exists());
        $this->assertSame(['items' => [], 'kept' => [], 'removed' => [], 'new' => 0], $test->get('result'));
    }

    public function test_reset_after_saving_clears_the_list_and_the_temporary_files(): void
    {
        $test = Livewire::test(GalleryComponent::class, ['saved' => $this->saved()])
            ->upload('photos', [UploadedFile::fake()->image('stored.jpg')]);
        $file = $test->get('photos')[2]['file'];

        $test->call('imageRemove', 'photos', $this->keys($test)[0])->call('done');

        $this->assertFalse($file->exists());
        $this->assertSame([], $test->get('photos'));
        $this->assertSame([], $test->get('removedImages')['photos']);
    }

    public function test_a_single_image_is_replaced_by_the_new_one(): void
    {
        $test = Livewire::test(GalleryComponent::class)
            ->upload('cover', [UploadedFile::fake()->image('first.jpg')]);
        $first = $test->get('cover')[0]['file'];

        $test->upload('cover', [UploadedFile::fake()->image('second.jpg')]);

        $this->assertSame(['new:second.jpg'], $this->summary($test, 'cover'));
        $this->assertFalse($first->exists());
        $this->assertSame(0, substr_count($test->html(), 'x-sort="sort('), 'a single image (the only list shown) is not sortable');
    }

    public function test_the_browser_cannot_change_the_images_directly(): void
    {
        $test = Livewire::test(GalleryComponent::class, ['saved' => $this->saved()]);

        try {
            $test->set('photos', [['key' => 'x', 'id' => '99', 'url' => 'https://example.test/99.jpg']]);
            $this->fail('The images were changed from the browser.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('[photos]', $exception->getMessage());
        }

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $test->set('removedImages', ['photos' => ['99']]);
    }

    public function test_only_image_properties_can_be_changed_by_the_image_actions(): void
    {
        Livewire::test(GalleryComponent::class)->call('imageRemove', 'result', 'x')->assertStatus(404);
    }

    public function test_livewire_morph_markers_stay_balanced(): void
    {
        $test = Livewire::test(GalleryComponent::class, ['saved' => $this->saved()])
            ->upload('photos', [UploadedFile::fake()->image('new.jpg')])
            ->upload('photos', [UploadedFile::fake()->create('bad.pdf', 1, 'application/pdf')]);

        $html = $test->html();
        $this->assertSame(substr_count($html, '<!--[if BLOCK]>'), substr_count($html, '<!--[if ENDBLOCK]>'));
        $this->assertMatchesRegularExpression('/x-sort:item="(&#039;|\')'.$this->keys($test)[0].'(&#039;|\')"/', $html, 'the key as a JS string');
        $this->assertStringContainsString('x-sort="sort($key, $position)"', $html);
    }

    public function test_the_texts_are_translated(): void
    {
        $this->app->setLocale('pt_BR');

        $test = Livewire::test(GalleryComponent::class)
            ->upload('photos', [UploadedFile::fake()->create('notas.pdf', 1, 'application/pdf')]);

        $this->assertSame(['notas.pdf: tipo de arquivo não aceito (JPG, JPEG, PNG, GIF, WEBP).'], $test->errors()->get('photos'));
        $test->assertSee('Até 3 imagens')->assertSee('até 100 KB cada');
    }

    private function previewUrl(Testable $test, int $index): string
    {
        preg_match_all('/<img class="ap-upload__image" src="([^"]+)"/', $test->html(), $matches);

        return html_entity_decode($matches[1][$index] ?? '');
    }
}
