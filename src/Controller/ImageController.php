<?php

namespace App\Controller;

use App\Entity\Image;
use App\Form\ImageType;
use App\Repository\ImageRepository;
use App\Service\ImageService;
use App\Service\SvgFileService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/image')]
final class ImageController extends AbstractController
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    /**
     * Bereinigt einen Dateinamen für sichere Verwendung im Dateisystem
     * Locale-unabhängige Alternative zum Slugger
     */
    private function sanitizeFilename(string $filename): string
    {
        // Entferne oder ersetze problematische Zeichen
        $filename = preg_replace('/[^a-zA-Z0-9\-_.]/', '-', $filename);

        // Entferne mehrfache Bindestriche
        $filename = preg_replace('/-+/', '-', $filename);

        // Entferne Bindestriche am Anfang und Ende
        $filename = trim($filename, '-');

        // Fallback falls der Dateiname leer wird
        if (empty($filename)) {
            $filename = 'image';
        }

        return $filename;
    }

    #[Route(name: 'app_image_index', methods: ['GET'])]
    public function index(Request $request, ImageRepository $imageRepository): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);

        // Validate limit to prevent abuse
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }

        $offset = ($page - 1) * $limit;

        $queryBuilder = $imageRepository->createQueryBuilder('i')
            ->where('i.user = :user')
            ->setParameter('user', $this->getUser());

        if ($search = $request->query->get('search')) {
            $queryBuilder->andWhere('i.name LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Handle sorting
        $sortBy = $request->query->get('sort_by', 'name');
        $sortDirection = $request->query->get('sort_direction', 'asc');

        // Validate sort direction
        $sortDirection = in_array(strtolower($sortDirection), ['asc', 'desc']) ? strtolower($sortDirection) : 'asc';

        // Map sort fields to actual database columns
        $sortFieldMap = [
            'name' => 'i.name',
            'ctime' => 'i.ctime',
            'mtime' => 'i.mtime'
        ];

        $sortField = $sortFieldMap[$sortBy] ?? 'i.name';
        $queryBuilder->orderBy($sortField, $sortDirection);

        // Get total count for pagination
        $totalItems = (clone $queryBuilder)
            ->select('COUNT(i.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        // Get paginated results
        $images = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $totalPages = ceil($totalItems / $limit);

        // Calculate pagination range
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        return $this->render('image/index.html.twig', [
            'images' => $images,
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

    #[Route('/new', name: 'app_image_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, ImageService $imageService, ImageRepository $imageRepository, SvgFileService $svgFileService): Response
    {
        $image = new Image();
        $image->setUser($this->getUser());
        $image->setCtime(new DateTime());
        $image->setMtime(new DateTime());
        $image->setPreserveOriginalColor(false);

        $form = $this->createForm(ImageType::class, $image);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Prüfe und generiere eindeutigen Namen falls nötig
            $originalName = $image->getName();
            if ($imageRepository->isNameExistsForUser($originalName, $this->getUser())) {
                $uniqueName = $imageRepository->generateUniqueName($originalName, $this->getUser());
                $image->setName($uniqueName);
                
                $this->addFlash('info', $this->translator->trans('flash.image_name_changed', [
                    '%original%' => $originalName,
                    '%new%' => $uniqueName
                ], 'image'));
            }

            $imageFile = $form->get('imageFile')->getData();

            if ($imageFile) {
                $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $this->sanitizeFilename($originalFilename);
                $newFilename = $safeFilename . '-' . uniqid('', true) . '.' . $imageFile->guessExtension();

                // Verwende den ImageService für Pfad-Generierung
                $userDirectory = $imageService->getUserDirectory($this->getUser());

                // Stelle sicher, dass der Ordner existiert
                if (!file_exists($userDirectory)) {
                    if (!mkdir($userDirectory, 0777, true) && !is_dir($userDirectory)) {
                        throw new RuntimeException(sprintf('Directory "%s" was not created', $userDirectory));
                    }
                }

                try {
                    // Prüfe ob es sich um eine SVG-Datei handelt
                    if ($svgFileService->isSvgFile($imageFile)) {
                        // SVG-Datei: Verarbeite mit SVGO + Sanitization
                        $targetPath = $userDirectory . '/' . $newFilename;
                        if (!$svgFileService->processAndSaveSvgFile($imageFile, $targetPath)) {
                            $this->addFlash('error', $this->translator->trans('flash.svg_processing_error', [], 'image'));
                            return $this->redirectToRoute('app_image_new');
                        }
                        
                        $this->addFlash('success', $this->translator->trans('flash.svg_optimized_successfully', [], 'image'));
                    } else {
                        // Normale Bilddatei: Standard-Upload
                        $imageFile->move(
                            $userDirectory,
                            $newFilename
                        );
                    }
                } catch (FileException $e) {
                    $this->addFlash('error', $this->translator->trans('flash.image_upload_error', [], 'image'));
                    return $this->redirectToRoute('app_image_new');
                } catch (\Exception $e) {
                    $this->addFlash('error', $this->translator->trans('flash.image_processing_error', ['%message%' => $e->getMessage()], 'image'));
                    return $this->redirectToRoute('app_image_new');
                }

                $image->setFilename($newFilename);
            }

            $entityManager->persist($image);
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.image_saved_successfully', [], 'image'));
            return $this->redirectToRoute('app_image_edit', ['id' => $image->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('image/new.html.twig', [
            'image' => $image,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_image_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Image $image,
        EntityManagerInterface $entityManager,
        ImageService $imageService,
        SvgFileService $svgFileService
    ): Response {
        $form = $this->createForm(ImageType::class, $image, ['require_image' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('imageFile')->getData();

            if ($imageFile) {
                $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $this->sanitizeFilename($originalFilename);
                $newFilename = $safeFilename . '-' . uniqid('', true) . '.' . $imageFile->guessExtension();

                // Verwende den ImageService für Pfad-Generierung
                $userDirectory = $imageService->getUserDirectory($image->getUser());

                // Stelle sicher, dass der Ordner existiert
                if (!file_exists($userDirectory)) {
                    if (!mkdir($userDirectory, 0777, true) && !is_dir($userDirectory)) {
                        throw new RuntimeException(sprintf('Directory "%s" was not created', $userDirectory));
                    }
                }

                try {
                    // Lösche das alte Bild, bevor das neue verarbeitet wird
                    if ($image->getFilename()) {
                        $oldFilePath = $imageService->getImagePath($image);
                        if (file_exists($oldFilePath)) {
                            unlink($oldFilePath);
                        }
                    }

                    // Prüfe ob es sich um eine SVG-Datei handelt
                    if ($svgFileService->isSvgFile($imageFile)) {
                        // SVG-Datei: Verarbeite mit SVGO + Sanitization
                        $targetPath = $userDirectory . '/' . $newFilename;
                        if (!$svgFileService->processAndSaveSvgFile($imageFile, $targetPath)) {
                            $this->addFlash('error', $this->translator->trans('flash.svg_processing_error', [], 'image'));
                            return $this->redirectToRoute('app_image_edit', ['id' => $image->getUuid()]);
                        }
                        
                        $this->addFlash('success', $this->translator->trans('flash.svg_optimized_successfully', [], 'image'));
                    } else {
                        // Normale Bilddatei: Standard-Upload
                        $imageFile->move(
                            $userDirectory,
                            $newFilename
                        );
                    }

                    $image->setFilename($newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', $this->translator->trans('flash.image_upload_error', [], 'image'));
                    return $this->redirectToRoute('app_image_edit', ['id' => $image->getUuid()]);
                } catch (\Exception $e) {
                    $this->addFlash('error', $this->translator->trans('flash.image_processing_error', ['%message%' => $e->getMessage()], 'image'));
                    return $this->redirectToRoute('app_image_edit', ['id' => $image->getUuid()]);
                }
            }

            $image->setMtime(new DateTime());
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.image_saved_successfully', [], 'image'));
            return $this->redirectToRoute('app_image_edit', ['id' => $image->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('image/edit.html.twig', [
            'image' => $image,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_image_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        Image $image,
        EntityManagerInterface $entityManager,
        ImageService $imageService
    ): Response {
        if ($this->isCsrfTokenValid('delete' . $image->getUuid(), $request->getPayload()->getString('_token'))) {
            // Lösche die Bilddatei
            if ($image->getFilename()) {
                $filePath = $imageService->getImagePath($image);

                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            $entityManager->remove($image);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_image_index', [], Response::HTTP_SEE_OTHER);
    }
}
