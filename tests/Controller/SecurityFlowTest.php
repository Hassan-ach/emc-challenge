<?php

namespace App\Tests\Controller;

use App\Entity\Admin;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserInterface;

final class SecurityFlowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testLoginWithCustomerCredentialsAuthenticatesTheUser(): void
    {
        $this->createUser('passenger@example.com', 'secret-pass-123');

        $this->submitLogin('passenger@example.com', 'secret-pass-123');

        self::assertResponseRedirects('/');
        self::assertStringContainsString('ROLE_USER', implode(',', $this->roles()));
    }

    public function testLoginWithAdminCredentialsAuthenticatesTheAdmin(): void
    {
        $this->createAdmin('admin@example.com', 'admin-pass-123');

        $this->submitLogin('admin@example.com', 'admin-pass-123');

        self::assertResponseRedirects('/admin/fr');
        self::assertStringContainsString('ROLE_ADMIN', implode(',', $this->roles()));
    }

    public function testLoginWithWrongPasswordDoesNotAuthenticate(): void
    {
        $this->createUser('wrongpass@example.com', 'secret-pass-123');

        $this->submitLogin('wrongpass@example.com', 'not-the-password');

        self::assertResponseRedirects('/login');
        self::assertSame([], $this->roles());
    }

    public function testLoginWithUnknownEmailDoesNotAuthenticate(): void
    {
        $this->submitLogin('ghost@example.com', 'whatever-pass');

        self::assertResponseRedirects('/login');
    }

    public function testLoginRefusesADeactivatedUser(): void
    {
        $this->createUser('inactive@example.com', 'secret-pass-123');
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'inactive@example.com']);
        $user->setActive(false);
        $this->em->flush();
        $this->em->clear();

        $this->submitLogin('inactive@example.com', 'secret-pass-123');

        self::assertResponseRedirects('/login');
    }

    public function testRepeatedFailedLoginsTriggerThrottling(): void
    {
        $this->client->disableReboot();
        $this->createUser('throttled@example.com', 'secret-pass-123');
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->submitLogin('throttled@example.com', 'not-the-password');
            self::assertResponseRedirects('/login');
        }

        $this->submitLogin('throttled@example.com', 'secret-pass-123');

        self::assertResponseRedirects('/login');
        self::assertSame([], $this->roles());
    }

    public function testAdminLoginAfterDriverRouteGoesToBackOffice(): void
    {
        $this->createAdmin('admin-target@example.com', 'admin-pass-123');
        $this->client->request('GET', '/driver/trips/new');
        self::assertResponseRedirects('/login');

        $this->submitLogin('admin-target@example.com', 'admin-pass-123');

        self::assertResponseRedirects('/admin/fr');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testUserLoginAfterAdminRouteGoesHome(): void
    {
        $this->createUser('user-target@example.com', 'secret-pass-123');
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/fr');
        $this->client->followRedirect();
        self::assertResponseRedirects('/login');

        $this->submitLogin('user-target@example.com', 'secret-pass-123');

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testLogoutEndsTheSession(): void
    {
        $this->createUser('logout@example.com', 'secret-pass-123');
        $this->submitLogin('logout@example.com', 'secret-pass-123');
        self::assertResponseRedirects('/');
        self::assertStringContainsString('ROLE_USER', implode(',', $this->roles()));

        $this->client->request('GET', '/logout');

        self::assertSame([], $this->roles());
    }

    private function submitLogin(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $token = $crawler->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/login', [
            '_csrf_token' => $token,
            'email' => $email,
            'password' => $password,
        ]);
    }

    private function roles(): array
    {
        $token = static::getContainer()->get('security.token_storage')->getToken();
        if ($token === null) {
            return [];
        }
        $user = $token->getUser();

        return $user instanceof UserInterface ? $user->getRoles() : [];
    }

    private function createUser(string $email, string $plainPassword): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword(password_hash($plainPassword, PASSWORD_BCRYPT));
        $user->setFirstName('Test');
        $user->setLastName('User');
        $this->em->persist($user);
        $this->em->flush();
        $this->em->clear();

        return $user;
    }

    private function createAdmin(string $email, string $plainPassword): Admin
    {
        $admin = new Admin();
        $admin->setEmail($email);
        $admin->setPassword(password_hash($plainPassword, PASSWORD_BCRYPT));
        $admin->setDisplayName('Test Admin');
        $this->em->persist($admin);
        $this->em->flush();
        $this->em->clear();

        return $admin;
    }
}
