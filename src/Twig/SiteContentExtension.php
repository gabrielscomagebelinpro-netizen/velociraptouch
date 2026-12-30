<?php

namespace App\Twig;

use App\Service\SecretSantaFeature;
use App\Service\SiteLinks;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFunction;

/**
 * Expose aux gabarits les liens modifiables depuis l'admin : licence_sheet_url, image_rights_url,
 * rugby5_rules_url et image_rights_qr.
 * La fonction secret_santa_enabled() indique si l'onglet Secret Santa est activé.
 */
final class SiteContentExtension extends AbstractExtension implements GlobalsInterface
{
    public function __construct(
        private readonly SiteLinks $links,
        private readonly SecretSantaFeature $secretSanta,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('secret_santa_enabled', $this->secretSanta->isEnabled(...))];
    }

    public function getGlobals(): array
    {
        return $this->links->all();
    }
}
