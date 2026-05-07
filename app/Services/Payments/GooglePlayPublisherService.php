<?php

namespace App\Services\Payments;

require_once dirname(__DIR__, 3).'/vendor/google/apiclient/src/aliases.php';
require_once dirname(__DIR__, 3).'/vendor/google/apiclient/src/Client.php';
require_once dirname(__DIR__, 3).'/vendor/google/apiclient/src/Service.php';
require_once dirname(__DIR__, 3).'/vendor/google/apiclient/src/Model.php';
require_once dirname(__DIR__, 3).'/vendor/google/apiclient/src/Collection.php';
require_once dirname(__DIR__, 3).'/vendor/google/apiclient-services/autoload.php';

use Google\Client;
use Google\Service\AndroidPublisher;
use Google\Service\AndroidPublisher\ProductPurchase;
use Google\Service\AndroidPublisher\ProductPurchasesAcknowledgeRequest;
use Google\Service\AndroidPublisher\SubscriptionPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchaseV2;
use Google\Service\AndroidPublisher\SubscriptionPurchasesAcknowledgeRequest;
use Illuminate\Support\Facades\File;
use RuntimeException;

class GooglePlayPublisherService
{
    protected ?AndroidPublisher $publisher = null;

    public function packageName(): string
    {
        return (string) config('google_play.package_name');
    }

    public function verifySubscription(string $packageName, string $productId, string $purchaseToken): array
    {
        return [
            'legacy' => $this->publisher()->purchases_subscriptions->get($packageName, $productId, $purchaseToken),
            'v2' => $this->publisher()->purchases_subscriptionsv2->get($packageName, $purchaseToken),
        ];
    }

    public function acknowledgeSubscription(string $packageName, string $productId, string $purchaseToken): void
    {
        $this->publisher()->purchases_subscriptions->acknowledge(
            $packageName,
            $productId,
            $purchaseToken,
            new SubscriptionPurchasesAcknowledgeRequest()
        );
    }

    public function verifyProduct(string $packageName, string $productId, string $purchaseToken): ProductPurchase
    {
        return $this->publisher()->purchases_products->get($packageName, $productId, $purchaseToken);
    }

    public function acknowledgeProduct(string $packageName, string $productId, string $purchaseToken): void
    {
        $this->publisher()->purchases_products->acknowledge(
            $packageName,
            $productId,
            $purchaseToken,
            new ProductPurchasesAcknowledgeRequest()
        );
    }

    public function consumeProduct(string $packageName, string $productId, string $purchaseToken): void
    {
        $this->publisher()->purchases_products->consume($packageName, $productId, $purchaseToken);
    }

    protected function publisher(): AndroidPublisher
    {
        if ($this->publisher) {
            return $this->publisher;
        }

        $credentialsPath = $this->resolveCredentialsPath();

        if (! File::exists($credentialsPath)) {
            throw new RuntimeException(sprintf('Google Play credentials file not found at %s', $credentialsPath));
        }

        $client = new Client();
        $client->setApplicationName(config('app.name', 'Vertex Exam').' Google Play Billing');
        $client->setAuthConfig($credentialsPath);
        $client->setScopes([AndroidPublisher::ANDROIDPUBLISHER]);

        return $this->publisher = new AndroidPublisher($client);
    }

    protected function resolveCredentialsPath(): string
    {
        $configured = trim((string) config('google_play.credentials_path', ''));

        if ($configured === '') {
            throw new RuntimeException('Google Play credentials path is not configured.');
        }

        if (str_starts_with($configured, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:\\\\/', $configured)) {
            return $configured;
        }

        return base_path($configured);
    }
}
