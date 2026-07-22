<?php

namespace App\Service\ProductImport;

use App\Entity\Product;
use App\Entity\ProductChannel;
use App\Entity\ProductType;
use App\Entity\User;
use App\Repository\ProductChannelRepository;
use App\Repository\ProductRepository;
use App\Service\ApiServices\EtsyApiService;
use App\Service\ImportResult;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;

class EtsyProductImporter
{
    public function __construct(
        private EtsyApiService $etsyApiService,
        private ProductRepository $productRepository,
        private ProductChannelRepository $productChannelRepository,
        private EntityManagerInterface $entityManager,
        private UuidService $uuidService,
        private LoggerInterface $logger
    ) {
    }

    public function importProducts(User $user, int $limit = 100): ImportResult
    {
        $this->logger->info('🚀 Etsy Produktimport gestartet', [
            'user_id' => $user->getUuid(),
            'user_email' => $user->getEmailAddress(),
            'limit' => $limit,
            'channel' => 'etsy'
        ]);

        $result = new ImportResult();
        $result->setChannel('etsy');
        $result->setStartTime(new DateTime());

        try {
            // Etsy API Service initialisieren
            $this->logger->info('🔗 Initialisiere Etsy API-Verbindung...');
            if (!$this->etsyApiService->initializeForUser($user->getUuid())) {
                $errorMsg = 'Etsy API-Initialisierung fehlgeschlagen - Credentials prüfen';
                $this->logger->error('❌ ' . $errorMsg, ['user_id' => $user->getUuid()]);
                $result->addError($errorMsg);
                return $result;
            }

            $this->logger->info('✅ Etsy API-Verbindung initialisiert');

            // Produkte von Etsy API abrufen
            $this->logger->info('📦 Lade Produkte von Etsy API...', ['limit' => $limit]);
            $etsyProducts = $this->etsyApiService->getProducts($limit);

            if (empty($etsyProducts)) {
                $this->logger->warning('⚠️ Keine Produkte von Etsy API erhalten');
                $result->setMessage('Keine Produkte von Etsy API erhalten');
                return $result;
            }

            $this->logger->info('📋 Etsy Produkte geladen', [
                'count' => count($etsyProducts),
                'first_product' => isset($etsyProducts[0]['title'])
                    ? $etsyProducts[0]['title']
                    : 'Unbekannt'
            ]);

            // Produkte verarbeiten
            $processed = 0;
            foreach ($etsyProducts as $etsyProduct) {
                try {
                    $this->processProduct($user, $etsyProduct, $result);
                    $processed++;

                    if ($processed % 10 === 0) {
                        $this->logger->info('⏳ Fortschritt', [
                            'processed' => $processed,
                            'total' => count($etsyProducts),
                            'imported' => $result->getImported(),
                            'existing' => $result->getExisting()
                        ]);
                    }
                } catch (Exception $e) {
                    $this->logger->error('❌ Fehler beim Verarbeiten eines Etsy Produkts', [
                        'product_id' => $etsyProduct['listing_id'] ?? 'Unbekannt',
                        'product_title' => $etsyProduct['title'] ?? 'Unbekannt',
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                    $result->addError('Produkt-Verarbeitung fehlgeschlagen: ' . $e->getMessage());
                }
            }

            // Änderungen speichern
            $this->logger->info('💾 Speichere Änderungen in Datenbank...');
            $this->entityManager->flush();

            $result->setEndTime(new DateTime());
            $duration = $result->getEndTime()->getTimestamp() - $result->getStartTime()->getTimestamp();

            $this->logger->info('🎉 Etsy Produktimport abgeschlossen', [
                'user_id' => $user->getUuid(),
                'duration_seconds' => $duration,
                'total_processed' => $processed,
                'imported' => $result->getImported(),
                'existing' => $result->getExisting(),
                'errors' => $result->getErrors()
            ]);

            $result->setMessage(
                "Import erfolgreich: {$result->getImported()} neue, {$result->getExisting()} existierende Produkte"
            );
        } catch (Exception $e) {
            $this->logger->error('💥 Kritischer Fehler beim Etsy Produktimport', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            $result->addError('Kritischer Fehler: ' . $e->getMessage());
            $result->setEndTime(new DateTime());
        }

        return $result;
    }

    private function processProduct(User $user, array $etsyProduct, ImportResult $result): void
    {
        // Etsy Listing ID als externe ID verwenden
        $listingId = $etsyProduct['listing_id'] ?? null;
        if (!$listingId) {
            $this->logger->warning('⚠️ Etsy Produkt ohne Listing ID übersprungen', [
                'product_data' => array_keys($etsyProduct)
            ]);
            return;
        }

        // SKU extrahieren (falls verfügbar)
        $sku = $etsyProduct['sku'] ?? null;

        // Prüfen ob Produkt bereits existiert
        $existingProduct = null;

        // 1. Zuerst nach SKU suchen (übergreifend)
        if ($sku) {
            $existingProduct = $this->productRepository->findBySku($sku, $user);
        }

        // 2. Dann nach Etsy-spezifischen Identifiern suchen
        if (!$existingProduct) {
            $existingProduct = $this->productRepository->findByChannelAndExternalId('etsy', (string)$listingId, $user);
        }

        if ($existingProduct) {
            // Produkt existiert bereits - ProductChannel aktualisieren falls nötig
            $productChannel = $existingProduct->getProductChannelForChannel('etsy');
            if (!$productChannel) {
                // ProductChannel für Etsy erstellen
                $productChannel = new ProductChannel();
                $productChannel->setUuid($this->uuidService->generateUuid());
                $productChannel->setProduct($existingProduct);
                $productChannel->setChannel('etsy');
                $productChannel->setExternalId((string)$listingId);
                if ($sku) {
                    $productChannel->setExternalArticleNumber($sku);
                }

                $this->entityManager->persist($productChannel);
                $existingProduct->addProductChannel($productChannel);
            } else {
                // Bestehenden ProductChannel aktualisieren
                $productChannel->setExternalId((string)$listingId);
                if ($sku) {
                    $productChannel->setExternalArticleNumber($sku);
                }
            }

            $this->logger->debug('📦 Etsy Produkt bereits vorhanden - ProductChannel aktualisiert', [
                'listing_id' => $listingId,
                'product_name' => $existingProduct->getName(),
                'sku' => $sku ?? 'Nicht verfügbar'
            ]);
            $result->incrementExisting();
            return;
        }

        // Neues Produkt erstellen
        $product = new Product();
        $product->setUuid($this->uuidService->generateUuid());
        $product->setUserId($user);
        $product->setProductType(ProductType::EXTERNAL);

        // Produktname setzen
        $productName = $etsyProduct['title'] ?? 'Etsy Produkt (Unbekannt)';
        $product->setName($productName);

        // Standard-Dimensionen setzen
        $product->setWidth(100);
        $product->setHeight(100);

        // Leere Elemente-Array setzen
        $product->setElements([]);

        // SKU setzen (falls verfügbar)
        if ($sku) {
            $product->setSku($sku);
        }

        // Zeitstempel setzen
        $now = new DateTime();
        $product->setCtime($now);
        $product->setMtime($now);

        // ProductChannel für Etsy erstellen
        $productChannel = new ProductChannel();
        $productChannel->setUuid($this->uuidService->generateUuid());
        $productChannel->setProduct($product);
        $productChannel->setChannel('etsy');
        $productChannel->setExternalId((string)$listingId);
        if ($sku) {
            $productChannel->setExternalArticleNumber($sku);
        }

        $product->addProductChannel($productChannel);

        $this->entityManager->persist($product);
        $this->entityManager->persist($productChannel);
        $result->incrementImported();

        $this->logger->info('✨ Neues Etsy Produkt importiert', [
            'listing_id' => $listingId,
            'name' => $productName,
            'sku' => $sku ?? 'Nicht verfügbar',
            'state' => $etsyProduct['state'] ?? 'Nicht verfügbar',
            'price' => isset($etsyProduct['price']) ? $etsyProduct['price']['amount'] . ' ' . $etsyProduct['price']['currency_code'] : 'Nicht verfügbar'
        ]);
    }
}
