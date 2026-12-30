<?php

namespace App\Controller;

use App\Service\AdminActionLog;
use App\Service\SiteTheme;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Thèmes de l'année : change le style de tout le site, un seul thème à la fois. */
#[Route('/admin/themes')]
final class AdminThemeController extends AbstractController
{
    public function __construct(
        private readonly SiteTheme $siteTheme,
        private readonly AdminActionLog $actionLog,
    ) {
    }

    #[Route('', name: 'admin_themes', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/themes.html.twig', [
            'themes' => SiteTheme::THEMES,
            'active_theme' => $this->siteTheme->active(),
        ]);
    }

    /** Un champ « theme » vide rétablit le style habituel. */
    #[Route('/activer', name: 'admin_theme_activate', methods: ['POST'])]
    public function activate(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('site-theme', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $theme = (string) $request->request->get('theme');
        if ($theme !== '' && !isset(SiteTheme::THEMES[$theme])) {
            throw $this->createNotFoundException('Thème inconnu.');
        }

        $this->siteTheme->activate($theme === '' ? null : $theme);
        $name = SiteTheme::THEMES[$theme][0] ?? null;
        $this->actionLog->record('thème du site changé', ['theme' => $name ?? 'style habituel']);
        $this->addFlash('success', $name !== null
            ? sprintf('Le thème « %s » est appliqué à tout le site.', $name)
            : 'Le site a retrouvé son style habituel.');

        return $this->redirectToRoute('admin_themes');
    }
}
