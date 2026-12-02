<?php

namespace App\Reports;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Turns a Blade view into an A4 PDF.
 *
 * Project, vendor and category names can be in Amharic, and dompdf's built-in
 * fonts have no Ethiopic letters. So every PDF is set in two fonts of one
 * design, both in resources/fonts under the SIL Open Font License:
 *
 *  - Noto Sans for Latin letters, digits and punctuation;
 *  - Noto Sans Ethiopic for Ethiopic letters. dompdf falls back to it, letter
 *    by letter, for whatever the first font lacks.
 *
 * The two have the same line height, so mixed lines sit on one baseline
 * (the built-in Helvetica does not, and rows of a table then look uneven).
 *
 * The fonts are registered here by path, so nothing depends on where the
 * application is installed; dompdf keeps the metrics it works out in a cache
 * folder under storage/, which the web user can write to.
 */
final class PdfRenderer
{
    /** The font for Latin text, as named in the PDF templates' CSS. */
    public const LATIN_FAMILY = 'Noto Sans';

    /** The font for Ethiopic text, as named in the PDF templates' CSS. */
    public const FONT_FAMILY = 'Noto Sans Ethiopic';

    /** Runs of Ethiopic letters (the Ethiopic, Ethiopic Supplement and Ethiopic Extended blocks). */
    private const ETHIOPIC = '/([\x{1200}-\x{139F}\x{2D80}-\x{2DDF}\x{AB00}-\x{AB2F}]+)/u';

    private const FONT_FILES = [
        self::LATIN_FAMILY => ['normal' => 'NotoSans-Regular.ttf', 'bold' => 'NotoSans-Bold.ttf'],
        self::FONT_FAMILY => ['normal' => 'NotoSansEthiopic-Regular.ttf', 'bold' => 'NotoSansEthiopic-Bold.ttf'],
    ];

    /**
     * @param  array<string, mixed>  $data  for the view; "orientation" may be "landscape"
     */
    public static function render(string $view, array $data = []): string
    {
        $cache = self::cacheDirectory();

        $options = new Options;
        $options->setFontDir($cache);
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setChroot([resource_path('fonts'), $cache]);
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        // Only the letters a report uses are put in the file: a few kilobytes instead of the whole font.
        $options->setIsFontSubsettingEnabled(true);
        $options->setDefaultFont(self::LATIN_FAMILY);
        $options->setDefaultPaperSize('a4');

        $dompdf = new Dompdf($options);
        $metrics = $dompdf->getFontMetrics();

        foreach (self::FONT_FILES as $family => $files) {
            foreach ($files as $weight => $file) {
                // There are no italic cuts: slanted text uses the upright letters rather than another font.
                foreach (['normal', 'italic'] as $style) {
                    if (! $metrics->registerFont(['family' => $family, 'weight' => $weight, 'style' => $style], resource_path('fonts/'.$file))) {
                        throw new RuntimeException("The PDF font {$file} could not be loaded.");
                    }
                }
            }
        }

        $dompdf->setPaper('a4', $data['orientation'] ?? 'portrait');
        $dompdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $dompdf->render();

        // "Page 2 of 5" at the foot of every page, in the reader's language.
        $label = __('Page :page of :pages');

        $dompdf->getCanvas()->page_script(function (int $page, int $pages, Canvas $canvas, FontMetrics $metrics) use ($label) {
            self::mixedText($canvas, $metrics, strtr($label, [':pages' => (string) $pages, ':page' => (string) $page]), $canvas->get_width() - 36, $canvas->get_height() - 19, 8);
        });

        return (string) $dompdf->output();
    }

    /**
     * Draw one right-aligned line straight onto the page, its baseline at $baseline.
     * Unlike text in the HTML, text drawn this way gets no font fallback, so each
     * run of Ethiopic letters is drawn in the Ethiopic font and the rest in the Latin one.
     */
    private static function mixedText(Canvas $canvas, FontMetrics $metrics, string $text, float $right, float $baseline, float $size): void
    {
        $fonts = [$metrics->getFont(self::LATIN_FAMILY, 'normal'), $metrics->getFont(self::FONT_FAMILY, 'normal')];
        $runs = [];

        foreach (preg_split(self::ETHIOPIC, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $run) {
            $font = $fonts[preg_match(self::ETHIOPIC, $run)];
            $runs[] = [$run, $font, $metrics->getTextWidth($run, $font, $size)];
        }

        $x = $right - array_sum(array_column($runs, 2));

        foreach ($runs as [$run, $font, $width]) {
            // Place each run by its baseline, not its top, in case the fonts differ in height.
            $canvas->text($x, $baseline - $canvas->get_font_baseline($font, $size), $run, $font, $size, [0.35, 0.35, 0.35]);
            $x += $width;
        }
    }

    /** A folder the web user can write to, in development and in the container alike. */
    private static function cacheDirectory(): string
    {
        $directory = storage_path('framework/cache/pdf-fonts');

        File::ensureDirectoryExists($directory);

        return $directory;
    }
}
