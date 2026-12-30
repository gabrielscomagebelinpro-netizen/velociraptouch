<?php

namespace App\Service;

use App\Entity\SecretSantaEntry;
use App\Entity\SecretSantaRound;
use App\Entity\SiteSetting;
use App\Repository\SiteSettingRepository;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Activation de l'onglet Secret Santa depuis l'administration, une édition par an : on l'active en décembre,
 * on le désactive une fois les fêtes passées, et chaque nouvelle activation repart d'une édition vierge.
 */
final class SecretSantaFeature
{
    private const SETTING = 'secret_santa_enabled';

    private ?bool $enabled = null;

    public function __construct(
        private readonly SiteSettingRepository $settings,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** Actif par défaut, tant que l'administration ne l'a pas désactivé. */
    public function isEnabled(): bool
    {
        if ($this->enabled === null) {
            try {
                $this->enabled = $this->settings->find(self::SETTING)?->getValue() !== '0';
            } catch (DbalException) {
                // Base indisponible : le site reste affichable avec sa navigation par défaut (voir SiteLinks).
                $this->enabled = true;
            }
        }

        return $this->enabled;
    }

    /** Ferme l'édition en cours : l'onglet disparaît du site, ses données restent jusqu'à la prochaine activation. */
    public function disable(): void
    {
        $this->store('0');
        $this->entityManager->flush();
        $this->enabled = false;
    }

    /**
     * Ouvre une nouvelle édition, vierge : date limite, inscriptions et tirage précédents sont effacés.
     * Sans effet si l'onglet est déjà actif, pour qu'un double envoi n'efface pas l'édition en cours.
     *
     * @return int|null nombre d'anciennes inscriptions effacées, null si l'onglet était déjà actif
     */
    public function startNewEdition(): ?int
    {
        if ($this->isEnabled()) {
            return null;
        }

        $deletedEntries = $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager): int {
            $deleted = (int) $entityManager->createQuery('DELETE FROM '.SecretSantaEntry::class.' e')->execute();
            $entityManager->createQuery('DELETE FROM '.SecretSantaRound::class.' r')->execute();
            $this->store('1');

            return $deleted;
        });
        $this->enabled = true;

        return $deletedEntries;
    }

    private function store(string $value): void
    {
        $setting = $this->settings->find(self::SETTING);
        if ($setting instanceof SiteSetting) {
            $setting->setValue($value);
        } else {
            $this->entityManager->persist(new SiteSetting(self::SETTING, $value));
        }
    }
}
