<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PaymentReturnTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $user = new User();
        $user->setEmail('customer@example.test');
        $user->setRoles('ROLE_USER');
        $user->setPassword(
            static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword(
                $user,
                'correct-password'
            )
        );
        $entityManager->persist($user);
        $entityManager->flush();

        $this->client->loginUser($user);
    }

    public function testPayPalReturnRequiresTheStoredOrderId(): void
    {
        $this->client->request('GET', '/checkout/paypal-payment?token=unrecognized-order');

        self::assertResponseRedirects('/basket');
    }

    public function testStripeReturnRequiresTheStoredSessionId(): void
    {
        $this->client->request('GET', '/checkout/stripe-payment?session_id=unrecognized-session');

        self::assertResponseRedirects('/basket');
    }
}
