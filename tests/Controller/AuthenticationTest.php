<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthenticationTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($this->entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testRegistrationCreatesAStandardUserWithAHashedPassword(): void
    {
        $crawler = $this->client->request('GET', '/internal/register');
        $form = $crawler->selectButton('Créer')->form([
            'register[email]' => 'new-user@example.test',
            'register[plainPassword][first]' => 'strong-password',
            'register[plainPassword][second]' => 'strong-password',
        ]);

        $this->client->submit($form, [], [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'http://localhost/user/welcome',
        ]);
        self::assertResponseIsSuccessful();
        $user = static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy([
            'email' => 'new-user@example.test',
        ]);

        self::assertInstanceOf(
            User::class,
            $user,
            'Registration did not persist a user.'
        );
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertNotSame('strong-password', $user->getPassword());
        self::assertTrue(
            static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'strong-password')
        );
    }

    public function testUserCanLogInWithTheirEmailAndPassword(): void
    {
        $user = $this->createUser('customer@example.test', 'ROLE_USER', 'correct-password');
        self::assertTrue(
            static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'correct-password')
        );
        $crawler = $this->client->request('GET', '/internal/login');
        $form = $crawler->selectButton('Connexion')->form([
            '_email' => $user->getEmail(),
            '_password' => 'correct-password',
        ]);

        $this->client->submit($form, [], [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'http://localhost/user/welcome',
        ]);
        self::assertResponseRedirects('/');

        $crawler = $this->client->followRedirect();
        $token = static::getContainer()->get('security.token_storage')->getToken();
        self::assertNotNull($token);
        self::assertContains('ROLE_USER', $token->getRoleNames());
        self::assertResponseIsSuccessful();
    }

    public function testInvalidPasswordDoesNotAuthenticateTheUser(): void
    {
        $this->createUser('customer@example.test', 'ROLE_USER', 'correct-password');
        $crawler = $this->client->request('GET', '/internal/login');
        $form = $crawler->selectButton('Connexion')->form([
            '_email' => 'customer@example.test',
            '_password' => 'wrong-password',
        ]);

        $this->client->submit($form, [], [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'http://localhost/user/welcome',
        ]);
        self::assertResponseRedirects('/user/welcome');

        $this->client->followRedirect();
        self::assertFalse(
            static::getContainer()->get('security.authorization_checker')->isGranted('IS_AUTHENTICATED_FULLY')
        );
    }

    public function testRegistrationRejectsMismatchedPasswords(): void
    {
        $crawler = $this->client->request('GET', '/internal/register');
        $form = $crawler->selectButton('Créer')->form([
            'register[email]' => 'new-user@example.test',
            'register[plainPassword][first]' => 'strong-password',
            'register[plainPassword][second]' => 'different-password',
        ]);

        $this->client->submit($form, [], [
            'HTTP_ORIGIN' => 'http://localhost',
            'HTTP_REFERER' => 'http://localhost/user/welcome',
        ]);

        self::assertResponseIsSuccessful();
        self::assertNull(
            static::getContainer()->get(EntityManagerInterface::class)
                ->getRepository(User::class)
                ->findOneBy(['email' => 'new-user@example.test'])
        );
    }

    public function testAnonymousVisitorIsRedirectedFromAdminDashboard(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/user/welcome');
    }

    public function testRegularUserIsForbiddenFromAdminDashboard(): void
    {
        $user = $this->createUser('customer@example.test', 'ROLE_USER');
        $this->client->loginUser($user);

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testRegularUserCanAccessTheirAccount(): void
    {
        $user = $this->createUser('customer@example.test', 'ROLE_USER');
        $this->client->loginUser($user);

        $this->client->request('GET', '/user/account');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Mon compte', $this->client->getResponse()->getContent());
    }

    public function testAdministratorCanAccessAdminDashboard(): void
    {
        $admin = $this->createUser('admin@example.test', 'ROLE_ADMIN');
        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
    }

    private function createUser(string $email, string $role, string $password = 'correct-password'): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setRoles($role);
        $user->setPassword(
            static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password)
        );

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }
}
