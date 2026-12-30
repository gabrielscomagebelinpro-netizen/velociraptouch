<?php

namespace App\Controller;

use App\Entity\SecretSantaEntry;
use App\Entity\SecretSantaRound;
use App\Entity\User;
use App\Form\SecretSantaRoundType;
use App\Repository\SecretSantaEntryRepository;
use App\Service\AdminActionLog;
use App\Service\SecretSantaDraw;
use App\Service\SecretSantaFeature;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SecretSantaController extends AbstractController
{
    public function __construct(private readonly SecretSantaFeature $feature)
    {
    }

    #[Route('/secret-santa', name: 'secret_santa', methods: ['GET'])]
    public function index(
        SecretSantaEntryRepository $entries,
        EntityManagerInterface $entityManager,
        SecretSantaDraw $draw,
    ): Response {
        $this->denyIfDisabled();

        $round = $entityManager->find(SecretSantaRound::class, SecretSantaRound::ID);
        if ($round instanceof SecretSantaRound) {
            $draw->drawIfDue($round, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $entry = $round instanceof SecretSantaRound ? $entries->findForRoundAndUser($round, $user) : null;

        return $this->render('secret_santa/index.html.twig', [
            'round' => $round,
            'entry' => $entry,
            'participant_count' => $round instanceof SecretSantaRound ? $entries->countForRound($round) : 0,
            'can_register' => $round instanceof SecretSantaRound
                && $round->getRegistrationDeadline() !== null
                && $round->getDrawnAt() === null
                && $round->getRegistrationDeadline() > new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        ]);
    }

    #[Route('/secret-santa/inscription', name: 'secret_santa_register', methods: ['POST'])]
    public function register(
        Request $request,
        EntityManagerInterface $entityManager,
        SecretSantaEntryRepository $entries,
    ): RedirectResponse {
        $this->denyIfDisabled();

        if (!$this->isCsrfTokenValid('secret-santa-register', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $registered = $entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($entries, $user): bool {
            $round = $entityManager->find(SecretSantaRound::class, SecretSantaRound::ID, LockMode::PESSIMISTIC_WRITE);
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            if (!$round instanceof SecretSantaRound
                || $round->getRegistrationDeadline() === null
                || $round->getRegistrationDeadline() <= $now
                || $round->getDrawnAt() !== null
            ) {
                return false;
            }

            if ($entries->findForRoundAndUser($round, $user) !== null) {
                return true;
            }

            $entityManager->persist(new SecretSantaEntry($round, $user));
            return true;
        });

        if (!$registered) {
            $this->addFlash('error', 'Les inscriptions au Secret Santa sont fermées.');
            return $this->redirectToRoute('secret_santa');
        }

        $this->addFlash('success', 'Tu es inscrit·e au Secret Santa !');

        return $this->redirectToRoute('secret_santa');
    }

    #[Route('/admin/secret-santa', name: 'admin_secret_santa', methods: ['GET', 'POST'])]
    public function configure(
        Request $request,
        EntityManagerInterface $entityManager,
        SecretSantaEntryRepository $entries,
    ): Response {
        $round = $entityManager->find(SecretSantaRound::class, SecretSantaRound::ID);
        if (!$round instanceof SecretSantaRound) {
            $round = new SecretSantaRound();
        }

        $form = $this->createForm(SecretSantaRoundType::class, $round);
        // Désactivé, il n'y a pas d'édition à régler : la prochaine activation repartira de zéro.
        if ($this->feature->isEnabled()) {
            $form->handleRequest($request);
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $requestedDeadline = $round->getRegistrationDeadline();
            $result = $entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($round, $requestedDeadline): string {
                $lockedRound = $entityManager->find(SecretSantaRound::class, SecretSantaRound::ID, LockMode::PESSIMISTIC_WRITE);
                if ($lockedRound instanceof SecretSantaRound) {
                    $entityManager->refresh($lockedRound);
                } else {
                    $lockedRound = $round;
                }

                if ($lockedRound->getDrawnAt() !== null) {
                    return 'drawn';
                }
                if ($requestedDeadline === null || $requestedDeadline <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
                    return 'past';
                }

                $lockedRound->setRegistrationDeadline($requestedDeadline);
                $entityManager->persist($lockedRound);
                return 'saved';
            });

            if ($result === 'drawn') {
                $this->addFlash('error', 'Le tirage a déjà été effectué : sa date limite ne peut plus être modifiée.');
            } elseif ($result === 'past') {
                $this->addFlash('error', 'La date limite doit être dans le futur.');
            } else {
                $this->addFlash('success', 'La date limite du Secret Santa a été enregistrée.');
                return $this->redirectToRoute('admin_secret_santa');
            }

            $round = $entityManager->find(SecretSantaRound::class, SecretSantaRound::ID) ?? $round;
        }

        return $this->render('secret_santa/admin.html.twig', [
            'form' => $form,
            'round' => $round,
            'participant_count' => $entityManager->contains($round) ? $entries->countForRound($round) : 0,
        ]);
    }

    #[Route('/admin/secret-santa/activation', name: 'admin_secret_santa_toggle', methods: ['POST'])]
    public function toggle(Request $request, AdminActionLog $actionLog): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('toggle-secret-santa', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($request->request->get('enabled') === '1') {
            $deletedEntries = $this->feature->startNewEdition();
            if ($deletedEntries !== null) {
                $actionLog->record('Secret Santa activé (nouvelle édition)', ['anciennes_inscriptions_effacees' => $deletedEntries]);
                $this->addFlash('success', 'Le Secret Santa est activé et remis à zéro. Choisis la date limite pour ouvrir les inscriptions.');
            }
        } else {
            $this->feature->disable();
            $actionLog->record('Secret Santa désactivé');
            $this->addFlash('success', 'Le Secret Santa est désactivé : il n’apparaît plus sur le site.');
        }

        return $this->redirectToRoute('admin_secret_santa');
    }

    /** Onglet désactivé : ses pages publiques ne sont plus accessibles. */
    private function denyIfDisabled(): void
    {
        if (!$this->feature->isEnabled()) {
            throw $this->createNotFoundException('Le Secret Santa est désactivé.');
        }
    }
}
