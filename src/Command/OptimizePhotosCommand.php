<?php

namespace App\Command;

use App\Entity\EventPhoto;
use App\Service\PhotoOptimizer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Applique aux photos déjà en ligne le traitement fait à l'envoi. Peut être relancée : une photo déjà allégée ne change plus. */
#[AsCommand(name: 'app:photos:optimize', description: 'Allège les photos déjà stockées, sans changer leur définition.')]
final class OptimizePhotosCommand extends Command
{
    private const TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PhotoOptimizer $photoOptimizer,
        #[Autowire('%kernel.project_dir%/var/uploads/events')]
        private readonly string $eventPhotoDirectory,
        #[Autowire('%kernel.project_dir%/public/uploads')]
        private readonly string $publicUploadDirectory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Calcule la place gagnée sans modifier les photos.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        if (!$dryRun && $input->isInteractive()) {
            $io->warning('Les originaux seront remplacés définitivement. Sauvegarde d’abord var/uploads/events et public/uploads.');
            if (!$io->confirm('Continuer ?', false)) {
                return Command::SUCCESS;
            }
        }

        $total = $optimized = $missing = $before = $after = 0;
        $process = function (string $path, string $mimeType) use ($dryRun, &$total, &$optimized, &$before, &$after): int {
            $oldSize = (int) filesize($path);
            $newSize = $dryRun ? $this->simulate($path, $mimeType) : $this->photoOptimizer->optimize($path, $mimeType);
            ++$total;
            $optimized += $newSize < $oldSize ? 1 : 0;
            $before += $oldSize;
            $after += $newSize;

            return $newSize;
        };

        // 1. Photos des événements et des albums : la taille est aussi enregistrée en base.
        foreach ($this->entityManager->getRepository(EventPhoto::class)->findAll() as $photo) {
            $path = $this->eventPhotoDirectory.'/'.$photo->getFilename();
            if (!is_file($path)) {
                ++$missing;
                continue;
            }
            $size = $process($path, $photo->getMimeType());
            if (!$dryRun && $size !== $photo->getFileSize()) {
                $photo->setFileSize($size);
                // Après chaque photo : si la commande est interrompue, la base reste juste.
                $this->entityManager->flush();
            }
        }

        // 2. Images publiques : produits, partenaires, QR code.
        foreach (self::TYPES as $extension => $mimeType) {
            foreach (glob($this->publicUploadDirectory.'/*/*.'.$extension) ?: [] as $path) {
                $process($path, $mimeType);
            }
        }

        if ($missing > 0) {
            $io->note(sprintf('%d photo(s) enregistrée(s) en base mais absente(s) du disque.', $missing));
        }
        $io->success(sprintf(
            '%s%d photo(s) allégée(s) sur %d : %.1f Mo → %.1f Mo (%.1f Mo gagnés).',
            $dryRun ? '[Simulation] ' : '',
            $optimized,
            $total,
            $before / 1024 ** 2,
            $after / 1024 ** 2,
            ($before - $after) / 1024 ** 2,
        ));

        return Command::SUCCESS;
    }

    /** Traite une copie temporaire pour connaître la taille obtenue. */
    private function simulate(string $path, string $mimeType): int
    {
        $copy = tempnam(sys_get_temp_dir(), 'photo-');
        if ($copy === false || !copy($path, $copy)) {
            throw new \RuntimeException('La copie temporaire ne peut pas être créée.');
        }
        try {
            clearstatcache(true, $copy);

            return $this->photoOptimizer->optimize($copy, $mimeType);
        } finally {
            unlink($copy);
        }
    }
}
