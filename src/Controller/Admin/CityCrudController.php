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
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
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
        $page = $this->getContext()?->getCrud()?->getCurrentPage();
        if (!in_array($page, [Crud::PAGE_NEW, Crud::PAGE_EDIT], true)) {
            return $responseParameters;
        }

        $responseParameters->set('city_search_url', $this->adminUrlGenerator
            ->setController(self::class)
            ->setAction('searchCities')
            ->generateUrl());
        $responseParameters->set('city_reverse_url', $this->adminUrlGenerator
            ->setController(self::class)
            ->setAction('reverseCity')
            ->generateUrl());
        $responseParameters->set('city_resolve_url', $this->adminUrlGenerator
            ->setController(self::class)
            ->setAction('resolvePlace')
            ->generateUrl());

        $entity = $this->getContext()->getEntity()->getInstance();
        if ($entity instanceof City) {
            $responseParameters->set('city_map_lat', $entity->getLatitude());
            $responseParameters->set('city_map_lng', $entity->getLongitude());
        }

        return $responseParameters;
    }

    #[AdminRoute(path: '/city-search', name: 'search', options: ['methods' => ['GET']])]
    public function searchCities(Request $request): JsonResponse
    {
        $query = (string) $request->query->get('q', '');
        $results = array_map(
            $this->serializeSuggestion(...),
            $this->geocoding->searchCities($query)
        );

        return new JsonResponse(['results' => $results]);
    }

    #[AdminRoute(path: '/city-reverse', name: 'reverse', options: ['methods' => ['GET']])]
    public function reverseCity(Request $request): JsonResponse
    {
        $latitude = $request->query->get('lat');
        $longitude = $request->query->get('lon');
        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            return new JsonResponse(['result' => null], JsonResponse::HTTP_BAD_REQUEST);
        }

        $suggestion = $this->geocoding->reverseAt((float) $latitude, (float) $longitude);

        return new JsonResponse([
            'result' => $suggestion === null ? null : $this->serializeSuggestion($suggestion),
        ]);
    }

    #[AdminRoute(path: '/city-place', name: 'place', options: ['methods' => ['GET']])]
    public function resolvePlace(Request $request): JsonResponse
    {
        $osmKey = strtoupper(trim((string) $request->query->get('osm', '')));
        $suggestion = $this->geocoding->resolvePlace($osmKey);

        return new JsonResponse([
            'result' => $suggestion === null ? null : $this->serializeSuggestion($suggestion),
        ]);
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

    /**
     * @return array{label: string, name: string, region: ?string, latitude: string, longitude: string, osm_key: ?string}
     */
    private function serializeSuggestion(CitySuggestion $suggestion): array
    {
        return [
            'label' => $suggestion->label,
            'name' => $suggestion->name,
            'region' => $suggestion->region,
            'latitude' => $suggestion->latitude,
            'longitude' => $suggestion->longitude,
            'osm_key' => $suggestion->osmKey,
        ];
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
            throw new \DomainException('Impossible de géocoder cette ville. Placez le repère sur la carte ou saisissez les coordonnées.');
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