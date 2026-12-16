<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductImage;
use GdImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('products:gallery {--force : Regénérer aussi pour les produits qui ont déjà des photos secondaires}')]
#[Description('Crée des photos secondaires de présentation (fonds colorés) à partir de la photo principale de chaque produit')]
class BuildProductGalleries extends Command
{
    private const SIZE = 900;

    /** @var list<array{0: int, 1: int}> Dégradés haut / bas (RVB). */
    private const BACKDROPS = [
        [[253, 227, 208], [246, 197, 168]],
        [[231, 246, 234], [200, 232, 214]],
    ];

    public function handle(): int
    {
        $done = 0;

        foreach (Product::query()->with('images')->get() as $product) {
            $source = $this->sourcePath($product);

            if ($source === null || ($product->images->isNotEmpty() && ! $this->option('force'))) {
                continue;
            }

            $photo = $this->load($source);

            if ($photo === null) {
                $this->warn("Illisible : {$product->slug}");

                continue;
            }

            if ($this->option('force')) {
                $product->images->each(fn (ProductImage $image) => Storage::disk('public')->delete($image->path));
                $product->images()->delete();
            }

            foreach (self::BACKDROPS as $position => $colors) {
                $path = "products/gallery/{$product->slug}-".($position + 1).'.webp';
                Storage::disk('public')->put($path, $this->compose($photo, $colors));
                $product->images()->create(['path' => $path, 'alt' => $product->name, 'position' => $position + 1]);
            }

            $done++;
        }

        $this->info("{$done} produits : photos secondaires créées.");

        return self::SUCCESS;
    }

    private function sourcePath(Product $product): ?string
    {
        if ($product->image && Storage::disk('public')->exists($product->image)) {
            return Storage::disk('public')->path($product->image);
        }

        $bundled = public_path("img/products/{$product->slug}.jpg");

        return is_file($bundled) ? $bundled : null;
    }

    private function load(string $path): ?GdImage
    {
        $data = @file_get_contents($path);
        $image = $data === false ? false : @imagecreatefromstring($data);

        return $image === false ? null : $image;
    }

    /**
     * @param  array{0: array{0: int, 1: int, 2: int}, 1: array{0: int, 1: int, 2: int}}  $colors
     */
    private function hasWhiteBorder(GdImage $photo): bool
    {
        $w = imagesx($photo);
        $h = imagesy($photo);
        $sum = 0;
        $n = 0;

        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1], [(int) ($w / 2), 0], [(int) ($w / 2), $h - 1], [0, (int) ($h / 2)], [$w - 1, (int) ($h / 2)]] as [$x, $y]) {
            $c = imagecolorat($photo, $x, $y);
            $sum += (($c >> 16) & 255) + (($c >> 8) & 255) + ($c & 255);
            $n += 3;
        }

        return $sum / $n > 235;
    }

    private function compose(GdImage $photo, array $colors): string
    {
        $size = self::SIZE;
        $canvas = imagecreatetruecolor($size, $size);

        for ($y = 0; $y < $size; $y++) {
            $t = $y / ($size - 1);
            $line = imagecolorallocate($canvas, ...array_map(fn (int $a, int $b): int => (int) round($a + ($b - $a) * $t), $colors[0], $colors[1]));
            imageline($canvas, 0, $y, $size, $y, $line);
        }

        $width = imagesx($photo);
        $height = imagesy($photo);
        $onWhite = $this->hasWhiteBorder($photo);
        $scale = $onWhite ? min(($size * 0.82) / $width, ($size * 0.62) / $height) : min(($size * 0.8) / $width, ($size * 0.8) / $height);
        $w = (int) round($width * $scale);
        $h = (int) round($height * $scale);
        $x0 = (int) (($size - $w) / 2);
        $y0 = (int) (($size - $h) / 2) - 20;

        imagealphablending($canvas, true);
        $shadow = imagecolorallocatealpha($canvas, 90, 50, 20, 100);
        imagefilledellipse($canvas, (int) ($size / 2), $y0 + $h + 6, (int) ($w * 0.9), 36, $shadow);

        $scaled = imagecreatetruecolor($w, $h);
        imagecopyresampled($scaled, $photo, 0, 0, 0, 0, $w, $h, $width, $height);

        if (! $onWhite) {
            imagecopy($canvas, $scaled, $x0, $y0, 0, 0, $w, $h);
            ob_start();
            imagewebp($canvas, null, 84);

            return (string) ob_get_clean();
        }

        // Fusion « produit » : le blanc du packshot laisse transparaître le fond coloré.
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $p = imagecolorat($scaled, $x, $y);
                $b = imagecolorat($canvas, $x0 + $x, $y0 + $y);
                $r = (int) ((($p >> 16) & 255) * (($b >> 16) & 255) / 255);
                $g = (int) ((($p >> 8) & 255) * (($b >> 8) & 255) / 255);
                $bl = (int) (($p & 255) * ($b & 255) / 255);
                imagesetpixel($canvas, $x0 + $x, $y0 + $y, ($r << 16) | ($g << 8) | $bl);
            }
        }

        ob_start();
        imagewebp($canvas, null, 84);

        return (string) ob_get_clean();
    }
}
