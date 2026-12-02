<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegistrationControllerTest extends WebTestCase
{
    public function testRegisterPageRendersTheForm(): void
    {
        $client = static::createClient();
        $client->request('GET', '/register');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Créer un compte');
        self::assertSelectorExists('form');
    }

    public function testRegisterCreatesAUserAndAuthenticates(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');
        $form = $crawler->selectButton('S’inscrire')->form([
            'registration[firstName]' => 'Nadia',
            'registration[lastName]' => 'Amrani',
            'registration[email]' => 'nadia.register@example.com',
            'registration[plainPassword][first]' => 'secret-pass-123',
            'registration[plainPassword][second]' => 'secret-pass-123',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'nadia.register@example.com']);
        self::assertNotNull($user);
        self::assertSame('Nadia', $user->getFirstName());
    }

    public function testRegisterRefusesADuplicateEmail(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        (new UiFixtures($em))->user('taken.register@example.com');

        $crawler = $client->request('GET', '/register');
        $form = $crawler->selectButton('S’inscrire')->form([
            'registration[firstName]' => 'Autre',
            'registration[lastName]' => 'Personne',
            'registration[email]' => 'taken.register@example.com',
            'registration[plainPassword][first]' => 'secret-pass-123',
            'registration[plainPassword][second]' => 'secret-pass-123',
        ]);
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'already exists');
    }
}
