<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Vehicle;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class VehicleWebTest extends WebTestCase
{
    public function testOwnerCanRegisterAndEditAVehicle(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new UiFixtures($em))->user('owner.veh@example.com');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/vehicles/new');
        $form = $crawler->selectButton('Enregistrer')->form([
            'vehicle[brand]' => 'Peugeot',
            'vehicle[model]' => '208',
            'vehicle[plate]' => '11-a-22',
            'vehicle[seats]' => '5',
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/vehicles');

        $vehicle = $em->getRepository(Vehicle::class)->findOneBy(['plate' => '11-A-22']);
        self::assertNotNull($vehicle);

        $crawler = $client->request('GET', '/vehicles/'.$vehicle->getId().'/edit');
        $form = $crawler->selectButton('Enregistrer')->form([
            'vehicle[model]' => '308',
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/vehicles');
        $em->clear();
        self::assertSame('308', $em->getRepository(Vehicle::class)->find($vehicle->getId())?->getModel());
    }

    public function testStrangerCannotEditAVehicle(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $owner = $fx->user('owner.veh2@example.com');
        $stranger = $fx->user('stranger.veh@example.com');
        $vehicle = $fx->vehicle($owner, 'ST-999-AA');
        $client->loginUser($stranger);
        $client->request('GET', '/vehicles/'.$vehicle->getId().'/edit');
        self::assertResponseStatusCodeSame(403);
    }
}
