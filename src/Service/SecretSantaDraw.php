<?php

namespace App\Service;

use App\Entity\SecretSantaEntry;
use App\Entity\SecretSantaRound;
use App\Repository\SecretSantaEntryRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Random\Engine\Secure;
use Random\Randomizer;

final class SecretSantaDraw
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretSantaEntryRepository $entries,
    ) {
    }

    public function drawIfDue(SecretSantaRound $round, \DateTimeImmutable $now): void
    {
        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($round, $now): void {
            $lockedRound = $entityManager->find(SecretSantaRound::class, $round->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$lockedRound instanceof SecretSantaRound
                || $lockedRound->getDrawnAt() !== null
                || $lockedRound->getRegistrationDeadline() === null
                || $lockedRound->getRegistrationDeadline() > $now
            ) {
                return;
            }

            $participants = $this->entries->findForRound($lockedRound);
            if (count($participants) < 2) {
                return;
            }

            self::assignRecipients($participants);
            $lockedRound->setDrawnAt($now);
            $entityManager->flush();
        });
    }

    /**
     * @param SecretSantaEntry[] $participants
     */
    public static function assignRecipients(array $participants): void
    {
        if (count($participants) < 2) {
            throw new \InvalidArgumentException('Le tirage nécessite au moins deux personnes inscrites.');
        }

        $randomizer = new Randomizer(new Secure());
        do {
            $shuffled = $randomizer->shuffleArray($participants);
            $isValid = true;
            foreach ($participants as $index => $entry) {
                if ($entry->getUser() === $shuffled[$index]->getUser()) {
                    $isValid = false;
                    break;
                }
            }
        } while (!$isValid);

        foreach ($shuffled as $index => $entry) {
            $participants[$index]->setRecipient($entry->getUser());
        }
    }
}
