<?php

namespace App\Tests\Command;

use App\Command\OptimizePhotosCommand;
use App\Entity\Event;
use App\Entity\EventPhoto;
use App\Service\PhotoOptimizer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

#[RequiresPhpExtension('gd')]
final class OptimizePhotosCommandTest extends TestCase
{
    private string $directory;
    private EventPhoto $photo;
    private CommandTester $command;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/photos-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/events', 0755, true);
        mkdir($this->directory.'/public/products', 0755, true);
        foreach (['/events/a.png', '/public/products/b.png'] as $file) {
            $image = imagecreatetruecolor(300, 200);
            imagefilledellipse($image, 150, 100, 200, 120, 0x007C81);
            imagepng($image, $this->directory.$file, 0);
        }
        $this->photo = new EventPhoto(new Event(), 'a.png', 'a.png', 'image/png', (int) filesize($this->directory.'/events/a.png'));
        $missing = new EventPhoto(new Event(), 'absente.png', 'absente.png', 'image/png', 10);

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findAll')->willReturn([$this->photo, $missing]);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $this->command = new CommandTester(new OptimizePhotosCommand(
            $entityManager,
            new PhotoOptimizer(),
            $this->directory.'/events',
            $this->directory.'/public',
        ));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testDryRunChangesNothing(): void
    {
        $before = $this->sizes();

        $this->command->execute(['--dry-run' => true]);

        self::assertSame($before, $this->sizes());
        self::assertSame($before[0], $this->photo->getFileSize());
        self::assertStringContainsString('[Simulation] 2 photo(s) allégée(s) sur 2', $this->command->getDisplay());
    }

    public function testNothingChangesWithoutConfirmation(): void
    {
        $before = $this->sizes();
        $this->command->setInputs(['no']);

        $this->command->execute([]);

        self::assertSame($before, $this->sizes());
    }

    public function testPhotosAreReplacedAndTheirSizeIsUpdated(): void
    {
        $before = $this->sizes();

        $this->command->execute([], ['interactive' => false]);

        $after = $this->sizes();
        self::assertLessThan($before[0], $after[0]);
        self::assertLessThan($before[1], $after[1]);
        self::assertSame($after[0], $this->photo->getFileSize());
        self::assertStringContainsString('1 photo(s) enregistrée(s) en base mais absente(s)', $this->command->getDisplay());
    }

    /** @return array{int, int} */
    private function sizes(): array
    {
        clearstatcache();

        return [(int) filesize($this->directory.'/events/a.png'), (int) filesize($this->directory.'/public/products/b.png')];
    }
}
