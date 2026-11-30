<?php

namespace App\Repository;

use App\Entity\SecretSantaEntry;
use App\Entity\SecretSantaRound;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class SecretSantaEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SecretSantaEntry::class);
    }

    public function findForRoundAndUser(SecretSantaRound $round, User $user): ?SecretSantaEntry
    {
        return $this->findOneBy(['round' => $round, 'user' => $user]);
    }

    /** @return SecretSantaEntry[] */
    public function findForRound(SecretSantaRound $round): array
    {
        return $this->findBy(['round' => $round]);
    }

    public function countForRound(SecretSantaRound $round): int
    {
        return $this->count(['round' => $round]);
    }

    /** @return SecretSantaEntry[] */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user]);
    }
}
