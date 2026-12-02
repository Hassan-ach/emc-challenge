<?php

namespace App\Tests\Controller;

use App\Entity\Admin;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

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
        $user = $this->createUser('passenger@example.com', 'secret-pass-123');

        $this->submitLogin('passenger@example.com', 'secret-pass-123');

        self::assertResponseRedirects('/');
        self::assertStringContainsString('ROLE_USER', implode(',', $this->roles($user->getEmail())));
    }

    public function testLoginWithAdminCredentialsAuthenticatesTheAdmin(): void
    {
        $this->createAdmin('admin@example.com', 'admin-pass-123');

        $this->submitLogin('admin@example.com', 'admin-pass-123');

        self::assertResponseRedirects('/');
        self::assertStringContainsString('ROLE_ADMIN', implode(',', $this->roles('admin@example.com')));
    }

    public function testLoginWithWrongPasswordDoesNotAuthenticate(): void
    {
        $this->createUser('wrongpass@example.com', 'secret-pass-123');

        $this->submitLogin('wrongpass@example.com', 'not-the-password');

        self::assertResponseRedirects('/login');
        self::assertSame([], $this->roles('wrongpass@example.com'));
    }

    public function testLoginWithUnknownEmailDoesNotAuthenticate(): void
    {
        $this->submitLogin('ghost@example.com', 'whatever-pass');

        self::assertResponseRedirects('/login');
    }

    public function testLogoutEndsTheSession(): void
    {
        $this->createUser('logout@example.com', 'secret-pass-123');
        $this->submitLogin('logout@example.com', 'secret-pass-123');
        self::assertResponseRedirects('/');
        self::assertStringContainsString('ROLE_USER', implode(',', $this->roles('logout@example.com')));

        $this->client->request('GET', '/logout');

        self::assertSame([], $this->roles('logout@example.com'));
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

    private function roles(string $email): array
    {
        $session = $this->client->getRequest()->getSession();
        $stored = $session->get('_security_main');
        if (!is_string($stored)) {
            return [];
        }
        $token = unserialize($stored, ['allowed_classes' => true]);
        if (!$token instanceof TokenInterface) {
            return [];
        }

        return $token->getUser()->getRoles();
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
