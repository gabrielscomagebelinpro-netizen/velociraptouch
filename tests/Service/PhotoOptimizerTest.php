<?php

namespace App\Tests\Service;

use App\Service\PhotoOptimizer;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('gd')]
final class PhotoOptimizerTest extends TestCase
{
    private const EXIF = "Exif\0\0II*\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0";
    private const ICC = "ICC_PROFILE\0\x01\x01profil-de-test";

    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'photo-');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function testHeavyJpegShrinksAndKeepsDimensionsAndMetadata(): void
    {
        $before = $this->writeJpeg($this->segment(0xE1, self::EXIF).$this->segment(0xE2, self::ICC));

        $size = (new PhotoOptimizer())->optimize($this->path, 'image/jpeg');

        self::assertLessThan(strlen($before) * 0.85, $size);
        self::assertSame($size, filesize($this->path));
        self::assertSame([1600, 1200], array_slice((array) getimagesize($this->path), 0, 2));
        $after = (string) file_get_contents($this->path);
        self::assertStringContainsString(self::EXIF, $after);
        self::assertStringContainsString(self::ICC, $after);
        self::assertFileDoesNotExist($this->path.'.tmp');

        // Un second passage ne doit pas dégrader la photo une nouvelle fois.
        (new PhotoOptimizer())->optimize($this->path, 'image/jpeg');
        self::assertStringEqualsFile($this->path, $after);
    }

    public function testHdrJpegIsLeftUntouched(): void
    {
        $this->assertUntouched($this->writeJpeg($this->segment(0xE1, "http://ns.adobe.com/xap/1.0/\0hdrgm:Version")), 'image/jpeg');
    }

    public function testTruncatedJpegIsLeftUntouched(): void
    {
        $jpeg = $this->writeJpeg();
        $jpeg = substr($jpeg, 0, intdiv(strlen($jpeg) * 9, 10));
        file_put_contents($this->path, $jpeg);

        $this->assertUntouched($jpeg, 'image/jpeg');
    }

    public function testOtherFormatsAreLeftUntouched(): void
    {
        file_put_contents($this->path, 'contenu heic');

        $this->assertUntouched('contenu heic', 'image/heic');
    }

    public function testPngIsCompressedWithoutAnyLoss(): void
    {
        $image = imagecreatetruecolor(300, 200);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        for ($x = 0; $x < 300; ++$x) {
            for ($y = 0; $y < 200; ++$y) {
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $x % 256, $y, ($x * $y) % 256, $x % 128));
            }
        }
        imagepng($image, $this->path, 1);
        $before = filesize($this->path);

        $size = (new PhotoOptimizer())->optimize($this->path, 'image/png');

        self::assertLessThan($before, $size);
        $result = imagecreatefrompng($this->path);
        self::assertNotFalse($result);
        for ($x = 0; $x < 300; ++$x) {
            for ($y = 0; $y < 200; ++$y) {
                if (imagecolorat($image, $x, $y) !== imagecolorat($result, $x, $y)) {
                    self::fail(sprintf('Pixel (%d, %d) modifié.', $x, $y));
                }
            }
        }
    }

    private function assertUntouched(string $expected, string $mimeType): void
    {
        clearstatcache();
        self::assertSame(strlen($expected), (new PhotoOptimizer())->optimize($this->path, $mimeType));
        self::assertStringEqualsFile($this->path, $expected);
    }

    /** JPEG de plus de 1 Mo (bruit léger, qualité 100), avec les segments donnés. */
    private function writeJpeg(string $segments = ''): string
    {
        mt_srand(1);
        $image = imagecreatetruecolor(1600, 1200);
        for ($x = 0; $x < 1600; $x += 2) {
            for ($y = 0; $y < 1200; $y += 2) {
                $noise = mt_rand(0, 40);
                imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, (intdiv($x, 8) + $noise) << 16 | (intdiv($y, 8) + $noise) << 8 | (90 + $noise));
            }
        }
        imagejpeg($image, $this->path, 100);
        $jpeg = (string) file_get_contents($this->path);
        $jpeg = substr($jpeg, 0, 2).$segments.substr($jpeg, 2);
        file_put_contents($this->path, $jpeg);
        self::assertGreaterThan(1024 * 1024, strlen($jpeg));

        return $jpeg;
    }

    private function segment(int $marker, string $payload): string
    {
        return "\xFF".chr($marker).pack('n', strlen($payload) + 2).$payload;
    }
}
