<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * A business's logo to put inside an email. A link to the file breaks when the email app can't reach the site, and in
 * every email already sent once the logo changes. PNG because some email apps don't show WebP.
 */
class EmailLogo
{
    // The largest it's shown; the picture itself has twice as many pixels, for sharp screens
    private const WIDTH = 220;

    private const HEIGHT = 48;

    /** @return array{png: string, width: int, height: int}|null null when there's no picture to show */
    public static function for(?string $path): ?array
    {
        $file = $path ? Storage::disk('public')->get($path) : null;
        $image = $file ? @imagecreatefromstring($file) : false;
        if (! $image) {
            return null;
        }

        [$width, $height] = [imagesx($image), imagesy($image)];
        $fit = min(self::WIDTH / $width, self::HEIGHT / $height);
        $size = fn (int $side, float $scale) => max(1, (int) round($side * $scale));
        $sharp = min(1, $fit * 2);
        $small = imagecreatetruecolor($size($width, $sharp), $size($height, $sharp));
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);

        ob_start();
        imagepng($small, null, 9);

        // Set sizes: Outlook on Windows ignores max-width
        return ['png' => (string) ob_get_clean(), 'width' => $size($width, min(1, $fit)), 'height' => $size($height, min(1, $fit))];
    }
}
