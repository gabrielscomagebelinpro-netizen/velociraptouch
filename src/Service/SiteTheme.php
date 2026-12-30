<?php

namespace App\Service;

use App\Entity\SiteSetting;
use App\Repository\SiteSettingRepository;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Thème de l'année appliqué à tout le site (administration → « Thèmes »).
 * Un seul réglage retient le thème choisi : en activer un remplace donc forcément le précédent.
 * Les couleurs et le décor de chaque thème sont dans public/assets/css/themes.css.
 */
final class SiteTheme
{
    /** Thèmes dans l'ordre de l'année : identifiant => [nom, période, couleur de la barre du navigateur]. */
    public const THEMES = [
        'nouvel-an' => ['Nouvel An', 'Début janvier', '#14213d'],
        'hiver' => ['Hiver', 'Janvier et février', '#12304f'],
        'saint-valentin' => ['Saint-Valentin', '14 février', '#4a1026'],
        'carnaval' => ['Carnaval', 'Février ou mars', '#3a1a5c'],
        'six-nations' => ['Tournoi des Six Nations', 'Février et mars, aux couleurs du XV de France', '#0b1d4d'],
        'droits-des-femmes' => ['Droits des femmes', '8 mars', '#33164f'],
        'anniversaire' => ['Anniversaire du club', '17 mars', '#163545'],
        'saint-patrick' => ['Saint-Patrick', '17 mars', '#0d3b24'],
        'printemps' => ['Printemps', 'De mars à mai', '#23402b'],
        'paques' => ['Pâques', 'Mars ou avril', '#34425a'],
        'fiertes' => ['Mois des fiertés', 'Juin', '#2b1a4a'],
        'fete-de-la-musique' => ['Fête de la musique', '21 juin', '#1d1640'],
        'ete' => ['Été', 'Juillet et août', '#0b3c5d'],
        '14-juillet' => ['14 Juillet', '14 juillet', '#0a1f5c'],
        'rentree' => ['Rentrée', 'Septembre', '#1f2a44'],
        'automne' => ['Automne', 'De septembre à novembre', '#4a2412'],
        'octobre-rose' => ['Octobre rose', 'Octobre', '#5c1238'],
        'halloween' => ['Halloween', '31 octobre', '#2a1538'],
        'movember' => ['Movember', 'Novembre', '#1f2a30'],
        'noel' => ['Noël', 'Décembre', '#123f2b'],
    ];

    private const SETTING = 'site_theme';
    private const DEFAULT_COLOR = '#163545';

    private string|false|null $active = false;

    public function __construct(
        private readonly SiteSettingRepository $settings,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** Identifiant du thème actif, ou null pour le style habituel. */
    public function active(): ?string
    {
        if ($this->active === false) {
            try {
                $value = $this->settings->find(self::SETTING)?->getValue();
            } catch (DbalException) {
                // Base indisponible : le site reste affichable dans son style habituel (voir SiteLinks).
                $value = null;
            }
            $this->active = isset(self::THEMES[$value ?? '']) ? $value : null;
        }

        return $this->active;
    }

    /** Couleur de la barre du navigateur sur mobile. */
    public function browserColor(): string
    {
        return self::THEMES[$this->active() ?? ''][2] ?? self::DEFAULT_COLOR;
    }

    /** Applique un thème à la place du précédent ; null rétablit le style habituel. */
    public function activate(?string $theme): void
    {
        if ($theme !== null && !isset(self::THEMES[$theme])) {
            throw new \InvalidArgumentException(sprintf('Thème inconnu : %s', $theme));
        }

        $setting = $this->settings->find(self::SETTING);
        if ($setting instanceof SiteSetting) {
            $setting->setValue($theme ?? '');
        } else {
            $this->entityManager->persist(new SiteSetting(self::SETTING, $theme ?? ''));
        }
        $this->entityManager->flush();
        $this->active = $theme;
    }
}
