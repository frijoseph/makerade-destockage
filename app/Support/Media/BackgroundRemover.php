<?php

namespace App\Support\Media;

use GdImage;
use RuntimeException;

/**
 * Replaces the background of a product photo with a flat colour, with GD only (no AI, no external service).
 *
 * How it works:
 *  1. the colours found along the border of the photo are grouped into a few "background colours";
 *  2. on a reduced copy, a flood fill starts from the border and spreads through every pixel close to one of those
 *     colours (perceptual distance, adjustable tolerance): what it cannot reach is the product, so white labels or
 *     shiny areas inside the product are never eaten;
 *  3. the mask is cleaned (dust removed), scaled back to the full resolution and, along the contour only, the opacity of
 *     each pixel is recomputed from its real colour (soft anti-aliased edge) and the old background colour is removed
 *     from the edge pixels (no halo);
 *  4. the product is cropped, centred with even margins and placed on the new background, never enlarged.
 *
 * Limits: it separates colours, it does not understand objects. Busy or multicoloured backgrounds, products whose colour
 * is close to the background, and cast shadows can need a manual adjustment.
 */
class BackgroundRemover
{
    /** Longest side of the reduced copy used to find the product. */
    private const WORK_SIDE = 1600;

    /** Smallest colour jump between two neighbours that stops the fill, as a share of the tolerance (finer = follows fainter outlines). */
    private const STEP_RATIO = 0.08;

    /** Above this many pixels the photo is refused (decoding would exhaust the memory). */
    private const MAX_PIXELS = 36_000_000;

    /** Largest number of distinct background colours kept. */
    private const MAX_REFERENCES = 6;

