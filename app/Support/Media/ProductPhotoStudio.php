<?php

namespace App\Support\Media;

use App\Models\MediaFile;
use App\Models\Product;
use App\Models\ProductPhotoEdit;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Workflow of the background tool for one product: process (proposal) -> approve / reject -> revert.
 *
 *  - the original is copied once into `product-originals/` and every (re)processing starts from that copy, so photos
 *    are never degraded by repeated passes;
 *  - the proposal is written to `product-photo-previews/` and the product keeps its current photo until it is approved;
 *  - approving files the new photo in the media library (folder of the product) and points the product to it;
 *  - reverting puts the original back.
 */
class ProductPhotoStudio
{
    private const ORIGINALS = 'product-originals';

    private const PREVIEWS = 'product-photo-previews';

    /**
     * Options used when none are given: the shop settings on top of the tool defaults.
     *
     * @return array<string, mixed>
     */
    public static function defaultOptions(): array
    {
        return [
            'tolerance' => (int) Setting::get('photo_bg_tolerance'),
            'margin' => (int) Setting::get('photo_bg_margin'),
            'background' => BackgroundRemover::normalizeHex((string) Setting::get('photo_bg_color')),
        ] + BackgroundRemover::defaults();
    }

    /**
     * Normalises what comes from a form (strings, missing keys) into options for the remover.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function options(array $input): array
    {
        $options = array_replace(self::defaultOptions(), array_filter($input, fn (mixed $value): bool => $value !== null && $value !== ''));
        $options['tolerance'] = max(1, min(100, (int) $options['tolerance']));
        $options['feather'] = max(0, min(3, (int) $options['feather']));
        $options['edge'] = max(-3, min(3, (int) $options['edge']));
        $options['margin'] = max(0, min(30, (int) $options['margin']));
        $options['background'] = BackgroundRemover::normalizeHex((string) $options['background']);
        $options['ignore_shadows'] = filter_var($options['ignore_shadows'], FILTER_VALIDATE_BOOLEAN);
        $options['intact'] = filter_var($options['intact'], FILTER_VALIDATE_BOOLEAN);
        $options['force'] = filter_var($options['force'], FILTER_VALIDATE_BOOLEAN);
        $options['mode'] = in_array($options['mode'], ['auto', 'cut', 'crop'], true) ? $options['mode'] : 'auto';

        foreach (['bg_points', 'keep_points'] as $key) {
            $points = is_string($options[$key]) ? (array) json_decode($options[$key], true) : (array) $options[$key];
            $options[$key] = collect($points)
                ->filter(fn (mixed $point): bool => is_array($point) && count($point) >= 2 && is_numeric($point[0]) && is_numeric($point[1]))
                ->map(fn (array $point): array => [max(0.0, min(1.0, (float) $point[0])), max(0.0, min(1.0, (float) $point[1]))])
                ->take(12)->values()->all();
        }

        return $options;
    }

    /**
     * Where the live photo of the product is stored, or null when it only has no photo at all.
     */
    public static function currentPhotoPath(Product $product): ?string
    {
        if ($product->image && Storage::disk('public')->exists($product->image)) {
            return $product->image;
        }

        return null;
    }

    public static function hasPhoto(Product $product): bool
    {
        return self::currentPhotoPath($product) !== null || is_file(public_path("img/products/{$product->slug}.jpg"));
    }

