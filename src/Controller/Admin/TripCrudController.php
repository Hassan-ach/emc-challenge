<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Admin;
use App\Entity\Trip;
use App\Entity\TripAdminLifecycle;
use App\Service\Booking\CancellationService;
use App\Service\Trip\TripLifecycleService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractCrudController<Trip>
 */
#[IsGranted('ROLE_ADMIN')]
final class TripCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CancellationService $cancellations,
        private readonly TripLifecycleService $lifecycle,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Trip::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.entity.trip.singular')
            ->setEntityLabelInPlural('admin.entity.trip.plural')
            ->setDefaultSort(['departureAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $cancel = Action::new('cancelTrip', 'admin.action.cancel_trip')
            ->linkToCrudAction('cancelTrip')
            ->displayIf(fn (Trip $trip): bool => $this->lifecycle->adminLifecycle($trip) === TripAdminLifecycle::Published);

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $cancel)
            ->add(Crud::PAGE_DETAIL, $cancel);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('driver', 'admin.field.driver');
        yield AssociationField::new('departureCity', 'admin.field.departure');
        yield AssociationField::new('arrivalCity', 'admin.field.arrival');
        yield DateTimeField::new('departureAt', 'admin.field.departure_at');
        yield DateTimeField::new('arrivalAt', 'admin.field.arrival_at');
        yield IntegerField::new('seatsOffered', 'admin.field.seats');
        yield TextField::new('pricePerSeat', 'admin.field.price_per_seat');
        yield TextField::new('totalKm', 'admin.field.state')
            ->hideOnForm()
            ->formatValue(fn (string|null $ignored, Trip $trip): string => $this->translator->trans(match ($this->lifecycle->adminLifecycle($trip)) {
                TripAdminLifecycle::Finished => 'admin.trip_state.finished',
                TripAdminLifecycle::Cancelled => 'admin.trip_state.cancelled',
                TripAdminLifecycle::Published => 'admin.trip_state.published',
            }));
        yield DateTimeField::new('completedAt', 'admin.field.closed_at')
            ->hideOnIndex();
    }

    public function persistEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Trips cannot be created from the back-office');
    }

    public function updateEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Trips cannot be edited from the back-office');
    }

    public function deleteEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Trips cannot be deleted from the back-office');
    }

    #[AdminRoute]
    public function cancelTrip(AdminContext $context, AdminUrlGenerator $adminUrlGenerator): Response
    {
        $trip = $context->getEntity()->getInstance();
        if (!$trip instanceof Trip) {
            throw $this->createNotFoundException();
        }

        $actor = $this->getUser();
        if (!$actor instanceof Admin) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->cancellations->cancelTrip($trip, $actor);
            $this->addFlash('success', 'flash.trip_cancelled');
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }
}
