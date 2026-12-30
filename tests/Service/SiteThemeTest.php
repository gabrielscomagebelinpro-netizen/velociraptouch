<?php

namespace App\Tests\Service;

use App\Service\SiteTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteThemeTest extends TestCase
{
    private const PUBLIC_DIR = __DIR__.'/../../public';

    /** @return iterable<string, array{string, string}> */
    public static function themes(): iterable
    {
        foreach (SiteTheme::THEMES as $slug => $theme) {
            yield $slug => [(string) $slug, $theme[2]];
        }
    }

    #[DataProvider('themes')]
    public function testThemeIsCompleteAndReadable(string $slug, string $browserColor): void
    {
        $css = (string) file_get_contents(self::PUBLIC_DIR.'/assets/css/themes.css');
        self::assertSame(1, preg_match('/\[data-theme="'.$slug.'"\] \{([^}]*--ink:[^}]*)\}/', $css, $block), 'Couleurs absentes de themes.css.');

        preg_match_all('/--([a-z-]+): (#[0-9a-f]{6});/', $block[1], $matches);
        $colors = array_combine($matches[1], $matches[2]);
        self::assertSame($browserColor, $colors['ink']);

        preg_match_all('/url\("([^"]+)"\)/', $block[1], $files);
        self::assertCount(2, $files[1]);
        foreach ($files[1] as $file) {
            self::assertFileExists(self::PUBLIC_DIR.$file);
        }

        // WCAG AA : 4,5:1 pour les textes courants.
        self::assertGreaterThanOrEqual(4.5, self::contrast($colors['turquoise'], $colors['paper']), 'Boutons et liens sur fond clair.');
        self::assertGreaterThanOrEqual(4.5, self::contrast($colors['line'], $colors['ink']), 'Couleur vive sur fond foncé.');
        self::assertGreaterThanOrEqual(7, self::contrast($colors['ink'], $colors['paper']), 'Texte courant.');
    }

    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            [$r, $g, $b] = array_map(
                static fn (int $c): float => $c / 255 <= 0.04045 ? $c / 255 / 12.92 : (($c / 255 + 0.055) / 1.055) ** 2.4,
                sscanf($hex, '#%02x%02x%02x'),
            );

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        $values = [$luminance($a), $luminance($b)];

        return (max($values) + 0.05) / (min($values) + 0.05);
    }
}
