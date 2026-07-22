<?php

namespace App\Controller;

use App\Attribute\RequiresFeatureAccess;
use App\Entity\Product;
use App\Repository\GridRepository;
use App\Repository\ProductRepository;
use App\Service\ColorService;
use App\Service\DocumentGenerationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/jig')]
class JigController extends AbstractController
{
    private DocumentGenerationService $documentGenerationService;
    private TranslatorInterface $translator;
    private ColorService $colorService;

    public function __construct(
        DocumentGenerationService $documentGenerationService,
        TranslatorInterface $translator,
        ColorService $colorService
    ) {
        $this->documentGenerationService = $documentGenerationService;
        $this->translator = $translator;
        $this->colorService = $colorService;
    }

    #[Route(name: 'app_jig_index', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        GridRepository $gridRepository,
        ProductRepository $productRepository
    ): Response {
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            return $this->generateJig($request, $gridRepository, $productRepository);
        }

        $grids = $gridRepository->findGridsWithProducts($user);

        // Get colors from database
        $colors = $this->colorService->getAccessibleColors($user);
        $colorMap = [];
        foreach ($colors as $color) {
            $colorMap[$color->getCode()] = $color->getHexValue();
        }

        return $this->render('jig/index.html.twig', [
            'grids' => $grids,
            'availableColors' => $colorMap,
        ]);
    }

    #[Route('/grid/{id}/products', name: 'app_jig_grid_products', methods: ['GET'])]
    public function getGridProducts(string $id, GridRepository $gridRepository): Response
    {
        $user = $this->getUser();
        $grid = $gridRepository->findOneBy(['user_id' => $user, 'uuid' => $id]);

        if ($grid === null) {
            return $this->json([
                'products' => [],
                'laserType' => null,
            ]);
        }

        $products = $grid->getProductId()->map(fn(Product $product) => [
            'uuid' => $product->getUuid(),
            'name' => $product->getName(),
        ]);

        // Get laser information
        $laser = $grid->getLaserId();
        $laserType = $laser ? $laser->getManufacturer() : null;

        return $this->json([
            'products' => $products,
            'laserType' => $laserType,
        ]);
    }

    #[Route('/preview', name: 'app_jig_preview', methods: ['POST'])]
    #[RequiresFeatureAccess('jig_generator')]
    public function preview(
        Request $request,
        GridRepository $gridRepository,
        ProductRepository $productRepository
    ): Response {
        $gridId = $request->request->get('gridId');
        $productId = $request->request->get('productId');
        $offsetX = (float)$request->request->get('offsetX', 0);
        $offsetY = (float)$request->request->get('offsetY', 0);
        $jigColor = $request->request->get('jigColor', '00');
        $numberingColor = $request->request->get('numberingColor', '00');
        $fontSize = (float)$request->request->get('fontSize', 10);

        if (!$gridId || !$productId) {
            return new Response('', 204); // No content
        }

        $grid = $gridRepository->findOneBy(['uuid' => $gridId, 'user_id' => $this->getUser()]);
        $product = $productRepository->findOneBy(['uuid' => $productId, 'user_id' => $this->getUser()]);

        if (!$grid || !$product) {
            return new Response('', 204); // No content
        }

        $svg = $this->documentGenerationService->generateJigSvg($grid, $product, $offsetX, $offsetY, $jigColor,
            $numberingColor, $fontSize);

        // SVG für Vorschau anpassen - ViewBox hinzufügen für responsive Darstellung
        $svg = str_replace(
            '<svg xmlns="http://www.w3.org/2000/svg"',
            sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %s %s" preserveAspectRatio="xMidYMid meet"',
                $grid->getWorkSurfaceWidth(),
                $grid->getWorkSurfaceHeight()
            ),
            $svg
        );

        $response = new Response($svg);
        $response->headers->set('Content-Type', 'image/svg+xml');

        return $response;
    }

    #[Route('/download', name: 'app_jig_download', methods: ['POST'])]
    #[RequiresFeatureAccess('jig_generator')]
    public function download(
        Request $request,
        GridRepository $gridRepository,
        ProductRepository $productRepository
    ): Response {
        $gridId = $request->request->get('gridId');
        $productId = $request->request->get('productId');
        $offsetX = (float)$request->request->get('offsetX', 0);
        $offsetY = (float)$request->request->get('offsetY', 0);
        $jigColor = $request->request->get('jigColor', '00');
        $numberingColor = $request->request->get('numberingColor', '00');
        $fontSize = (float)$request->request->get('fontSize', 10);

        $grid = $gridRepository->findOneBy(['uuid' => $gridId, 'user_id' => $this->getUser()]);
        $product = $productRepository->findOneBy(['uuid' => $productId, 'user_id' => $this->getUser()]);

        if (!$grid || !$product) {
            $this->addFlash('error', $this->translator->trans('jig.error.grid_product_not_found', [], 'jig'));
            return $this->redirectToRoute('app_jig_index');
        }

        $svg = $this->documentGenerationService->generateJigSvg($grid, $product, $offsetX, $offsetY, $jigColor,
            $numberingColor, $fontSize);
        $filename = sprintf('%s-%s-jig-%s-num-%s.svg', $grid->getName(), $product->getName(), $jigColor,
            $numberingColor);

        $response = new Response($svg);
        $response->headers->set('Content-Type', 'image/svg+xml');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }

    private function generateJig(
        Request $request,
        GridRepository $gridRepository,
        ProductRepository $productRepository
    ): Response {
        // This method is no longer used for downloads, just redirect back to index
        return $this->redirectToRoute('app_jig_index');
    }
}
