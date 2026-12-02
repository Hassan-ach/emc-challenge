<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\City;
use App\Service\City\CityService;
use App\Service\Geocoding\CitySuggestion;
use App\Service\Geocoding\GeocodingService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<City>
 */
#[IsGranted('ROLE_ADMIN')]
final class CityCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CityService $cityService,
        private readonly GeocodingService $geocoding,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return City::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.entity.city.singular')
            ->setEntityLabelInPlural('admin.entity.city.plural')
            ->setPageTitle(Crud::PAGE_INDEX, 'Villes')
            ->setDefaultSort(['name' => 'ASC'])
            ->overrideTemplate('crud/new', 'admin/city/new.html.twig')
            ->overrideTemplate('crud/edit', 'admin/city/edit.html.twig');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('name', 'admin.field.name');
        yield TextField::new('region', 'admin.field.region')->hideOnIndex();
        yield TextField::new('latitude', 'admin.field.latitude')
            ->hideOnIndex()
            ->addCssClass('city-coordinates-field');
        yield TextField::new('longitude', 'admin.field.longitude')
            ->hideOnIndex()
            ->addCssClass('city-coordinates-field');
    }

    public function configureResponseParameters(KeyValueStore $responseParameters): KeyValueStore
    {
        $responseParameters = parent::configureResponseParameters($responseParameters);
        if (in_array($this->getContext()?->getCrud()?->getCurrentPage(), [Crud::PAGE_NEW, Crud::PAGE_EDIT], true)) {
            $responseParameters->set('city_search_url', $this->adminUrlGenerator
                ->setController(self::class)
                ->setAction('searchCities')
                ->generateUrl());
        }

        return $responseParameters;
    }

    #[AdminRoute(path: '/city-search', name: 'search', options: ['methods' => ['GET']])]
    public function searchCities(Request $request): JsonResponse
    {
        $query = (string) $request->query->get('q', '');
        $results = array_map(
            static fn (CitySuggestion $suggestion): array => [
                'label' => $suggestion->label,
                'name' => $suggestion->name,
                'region' => $suggestion->region,
                'latitude' => $suggestion->latitude,
                'longitude' => $suggestion->longitude,
            ],
            $this->geocoding->searchCities($query)
        );

        return new JsonResponse(['results' => $results]);
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $city = $this->asCity($entityInstance);
        $this->fillCoordinates($city);
        $this->cityService->save($city);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $city = $this->asCity($entityInstance);
        $this->fillCoordinates($city);
        $this->cityService->save($city);
    }

    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->cityService->delete($this->asCity($entityInstance));
    }

    private function fillCoordinates(City $city): void
    {
        $latitude = trim((string) $city->getLatitude());
        $longitude = trim((string) $city->getLongitude());
        if ($latitude !== '' && $longitude !== '') {
            return;
        }

        $geocoded = $this->geocoding->geocode((string) $city->getName());
        if ($geocoded === null) {
            throw new \DomainException('Impossible de géocoder cette ville. Saisissez les coordonnées.');
        }

        $city->setLatitude($geocoded->latitude);
        $city->setLongitude($geocoded->longitude);
    }

    private function asCity(object $entity): City
    {
        if (!$entity instanceof City) {
            throw new \InvalidArgumentException('Expected a city');
        }

        return $entity;
    }
}