    /**
     * @return array{mode: string, tolerance: int, feather: int, edge: int, margin: int, background: string, ignore_shadows: bool, bg_points: list<array{0: float, 1: float}>, keep_points: list<array{0: float, 1: float}>}
     */
    public static function defaults(): array
    {
        return [
            'mode' => 'auto',
            'intact' => true,
            'force' => false,
            'tolerance' => 24,
            'feather' => 1,
            'edge' => 0,
            'margin' => 8,
            'background' => '#FFFFFF',
            'ignore_shadows' => false,
            'bg_points' => [],
            'keep_points' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $options  see defaults()
     * @return array{contents: string, mime: string, extension: string, width: int, height: int, warnings: list<string>, coverage: float, cropped_only: bool, busy_background: bool, risky: bool}
     *
     * @throws RuntimeException
     */
    public static function process(string $binary, array $options, int $maxDimension = 1600, int $quality = 95, bool $webp = true): array
    {
        if (! ImageOptimizer::available()) {
            throw new RuntimeException('L’extension GD de PHP est nécessaire pour traiter les photos.');
        }

        $options = array_replace(self::defaults(), $options);
        $info = @getimagesizefromstring($binary);

        if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Format de photo non pris en charge (JPEG, PNG ou WebP attendus).');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('Photo trop grande pour être traitée ('.$info[0].' × '.$info[1].' px).');
        }

        if (! ImageOptimizer::ensureMemory((int) (min(1.0, self::WORK_SIDE / max($info[0], $info[1])) ** 2 * $info[0] * $info[1] * 75) + (int) ($info[0] * $info[1] * 9) + strlen($binary) * 3 + 64_000_000)) {
            throw new RuntimeException('Mémoire PHP insuffisante pour cette photo : réduisez-la avant de la traiter.');
        }

        $source = @imagecreatefromstring($binary);

        if (! $source instanceof GdImage) {
            throw new RuntimeException('Photo illisible.');
        }

        $source = ImageOptimizer::orient($source, $binary, $info['mime']);
        $width = imagesx($source);
        $height = imagesy($source);
        $tolerance = max(1, min(100, (int) $options['tolerance']));
        $threshold = $tolerance * 0.6;
        $warnings = [];

        $scale = min(1.0, self::WORK_SIDE / max($width, $height));
        $workWidth = max(1, (int) round($width * $scale));
        $workHeight = max(1, (int) round($height * $scale));
        $work = imagecreatetruecolor($workWidth, $workHeight);
        imagealphablending($work, false);
        imagesavealpha($work, true);
        imagefill($work, 0, 0, (int) imagecolorallocatealpha($work, 255, 255, 255, 127));
        imagecopyresampled($work, $source, 0, 0, 0, 0, $workWidth, $workHeight, $width, $height);

        $alphaMode = self::hasTransparentBorder($work);
        $pixels = [];
        $alpha = [];

        for ($y = 0; $y < $workHeight; $y++) {
            for ($x = 0; $x < $workWidth; $x++) {
                $value = imagecolorat($work, $x, $y);
                $pixels[$y * $workWidth + $x] = $value & 0xFFFFFF;
                if ($alphaMode) {
                    $alpha[$y * $workWidth + $x] = ($value >> 24) & 0x7F;
                }
            }
        }

        unset($work);
        $total = $workWidth * $workHeight;
        $references = [];
        $state = array_fill(0, $total, 0);
        $borderBackground = 1.0;
        $touchesBorder = 0.0;
        $cropOnly = false;

        if ($alphaMode) {
            foreach ($alpha as $index => $value) {
                $state[$index] = $value >= 100 ? 1 : 3;
            }
        } else {
            $border = self::borderIndexes($workWidth, $workHeight);
            $references = self::references($pixels, $border);

            foreach ((array) $options['bg_points'] as $point) {
                $references[] = self::pointColour($pixels, $workWidth, $workHeight, $point);
            }

            $references = self::mergeReferences($references);

            if ($references === []) {
                throw new RuntimeException('Fond introuvable sur cette photo.');
            }

            foreach ((array) $options['keep_points'] as $point) {
                self::protectRegion($pixels, $state, $workWidth, $workHeight, $point, $threshold * 0.8);
            }

            $matches = static function (int $index) use (&$pixels, $references, $threshold, $options): bool {
                return self::nearest(self::lab($pixels[$index]), $references, (bool) $options['ignore_shadows'])[0] <= $threshold;
            };

            $stack = [];
            $matchedBorder = 0;

            foreach ($border as $index) {
                if ($state[$index] !== 0) {
                    continue;
                }

                if ($matches($index)) {
                    $state[$index] = 1;
                    $stack[] = $index;
                    $matchedBorder++;
                } else {
                    $state[$index] = 3;
                }
            }

            $borderBackground = count($border) > 0 ? $matchedBorder / count($border) : 1.0;

            foreach ((array) $options['bg_points'] as $point) {
                $index = self::pointIndex($point, $workWidth, $workHeight);

                if ($state[$index] !== 2 && $state[$index] !== 1) {
                    $state[$index] = 1;
                    $stack[] = $index;
                }
            }

            // Background already the wanted colour and uniform: cutting would bring nothing and could only damage a pale product.
            $mode = (string) $options['mode'];
            $cropOnly = $mode === 'crop' || ($mode === 'auto'
                && $borderBackground >= 0.9
                && count($references) === 1
                && (array) $options['bg_points'] === []
                && (array) $options['keep_points'] === []
                && self::distance($references[0]['lab'], self::lab(self::hexInt((string) $options['background'])), false) <= 3.0);

            if ($cropOnly) {
                foreach ($state as $index => $value) {
                    $state[$index] = $value === 2 ? 2 : (self::nearest(self::lab($pixels[$index]), $references, false)[0] > 5.0 ? 3 : 1);
                }
            } else {
                self::flood($state, $stack, $workWidth, $workHeight, $matches, $pixels, max(1.0, $threshold * self::STEP_RATIO), (bool) $options['ignore_shadows']);
            }
        }

        unset($pixels, $alpha);
        self::removeDust($state, $workWidth, $workHeight);

        if ($cropOnly) {
            self::fillBoundingBox($state, $workWidth, $workHeight);
        }

        $minX = $workWidth;
        $minY = $workHeight;
        $maxX = -1;
        $maxY = -1;
        $foreground = 0;
        $maskWork = imagecreatetruecolor($workWidth, $workHeight);
        $black = (int) imagecolorallocate($maskWork, 0, 0, 0);
        $white = (int) imagecolorallocate($maskWork, 255, 255, 255);
        imagefill($maskWork, 0, 0, $black);

        for ($y = 0; $y < $workHeight; $y++) {
            $row = $y * $workWidth;

            for ($x = 0; $x < $workWidth; $x++) {
                if ($state[$row + $x] === 1) {
                    continue;
                }

                imagesetpixel($maskWork, $x, $y, $white);
                $foreground++;
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
                $minY = min($minY, $y);
                $maxY = max($maxY, $y);
            }
        }

        $coverage = $foreground / $total;

        if ($foreground === 0 || $coverage < 0.004) {
            throw new RuntimeException('Le produit n’a pas pu être isolé : le fond et le produit sont trop proches. Baissez la tolérance ou ajoutez des points « à conserver ».');
        }

        $risky = false;
        $busyBackground = ! $alphaMode && $borderBackground < 0.6 || count($references) > 2;

        if ($busyBackground && ! $cropOnly) {
            $warnings[] = 'Photo non prise sur fond uni (mur, plan de travail, rayon…) : le détourage est peu fiable, vérifiez bien chaque bord ou refusez.';
            $risky = true;
        }

        $boxFill = $foreground / max(1, ($maxX - $minX + 1) * ($maxY - $minY + 1));

        if (! $alphaMode && ! $cropOnly && $boxFill < 0.4) {
            $warnings[] = 'La forme détourée est très découpée : une partie claire du produit a peut-être été prise pour du fond.';
            $risky = true;
        }

        if (! $cropOnly && $coverage < 0.04) {
            $warnings[] = 'Le produit occupe très peu de place après détourage : il est peut-être trop proche de la couleur du fond.';
            $risky = true;
        }

        if ($coverage > 0.93 && ! $alphaMode && ! $cropOnly) {
            $warnings[] = 'Presque rien n’a été retiré : le fond n’a pas été reconnu, augmentez la tolérance.';
        }

        if (! $alphaMode && ! $cropOnly) {
            $touchesBorder = self::borderForeground($state, $workWidth, $workHeight);

            if ($touchesBorder > 0.04) {
                $warnings[] = 'Le produit touche le bord de la photo : il risque d’être coupé.';
                $risky = true;
            }
        }

        $intact = (bool) $options['intact'];

        if ($intact && $risky && ! $options['force']) {

            throw new UntreatablePhoto($warnings, $busyBackground);
        }

        imagefilter($maskWork, IMG_FILTER_GAUSSIAN_BLUR);

        // Region of the full-size photo that holds the product (working pixels -> full pixels).
        $padWork = 3;
        $wx0 = max(0, $minX - $padWork);
        $wy0 = max(0, $minY - $padWork);
        $wx1 = min($workWidth, $maxX + 1 + $padWork);
        $wy1 = min($workHeight, $maxY + 1 + $padWork);
        $sx = $width / $workWidth;
        $sy = $height / $workHeight;
        $fx0 = (int) max(0, floor($wx0 * $sx));
        $fy0 = (int) max(0, floor($wy0 * $sy));
        $fx1 = (int) min($width, ceil($wx1 * $sx));
        $fy1 = (int) min($height, ceil($wy1 * $sy));
        $cropWidth = $fx1 - $fx0;
        [$bx0, $by0, $bx1, $by1] = [$fx1 - $fx0, $fy1 - $fy0, -1, -1];
        $cropHeight = $fy1 - $fy0;

        $mask = imagecreatetruecolor($cropWidth, $cropHeight);
        imagecopyresampled($mask, $maskWork, 0, 0, $wx0, $wy0, $cropWidth, $cropHeight, $wx1 - $wx0, $wy1 - $wy0);
        unset($maskWork);

        [$red, $green, $blue] = self::hexToRgb((string) $options['background']);
        $target = (int) (($red << 16) | ($green << 8) | $blue);
        $crop = imagecreatetruecolor($cropWidth, $cropHeight);
        imagefill($crop, 0, 0, $target);

        $feather = max(0, min(3, (int) $options['feather']));
        $edge = max(-3, min(3, (int) $options['edge']));
        $low = max(0.5, $threshold * (0.55 - 0.1 * $feather) + $edge * 0.15 * $threshold);
        $high = max($low + 1.0, $threshold * (1.6 + 0.3 * $feather) + $edge * 0.15 * $threshold);
        $referenceRgb = array_map(static fn (array $reference): array => $reference['rgb'], $references);
        $ignoreShadows = (bool) $options['ignore_shadows'];

        for ($y = 0; $y < $cropHeight; $y++) {
            for ($x = 0; $x < $cropWidth; $x++) {
                $level = imagecolorat($mask, $x, $y) & 0xFF;

                if ($level < 8) {
                    continue;
                }

                $value = imagecolorat($source, $fx0 + $x, $fy0 + $y);

                if ($alphaMode) {
                    $opacity = (127 - (($value >> 24) & 0x7F)) / 127;

                    if ($opacity <= 0.02) {
                        continue;
                    }

                    $pixel = [($value >> 16) & 0xFF, ($value >> 8) & 0xFF, $value & 0xFF];
                    $out = $opacity >= 0.98 ? $pixel : [
                        (int) round($pixel[0] * $opacity + $red * (1 - $opacity)),
                        (int) round($pixel[1] * $opacity + $green * (1 - $opacity)),
                        (int) round($pixel[2] * $opacity + $blue * (1 - $opacity)),
                    ];
                    $bx0 = min($bx0, $x);
                    $bx1 = max($bx1, $x);
                    $by0 = min($by0, $y);
                    $by1 = max($by1, $y);
                    imagesetpixel($crop, $x, $y, ($out[0] << 16) | ($out[1] << 8) | $out[2]);

                    continue;
                }

                if ($level > 247) {
                    $bx0 = min($bx0, $x);
                    $bx1 = max($bx1, $x);
                    $by0 = min($by0, $y);
                    $by1 = max($by1, $y);
                    imagesetpixel($crop, $x, $y, $value & 0xFFFFFF);

                    continue;
                }

                // Contour: opacity comes from how different the pixel is from the background it was shot on.
                $pixel = [($value >> 16) & 0xFF, ($value >> 8) & 0xFF, $value & 0xFF];
                [$distance, $nearest] = self::nearest(self::lab($value & 0xFFFFFF), $references, $ignoreShadows);
                $opacity = $distance <= $low ? 0.0 : ($distance >= $high ? 1.0 : self::smooth(($distance - $low) / ($high - $low)));

                if ($intact) {
                    // Intact mode: an edge pixel is either kept exactly as shot or replaced by the background, never blended.
                    if ($opacity >= 0.5) {
                        $bx0 = min($bx0, $x);
                        $bx1 = max($bx1, $x);
                        $by0 = min($by0, $y);
                        $by1 = max($by1, $y);
                        imagesetpixel($crop, $x, $y, $value & 0xFFFFFF);
                    }

                    continue;
                }

                if ($opacity < 0.06) {
                    continue;
                }

                if ($opacity >= 0.995) {
                    $bx0 = min($bx0, $x);
                    $bx1 = max($bx1, $x);
                    $by0 = min($by0, $y);
                    $by1 = max($by1, $y);
                    imagesetpixel($crop, $x, $y, $value & 0xFFFFFF);

                    continue;
                }

                $reference = $referenceRgb[$nearest];
                $out = [];

                foreach ([0, 1, 2] as $channel) {
                    $pure = ($pixel[$channel] - (1 - $opacity) * $reference[$channel]) / $opacity;
                    $pure = max(0.0, min(255.0, $pure));
                    $out[$channel] = (int) round($pure * $opacity + [$red, $green, $blue][$channel] * (1 - $opacity));
                }

                $bx0 = min($bx0, $x);
                $bx1 = max($bx1, $x);
                $by0 = min($by0, $y);
                $by1 = max($by1, $y);
                imagesetpixel($crop, $x, $y, ($out[0] << 16) | ($out[1] << 8) | $out[2]);
            }
        }

        unset($mask, $source);

        // Tight box of what is really drawn (ringing around the edges of a JPEG must not widen the margins).
        if ($bx1 >= $bx0 && $by1 >= $by0) {
            $tight = imagecrop($crop, ['x' => $bx0, 'y' => $by0, 'width' => $bx1 - $bx0 + 1, 'height' => $by1 - $by0 + 1]);

            if ($tight instanceof GdImage) {
                $crop = $tight;
                $cropWidth = imagesx($crop);
                $cropHeight = imagesy($crop);
            }
        }

        $marginRatio = max(0, min(30, (int) $options['margin'])) / 100;
        $side = (int) ceil(max($cropWidth, $cropHeight) / (1 - 2 * $marginRatio));
        $zoom = 1.0;

        if (! $intact && $side > $maxDimension) {
            $side = $maxDimension;
            $zoom = $maxDimension * (1 - 2 * $marginRatio) / max($cropWidth, $cropHeight);
        }

        if (max($cropWidth, $cropHeight) < 500) {
            $warnings[] = 'Résolution de la photo d’origine faible ('.max($cropWidth, $cropHeight).' px de produit) : le rendu restera moins net.';
        }

        $finalWidth = (int) max(1, round($cropWidth * $zoom));
        $finalHeight = (int) max(1, round($cropHeight * $zoom));

        if ($zoom < 1.0) {
            $scaled = imagecreatetruecolor($finalWidth, $finalHeight);
            imagecopyresampled($scaled, $crop, 0, 0, 0, 0, $finalWidth, $finalHeight, $cropWidth, $cropHeight);
            $crop = $scaled;
        }

        $canvas = imagecreatetruecolor($side, $side);
        imagefill($canvas, 0, 0, $target);
        imagecopy($canvas, $crop, intdiv($side - $finalWidth, 2), intdiv($side - $finalHeight, 2), 0, 0, $finalWidth, $finalHeight);
        unset($crop);

        ob_start();

        if ($webp && function_exists('imagewebp')) {
            imagewebp($canvas, null, $intact ? IMG_WEBP_LOSSLESS : $quality);
            $mime = 'image/webp';
        } elseif ($intact) {
            imagepng($canvas, null, 6);
            $mime = 'image/png';
        } else {
            imageinterlace($canvas, true);
            imagejpeg($canvas, null, $quality);
            $mime = 'image/jpeg';
        }

        $contents = (string) ob_get_clean();
        unset($canvas);

        return [
            'contents' => $contents,
            'mime' => $mime,
            'extension' => ImageOptimizer::extensionFor($mime),
            'width' => $side,
            'height' => $side,
            'warnings' => $warnings,
            'coverage' => round($coverage, 4),
            'cropped_only' => $cropOnly,
            'busy_background' => $busyBackground,
            'risky' => $risky,
        ];
    }

    /**
     * Puts the product on the neutral background using a mask drawn elsewhere (grey-level PNG of the same size as the photo,
     * white = product). Intact mode only: the pixels of the product are copied untouched, nothing is resampled, and the
     * result is stored without loss. The "edge" option moves the cut by a fraction of a pixel step (positive = tighter).
     *
     * @param  array<string, mixed>  $options  see defaults()
     * @return array{contents: string, mime: string, extension: string, width: int, height: int, warnings: list<string>, coverage: float, cropped_only: bool, busy_background: bool, risky: bool}
     *
     * @throws RuntimeException
     */
    public static function applyMask(string $binary, string $maskBinary, array $options, bool $webp = true): array
    {
        if (! ImageOptimizer::available()) {
            throw new RuntimeException('L’extension GD de PHP est nécessaire pour traiter les photos.');
        }

        $options = array_replace(self::defaults(), $options);
        $info = @getimagesizefromstring($binary);

        if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Format de photo non pris en charge (JPEG, PNG ou WebP attendus).');
        }

        if (! ImageOptimizer::ensureMemory((int) ($info[0] * $info[1] * 14) + strlen($binary) * 3 + 64_000_000)) {
            throw new RuntimeException('Mémoire PHP insuffisante pour cette photo.');
        }

        $source = @imagecreatefromstring($binary);
        $mask = @imagecreatefromstring($maskBinary);

        if (! $source instanceof GdImage || ! $mask instanceof GdImage) {
            throw new RuntimeException('Photo ou masque illisible.');
        }

        $source = ImageOptimizer::orient($source, $binary, $info['mime']);
        $width = imagesx($source);
        $height = imagesy($source);

        if (imagesx($mask) !== $width || imagesy($mask) !== $height) {
            throw new RuntimeException('Le masque ne correspond pas à la photo ('.imagesx($mask).' × '.imagesy($mask).' au lieu de '.$width.' × '.$height.') : relancez le traitement sur l’export le plus récent.');
        }

        $threshold = max(40, min(215, 128 + max(-3, min(3, (int) $options['edge'])) * 24));
        [$minX, $minY, $maxX, $maxY, $count] = [$width, $height, -1, -1, 0];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ((imagecolorat($mask, $x, $y) & 0xFF) < $threshold) {
                    continue;
                }

                $count++;
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
                $minY = min($minY, $y);
                $maxY = max($maxY, $y);
            }
        }

        $coverage = $count / max(1, $width * $height);

        if ($count === 0 || $coverage < 0.004) {
            throw new RuntimeException('Le masque ne contient aucun produit.');
        }

        $cropWidth = $maxX - $minX + 1;
        $cropHeight = $maxY - $minY + 1;
        [$red, $green, $blue] = self::hexToRgb((string) $options['background']);
        $target = ($red << 16) | ($green << 8) | $blue;
        $marginRatio = max(0, min(30, (int) $options['margin'])) / 100;
        $side = (int) ceil(max($cropWidth, $cropHeight) / (1 - 2 * $marginRatio));
        $canvas = imagecreatetruecolor($side, $side);
        imagefill($canvas, 0, 0, $target);
        $offsetX = intdiv($side - $cropWidth, 2) - $minX;
        $offsetY = intdiv($side - $cropHeight, 2) - $minY;

        for ($y = $minY; $y <= $maxY; $y++) {
            for ($x = $minX; $x <= $maxX; $x++) {
                if ((imagecolorat($mask, $x, $y) & 0xFF) >= $threshold) {
                    imagesetpixel($canvas, $x + $offsetX, $y + $offsetY, imagecolorat($source, $x, $y) & 0xFFFFFF);
                }
            }
        }

        $warnings = [];

        if ($minX === 0 || $minY === 0 || $maxX === $width - 1 || $maxY === $height - 1) {
            $warnings[] = 'Le produit touche le bord de la photo : il est peut-être coupé.';
        }

        ob_start();

        if ($webp && function_exists('imagewebp')) {
            imagewebp($canvas, null, IMG_WEBP_LOSSLESS);
            $mime = 'image/webp';
        } else {
            imagepng($canvas, null, 6);
            $mime = 'image/png';
        }

        $contents = (string) ob_get_clean();

        return [
            'contents' => $contents,
            'mime' => $mime,
            'extension' => ImageOptimizer::extensionFor($mime),
            'width' => $side,
            'height' => $side,
            'warnings' => $warnings,
            'coverage' => round($coverage, 4),
            'cropped_only' => false,
            'busy_background' => false,
            'risky' => false,
        ];
    }

    public static function normalizeHex(?string $hex): string
    {
        $hex = strtoupper(ltrim(trim((string) $hex), '#'));

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return preg_match('/^[0-9A-F]{6}$/', $hex) ? '#'.$hex : '#FFFFFF';
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function hexToRgb(string $hex): array
    {
        $hex = ltrim(self::normalizeHex($hex), '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    private static function hexInt(string $hex): int
    {
        [$red, $green, $blue] = self::hexToRgb($hex);

        return ($red << 16) | ($green << 8) | $blue;
    }

    /**
     * Crop-only mode: everything inside the rectangle that holds the visible content is kept untouched (a 1.5 % safety margin around it).
     *
     * @param  array<int, int>  $state
     */
    private static function fillBoundingBox(array &$state, int $width, int $height): void
    {
        $minX = $width;
        $minY = $height;
        $maxX = -1;
        $maxY = -1;

        foreach ($state as $index => $value) {
            if ($value === 1) {
                continue;
            }

            $x = $index % $width;
            $y = intdiv($index, $width);
            $minX = min($minX, $x);
            $maxX = max($maxX, $x);
            $minY = min($minY, $y);
            $maxY = max($maxY, $y);
        }

        if ($maxX < 0) {
            return;
        }

        $pad = max(2, (int) round(0.015 * max($width, $height)));

        for ($y = max(0, $minY - $pad); $y <= min($height - 1, $maxY + $pad); $y++) {
            for ($x = max(0, $minX - $pad); $x <= min($width - 1, $maxX + $pad); $x++) {
                $state[$y * $width + $x] = 3;
            }
        }
    }

    private static function smooth(float $value): float
    {
        $value = max(0.0, min(1.0, $value));

        return $value * $value * (3 - 2 * $value);
    }

    /**
     * True when the photo already has a transparent background (PNG/WebP cut-out): its own opacity is then used.
     */
    private static function hasTransparentBorder(GdImage $image): bool
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $seen = 0;
        $transparent = 0;

        for ($x = 0; $x < $width; $x += 3) {
            foreach ([0, $height - 1] as $y) {
                $seen++;
                $transparent += ((imagecolorat($image, $x, $y) >> 24) & 0x7F) >= 100 ? 1 : 0;
            }
        }

        for ($y = 0; $y < $height; $y += 3) {
            foreach ([0, $width - 1] as $x) {
                $seen++;
                $transparent += ((imagecolorat($image, $x, $y) >> 24) & 0x7F) >= 100 ? 1 : 0;
            }
        }

        return $seen > 0 && $transparent / $seen > 0.6;
    }

    /**
     * @return list<int>
     */
    private static function borderIndexes(int $width, int $height): array
    {
        $ring = max(1, min(3, (int) floor(min($width, $height) / 100)));
        $indexes = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($x < $ring || $y < $ring || $x >= $width - $ring || $y >= $height - $ring) {
                    $indexes[] = $y * $width + $x;
                }
            }
        }

        return $indexes;
    }

    /**
     * Groups the colours of the border into a few background colours (the product may touch the border: tiny groups are ignored).
     *
     * @param  array<int, int>  $pixels
     * @param  list<int>  $border
     * @return list<array{rgb: array{0: int, 1: int, 2: int}, lab: array{0: float, 1: float, 2: float}, count: int}>
     */
    private static function references(array $pixels, array $border): array
    {
        $groups = [];
        $step = max(1, intdiv(count($border), 4000));

        foreach ($border as $position => $index) {
            if ($position % $step !== 0) {
                continue;
            }

            $pixelLab = self::lab($pixels[$index]);
            $best = null;
            $bestDistance = 9.0;

            foreach ($groups as $key => $group) {
                $distance = self::distance($pixelLab, $group['lab'], false);

                if ($distance < $bestDistance) {
                    $bestDistance = $distance;
                    $best = $key;
                }
            }

            if ($best === null) {
                $groups[] = ['sum' => [0, 0, 0], 'count' => 0, 'lab' => $pixelLab];
                $best = array_key_last($groups);
            }

            $groups[$best]['sum'][0] += ($pixels[$index] >> 16) & 0xFF;
            $groups[$best]['sum'][1] += ($pixels[$index] >> 8) & 0xFF;
            $groups[$best]['sum'][2] += $pixels[$index] & 0xFF;
            $groups[$best]['count']++;
            $mean = self::lab((int) ((int) round($groups[$best]['sum'][0] / $groups[$best]['count']) << 16 | (int) round($groups[$best]['sum'][1] / $groups[$best]['count']) << 8 | (int) round($groups[$best]['sum'][2] / $groups[$best]['count'])));
            $groups[$best]['lab'] = $mean;
        }

        $sampled = max(1, (int) array_sum(array_column($groups, 'count')));
        usort($groups, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $references = [];

        foreach (array_slice($groups, 0, self::MAX_REFERENCES) as $group) {
            if ($group['count'] / $sampled < 0.06 && $references !== []) {
                continue;
            }

            $rgb = [(int) round($group['sum'][0] / $group['count']), (int) round($group['sum'][1] / $group['count']), (int) round($group['sum'][2] / $group['count'])];
            $references[] = ['rgb' => $rgb, 'lab' => self::lab(($rgb[0] << 16) | ($rgb[1] << 8) | $rgb[2]), 'count' => $group['count']];
        }

        return $references;
    }

    /**
     * @param  list<array{rgb: array{0: int, 1: int, 2: int}, lab: array{0: float, 1: float, 2: float}, count: int}>  $references
     * @return list<array{rgb: array{0: int, 1: int, 2: int}, lab: array{0: float, 1: float, 2: float}, count: int}>
     */
    private static function mergeReferences(array $references): array
    {
        $merged = [];

        foreach ($references as $reference) {
            foreach ($merged as $known) {
                if (self::distance($reference['lab'], $known['lab'], false) < 4.0) {
                    continue 2;
                }
            }

            $merged[] = $reference;
        }

        return array_slice($merged, 0, self::MAX_REFERENCES + 4);
    }

    /**
     * @param  array<int, int>  $pixels
     * @param  array{0: float, 1: float, 2: float}|array<int, float>  $point
     * @return array{rgb: array{0: int, 1: int, 2: int}, lab: array{0: float, 1: float, 2: float}, count: int}
     */
    private static function pointColour(array $pixels, int $width, int $height, array $point): array
    {
        $centre = self::pointIndex($point, $width, $height);
        $cx = $centre % $width;
        $cy = intdiv($centre, $width);
        $sum = [0, 0, 0];
        $count = 0;

        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;

                if ($x < 0 || $y < 0 || $x >= $width || $y >= $height) {
                    continue;
                }

                $value = $pixels[$y * $width + $x];
                $sum[0] += ($value >> 16) & 0xFF;
                $sum[1] += ($value >> 8) & 0xFF;
                $sum[2] += $value & 0xFF;
                $count++;
            }
        }

        $rgb = [(int) round($sum[0] / $count), (int) round($sum[1] / $count), (int) round($sum[2] / $count)];

        return ['rgb' => $rgb, 'lab' => self::lab(($rgb[0] << 16) | ($rgb[1] << 8) | $rgb[2]), 'count' => 1];
    }

    /**
     * @param  array<int, float>  $point
     */
    private static function pointIndex(array $point, int $width, int $height): int
    {
        $x = max(0, min($width - 1, (int) round(((float) ($point[0] ?? 0)) * ($width - 1))));
        $y = max(0, min($height - 1, (int) round(((float) ($point[1] ?? 0)) * ($height - 1))));

        return $y * $width + $x;
    }

    /**
     * Marks the area around a "keep" point (same colour, connected) so the background fill can never enter it.
     *
     * @param  array<int, int>  $pixels
     * @param  array<int, int>  $state
     * @param  array<int, float>  $point
     */
    private static function protectRegion(array $pixels, array &$state, int $width, int $height, array $point, float $threshold): void
    {
        $start = self::pointIndex($point, $width, $height);
        $reference = [self::lab($pixels[$start])];
        $radius = 0.09 * max($width, $height);
        $sx = $start % $width;
        $sy = intdiv($start, $width);
        $stack = [$start];
        $state[$start] = 2;

        while ($stack !== []) {
            $index = array_pop($stack);
            $x = $index % $width;

            foreach (self::neighbours($index, $x, $width, $height) as $next) {
                if ($state[$next] !== 0) {
                    continue;
                }

                if (($next % $width - $sx) ** 2 + (intdiv($next, $width) - $sy) ** 2 > $radius ** 2) {
                    continue;
                }

                if (self::distance(self::lab($pixels[$next]), $reference[0], false) <= $threshold) {
                    $state[$next] = 2;
                    $stack[] = $next;
                }
            }
        }
    }

    /**
     * @param  array<int, int>  $state
     * @param  list<int>  $stack
     */
    private static function flood(array &$state, array $stack, int $width, int $height, callable $matches, array $pixels, float $stepLimit, bool $ignoreShadows): void
    {
        while ($stack !== []) {
            $index = array_pop($stack);
            $x = $index % $width;
            $here = null;

            foreach (self::neighbours($index, $x, $width, $height) as $next) {
                if ($state[$next] !== 0) {
                    continue;
                }

                if (! $matches($next)) {
                    $state[$next] = 3;

                    continue;
                }

                // A faint outline (white product on a white backdrop) is still a jump of colour between two neighbours:
                // the fill does not cross it, even when both sides are close to the background colour.
                $here ??= self::lab($pixels[$index]);

                if (self::distance(self::lab($pixels[$next]), $here, $ignoreShadows) > $stepLimit) {
                    continue;
                }

                $state[$next] = 1;
                $stack[] = $next;
            }
        }
    }

    /**
     * @return list<int>
     */
    private static function neighbours(int $index, int $x, int $width, int $height): array
    {
        $list = [];

        if ($x > 0) {
            $list[] = $index - 1;
        }

        if ($x < $width - 1) {
            $list[] = $index + 1;
        }

        if ($index >= $width) {
            $list[] = $index - $width;
        }

        if ($index < ($height - 1) * $width) {
            $list[] = $index + $width;
        }

        return $list;
    }

    /**
     * Keeps the product (largest foreground area and any sizeable one) and drops the specks left on the background.
     *
     * @param  array<int, int>  $state
     */
    private static function removeDust(array &$state, int $width, int $height): void
    {
        $total = $width * $height;
        $label = array_fill(0, $total, 0);
        $sizes = [];
        $protected = [];
        $current = 0;

        for ($start = 0; $start < $total; $start++) {
            if ($state[$start] === 1 || $label[$start] !== 0) {
                continue;
            }

            $current++;
            $label[$start] = $current;
            $stack = [$start];
            $size = 0;
            $protected[$current] = false;

            while ($stack !== []) {
                $index = array_pop($stack);
                $size++;
                $protected[$current] = $protected[$current] || $state[$index] === 2;

                foreach (self::neighbours($index, $index % $width, $width, $height) as $next) {
                    if ($state[$next] !== 1 && $label[$next] === 0) {
                        $label[$next] = $current;
                        $stack[] = $next;
                    }
                }
            }

            $sizes[$current] = $size;
        }

        if ($sizes === []) {
            return;
        }

        $largest = max($sizes);

        foreach ($label as $index => $value) {
            if ($value !== 0 && $sizes[$value] < $largest * 0.03 && ! $protected[$value]) {
                $state[$index] = 1;
            }
        }
    }

    /**
     * @param  array<int, int>  $state
     */
    private static function borderForeground(array $state, int $width, int $height): float
    {
        $border = self::borderIndexes($width, $height);
        $foreground = 0;

        foreach ($border as $index) {
            $foreground += $state[$index] === 1 ? 0 : 1;
        }

        return $border === [] ? 0.0 : $foreground / count($border);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $lab
     * @param  list<array{rgb: array{0: int, 1: int, 2: int}, lab: array{0: float, 1: float, 2: float}, count: int}>  $references
     * @return array{0: float, 1: int} distance to the closest background colour and its position in the list
     */
    private static function nearest(array $lab, array $references, bool $ignoreShadows): array
    {
        $best = INF;
        $position = 0;

        foreach ($references as $key => $reference) {
            $distance = self::distance($lab, $reference['lab'], $ignoreShadows);

            if ($distance < $best) {
                $best = $distance;
                $position = $key;
            }
        }

        return [$best, $position];
    }

    /**
     * Perceptual distance (CIE Lab). With $ignoreShadows, a pixel that is only darker than the background counts much less.
     *
     * @param  array{0: float, 1: float, 2: float}  $pixel
     * @param  array{0: float, 1: float, 2: float}  $reference
     */
    private static function distance(array $pixel, array $reference, bool $ignoreShadows): float
    {
        $dl = $pixel[0] - $reference[0];

        if ($ignoreShadows && $dl < 0) {
            $dl *= 0.25;
        }

        return sqrt($dl * $dl + ($pixel[1] - $reference[1]) ** 2 + ($pixel[2] - $reference[2]) ** 2);
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private static function lab(int $rgb): array
    {
        static $linear = null;

        if ($linear === null) {
            $linear = [];

            for ($i = 0; $i < 256; $i++) {
                $c = $i / 255;
                $linear[$i] = $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }
        }

        $r = $linear[($rgb >> 16) & 0xFF];
        $g = $linear[($rgb >> 8) & 0xFF];
        $b = $linear[$rgb & 0xFF];
        $x = ($r * 0.4124564 + $g * 0.3575761 + $b * 0.1804375) / 0.95047;
        $y = $r * 0.2126729 + $g * 0.7151522 + $b * 0.0721750;
        $z = ($r * 0.0193339 + $g * 0.1191920 + $b * 0.9503041) / 1.08883;
        $fx = $x > 0.008856 ? $x ** (1 / 3) : 7.787 * $x + 16 / 116;
        $fy = $y > 0.008856 ? $y ** (1 / 3) : 7.787 * $y + 16 / 116;
        $fz = $z > 0.008856 ? $z ** (1 / 3) : 7.787 * $z + 16 / 116;

        return [116 * $fy - 16, 500 * ($fx - $fy), 200 * ($fy - $fz)];
    }
}
