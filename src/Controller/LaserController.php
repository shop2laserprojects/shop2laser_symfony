<?php

namespace App\Controller;

use App\Entity\Laser;
use App\Form\LaserType;
use App\Repository\LaserRepository;
use App\Service\LaserManufacturerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/laser')]
#[IsGranted('ROLE_USER')]
class LaserController extends AbstractController
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    #[Route(name: 'app_laser_index', methods: ['GET'])]
    public function index(Request $request, LaserRepository $laserRepository): Response
    {
        $user = $this->getUser();
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);

        // Validate limit to prevent abuse
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }

        $offset = ($page - 1) * $limit;

        $queryBuilder = $laserRepository->createQueryBuilder('l')
            ->where('l.user_id = :user')
            ->setParameter('user', $user);

        if ($search = $request->query->get('search')) {
            $queryBuilder->andWhere('l.name LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Get total count for pagination
        $totalItems = (clone $queryBuilder)
            ->select('COUNT(l.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        // Get paginated results
        $lasers = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $totalPages = ceil($totalItems / $limit);

        // Calculate pagination range
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        $duplicateExportFolders = $laserRepository->findDuplicateExportFolders($user);

        return $this->render('laser/index.html.twig', [
            'lasers' => $lasers,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'limit' => $limit,
            'allowed_limits' => $allowedLimits,
            'pagination_range' => $paginationRange,
            'start_item' => $offset + 1,
            'end_item' => min($offset + $limit, $totalItems),
            'duplicateExportFolders' => $duplicateExportFolders,
        ]);
    }

    private function calculatePaginationRange(int $currentPage, int $totalPages): array
    {
        $range = [];
        $delta = 2; // Number of pages to show on each side of current page

        // Always show first page
        if ($totalPages > 0) {
            $range[] = 1;
        }

        // Calculate start and end of middle range
        $start = max(2, $currentPage - $delta);
        $end = min($totalPages - 1, $currentPage + $delta);

        // Add ellipsis after first page if needed
        if ($start > 2) {
            $range[] = '...';
        }

        // Add middle range
        for ($i = $start; $i <= $end; $i++) {
            if ($i > 1 && $i < $totalPages) {
                $range[] = $i;
            }
        }

        // Add ellipsis before last page if needed
        if ($end < $totalPages - 1) {
            $range[] = '...';
        }

        // Always show last page (if different from first)
        if ($totalPages > 1) {
            $range[] = $totalPages;
        }

        return $range;
    }

    #[Route('/new', name: 'app_laser_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        LaserManufacturerService $manufacturerService
    ): Response {
        $laser = new Laser();
        $laser->setUserId($this->getUser());

        $form = $this->createForm(LaserType::class, $laser);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($laser);
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.laser_saved_successfully', [], 'laser'));
            return $this->redirectToRoute('app_laser_edit', ['uuid' => $laser->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('laser/new.html.twig', [
            'laser' => $laser,
            'form' => $form,
            'manufacturers' => $manufacturerService->getManufacturers(),
        ]);
    }

    #[Route('/{uuid}', name: 'app_laser_show', methods: ['GET'], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function show(string $uuid, LaserRepository $laserRepository): Response
    {
        $laser = $laserRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$laser) {
            throw $this->createNotFoundException('Laser not found');
        }

        // Sicherheitscheck: Nur eigene Laser anzeigen
        $this->denyAccessUnlessGranted('view', $laser);

        return $this->render('laser/show.html.twig', [
            'laser' => $laser,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'app_laser_edit', methods: [
        'GET',
        'POST'
    ], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function edit(
        string $uuid,
        Request $request,
        LaserRepository $laserRepository,
        EntityManagerInterface $entityManager,
        LaserManufacturerService $manufacturerService
    ): Response {
        $laser = $laserRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$laser) {
            throw $this->createNotFoundException('Laser not found');
        }

        // Sicherheitscheck: Nur eigene Laser bearbeiten
        $this->denyAccessUnlessGranted('edit', $laser);

        $form = $this->createForm(LaserType::class, $laser);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.laser_saved_successfully', [], 'laser'));
            return $this->redirectToRoute('app_laser_edit', ['uuid' => $laser->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('laser/edit.html.twig', [
            'laser' => $laser,
            'form' => $form,
            'manufacturers' => $manufacturerService->getManufacturers(),
        ]);
    }

    #[Route('/{uuid}', name: 'app_laser_delete', methods: ['POST'], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function delete(
        string $uuid,
        Request $request,
        LaserRepository $laserRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $laser = $laserRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$laser) {
            throw $this->createNotFoundException('Laser not found');
        }

        // Sicherheitscheck: Nur eigene Laser löschen
        $this->denyAccessUnlessGranted('delete', $laser);

        if ($this->isCsrfTokenValid('delete' . $laser->getUuid(), $request->request->get('_token'))) {
            $entityManager->remove($laser);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_laser_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/manufacturer-models/{manufacturer}', name: 'app_laser_manufacturer_models', methods: ['GET'])]
    public function getManufacturerModels(string $manufacturer, LaserManufacturerService $manufacturerService): Response
    {
        if (!$manufacturerService->manufacturerExists($manufacturer)) {
            throw $this->createNotFoundException('Manufacturer not found');
        }

        $models = $manufacturerService->getModelChoicesForManufacturer($manufacturer);
        $manufacturerInfo = $manufacturerService->getManufacturerInfo($manufacturer);

        // Erstelle ein temporäres Laser-Objekt für das Formular
        $laser = new Laser();
        $laser->setManufacturer($manufacturer);
        $form = $this->createForm(LaserType::class, $laser);

        return $this->render('laser/_model_selection.html.twig', [
            'models' => $models,
            'manufacturer' => $manufacturerInfo,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/model-dimensions/{manufacturer}/{model}', name: 'app_laser_model_dimensions', methods: ['GET'])]
    public function getModelDimensions(
        string $manufacturer,
        string $model,
        LaserManufacturerService $manufacturerService
    ): Response {
        if (!$manufacturerService->modelExists($manufacturer, $model)) {
            throw $this->createNotFoundException('Model not found');
        }

        $dimensions = $manufacturerService->getDimensionsForModel($manufacturer, $model);

        // Einfach JSON zurückgeben - viel einfacher als Turbo-Stream
        return $this->json($dimensions);
    }
}
