<?php

namespace App\Service\ProductImport;

use App\Entity\Product;
use App\Entity\ProductChannel;
use App\Entity\ProductType;
use App\Entity\User;
use App\Repository\ProductChannelRepository;
use App\Repository\ProductRepository;
use App\Service\ApiServices\AmazonApiService;
use App\Service\ImportResult;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;

class AmazonProductImporter
{
    public function __construct(
        private AmazonApiService $amazonApiService,
        private ProductRepository $productRepository,
        private ProductChannelRepository $productChannelRepository,
        private EntityManagerInterface $entityManager,
        private UuidService $uuidService,
        private LoggerInterface $logger
    ) {
    }

    public function importProducts(User $user, int $limit = 100): ImportResult
    {
        $this->logger->info('🚀 Amazon Produktimport gestartet', [
            'user_id' => $user->getUuid(),
            'user_email' => $user->getEmailAddress(),
            'limit' => $limit,
            'channel' => 'amazon'
        ]);

        $result = new ImportResult();
        $result->setChannel('amazon');
        $result->setStartTime(new DateTime());

        try {
            // API-Verbindung testen
            $this->logger->info('🔗 Teste Amazon API-Verbindung...');
            $sellerInfo = $this->amazonApiService->getSellerInfo($user);

            if (!$sellerInfo) {
                $errorMsg = 'Amazon API-Verbindung fehlgeschlagen - keine Seller-Informationen erhalten';
                $this->logger->error('❌ ' . $errorMsg, ['user_id' => $user->getUuid()]);
                $result->addError($errorMsg);
                return $result;
            }

            $this->logger->info('✅ Amazon API-Verbindung erfolgreich', [
                'seller_info' => isset($sellerInfo['payload']) ? 'Daten erhalten' : 'Basis-Verbindung OK'
            ]);

            // Produkte von Amazon API abrufen
            $this->logger->info('📦 Lade Produkte von Amazon API...', ['limit' => $limit]);
            $amazonProducts = $this->amazonApiService->getProducts($user, null, $limit);

            if (!$amazonProducts || !isset($amazonProducts['payload']['Items'])) {
                $this->logger->warning('⚠️ Keine Produkte von Amazon API erhalten', [
                    'response_structure' => $amazonProducts ? array_keys($amazonProducts) : 'null'
                ]);
                $result->setMessage('Keine Produkte von Amazon API erhalten');
                return $result;
            }

            $products = $amazonProducts['payload']['Items'];
            $this->logger->info('📋 Amazon Produkte geladen', [
                'count' => count($products),
                'first_product' => isset($products[0]['Identifiers']['MarketplaceASIN']['ASIN'])
                    ? $products[0]['Identifiers']['MarketplaceASIN']['ASIN']
                    : 'Unbekannt'
            ]);

            // Produkte verarbeiten
            $processed = 0;
            foreach ($products as $amazonProduct) {
                try {
                    $this->processProduct($user, $amazonProduct, $result);
                    $processed++;

                    if ($processed % 10 === 0) {
                        $this->logger->info('⏳ Fortschritt', [
                            'processed' => $processed,
                            'total' => count($products),
                            'imported' => $result->getImported(),
                            'existing' => $result->getExisting()
                        ]);
                    }
                } catch (Exception $e) {
                    $this->logger->error('❌ Fehler beim Verarbeiten eines Amazon Produkts', [
                        'product_asin' => $amazonProduct['Identifiers']['MarketplaceASIN']['ASIN'] ?? 'Unbekannt',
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

            $this->logger->info('🎉 Amazon Produktimport abgeschlossen', [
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
            $this->logger->error('💥 Kritischer Fehler beim Amazon Produktimport', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            $result->addError('Kritischer Fehler: ' . $e->getMessage());
            $result->setEndTime(new DateTime());
        }

        return $result;
    }

    private function processProduct(User $user, array $amazonProduct, ImportResult $result): void
    {
        // ASIN als externe ID verwenden
        $asin = $amazonProduct['Identifiers']['MarketplaceASIN']['ASIN'] ?? null;
        if (!$asin) {
            $this->logger->warning('⚠️ Amazon Produkt ohne ASIN übersprungen', [
                'product_data' => array_keys($amazonProduct)
            ]);
            return;
        }

        // SKU aus Amazon-Daten extrahieren
        $sku = $amazonProduct['Identifiers']['SellerSKU']['SellerSKU'] ?? null;

        // Prüfen ob Produkt bereits existiert
        $existingProduct = null;

        // 1. Zuerst nach SKU suchen (übergreifend)
        if ($sku) {
            $existingProduct = $this->productRepository->findBySku($sku, $user);
        }

        // 2. Dann nach Amazon-spezifischen Identifiern suchen
        if (!$existingProduct) {
            $existingProduct = $this->productRepository->findByChannelAndExternalId('amazon', $asin, $user);
        }


        if ($existingProduct) {
            // Produkt existiert bereits - ProductChannel aktualisieren falls nötig
            $productChannel = $existingProduct->getProductChannelForChannel('amazon');
            if (!$productChannel) {
                // ProductChannel für Amazon erstellen
                $productChannel = new ProductChannel();
                $productChannel->setUuid($this->uuidService->generateUuid());
                $productChannel->setProduct($existingProduct);
                $productChannel->setChannel('amazon');
                $productChannel->setExternalId($asin);
                if ($sku) {
                    $productChannel->setExternalArticleNumber($sku);
                }

                $this->entityManager->persist($productChannel);
                $existingProduct->addProductChannel($productChannel);
            } else {
                // Bestehenden ProductChannel aktualisieren
                $productChannel->setExternalId($asin);
                if ($sku) {
                    $productChannel->setExternalArticleNumber($sku);
                }
            }

            $this->logger->debug('📦 Amazon Produkt bereits vorhanden - ProductChannel aktualisiert', [
                'asin' => $asin,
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

        // Produktname aus verschiedenen Quellen extrahieren
        $productName = $this->extractProductName($amazonProduct);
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

        // ProductChannel für Amazon erstellen
        $productChannel = new ProductChannel();
        $productChannel->setUuid($this->uuidService->generateUuid());
        $productChannel->setProduct($product);
        $productChannel->setChannel('amazon');
        $productChannel->setExternalId($asin);
        if ($sku) {
            $productChannel->setExternalArticleNumber($sku);
        }

        $product->addProductChannel($productChannel);

        $this->entityManager->persist($product);
        $this->entityManager->persist($productChannel);
        $result->incrementImported();

        $this->logger->info('✨ Neues Amazon Produkt importiert', [
            'asin' => $asin,
            'name' => $productName,
            'sku' => $sku ?? 'Nicht verfügbar'
        ]);
    }

    private function extractProductName(array $amazonProduct): string
    {
        // Verschiedene Quellen für den Produktnamen versuchen
        $sources = [
            $amazonProduct['AttributeSets'][0]['Title'] ?? null,
            $amazonProduct['Identifiers']['SellerSKU']['SellerSKU'] ?? null,
            $amazonProduct['Identifiers']['MarketplaceASIN']['ASIN'] ?? null
        ];

        foreach ($sources as $source) {
            if (!empty($source)) {
                return $source;
            }
        }

        return 'Amazon Produkt (Unbekannt)';
    }
}
