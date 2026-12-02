<?php

namespace App\Controller;

use App\Entity\Evenement;
use App\Entity\Representation;
use App\Entity\Tarif;
use App\Entity\TarifRepresentation;
use App\Form\EvenementType;
use App\Form\RepresentationType;
use App\Form\TarifType;
use App\Repository\BilletRepository;
use App\Repository\CommandeRepository;
use App\Repository\EvenementRepository;
use App\Repository\RepresentationRepository;
use App\Repository\SalleRepository;
use App\Repository\TarifRepresentationRepository;
use App\Repository\TarifRepository;
use App\Service\GoogleSheetsSyncService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin', name: 'app_admin_')]
#[IsGranted('ROLE_ADMIN')]
class AdminController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        EvenementRepository $evenementRepo,
        RepresentationRepository $representationRepo,
        CommandeRepository $commandeRepo,
        SalleRepository $salleRepo,
        BilletRepository $billetRepo,
        GoogleSheetsSyncService $googleSheetsSync,
    ): Response {
        $representations = $representationRepo->findProchaines();
        $statsRepresentations = [];
        foreach ($representations as $rep) {
            $zones = $billetRepo->getRemplissageParZone($rep);
            $capacite = $rep->getConfigurationSalle()?->getCapaciteTotale() ?? 0;
            $vendus = array_sum(array_column($zones, 'vendus'));
            $reserves = array_sum(array_column($zones, 'reserves'));
            $statsRepresentations[] = [
                'representation' => $rep,
                'capacite' => $capacite,
                'vendus' => $vendus,
                'reserves' => $reserves,
                'taux' => $capacite > 0 ? round(($vendus / $capacite) * 100, 1) : 0.0,
                'zones' => $zones,
            ];
        }

        $recettesParTarif = $billetRepo->getRecettesParTarif();
        $totalRecettesCentimes = array_sum(array_column($recettesParTarif, 'totalCentimes'));
        $totalBilletsVendus = array_sum(array_column($recettesParTarif, 'nbBillets'));

        return $this->render('admin/index.html.twig', [
            'salles' => $salleRepo->findAll(),
            'nbEvenements' => $evenementRepo->count([]),
            'nbRepresentations' => $representationRepo->count([]),
            'commandes' => $commandeRepo->findBy([], ['createdAt' => 'DESC'], 10),
            'statsRepresentations' => $statsRepresentations,
            'recettesParTarif' => $recettesParTarif,
            'totalRecettesCentimes' => $totalRecettesCentimes,
            'totalBilletsVendus' => $totalBilletsVendus,
            'googleSheetsConfigured' => $googleSheetsSync->isConfigured(),
        ]);
    }

    #[Route('/sync-sheets', name: 'sync_sheets', methods: ['POST'])]
    public function syncSheets(
        Request $request,
        CommandeRepository $commandeRepo,
        GoogleSheetsSyncService $googleSheetsSync,
    ): Response {
        if (!$this->isCsrfTokenValid('sync_sheets', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $commandes = $commandeRepo->findBy([], ['createdAt' => 'ASC']);
        $synced = 0;
        foreach ($commandes as $commande) {
            if ($googleSheetsSync->synchroniserCommande($commande)) {
                ++$synced;
            }
        }

        if ($googleSheetsSync->isConfigured()) {
            $this->addFlash('success', sprintf('%d commande(s) synchronisée(s) vers Google Sheets.', $synced));
        } else {
            $this->addFlash('info', sprintf(
                'Google Sheets non configuré (mode fallback local) : %d commande(s) journalisée(s) dans var/log.',
                count($commandes)
            ));
        }

        return $this->redirectToRoute('app_admin_index');
    }

    #[Route('/salle', name: 'salle', methods: ['GET'])]
    public function salle(SalleRepository $salleRepo): Response
    {
        return $this->render('admin/salle.html.twig', [
            'salles' => $salleRepo->findAll(),
        ]);
    }

    #[Route('/evenements', name: 'evenements', methods: ['GET'])]
    public function evenements(EvenementRepository $evenementRepo): Response
    {
        return $this->render('admin/evenements.html.twig', [
            'evenements' => $evenementRepo->findBy([], ['id' => 'DESC']),
        ]);
    }

    #[Route('/evenements/nouveau', name: 'evenement_new', methods: ['GET', 'POST'])]
    #[Route('/evenements/{id}/modifier', name: 'evenement_edit', methods: ['GET', 'POST'])]
    public function evenementForm(
        Request $request,
        EntityManagerInterface $em,
        ?Evenement $evenement = null,
    ): Response {
        $isNew = $evenement === null;
        $evenement ??= new Evenement();

        $form = $this->createForm(EvenementType::class, $evenement);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($evenement);
            $em->flush();
            $this->addFlash('success', $isNew ? 'Événement créé.' : 'Événement mis à jour.');

            return $this->redirectToRoute('app_admin_evenements');
        }

        return $this->render('admin/evenement_form.html.twig', [
            'form' => $form,
            'evenement' => $evenement,
            'isNew' => $isNew,
        ]);
    }

    #[Route('/representations', name: 'representations', methods: ['GET'])]
    public function representations(RepresentationRepository $representationRepo): Response
    {
        return $this->render('admin/representations.html.twig', [
            'representations' => $representationRepo->findBy([], ['dateHeure' => 'ASC']),
        ]);
    }

    #[Route('/representations/{id}/annuler', name: 'representation_cancel', methods: ['POST'])]
    public function representationCancel(
        Representation $representation,
        Request $request,
        ReservationService $reservationService,
    ): Response {
        if (!$this->isCsrfTokenValid('cancel_rep_' . $representation->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $impactees = $reservationService->annulerRepresentation($representation);
        $this->addFlash('warning', sprintf(
            'Représentation annulée : %d commande(s) traitée(s) (remboursements et libérations effectués).',
            $impactees
        ));

        return $this->redirectToRoute('app_admin_representations');
    }

    #[Route('/representations/nouvelle', name: 'representation_new', methods: ['GET', 'POST'])]
    #[Route('/representations/{id}/modifier', name: 'representation_edit', methods: ['GET', 'POST'])]
    public function representationForm(
        Request $request,
        EntityManagerInterface $em,
        ?Representation $representation = null,
    ): Response {
        $isNew = $representation === null;
        $representation ??= new Representation();

        $form = $this->createForm(RepresentationType::class, $representation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($representation);
            $em->flush();
            $this->addFlash('success', $isNew ? 'Représentation planifiée.' : 'Représentation mise à jour.');

            return $this->redirectToRoute('app_admin_representations');
        }

        return $this->render('admin/representation_form.html.twig', [
            'form' => $form,
            'representation' => $representation,
            'isNew' => $isNew,
        ]);
    }

    #[Route('/representations/{id}/tarifs', name: 'representation_tarifs', methods: ['GET', 'POST'])]
    public function representationTarifs(
        Representation $representation,
        Request $request,
        TarifRepository $tarifRepo,
        TarifRepresentationRepository $trRepo,
        EntityManagerInterface $em,
    ): Response {
        $tarifs = $tarifRepo->findActifs();
        $zones = $representation->getConfigurationSalle()?->getZones() ?? [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('tarifs_rep_' . $representation->getId(), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            $prixInputs = $request->request->all('prix');
            foreach ($zones as $zone) {
                foreach ($tarifs as $tarif) {
                    $raw = $prixInputs[$zone->getId()][$tarif->getId()] ?? null;
                    if ($raw === null || $raw === '') {
                        continue;
                    }
                    $prixCentimes = max(0, (int) round(((float) str_replace(',', '.', (string) $raw)) * 100));
                    $tr = $trRepo->findOneByTriple($representation, $zone, $tarif);
                    if (!$tr) {
                        $tr = (new TarifRepresentation())
                            ->setRepresentation($representation)
                            ->setZone($zone)
                            ->setTarif($tarif);
                        $em->persist($tr);
                    }
                    $tr->setPrixCentimes($prixCentimes);
                }
            }
            $em->flush();
            $this->addFlash('success', 'Grille tarifaire enregistrée (les billets déjà vendus conservent leur prix initial).');

            return $this->redirectToRoute('app_admin_representation_tarifs', ['id' => $representation->getId()]);
        }

        $grille = [];
        foreach ($representation->getTarifRepresentations() as $tr) {
            $grille[$tr->getZone()?->getId()][$tr->getTarif()?->getId()] = $tr->getPrixCentimes();
        }

        return $this->render('admin/representation_tarifs.html.twig', [
            'representation' => $representation,
            'zones' => $zones,
            'tarifs' => $tarifs,
            'grille' => $grille,
        ]);
    }

    #[Route('/tarifs', name: 'tarifs', methods: ['GET'])]
    public function tarifs(TarifRepository $tarifRepo): Response
    {
        return $this->render('admin/tarifs.html.twig', [
            'tarifs' => $tarifRepo->findAll(),
        ]);
    }

    #[Route('/tarifs/nouveau', name: 'tarif_new', methods: ['GET', 'POST'])]
    #[Route('/tarifs/{id}/modifier', name: 'tarif_edit', methods: ['GET', 'POST'])]
    public function tarifForm(
        Request $request,
        EntityManagerInterface $em,
        ?Tarif $tarif = null,
    ): Response {
        $isNew = $tarif === null;
        $tarif ??= new Tarif();

        $form = $this->createForm(TarifType::class, $tarif);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($tarif);
            $em->flush();
            $this->addFlash('success', $isNew ? 'Tarif créé.' : 'Tarif mis à jour.');

            return $this->redirectToRoute('app_admin_tarifs');
        }

        return $this->render('admin/tarif_form.html.twig', [
            'form' => $form,
            'tarif' => $tarif,
            'isNew' => $isNew,
        ]);
    }
}
