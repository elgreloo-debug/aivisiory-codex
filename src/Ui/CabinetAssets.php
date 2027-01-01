<?php
declare(strict_types=1);
namespace AIVisiory\Ui;

final class CabinetAssets
{
    /** Match the font requests and layered import in vision.css, without applying Bootstrap twice. */
    public static function preload(string $locale): string
    {
        $fonts = ['latin'];
        if (in_array($locale, ['ru','uk','ua'], true)) $fonts[] = 'cyrillic';
        $links = '';
        foreach ($fonts as $subset) {
            $links .= '<link rel="preload" as="font" href="/aivisiory/assets/fonts/inter/inter-'
                .$subset.'-wght-normal.woff2" type="font/woff2" crossorigin>';
        }
        return $links.'<link rel="preload" as="style" href="/aivisiory/assets/vendor/bootstrap/bootstrap.min.css">';
    }
}
