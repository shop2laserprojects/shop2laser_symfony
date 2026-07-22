<?php

namespace App\Controller;

use App\Entity\Color;
use App\Form\ColorType;
use App\Repository\ColorRepository;
use App\Service\ColorService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/color')]
final class ColorController extends AbstractController
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    #[Route(name: 'app_color_index', methods: ['GET'])]
    public function index(Request $request, ColorRepository $colorRepository, ColorService $colorService): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }
        $offset = ($page - 1) * $limit;

        // Get only colors for the current user
        $queryBuilder = $colorRepository->createQueryBuilder('c')
            ->where('c.user = :user')
            ->setParameter('user', $this->getUser());

        // Search functionality
        if ($search = $request->query->get('search')) {
            $queryBuilder->andWhere('c.name LIKE :search OR c.code LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Handle sorting
        $sortBy = $request->query->get('sort_by', 'code');
        $sortDirection = $request->query->get('sort_direction', 'asc');

        // Validate sort direction
        $sortDirection = in_array(strtolower($sortDirection), ['asc', 'desc']) ? strtolower($sortDirection) : 'asc';

        // Map sort fields to actual database columns
        $sortFieldMap = [
            'code' => 'c.code',
            'name' => 'c.name',
            'createdAt' => 'c.createdAt',
            'updatedAt' => 'c.updatedAt'
        ];

        $sortField = $sortFieldMap[$sortBy] ?? 'c.code';
        $queryBuilder->orderBy($sortField, $sortDirection);

        $totalItems = (clone $queryBuilder)
            ->select('COUNT(c.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        $colors = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $totalPages = ceil($totalItems / $limit);
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        return $this->render('color/index.html.twig', [
            'colors' => $colors,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'limit' => $limit,
            'allowed_limits' => $allowedLimits,
            'pagination_range' => $paginationRange,
            'start_item' => $offset + 1,
            'end_item' => min($offset + $limit, $totalItems),
            'color_service' => $colorService,
        ]);
    }

    private function calculatePaginationRange(int $currentPage, int $totalPages): array
    {
        $range = [];
        $delta = 2;
        if ($totalPages > 0) {
            $range[] = 1;
        }
        $start = max(2, $currentPage - $delta);
        $end = min($totalPages - 1, $currentPage + $delta);
        if ($start > 2) {
            $range[] = '...';
        }
        for ($i = $start; $i <= $end; $i++) {
            if ($i > 1 && $i < $totalPages) {
                $range[] = $i;
            }
        }
        if ($end < $totalPages - 1) {
            $range[] = '...';
        }
        if ($totalPages > 1) {
            $range[] = $totalPages;
        }
        return $range;
    }

    #[Route('/new', name: 'app_color_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        ColorRepository $colorRepository
    ): Response {
        $color = new Color();
        $color->setUser($this->getUser());
        $color->setUuid(Uuid::v4()->toString());
        $color->setCreatedAt(new DateTime());
        $color->setUpdatedAt(new DateTime());
        $color->setIsSystem(false); // User-created colors are not system colors
        $color->setAirAssist(true); // Air assist enabled by default

        $form = $this->createForm(ColorType::class, $color);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Check for duplicate code for this user
            $existingColor = $colorRepository->findOneBy([
                'code' => $color->getCode(),
                'user' => $this->getUser()
            ]);

            if ($existingColor) {
                $uniqueCode = $this->generateUniqueCodeForUser($color->getCode(), $colorRepository);
                $color->setCode($uniqueCode);
                $this->addFlash('info', $this->translator->trans('color.flash.color_code_changed', [
                    '%original%' => $form->get('code')->getData(),
                    '%new%' => $uniqueCode
                ], 'color'));
            }

            $entityManager->persist($color);
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('color.flash.color_saved_successfully', [], 'color'));
            return $this->redirectToRoute('app_color_edit', ['id' => $color->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('color/new.html.twig', [
            'color' => $color,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_color_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Color $color, EntityManagerInterface $entityManager): Response
    {
        // Check permissions - only allow editing own colors or system colors for admins
        if ($color->getUser() && $color->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException('You cannot edit this color.');
        }

        $form = $this->createForm(ColorType::class, $color, [
            'is_edit_mode' => true
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $color->setUpdatedAt(new DateTime());
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('color.flash.color_saved_successfully', [], 'color'));
            return $this->redirectToRoute('app_color_edit', ['id' => $color->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('color/edit.html.twig', [
            'color' => $color,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_color_delete', methods: ['POST'])]
    public function delete(Request $request, Color $color, EntityManagerInterface $entityManager): Response
    {
        // Check permissions - only allow deleting own colors
        if ($color->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException('You cannot delete this color.');
        }

        // Check if it's a system color - system colors cannot be deleted
        if ($color->isSystem()) {
            throw $this->createAccessDeniedException('System colors cannot be deleted.');
        }

        if ($this->isCsrfTokenValid('delete' . $color->getUuid(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($color);
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('color.flash.color_deleted_successfully', [], 'color'));
        }

        return $this->redirectToRoute('app_color_index', [], Response::HTTP_SEE_OTHER);
    }

    private function generateUniqueCodeForUser(string $baseCode, ColorRepository $colorRepository): string
    {
        $counter = 1;
        $uniqueCode = $baseCode;

        while ($colorRepository->findOneBy(['code' => $uniqueCode, 'user' => $this->getUser()])) {
            $uniqueCode = $baseCode . '_' . $counter;
            $counter++;
        }

        return $uniqueCode;
    }
}
