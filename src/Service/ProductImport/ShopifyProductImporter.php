<?php

namespace App\Service\ProductImport;

use App\Entity\Product;
use App\Entity\ProductChannel;
use App\Entity\ProductType;
use App\Entity\User;
use App\Repository\ProductChannelRepository;
use App\Repository\ProductRepository;
use App\Service\ImportResult;
use App\Service\ApiServices\ShopifyApiService;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;

class ShopifyProductImporter
{
    public function __construct(
        private ShopifyApiService $shopifyApiService,
        private ProductRepository $productRepository,
        private ProductChannelRepository $productChannelRepository,
        private EntityManagerInterface $entityManager,
        private UuidService $uuidService,
        private LoggerInterface $logger
    ) {
    }

    public function importProducts(User $user, int $limit = 100): ImportResult
    {
        $this->logger->info('🚀 Shopify Produktimport gestartet', [
            'user_id' => $user->getUuid(),
            'user_email' => $user->getEmailAddress(),
            'limit' => $limit,
            'channel' => 'shopify'
        ]);

        $result = new ImportResult();
        $result->setChannel('shopify');
        $result->setStartTime(new DateTime());

        try {
            // Shopify API Service initialisieren
            $this->logger->info('🔗 Initialisiere Shopify API-Verbindung...');
            if (!$this->shopifyApiService->initializeForUser($user->getUuid())) {
                $errorMsg = 'Shopify API-Initialisierung fehlgeschlagen - Credentials prüfen';
                $this->logger->error('❌ ' . $errorMsg, ['user_id' => $user->getUuid()]);
                $result->addError($errorMsg);
                return $result;
            }

            // API-Verbindung testen
            $this->logger->info('🔗 Teste Shopify API-Verbindung...');
            if (!$this->shopifyApiService->testConnection()) {
                $errorMsg = 'Shopify API-Verbindung fehlgeschlagen - Shop nicht erreichbar';
                $this->logger->error('❌ ' . $errorMsg, ['user_id' => $user->getUuid()]);
                $result->addError($errorMsg);
                return $result;
            }

            $this->logger->info('✅ Shopify API-Verbindung erfolgreich');

            // Produkte von Shopify API abrufen
            $this->logger->info('📦 Lade Produkte von Shopify API...', ['limit' => $limit]);
            $shopifyProducts = $this->shopifyApiService->getProducts($limit);

            if (empty($shopifyProducts)) {
                $this->logger->warning('⚠️ Keine Produkte von Shopify API erhalten');
                $result->setMessage('Keine Produkte von Shopify API erhalten');
                return $result;
            }

            $this->logger->info('📋 Shopify Produkte geladen', [
                'count' => count($shopifyProducts),
                'first_product' => isset($shopifyProducts[0]['title'])
                    ? $shopifyProducts[0]['title']
                    : 'Unbekannt'
            ]);

            // Produkte verarbeiten
            $processed = 0;
            foreach ($shopifyProducts as $shopifyProduct) {
                try {
                    $this->processProduct($user, $shopifyProduct, $result);
                    $processed++;

                    if ($processed % 10 === 0) {
                        $this->logger->info('⏳ Fortschritt', [
                            'processed' => $processed,
                            'total' => count($shopifyProducts),
                            'imported' => $result->getImported(),
                            'existing' => $result->getExisting()
                        ]);
                    }
                } catch (Exception $e) {
                    $this->logger->error('❌ Fehler beim Verarbeiten eines Shopify Produkts', [
                        'product_id' => $shopifyProduct['id'] ?? 'Unbekannt',
                        'product_title' => $shopifyProduct['title'] ?? 'Unbekannt',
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

            $this->logger->info('🎉 Shopify Produktimport abgeschlossen', [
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
            $this->logger->error('💥 Kritischer Fehler beim Shopify Produktimport', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            $result->addError('Kritischer Fehler: ' . $e->getMessage());
            $result->setEndTime(new DateTime());
        }

        return $result;
    }

    private function processProduct(User $user, array $shopifyProduct, ImportResult $result): void
    {
        // Shopify Product ID als externe ID verwenden
        $shopifyId = $shopifyProduct['id'] ?? null;
        if (!$shopifyId) {
            $this->logger->warning('⚠️ Shopify Produkt ohne ID übersprungen', [
                'product_data' => array_keys($shopifyProduct)
            ]);
            return;
        }

        // SKU aus der ersten Variante extrahieren (falls verfügbar)
        $sku = null;
        if (!empty($shopifyProduct['variants']) && is_array($shopifyProduct['variants'])) {
            foreach ($shopifyProduct['variants'] as $variant) {
                if (!empty($variant['sku'])) {
                    $sku = $variant['sku'];
                    break; // Erste verfügbare SKU verwenden
                }
            }
        }

        // Handle extrahieren
        $handle = $shopifyProduct['handle'] ?? null;

        // Prüfen ob Produkt bereits existiert
        $existingProduct = null;

        // 1. Zuerst nach SKU suchen (übergreifend)
        if ($sku) {
            $existingProduct = $this->productRepository->findBySku($sku, $user);
        }

        // 2. Dann nach Shopify-spezifischen Identifiern suchen
        if (!$existingProduct) {
            $existingProduct = $this->productRepository->findByChannelAndExternalId(
                'shopify',
                (string)$shopifyId,
                $user
            );
        }


        if ($existingProduct) {
            // Produkt existiert bereits - ProductChannel aktualisieren falls nötig
            $productChannel = $existingProduct->getProductChannelForChannel('shopify');
            if (!$productChannel) {
                // ProductChannel für Shopify erstellen
                $productChannel = new ProductChannel();
                $productChannel->setUuid($this->uuidService->generateUuid());
                $productChannel->setProduct($existingProduct);
                $productChannel->setChannel('shopify');
                $productChannel->setExternalId((string)$shopifyId);
                if ($handle) {
                    $productChannel->setExternalArticleNumber($handle);
                }

                $this->entityManager->persist($productChannel);
                $existingProduct->addProductChannel($productChannel);
            } else {
                // Bestehenden ProductChannel aktualisieren
                $productChannel->setExternalId((string)$shopifyId);
                if ($handle) {
                    $productChannel->setExternalArticleNumber($handle);
                }
            }

            $this->logger->debug('📦 Shopify Produkt bereits vorhanden - ProductChannel aktualisiert', [
                'shopify_id' => $shopifyId,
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
        $productName = $shopifyProduct['title'] ?? 'Shopify Produkt (Unbekannt)';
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

        // ProductChannel für Shopify erstellen
        $productChannel = new ProductChannel();
        $productChannel->setUuid($this->uuidService->generateUuid());
        $productChannel->setProduct($product);
        $productChannel->setChannel('shopify');
        $productChannel->setExternalId((string)$shopifyId);
        if ($handle) {
            $productChannel->setExternalArticleNumber($handle);
        }

        $product->addProductChannel($productChannel);

        $this->entityManager->persist($product);
        $this->entityManager->persist($productChannel);
        $result->incrementImported();

        $this->logger->info('✨ Neues Shopify Produkt importiert', [
            'shopify_id' => $shopifyId,
            'name' => $productName,
            'sku' => $sku ?? 'Nicht verfügbar',
            'handle' => $handle ?? 'Nicht verfügbar',
            'vendor' => $shopifyProduct['vendor'] ?? 'Nicht verfügbar',
            'product_type' => $shopifyProduct['product_type'] ?? 'Nicht verfügbar',
            'variants_count' => isset($shopifyProduct['variants']) ? count($shopifyProduct['variants']) : 0
        ]);
    }
}
