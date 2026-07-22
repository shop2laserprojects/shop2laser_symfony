<?php

namespace App\Controller;

use App\Entity\Font;
use App\Form\FontType;
use App\Repository\FontRepository;
use App\Service\FontsService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/font')]
final class FontController extends AbstractController
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    private function sanitizeFilename(string $filename): string
    {
        $filename = preg_replace('/[^a-zA-Z0-9\-_.]/', '-', $filename);
        $filename = preg_replace('/-+/', '-', $filename);
        $filename = trim($filename, '-');
        if (empty($filename)) {
            $filename = 'font';
        }
        return $filename;
    }

    #[Route(name: 'app_font_index', methods: ['GET'])]
    public function index(Request $request, FontRepository $fontRepository): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }
        $offset = ($page - 1) * $limit;

        $queryBuilder = $fontRepository->createQueryBuilder('f')
            ->where('f.user = :user')
            ->setParameter('user', $this->getUser());

        if ($search = $request->query->get('search')) {
            $queryBuilder->andWhere('f.name LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Handle sorting
        $sortBy = $request->query->get('sort_by', 'name');
        $sortDirection = $request->query->get('sort_direction', 'asc');

        // Validate sort direction
        $sortDirection = in_array(strtolower($sortDirection), ['asc', 'desc']) ? strtolower($sortDirection) : 'asc';

        // Map sort fields to actual database columns
        $sortFieldMap = [
            'name' => 'f.name',
            'ctime' => 'f.ctime',
            'mtime' => 'f.mtime'
        ];

        $sortField = $sortFieldMap[$sortBy] ?? 'f.name';
        $queryBuilder->orderBy($sortField, $sortDirection);

        $totalItems = (clone $queryBuilder)
            ->select('COUNT(f.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        $fonts = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        // Systemschrift "Go Noto Kurrent-Regular" immer an den Anfang (nur auf Seite 1 anzeigen)
        if ($page === 1) {
            $hasGoNotoAlready = false;
            foreach ($fonts as $f) {
                if ($f->getName() === 'Go Noto Kurrent-Regular') {
                    $hasGoNotoAlready = true;
                    break;
                }
            }

            if (!$hasGoNotoAlready) {
                $goNoto = (new Font())
                    // Feste UUID nur für das Rendering im Frontend (nicht in DB)
                    ->setUuid('00000000-0000-0000-0000-000000000001')
                    ->setName('Go Noto Kurrent-Regular')
                    ->setFilename('Go Noto Kurrent-Regular.ttf');

                // An Anfang setzen
                $fonts = array_merge([$goNoto], $fonts);

                // Auf Limit einkürzen, damit die Seitenlänge konsistent bleibt
                if (count($fonts) > $limit) {
                    $fonts = array_slice($fonts, 0, $limit);
                }
            }
        }

        $totalPages = ceil($totalItems / $limit);
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        return $this->render('font/index.html.twig', [
            'fonts' => $fonts,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'limit' => $limit,
            'allowed_limits' => $allowedLimits,
            'pagination_range' => $paginationRange,
            'start_item' => $offset + 1,
            'end_item' => min($offset + $limit, $totalItems),
        ]);
    }

    private function calculatePaginationRange(int $currentPage, int $totalPages): array
    {
        $range = [];
        $delta = 2;
        if ($totalPages > 0) { $range[] = 1; }
        $start = max(2, $currentPage - $delta);
        $end = min($totalPages - 1, $currentPage + $delta);
        if ($start > 2) { $range[] = '...'; }
        for ($i = $start; $i <= $end; $i++) {
            if ($i > 1 && $i < $totalPages) { $range[] = $i; }
        }
        if ($end < $totalPages - 1) { $range[] = '...'; }
        if ($totalPages > 1) { $range[] = $totalPages; }
        return $range;
    }

    #[Route('/new', name: 'app_font_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, FontsService $fontService, FontRepository $fontRepository): Response
    {
        $font = new Font();
        $font->setUser($this->getUser());
        $font->setCtime(new DateTime());
        $font->setMtime(new DateTime());

        $form = $this->createForm(FontType::class, $font);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $originalName = $font->getName();
            if ($fontRepository->isNameExistsForUser($originalName, $this->getUser())) {
                $uniqueName = $fontRepository->generateUniqueName($originalName, $this->getUser());
                $font->setName($uniqueName);
                $this->addFlash('info', $this->translator->trans('flash.image_name_changed', [
                    '%original%' => $originalName,
                    '%new%' => $uniqueName
                ], 'font'));
            }
            $fontFile = $form->get('fontFile')->getData();

            if ($fontFile) {
                $originalFilename = pathinfo($fontFile->getClientOriginalName(), PATHINFO_FILENAME);
                $originalExtension = pathinfo($fontFile->getClientOriginalName(), PATHINFO_EXTENSION);
                $safeFilename = $this->sanitizeFilename($originalFilename);
                $newFilename = $safeFilename . '.' . ($originalExtension ?: 'ttf');

                $userDirectory = $fontService->getUserDirectory($this->getUser());
                if (!file_exists($userDirectory)) {
                    if (!mkdir($userDirectory, 0777, true) && !is_dir($userDirectory)) {
                        throw new RuntimeException(sprintf('Directory "%s" was not created', $userDirectory));
                    }
                }

                try {
                    $fontFile->move($userDirectory, $newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'An error occurred during font upload.');
                    return $this->redirectToRoute('app_font_new');
                }

                $font->setFilename($newFilename);
            }

            $entityManager->persist($font);
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.image_saved_successfully', [], 'font'));
            return $this->redirectToRoute('app_font_edit', ['id' => $font->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('font/new.html.twig', [
            'font' => $font,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_font_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Font $font,
        EntityManagerInterface $entityManager,
        FontsService $fontService
    ): Response {
        $form = $this->createForm(FontType::class, $font, ['require_font' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $fontFile = $form->get('fontFile')->getData();

            if ($fontFile) {
                $originalFilename = pathinfo($fontFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $this->sanitizeFilename($originalFilename);
                $newFilename = $safeFilename . '-' . uniqid('', true) . '.' . $fontFile->guessExtension();

                $userDirectory = $fontService->getUserDirectory($font->getUser());

                if (!file_exists($userDirectory)) {
                    if (!mkdir($userDirectory, 0777, true) && !is_dir($userDirectory)) {
                        throw new RuntimeException(sprintf('Directory "%s" was not created', $userDirectory));
                    }
                }

                try {
                    $fontFile->move($userDirectory, $newFilename);

                    // Lösche die alte Datei, wenn eine neue hochgeladen wurde
                    if ($font->getFilename()) {
                        $oldFilePath = $fontService->getFontPath($font);
                        if (file_exists($oldFilePath)) {
                            unlink($oldFilePath);
                        }
                    }

                    $font->setFilename($newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'An error occurred during font upload.');
                    return $this->redirectToRoute('app_font_edit', ['id' => $font->getUuid()]);
                }
            }

            $font->setMtime(new DateTime());
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.image_saved_successfully', [], 'font'));
            return $this->redirectToRoute('app_font_edit', ['id' => $font->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('font/edit.html.twig', [
            'font' => $font,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_font_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        Font $font,
        EntityManagerInterface $entityManager,
        FontsService $fontService
    ): Response {
        if ($this->isCsrfTokenValid('delete' . $font->getUuid(), $request->getPayload()->getString('_token'))) {
            // Lösche die Fontdatei
            if ($font->getFilename()) {
                $filePath = $fontService->getFontPath($font);
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            $entityManager->remove($font);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_font_index', [], Response::HTTP_SEE_OTHER);
    }
}
