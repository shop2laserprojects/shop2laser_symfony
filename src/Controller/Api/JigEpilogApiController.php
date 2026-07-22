<?php

namespace App\Controller\Api;

use App\Entity\Product;
use App\Repository\GridRepository;
use App\Security\ApiTokenAuthenticator;
use App\Service\EpilogPrintService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/jig')]
class JigEpilogApiController extends AbstractController
{
    private GridRepository $gridRepository;
    private EpilogPrintService $epilogPrintService;

    public function __construct(
        GridRepository $gridRepository,
        EpilogPrintService $epilogPrintService
    ) {
        $this->gridRepository = $gridRepository;
        $this->epilogPrintService = $epilogPrintService;
    }

    #[OA\Get(
        path: '/api/v1/jig/{gridId}/epilog-info',
        summary: 'Get Epilog laser information for a jig',
        tags: ['Epilog']
    )]
    #[Route('/{gridId}/epilog-info', name: 'app_jig_api_epilog_info', methods: ['GET'])]
    public function getJigEpilogInfo(string $gridId): Response
    {
        $user = $this->getUser();

        // User is automatically authenticated via API token
        if (!$user) {
            return $this->json(['error' => 'Authentication required'], 401);
        }

        $grid = $this->gridRepository->findOneBy(['uuid' => $gridId, 'user_id' => $user]);

        if (!$grid) {
            return $this->json(['error' => 'Grid not found'], 404);
        }

        $laser = $grid->getLaserId();
        if (!$laser || $laser->getManufacturer() !== 'epilog') {
            return $this->json(['error' => 'Grid is not assigned to an Epilog laser'], 400);
        }

        // Get first product for this grid (Jigs always use the first/primary product)
        $products = $grid->getProductId();
        if ($products->isEmpty()) {
            return $this->json(['error' => 'Grid has no products assigned'], 400);
        }

        $product = $products->first();

        return $this->json([
            'gridId' => $grid->getUuid(),
            'productId' => $product->getUuid(),
            'laserIp' => $laser->getIpAddress(),
            'laserModel' => $laser->getModel(),
            'manufacturer' => $laser->getManufacturer(),
            'downloadUrl' => '/api/v1/jig/' . $gridId . '/epilog-download'
        ]);
    }

    #[OA\Get(
        path: '/api/v1/jig/{gridId}/epilog-download',
        summary: 'Download PRN file for a jig',
        tags: ['Epilog']
    )]
    #[Route('/{gridId}/epilog-download', name: 'app_jig_api_epilog_download', methods: ['GET'])]
    public function downloadJigEpilogPrn(string $gridId, Request $request): Response
    {
        $user = $this->getUser();

        // User is automatically authenticated via API token
        if (!$user) {
            return $this->json(['error' => 'Authentication required'], 401);
        }

        $grid = $this->gridRepository->findOneBy(['uuid' => $gridId, 'user_id' => $user]);

        if (!$grid) {
            return $this->json(['error' => 'Grid not found'], 404);
        }

        $laser = $grid->getLaserId();
        if (!$laser || $laser->getManufacturer() !== 'epilog') {
            return $this->json(['error' => 'Grid is not assigned to an Epilog laser'], 400);
        }

        // Check if laser is properly configured
        if (!$laser->getIpAddress() || !$laser->getModel()) {
            return $this->json([
                'error' => 'Laser configuration incomplete',
                'message' => 'Laser IP address or model not configured'
            ], 400);
        }

        // Get first product for this grid
        $products = $grid->getProductId();
        if ($products->isEmpty()) {
            return $this->json(['error' => 'Grid has no products assigned'], 400);
        }

        $product = $products->first();

        // Get parameters from query string (sent by Windows app)
        $jigColor = $request->query->get('jigColor', '00');
        $numberingColor = $request->query->get('numberingColor', '00');
        $fontSize = (float)$request->query->get('fontSize', 10);

        try {
            // Generate PRN for Jig using EpilogPrintService
            $result = $this->epilogPrintService->generatePrnForJig(
                $grid,
                $product,
                $jigColor,
                $numberingColor,
                $fontSize
            );

            return new Response($result['content'], 200, [
                'Content-Type' => $result['contentType'],
                'Content-Disposition' => sprintf(
                    'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                    $result['filename'],
                    rawurlencode($result['filename'])
                )
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Failed to generate PRN file',
                'message' => $e->getMessage()
            ], 400);
        }
    }

}
