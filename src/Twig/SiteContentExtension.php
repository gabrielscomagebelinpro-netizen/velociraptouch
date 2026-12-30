<?php

namespace App\Twig;

use App\Service\SecretSantaFeature;
use App\Service\SiteLinks;
use App\Service\SiteTheme;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFunction;

/**
 * Expose aux gabarits les liens modifiables depuis l'admin : licence_sheet_url, image_rights_url,
 * rugby5_rules_url et image_rights_qr.
 * La fonction secret_santa_enabled() indique si l'onglet Secret Santa est activé ;
 * site_theme() et site_theme_color() donnent le thème de l'année appliqué au site.
 */
final class SiteContentExtension extends AbstractExtension implements GlobalsInterface
{
    public function __construct(
        private readonly SiteLinks $links,
        private readonly SecretSantaFeature $secretSanta,
        private readonly SiteTheme $siteTheme,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('secret_santa_enabled', $this->secretSanta->isEnabled(...)),
            new TwigFunction('site_theme', $this->siteTheme->active(...)),
            new TwigFunction('site_theme_color', $this->siteTheme->browserColor(...)),
        ];
    }

    public function getGlobals(): array
    {
        return $this->links->all();
    }
}