    /**
     * Creates or refreshes the proposal of a product from its original photo.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws RuntimeException
     */
    public static function process(Product $product, array $input = [], ?string $mask = null): ProductPhotoEdit
    {
        @set_time_limit(120);
        $options = self::options($input);
        $edit = self::prepare($product);
        $binary = (string) Storage::disk('public')->get($edit->source_path);

        try {
            $result = $mask !== null
                ? BackgroundRemover::applyMask($binary, $mask, $options, (bool) Setting::get('media_convert_webp'))
                : BackgroundRemover::process(
                    $binary,
                    $options,
                    max(300, (int) Setting::get('media_max_dimension')),
                    95,
                    (bool) Setting::get('media_convert_webp'),
                );
        } catch (UntreatablePhoto $skipped) {
            self::deleteFile($edit->preview_path);
            $edit->fill([
                'status' => $edit->applied_path !== null && $product->image === $edit->applied_path ? ProductPhotoEdit::APPROVED : ProductPhotoEdit::SKIPPED,
                'preview_path' => null,
                'settings' => $options,
                'warnings' => $skipped->reasons,
                'cropped_only' => false,
                'busy_background' => $skipped->busyBackground,
                'risky' => true,
                'processed_at' => now(),
                'reviewed_at' => null,
            ])->save();

            return $edit;
        }

        [$red, $green, $blue] = sscanf($options['background'], '#%02x%02x%02x');
        if ((0.299 * $red + 0.587 * $green + 0.114 * $blue) < 190) {
            $result['warnings'][] = 'La couleur de fond choisie est foncée : pour un rendu catalogue homogène, préférez le blanc ou un gris très clair.';
        }

        self::deleteFile($edit->preview_path);
        $preview = self::PREVIEWS.'/'.$product->id.'-'.Str::random(16).'.'.$result['extension'];
        Storage::disk('public')->put($preview, $result['contents']);

        $live = $edit->status === ProductPhotoEdit::APPROVED && $edit->applied_path !== null;

        $edit->fill([
            'status' => ProductPhotoEdit::PENDING,
            'preview_path' => $preview,
            'settings' => $options + ['engine' => $mask !== null ? 'model' : 'classic'],
            'warnings' => $result['warnings'] ?: null,
            'cropped_only' => $result['cropped_only'],
            'busy_background' => $result['busy_background'],
            'risky' => $result['risky'],
            'processed_at' => now(),
            'reviewed_at' => null,
            // A new proposal on top of a photo already validated: that photo stays online until the new one is approved.
            'applied_path' => $live ? $edit->applied_path : null,
        ])->save();

        return $edit;
    }

    /**
     * Same as process() for the automatic proposals (new or replaced photo): never breaks the saving of the product.
     */
    public static function proposeAutomatically(Product $product): void
    {
        if (! Setting::get('photo_bg_auto') || ! ImageOptimizer::available() || ! self::hasPhoto($product)) {
            return;
        }

        try {
            self::process($product);
        } catch (Throwable $exception) {
            Log::notice('Fond de photo non préparé pour le produit '.$product->id.' : '.$exception->getMessage());
        }
    }

    /**
     * The photo to hand over to an external tool: the kept original when there is one, else the photo in use.
     *
     * @return array{name: string, contents: string}|null
     */
    public static function exportable(Product $product): ?array
    {
        $edit = $product->photoEdit;
        $path = $edit && Storage::disk('public')->exists($edit->source_path) ? $edit->source_path : self::currentPhotoPath($product);

        if ($path !== null) {
            return ['name' => $product->id.'.'.pathinfo($path, PATHINFO_EXTENSION), 'contents' => (string) Storage::disk('public')->get($path)];
        }

        $bundled = public_path("img/products/{$product->slug}.jpg");

        return is_file($bundled) ? ['name' => $product->id.'.jpg', 'contents' => (string) file_get_contents($bundled)] : null;
    }

    /**
     * Puts the proposal online: the photo is filed in the media library and becomes the product photo.
     *
     * @throws RuntimeException
     */
    public static function approve(ProductPhotoEdit $edit): ProductPhotoEdit
    {
        if ($edit->status !== ProductPhotoEdit::PENDING || ! $edit->preview_path || ! Storage::disk('public')->exists($edit->preview_path)) {
            throw new RuntimeException('Aucune proposition à valider pour ce produit : lancez d’abord le traitement.');
        }

        $product = $edit->product;
        $contents = (string) Storage::disk('public')->get($edit->preview_path);
        $extension = pathinfo($edit->preview_path, PATHINFO_EXTENSION);
        $mime = $extension === 'webp' ? 'image/webp' : 'image/jpeg';
        $previous = $edit->applied_path;

        $file = MediaLibrary::storeContents($contents, $mime, $extension, Str::slug($product->name).'-fond-neutre', MediaLibrary::folderFor($product));
        $product->update(['image' => $file->path]);

        self::deleteFile($edit->preview_path);
        $edit->update(['status' => ProductPhotoEdit::APPROVED, 'preview_path' => null, 'applied_path' => $file->path, 'reviewed_at' => now()]);

        if ($previous !== null && $previous !== $file->path) {
            self::dropLibraryFile($previous);
        }

        return $edit;
    }

