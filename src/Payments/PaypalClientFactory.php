<?php

namespace App\Payments;

use PaypalServerSdkLib\Authentication\ClientCredentialsAuthCredentialsBuilder;
use PaypalServerSdkLib\Environment;
use PaypalServerSdkLib\PaypalServerSdkClient;
use PaypalServerSdkLib\PaypalServerSdkClientBuilder;

class PaypalClientFactory
{
    public function __construct(
        private string $clientId,
        private string $clientSecret,
        private string $environment
    ) {
    }

    public function createClient(): PaypalServerSdkClient
    {
        if ($this->clientId === '' || $this->clientSecret === '') {
            throw new \LogicException('PayPal client credentials are required.');
        }

        $environment = match ($this->environment) {
            'sandbox' => Environment::SANDBOX,
            'production' => Environment::PRODUCTION,
            default => throw new \InvalidArgumentException('PAYPAL_ENVIRONMENT must be sandbox or production.'),
        };

        return PaypalServerSdkClientBuilder::init()
            ->clientCredentialsAuthCredentials(
                ClientCredentialsAuthCredentialsBuilder::init($this->clientId, $this->clientSecret)
            )
            ->environment($environment)
            ->build();
    }
}
