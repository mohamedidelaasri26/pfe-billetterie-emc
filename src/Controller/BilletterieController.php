<?php

namespace App\Controller;

use App\Entity\Billet;
use App\Entity\Commande;
use App\Entity\Representation;
use App\Entity\Tarif;
use App\Entity\Utilisateur;
use App\Enum\CanalCommande;
use App\Enum\ModePaiement;
use App\Enum\StatutBillet;
use App\Exception\BilletterieException;
use App\Repository\BilletRepository;
use App\Repository\CommandeRepository;
use App\Repository\RepresentationRepository;
use App\Repository\TarifRepository;
use App\Repository\UtilisateurRepository;
use App\Service\BilletDocumentService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class BilletterieController extends AbstractController
{
    #[Route('/representations/{id}/reserver', name: 'app_billetterie_reserver', methods: ['GET', 'POST'])]
    #[Route('/guichet/representations/{id}', name: 'app_guichet_vendre', methods: ['GET', 'POST'])]
    public function reserver(
        Representation $representation,
        Request $request,
        ReservationService $reservationService,
        BilletRepository $billetRepository,
        TarifRepository $tarifRepository,
        UtilisateurRepository $utilisateurRepository,
    ): Response {
        $reservationService->expirerReservationsObsoletes();
        $modeGuichet = $request->attributes->get('_route') === 'app_guichet_vendre';
        if ($modeGuichet) {
            $this->denyAccessUnlessGranted('ROLE_GUICHETIER');
        }

        /** @var Utilisateur|null $user */
        $user = $this->getUser();
        $rolesAcheteur = $user?->getRoles() ?? ['ROLE_CLIENT'];

        $tarifsDisponibles = array_values(array_filter(
            $tarifRepository->findActifs(),
            static fn (Tarif $t): bool => $t->estAutorisePourRoles($rolesAcheteur)
        ));

        if ($request->isMethod('POST')) {
            if ($user === null) {
                $this->addFlash('warning', 'Veuillez vous connecter ou créer un compte pour finaliser votre réservation.');

                return $this->redirectToRoute('app_login');
            }

            if (!$this->isCsrfTokenValid('reserver_rep_' . $representation->getId(), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $tarifId = $request->request->getInt('tarif_id');
            $tarif = $tarifRepository->find($tarifId);
            if ($tarif === null) {
                $this->addFlash('danger', 'Tarif sélectionné invalide.');

                return $this->redirectToRoute($modeGuichet ? 'app_guichet_vendre' : 'app_billetterie_reserver', ['id' => $representation->getId()]);
            }

            $placesIdsRaw = $request->request->all('places');
            $placesSelectionnees = array_map(
                static fn ($placeId): array => ['placeId' => (int) $placeId, 'tarif' => $tarif],
                $placesIdsRaw
            );

            $zonesDebout = [];
            $fosseQuantites = $request->request->all('fosse');
            foreach ($representation->getConfigurationSalle()?->getZones() ?? [] as $zone) {
                $qte = (int) ($fosseQuantites[$zone->getId()] ?? 0);
                if (!$zone->isEstNumerotee() && $qte > 0) {
                    $zonesDebout[] = ['zone' => $zone, 'quantite' => $qte, 'tarif' => $tarif];
                }
            }

            $client = $modeGuichet ? null : $user;
            $vendeur = $modeGuichet ? $user : null;
            if ($modeGuichet) {
                $clientEmail = trim($request->request->getString('client_email'));
                if ($clientEmail !== '') {
                    $client = $utilisateurRepository->findOneBy(['email' => mb_strtolower($clientEmail)]);
                }
            }

            try {
                $commande = $reservationService->reserverSelection(
                    $representation,
                    $placesSelectionnees,
                    $zonesDebout,
                    $client,
                    $vendeur,
                    $modeGuichet ? CanalCommande::GUICHET : CanalCommande::EN_LIGNE,
                    $rolesAcheteur
                );

                return $this->redirectToRoute('app_commande_paiement', ['reference' => $commande->getReference()]);
            } catch (BilletterieException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        $statutsPlaces = $billetRepository->findStatutsPlacesOccupees($representation);
        $grillePrix = [];
        foreach ($representation->getTarifRepresentations() as $tr) {
            $grillePrix[$tr->getZone()?->getId()][$tr->getTarif()?->getId()] = $tr->getPrixCentimes();
        }

        $statsZones = [];
        foreach ($billetRepository->getRemplissageParZone($representation) as $row) {
            $statsZones[$row['zoneId']] = $row;
        }

        return $this->render('billetterie/reserver.html.twig', [
            'representation' => $representation,
            'modeGuichet' => $modeGuichet,
            'tarifs' => $tarifsDisponibles,
            'statutsPlaces' => $statutsPlaces,
            'grillePrix' => $grillePrix,
            'statsZones' => $statsZones,
        ]);
    }

    #[Route('/commandes/{reference}/paiement', name: 'app_commande_paiement', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_CLIENT')]
    public function paiement(
        string $reference,
        Request $request,
        CommandeRepository $commandeRepository,
        ReservationService $reservationService,
    ): Response {
        $commande = $this->trouverCommandeAutorisee($reference, $commandeRepository);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('paiement_' . $commande->getReference(), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $action = $request->request->getString('action', 'payer');
            if ($action === 'annuler') {
                try {
                    $reservationService->annulerCommande($commande);
                    $this->addFlash('info', 'Réservation annulée : les places ont été libérées.');
                } catch (BilletterieException $e) {
                    $this->addFlash('danger', $e->getMessage());
                }

                return $this->redirectToRoute('app_home');
            }

            $modeValue = $request->request->getString('mode', ModePaiement::CARTE->value);
            $mode = ModePaiement::tryFrom($modeValue) ?? ModePaiement::SIMULATION;
            $simulerEchec = $action === 'echec';

            try {
                $reservationService->confirmerPaiement($commande, $mode, $simulerEchec);
                $this->addFlash('success', 'Paiement confirmé ! Vos billets avec QR code sont prêts.');

                return $this->redirectToRoute('app_commande_detail', ['reference' => $commande->getReference()]);
            } catch (BilletterieException $e) {
                $this->addFlash('danger', $e->getMessage());

                return $this->redirectToRoute('app_commande_detail', ['reference' => $commande->getReference()]);
            }
        }

        return $this->render('billetterie/paiement.html.twig', [
            'commande' => $commande,
        ]);
    }

    #[Route('/commandes/{reference}', name: 'app_commande_detail', methods: ['GET'])]
    #[IsGranted('ROLE_CLIENT')]
    public function commandeDetail(string $reference, CommandeRepository $commandeRepository): Response
    {
        $commande = $this->trouverCommandeAutorisee($reference, $commandeRepository);

        return $this->render('billetterie/commande_detail.html.twig', [
            'commande' => $commande,
        ]);
    }

    #[Route('/commandes/{reference}/annuler', name: 'app_commande_annuler', methods: ['POST'])]
    #[IsGranted('ROLE_CLIENT')]
    public function commandeAnnuler(
        string $reference,
        Request $request,
        CommandeRepository $commandeRepository,
        ReservationService $reservationService,
    ): Response {
        $commande = $this->trouverCommandeAutorisee($reference, $commandeRepository);
        if (!$this->isCsrfTokenValid('annuler_cmd_' . $commande->getReference(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $reservationService->annulerCommande($commande);
            $this->addFlash('warning', 'Commande annulée et remboursée. Les places sont de nouveau disponibles.');
        } catch (BilletterieException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_commande_detail', ['reference' => $commande->getReference()]);
    }

    #[Route('/mes-commandes', name: 'app_mes_commandes', methods: ['GET'])]
    #[IsGranted('ROLE_CLIENT')]
    public function mesCommandes(CommandeRepository $commandeRepository): Response
    {
        /** @var Utilisateur $user */
        $user = $this->getUser();

        return $this->render('billetterie/mes_commandes.html.twig', [
            'commandes' => $commandeRepository->findParClient($user),
        ]);
    }

    #[Route('/billets/{codeQr}', name: 'app_billet_voir', methods: ['GET'])]
    #[IsGranted('ROLE_CLIENT')]
    public function voirBillet(
        string $codeQr,
        BilletRepository $billetRepository,
        BilletDocumentService $documentService,
    ): Response {
        $billet = $this->trouverBilletAutorise($codeQr, $billetRepository);

        return $this->render('billetterie/billet.html.twig', [
            'billet' => $billet,
            'qrDataUri' => $documentService->genererQrDataUri($billet),
        ]);
    }

    #[Route('/billets/{codeQr}/pdf', name: 'app_billet_pdf', methods: ['GET'])]
    #[IsGranted('ROLE_CLIENT')]
    public function telechargerBilletPdf(
        string $codeQr,
        BilletRepository $billetRepository,
        BilletDocumentService $documentService,
    ): Response {
        $billet = $this->trouverBilletAutorise($codeQr, $billetRepository);
        $pdf = $documentService->genererPdf($billet);

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="billet-%s.pdf"', $billet->getPlace()?->getCode() ?? $billet->getId()),
        ]);
    }

    #[Route('/guichet', name: 'app_guichet_index', methods: ['GET'])]
    #[IsGranted('ROLE_GUICHETIER')]
    public function guichetIndex(
        RepresentationRepository $representationRepository,
        CommandeRepository $commandeRepository,
    ): Response {
        return $this->render('guichet/index.html.twig', [
            'representations' => $representationRepository->findProchaines(),
            'commandes' => $commandeRepository->findBy([], ['createdAt' => 'DESC'], 15),
        ]);
    }

    #[Route('/guichet/controle', name: 'app_guichet_controle', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_GUICHETIER')]
    public function guichetControle(
        Request $request,
        BilletRepository $billetRepository,
        EntityManagerInterface $em,
    ): Response {
        $codeQr = trim($request->isMethod('POST') ? $request->request->getString('code_qr') : $request->query->getString('code'));
        $billet = null;
        $resultat = null;

        if ($codeQr !== '') {
            $billet = $billetRepository->findOneBy(['codeQr' => $codeQr]);
            if ($billet === null) {
                $resultat = ['type' => 'danger', 'message' => 'Billet introuvable : code QR inconnu.'];
            } elseif ($billet->getStatut() === StatutBillet::ANNULE) {
                $resultat = ['type' => 'danger', 'message' => 'ACCÈS REFUSÉ : ce billet a été annulé ou remboursé.'];
            } elseif ($billet->getStatut() === StatutBillet::RESERVE) {
                $resultat = ['type' => 'warning', 'message' => 'Billet en attente de paiement (non validé).'];
            } elseif ($billet->getStatut() === StatutBillet::UTILISE) {
                $resultat = ['type' => 'warning', 'message' => 'Billet déjà scanné et utilisé à l\'entrée.'];
            } else {
                if ($request->isMethod('POST') && $request->request->getString('valider') === '1') {
                    $billet->setStatut(StatutBillet::UTILISE);
                    $em->flush();
                    $resultat = ['type' => 'success', 'message' => 'ENTRÉE VALIDÉE : billet marqué comme utilisé.'];
                } else {
                    $resultat = ['type' => 'success', 'message' => 'Billet VALIDE. Cliquez sur Valider l\'entrée.'];
                }
            }
        }

        return $this->render('guichet/controle.html.twig', [
            'codeQr' => $codeQr,
            'billet' => $billet,
            'resultat' => $resultat,
        ]);
    }

    private function trouverCommandeAutorisee(string $reference, CommandeRepository $repo): Commande
    {
        $commande = $repo->findOneBy(['reference' => $reference]);
        if ($commande === null) {
            throw $this->createNotFoundException('Commande introuvable.');
        }

        /** @var Utilisateur $user */
        $user = $this->getUser();
        $estStaff = $this->isGranted('ROLE_GUICHETIER');
        if (!$estStaff && $commande->getClient()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à cette commande.');
        }

        return $commande;
    }

    private function trouverBilletAutorise(string $codeQr, BilletRepository $repo): Billet
    {
        $billet = $repo->findOneBy(['codeQr' => $codeQr]);
        if ($billet === null) {
            throw $this->createNotFoundException('Billet introuvable.');
        }

        /** @var Utilisateur $user */
        $user = $this->getUser();
        $estStaff = $this->isGranted('ROLE_GUICHETIER');
        if (!$estStaff && $billet->getCommande()?->getClient()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Accès refusé à ce billet.');
        }

        return $billet;
    }
}