    /**
     * Discards the proposal; the product keeps the photo it had (the validated one if there is one).
     */
    public static function reject(ProductPhotoEdit $edit): ProductPhotoEdit
    {
        self::deleteFile($edit->preview_path);
        $edit->update([
            'status' => $edit->applied_path !== null && $edit->product->image === $edit->applied_path ? ProductPhotoEdit::APPROVED : ProductPhotoEdit::REJECTED,
            'preview_path' => null,
            'reviewed_at' => now(),
        ]);

        return $edit;
    }

    /**
     * Puts the original photo back online.
     *
     * @throws RuntimeException
     */
    public static function revert(ProductPhotoEdit $edit): ProductPhotoEdit
    {
        if ($edit->applied_path === null) {
            throw new RuntimeException('La photo de ce produit n’a pas été remplacée : rien à rétablir.');
        }

        $product = $edit->product;
        $original = $edit->original_image;

        if ($original !== null && ! Storage::disk('public')->exists($original)) {
            // The original file was deleted from the library: it is restored from the private copy.
            $contents = (string) Storage::disk('public')->get($edit->source_path);
            $info = @getimagesizefromstring($contents);
            $extension = pathinfo($edit->source_path, PATHINFO_EXTENSION);
            $original = MediaLibrary::storeContents($contents, (string) ($info['mime'] ?? 'image/jpeg'), $extension, Str::slug($product->name).'-original', MediaLibrary::folderFor($product))->path;
        }

        if ($product->image === $edit->applied_path) {
            $product->update(['image' => $original]);
        }

        self::deleteFile($edit->preview_path);
        $applied = $edit->applied_path;
        $edit->update(['status' => ProductPhotoEdit::REVERTED, 'preview_path' => null, 'applied_path' => null, 'original_image' => $original, 'reviewed_at' => now()]);
        self::dropLibraryFile($applied);

        return $edit;
    }

    /**
     * Removes every file kept for a product (called when the product is deleted).
     */
    public static function purge(Product $product): void
    {
        $edit = $product->photoEdit;

        if (! $edit) {
            return;
        }

        self::deleteFile($edit->preview_path);
        self::deleteFile($edit->source_path);
        $edit->delete();
    }

    /**
     * Makes sure the private copy of the original exists and still matches the photo of the product; a photo replaced
     * since the last pass starts a new story.
     */
    private static function prepare(Product $product): ProductPhotoEdit
    {
        $edit = $product->photoEdit()->first();
        $live = $edit && $edit->status === ProductPhotoEdit::APPROVED ? $edit->applied_path : $edit?->original_image;
        $unchanged = $edit && Storage::disk('public')->exists($edit->source_path) && ($product->image ?? null) === $live;

        if ($unchanged) {
            return $edit;
        }

        $current = self::currentPhotoPath($product);

        if ($current !== null) {
            $binary = (string) Storage::disk('public')->get($current);
        } elseif (is_file($bundled = public_path("img/products/{$product->slug}.jpg"))) {
            $binary = (string) file_get_contents($bundled);
        } else {
            throw new RuntimeException('Ce produit n’a pas de photo à traiter.');
        }

        $info = @getimagesizefromstring($binary);
        $extension = match ($info['mime'] ?? null) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            default => throw new RuntimeException('Format de photo non pris en charge (JPEG, PNG ou WebP attendus).'),
        };

        if ($edit) {
            self::deleteFile($edit->source_path);
            self::deleteFile($edit->preview_path);
        }

        $source = self::ORIGINALS.'/'.$product->id.'-'.Str::random(16).'.'.$extension;
        Storage::disk('public')->put($source, $binary);

        return ProductPhotoEdit::query()->updateOrCreate(['product_id' => $product->id], [
            'status' => ProductPhotoEdit::PENDING,
            'original_image' => $product->image,
            'source_path' => $source,
            'preview_path' => null,
            'applied_path' => null,
        ]);
    }

    private static function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Deletes a photo produced by the tool from the library once nothing uses it any more.
     */
    private static function dropLibraryFile(string $path): void
    {
        $file = MediaFile::query()->where('path', $path)->first();

        if (! $file) {
            return;
        }

        try {
            MediaLibrary::delete($file);
        } catch (RuntimeException) {
            // Still used elsewhere (gallery, variant): it stays in the library.
        }
    }
}
