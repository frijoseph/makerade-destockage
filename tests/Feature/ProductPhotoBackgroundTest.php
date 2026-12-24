<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\ProductPhotoEdit;
use App\Models\Setting;
use App\Models\User;
use App\Support\Media\BackgroundRemover;
use App\Support\Media\ProductPhotoStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductPhotoBackgroundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.catalog_from_db' => true]);
        Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * A 400 x 400 studio photo: flat backdrop with a red "bottle" (and a white label inside it).
     */
    private function photo(string $backdrop = 'ffffff', string $format = 'jpeg'): string
    {
        $image = imagecreatetruecolor(400, 400);
        imagefill($image, 0, 0, (int) hexdec($backdrop));
        imagefilledrectangle($image, 120, 60, 270, 340, 0xC01010);
        imagefilledrectangle($image, 150, 160, 240, 220, 0xFFFFFF);
        ob_start();
        $format === 'png' ? imagepng($image) : imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    private function productWithPhoto(string $backdrop = 'ffffff'): Product
    {
        Storage::disk('public')->put('media/root/original.jpg', $this->photo($backdrop));

        return Product::factory()->create(['image' => 'media/root/original.jpg']);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function pixel(string $binary, int $x, int $y): array
    {
        $image = imagecreatefromstring($binary);
        $value = imagecolorat($image, $x, $y);

        return [($value >> 16) & 0xFF, ($value >> 8) & 0xFF, $value & 0xFF];
    }

    public function test_the_page_is_reachable_from_the_menu(): void
    {
        $this->productWithPhoto();

        $this->get(route('admin.photos.index'))->assertOk()->assertSee('Fond des photos')->assertSee('Non traités');
        $this->get(route('admin.dashboard'))->assertSee(route('admin.photos.index'), false);
    }

    public function test_remover_replaces_a_coloured_background_and_centres_the_product_with_even_margins(): void
    {
        $result = BackgroundRemover::process($this->photo('cfe0f0'), ['background' => '#FFFFFF', 'margin' => 10, 'intact' => false], 1600, 95, false);

        $this->assertFalse($result['cropped_only']);
        $this->assertSame($result['width'], $result['height']);
        $this->assertSame([255, 255, 255], $this->pixel($result['contents'], 2, 2));
        $this->assertSame([255, 255, 255], $this->pixel($result['contents'], $result['width'] - 3, $result['height'] - 3));

        $centre = intdiv($result['width'], 2);
        [$red] = $this->pixel($result['contents'], $centre, intdiv($result['height'], 2) - 40);
        $this->assertGreaterThan(150, $red);

        // 150 x 280 px product, 10 % margin: the canvas is 350 px and the product is not resized.
        $this->assertEqualsWithDelta(350, $result['width'], 20);
        $this->assertSame('image/jpeg', $result['mime']);
    }

    public function test_remover_only_recentres_a_photo_whose_background_is_already_white(): void
    {
        $result = BackgroundRemover::process($this->photo('ffffff'), [], 1600, 95, true);

        $this->assertTrue($result['cropped_only']);
        $this->assertSame('image/webp', $result['mime']);
        $this->assertSame([255, 255, 255], $this->pixel($result['contents'], 1, 1));
    }

    public function test_intact_mode_keeps_every_product_pixel_and_encodes_without_loss(): void
    {
        $source = $this->photo('cfe0f0', 'png');
        $result = BackgroundRemover::process($source, ['mode' => 'cut', 'margin' => 10], 400, 50, true);

        $this->assertSame('image/webp', $result['mime']);
        $this->assertSame($result['width'], $result['height']);
        $this->assertGreaterThan(300, $result['width']);

        $original = imagecreatefromstring($source);
        $output = imagecreatefromstring($result['contents']);
        [$firstX, $firstY] = [PHP_INT_MAX, PHP_INT_MAX];

        for ($y = 0; $y < $result['height']; $y++) {
            for ($x = 0; $x < $result['width']; $x++) {
                $pixel = imagecolorat($output, $x, $y) & 0xFFFFFF;

                if ($pixel === 0xC01010) {
                    [$firstX, $firstY] = [min($firstX, $x), min($firstY, $y)];
                }
            }
        }

        $offsetX = $firstX - 120;
        $offsetY = $firstY - 60;
        $compared = 0;

        for ($x = 125; $x < 265; $x += 3) {
            for ($y = 65; $y < 335; $y += 3) {
                $this->assertSame(imagecolorat($original, $x, $y) & 0xFFFFFF, imagecolorat($output, $x + $offsetX, $y + $offsetY) & 0xFFFFFF);
                $compared++;
            }
        }

        $this->assertGreaterThan(1000, $compared);
    }

    private function maskPng(int $width = 400, int $height = 400): string
    {
        $mask = imagecreatetruecolor($width, $height);
        imagefilledrectangle($mask, 120, 60, 270, 340, 0xFFFFFF);
        ob_start();
        imagepng($mask);

        return (string) ob_get_clean();
    }

    public function test_a_mask_from_the_local_tool_creates_an_intact_proposal_on_any_backdrop(): void
    {
        $product = $this->productWithPhoto('9aa0a6');
        $file = UploadedFile::fake()->createWithContent('mask.png', $this->maskPng());

        $this->postJson(route('admin.photos.mask', $product), ['mask' => $file, 'margin' => 8])->assertOk();

        $edit = $product->refresh()->photoEdit;
        $this->assertSame('pending', $edit->status);
        $this->assertSame('model', $edit->settings['engine']);
        $this->assertFalse($edit->risky);
        $this->assertSame('media/root/original.jpg', $product->image);

        $output = imagecreatefromstring(Storage::disk('public')->get($edit->preview_path));
        $this->assertSame(0xFFFFFF, imagecolorat($output, 2, 2) & 0xFFFFFF);
    }

    public function test_a_mask_of_another_size_is_refused_with_a_clear_message(): void
    {
        $product = $this->productWithPhoto();
        $file = UploadedFile::fake()->createWithContent('mask.png', $this->maskPng(200, 200));

        $this->postJson(route('admin.photos.mask', $product), ['mask' => $file])->assertStatus(422);
        $this->assertNull($product->refresh()->photoEdit?->preview_path);
    }

    public function test_the_selected_photos_are_exported_in_a_zip_named_after_the_product_ids(): void
    {
        $product = $this->productWithPhoto();

        $response = $this->get(route('admin.photos.export', ['ids' => [$product->id]]));

        $response->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $this->assertNotFalse($zip->locateName($product->id.'.jpg'));
        $zip->close();

        $this->get(route('admin.photos.export'))->assertRedirect();
    }

    public function test_remover_never_enlarges_the_product_and_caps_the_canvas(): void
    {
        $result = BackgroundRemover::process($this->photo('cfe0f0'), ['margin' => 8, 'intact' => false], 200, 90, false);

        $this->assertSame(200, $result['width']);
    }

    public function test_remover_uses_the_background_colour_chosen(): void
    {
        $result = BackgroundRemover::process($this->photo('cfe0f0'), ['background' => '#F2F2F2'], 1600, 95, false);

        $corner = $this->pixel($result['contents'], 2, 2);
        $this->assertEqualsWithDelta(242, $corner[0], 2);
    }

    public function test_remover_refuses_a_photo_with_no_product(): void
    {
        $image = imagecreatetruecolor(100, 100);
        imagefill($image, 0, 0, 0xFFFFFF);
        ob_start();
        imagepng($image);
        $blank = (string) ob_get_clean();

        $this->expectException(\RuntimeException::class);
        BackgroundRemover::process($blank, ['mode' => 'cut']);
    }

    public function test_processing_creates_a_proposal_and_keeps_the_original_online(): void
    {
        $product = $this->productWithPhoto('cfe0f0');

        $this->postJson(route('admin.photos.process', $product), ['tolerance' => 24])
            ->assertOk()->assertJsonPath('status', 'pending');

        $edit = $product->refresh()->photoEdit;
        $this->assertSame('media/root/original.jpg', $product->image);
        $this->assertSame(ProductPhotoEdit::PENDING, $edit->status);
        Storage::disk('public')->assertExists($edit->preview_path);
        Storage::disk('public')->assertExists($edit->source_path);
        $this->assertSame($this->photo('cfe0f0'), Storage::disk('public')->get($edit->source_path));
    }

    public function test_approving_puts_the_new_photo_online_and_files_it_in_the_library(): void
    {
        $product = $this->productWithPhoto('cfe0f0');
        $this->postJson(route('admin.photos.process', $product))->assertOk();

        $this->post(route('admin.photos.approve', $product))->assertRedirect();

        $product->refresh();
        $edit = $product->photoEdit;
        $this->assertNotSame('media/root/original.jpg', $product->image);
        $this->assertSame($edit->applied_path, $product->image);
        $this->assertSame(ProductPhotoEdit::APPROVED, $edit->status);
        $this->assertNull($edit->preview_path);
        $this->assertTrue(MediaFile::query()->where('path', $product->image)->exists());
        Storage::disk('public')->assertExists('media/root/original.jpg');
    }

    public function test_rejecting_discards_the_proposal_and_changes_nothing_online(): void
    {
        $product = $this->productWithPhoto('cfe0f0');
        $this->postJson(route('admin.photos.process', $product))->assertOk();
        $preview = $product->refresh()->photoEdit->preview_path;

        $this->post(route('admin.photos.reject', $product))->assertRedirect();

        $this->assertSame('media/root/original.jpg', $product->refresh()->image);
        $this->assertSame(ProductPhotoEdit::REJECTED, $product->photoEdit->status);
        Storage::disk('public')->assertMissing($preview);
        $this->post(route('admin.photos.approve', $product))->assertSessionHasErrors('photo');
    }

    public function test_the_original_can_be_restored_after_approval(): void
    {
        $product = $this->productWithPhoto('cfe0f0');
        $this->postJson(route('admin.photos.process', $product))->assertOk();
        $this->post(route('admin.photos.approve', $product));
        $applied = $product->refresh()->image;

        $this->post(route('admin.photos.revert', $product))->assertRedirect();

        $this->assertSame('media/root/original.jpg', $product->refresh()->image);
        $this->assertSame(ProductPhotoEdit::REVERTED, $product->photoEdit->status);
        Storage::disk('public')->assertMissing($applied);
        Storage::disk('public')->assertExists('media/root/original.jpg');
    }

    public function test_reprocessing_a_validated_photo_keeps_it_online_until_the_new_one_is_approved(): void
    {
        $product = $this->productWithPhoto('cfe0f0');
        $this->postJson(route('admin.photos.process', $product));
        $this->post(route('admin.photos.approve', $product));
        $live = $product->refresh()->image;

        $this->postJson(route('admin.photos.process', $product), ['tolerance' => 40, 'margin' => 12])->assertOk();

        $this->assertSame($live, $product->refresh()->image);
        $this->assertSame(ProductPhotoEdit::PENDING, $product->photoEdit->status);
        $this->assertSame('media/root/original.jpg', $product->photoEdit->original_image);

        $this->post(route('admin.photos.reject', $product));
        $this->assertSame(ProductPhotoEdit::APPROVED, $product->photoEdit->refresh()->status);
        $this->assertSame($live, $product->refresh()->image);
    }

    public function test_a_photo_replaced_on_the_product_starts_a_new_processing_from_that_photo(): void
    {
        $product = $this->productWithPhoto('cfe0f0');
        $this->postJson(route('admin.photos.process', $product));
        $firstSource = $product->refresh()->photoEdit->source_path;

        Storage::disk('public')->put('media/root/new.jpg', $this->photo('f0e0cf'));
        $product->update(['image' => 'media/root/new.jpg']);
        $this->postJson(route('admin.photos.process', $product))->assertOk();

        $edit = $product->refresh()->photoEdit;
        $this->assertNotSame($firstSource, $edit->source_path);
        $this->assertSame('media/root/new.jpg', $edit->original_image);
        Storage::disk('public')->assertMissing($firstSource);
    }

    public function test_a_product_without_photo_cannot_be_processed(): void
    {
        $product = Product::factory()->create(['image' => null, 'slug' => 'no-bundled-photo-here']);

        $this->postJson(route('admin.photos.process', $product))->assertUnprocessable();
    }

    public function test_a_failed_processing_reports_the_reason(): void
    {
        $blank = imagecreatetruecolor(120, 120);
        imagefill($blank, 0, 0, 0xFFFFFF);
        ob_start();
        imagepng($blank);
        Storage::disk('public')->put('media/root/blank.png', (string) ob_get_clean());
        $product = Product::factory()->create(['image' => 'media/root/blank.png']);

        $this->postJson(route('admin.photos.process', $product), ['mode' => 'cut', 'tolerance' => 100])->assertUnprocessable()->assertJsonStructure(['message']);
    }

    public function test_invalid_settings_are_refused(): void
    {
        $product = $this->productWithPhoto();

        $this->postJson(route('admin.photos.process', $product), ['tolerance' => 900])->assertUnprocessable();
        $this->postJson(route('admin.photos.process', $product), ['background' => 'red'])->assertUnprocessable();
    }

    public function test_the_list_can_be_filtered_by_state_category_and_search(): void
    {
        $category = Category::factory()->create(['name' => 'Lessives test']);
        $done = Product::factory()->create(['name' => 'Produit Traite', 'category_id' => $category->id]);
        $todo = Product::factory()->create(['name' => 'Produit Intact']);
        $other = Product::factory()->create(['name' => 'Autre Chose', 'category_id' => $category->id]);
        ProductPhotoEdit::factory()->create(['product_id' => $done->id]);

        $this->get(route('admin.photos.index', ['state' => 'none']))->assertSee('Produit Intact')->assertSee('Autre Chose')->assertDontSee('Produit Traite');
        $this->get(route('admin.photos.index', ['state' => 'pending']))->assertSee('Produit Traite')->assertDontSee('Produit Intact');
        $this->get(route('admin.photos.index', ['state' => 'any', 'category' => $category->id]))->assertSee('Produit Traite')->assertDontSee('Autre Chose');
        $this->get(route('admin.photos.index', ['q' => 'Intact']))->assertSee('Produit Intact')->assertDontSee('Produit Traite');
        $this->assertContains($todo->id, $this->getJson(route('admin.photos.ids', ['state' => 'none']))->json('ids'));
        $this->assertNotContains($done->id, $this->getJson(route('admin.photos.ids', ['state' => 'none']))->json('ids'));
        $this->assertNotNull($other);
    }

    public function test_photos_not_taken_on_a_plain_backdrop_are_flagged_and_filterable(): void
    {
        $image = imagecreatetruecolor(400, 400);
        imagefill($image, 0, 0, 0xD8D8D8);
        imagefilledrectangle($image, 0, 250, 399, 399, 0xF4F0E0);
        imagefilledrectangle($image, 0, 0, 399, 60, 0x9A8A8A);
        imagefilledrectangle($image, 120, 90, 270, 330, 0xC01010);
        ob_start();
        imagejpeg($image, null, 95);
        Storage::disk('public')->put('media/root/wall.jpg', (string) ob_get_clean());
        $busy = Product::factory()->create(['name' => 'Photo De Mur', 'image' => 'media/root/wall.jpg']);
        $clean = $this->productWithPhoto('cfe0f0');

        $this->postJson(route('admin.photos.process', $busy), ['mode' => 'cut'])->assertOk();
        $this->postJson(route('admin.photos.process', $clean))->assertOk();

        $this->assertTrue($busy->refresh()->photoEdit->busy_background);
        $this->assertSame('skipped', $busy->photoEdit->status);
        $this->assertNull($busy->photoEdit->preview_path);
        $this->assertTrue($busy->photoEdit->risky);
        $this->assertFalse($clean->refresh()->photoEdit->risky);

        $this->postJson(route('admin.photos.bulk'), ['action' => 'approve', 'ids' => [$busy->id, $clean->id]])->assertOk()->assertJsonPath('done', 1);
        $this->assertSame('media/root/wall.jpg', $busy->refresh()->image);
        $this->assertSame('skipped', $busy->photoEdit->status);

        $this->postJson(route('admin.photos.process', $busy), ['mode' => 'cut', 'force' => true])->assertOk();
        $this->assertSame('pending', $busy->refresh()->photoEdit->status);
        $this->assertTrue($busy->photoEdit->risky);
        $this->assertFalse($clean->refresh()->photoEdit->busy_background);
        $ids = $this->getJson(route('admin.photos.ids', ['state' => 'busy']))->json('ids');
        $this->assertSame([$busy->id], $ids);
    }

    public function test_warnings_can_be_filtered(): void
    {
        $flagged = Product::factory()->create(['name' => 'Avec Alerte']);
        $clean = Product::factory()->create(['name' => 'Sans Alerte']);
        ProductPhotoEdit::factory()->create(['product_id' => $flagged->id, 'warnings' => ['Le fond n’est pas uniforme.']]);
        ProductPhotoEdit::factory()->create(['product_id' => $clean->id, 'warnings' => null]);

        $this->get(route('admin.photos.index', ['state' => 'warnings']))->assertSee('Avec Alerte')->assertDontSee('Sans Alerte');
    }

    public function test_bulk_actions_apply_to_the_selected_products(): void
    {
        $first = $this->productWithPhoto('cfe0f0');
        Storage::disk('public')->put('media/root/second.jpg', $this->photo('cfe0f0'));
        $second = Product::factory()->create(['image' => 'media/root/second.jpg']);
        $this->postJson(route('admin.photos.process', $first));
        $this->postJson(route('admin.photos.process', $second));

        $this->postJson(route('admin.photos.bulk'), ['action' => 'approve', 'ids' => [$first->id, $second->id]])->assertOk()->assertJsonPath('done', 2);
        $this->assertSame(ProductPhotoEdit::APPROVED, $first->refresh()->photoEdit->status);

        $this->postJson(route('admin.photos.bulk'), ['action' => 'revert', 'ids' => [$first->id]])->assertOk()->assertJsonPath('done', 1);
        $this->assertSame('media/root/original.jpg', $first->refresh()->image);
        $this->assertNotSame('media/root/second.jpg', $second->refresh()->image);

        $this->postJson(route('admin.photos.bulk'), ['action' => 'approve', 'ids' => []])->assertUnprocessable();
    }

    public function test_a_new_product_photo_gets_an_automatic_proposal_without_going_online(): void
    {
        $category = Category::factory()->create();
        $upload = UploadedFile::fake()->createWithContent('photo.jpg', $this->photo('cfe0f0'));

        $this->post(route('admin.products.store'), [
            'category_id' => $category->id, 'name' => 'Nouveau flacon', 'variant' => '500 ml', 'slug' => 'nouveau-flacon', 'sku' => 'MK-99999', 'price' => 5, 'stock' => 3,
            'low_stock_threshold' => 2, 'kind' => 'bottle', 'c1' => '#aabbcc', 'c2' => '#ffffff', 'is_active' => 1, 'image' => $upload,
        ])->assertRedirect();

        $product = Product::query()->where('name', 'Nouveau flacon')->firstOrFail();
        $this->assertNotNull($product->image);
        $this->assertSame(ProductPhotoEdit::PENDING, $product->photoEdit?->status);
        $this->assertSame($product->photoEdit->original_image, $product->image);
    }

    public function test_the_automatic_proposal_can_be_switched_off(): void
    {
        Setting::putMany(['photo_bg_auto' => false]);
        $product = $this->productWithPhoto('cfe0f0');

        ProductPhotoStudio::proposeAutomatically($product);

        $this->assertNull($product->refresh()->photoEdit);
    }

    public function test_deleting_a_product_removes_the_files_kept_for_it(): void
    {
        $product = $this->productWithPhoto('cfe0f0');
        $this->postJson(route('admin.photos.process', $product));
        $edit = $product->refresh()->photoEdit;

        $this->delete(route('admin.products.destroy', $product))->assertRedirect();

        Storage::disk('public')->assertMissing($edit->source_path);
        Storage::disk('public')->assertMissing($edit->preview_path);
        $this->assertDatabaseMissing('product_photo_edits', ['id' => $edit->id]);
    }

    public function test_the_review_page_shows_before_and_after(): void
    {
        $product = $this->productWithPhoto('cfe0f0');
        $this->postJson(route('admin.photos.process', $product));

        $this->get(route('admin.photos.show', $product))->assertOk()->assertSee('Avant')->assertSee('Après')->assertSee('Valider')->assertSee('Refuser');
    }

    public function test_guests_and_non_admins_are_kept_out(): void
    {
        auth()->logout();
        $product = Product::factory()->create();

        $this->get(route('admin.photos.index'))->assertRedirect();
        $this->postJson(route('admin.photos.process', $product))->assertUnauthorized();
    }
}
