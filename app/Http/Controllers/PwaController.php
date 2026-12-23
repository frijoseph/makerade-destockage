<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\ShopSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PwaController extends Controller
{
    private const SIZES = [96, 144, 180, 192, 256, 384, 512];

    public function manifest(ShopSettings $shop): JsonResponse
    {
        abort_unless($shop->pwa_enabled, 404);

        $name = (string) $shop->shop_name;
        $icons = [];

        foreach ([192, 512] as $size) {
            foreach (['any', 'maskable'] as $purpose) {
                $icons[] = ['src' => route('pwa.icon', ['size' => $size]), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];
            }
        }

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => $shop->pwa_short_name ?: Str::limit($name, 12, ''),
            'description' => $shop->text('meta_description'),
            'lang' => app()->getLocale(),
            'dir' => 'ltr',
            'start_url' => '/?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'theme_color' => $shop->theme_color,
            'background_color' => $shop->pwa_background_color,
            'categories' => ['shopping'],
            'icons' => $icons,
            'shortcuts' => [
                ['name' => 'Boutique', 'url' => route('shop', [], false), 'icons' => [['src' => route('pwa.icon', ['size' => 96]), 'sizes' => '96x96', 'type' => 'image/png']]],
                ['name' => 'Suivre ma commande', 'url' => route('track', [], false), 'icons' => [['src' => route('pwa.icon', ['size' => 96]), 'sizes' => '96x96', 'type' => 'image/png']]],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    /**
     * Square app icon built from the shop logo (centered on the splash background, inside the maskable safe zone).
     */
    public function icon(int $size): BinaryFileResponse
    {
        abort_unless(in_array($size, self::SIZES, true), 404);

        $source = $this->logoPath();
        $key = md5($source.'|'.(is_file($source) ? filemtime($source) : 0).'|'.Setting::get('pwa_background_color'));
        $target = "pwa-icons/{$key}-{$size}.png";
        $disk = Storage::disk('local');

        if (! $disk->exists($target)) {
            $disk->put($target, $this->render($source, $size));
        }

        return response()->file($disk->path($target), ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=604800']);
    }

    public function offline(): View
    {
        return view('pages.offline');
    }

    private function logoPath(): string
    {
        $logo = (string) Setting::get('logo');

        if ($logo !== '' && ! Str::startsWith($logo, ['http://', 'https://'])) {
            $path = Str::startsWith($logo, 'img/') ? public_path($logo) : Storage::disk('public')->path($logo);

            if (is_file($path)) {
                return $path;
            }
        }

        return public_path('img/logo.png');
    }

    private function render(string $source, int $size): string
    {
        $canvas = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = sscanf((string) Setting::get('pwa_background_color'), '#%02x%02x%02x') ?: [255, 255, 255];
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, $r, $g, $b));

        $info = is_file($source) ? @getimagesize($source) : false;
        $logo = $info ? @imagecreatefromstring((string) file_get_contents($source)) : false;

        if ($logo) {
            $box = (int) round($size * 0.66);
            $ratio = min($box / $info[0], $box / $info[1]);
            $w = max(1, (int) round($info[0] * $ratio));
            $h = max(1, (int) round($info[1] * $ratio));
            imagealphablending($canvas, true);
            imagecopyresampled($canvas, $logo, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, $info[0], $info[1]);
        }

        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
