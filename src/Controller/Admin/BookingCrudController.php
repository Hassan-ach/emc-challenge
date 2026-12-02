<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Admin;
use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Service\Booking\CancellationService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<Booking>
 */
#[IsGranted('ROLE_ADMIN')]
final class BookingCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CancellationService $cancellations,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Booking::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.entity.booking.singular')
            ->setEntityLabelInPlural('admin.entity.booking.plural')
            ->setDefaultSort(['id' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $cancel = Action::new('cancelTripOfBooking', 'admin.action.cancel_trip')
            ->linkToCrudAction('cancelTripOfBooking')
            ->displayIf(static fn (Booking $booking): bool => $booking->getStatus() === BookingStatus::Confirmed);

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $cancel)
            ->add(Crud::PAGE_DETAIL, $cancel);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('passenger', 'admin.field.passenger');
        yield TextField::new('itinerary', 'admin.field.itinerary')
            ->hideOnForm();
        yield AssociationField::new('trip', 'admin.field.trip')
            ->hideOnIndex();
        yield IntegerField::new('seats', 'admin.field.seats');
        yield TextField::new('price', 'admin.field.price');
        yield ChoiceField::new('status', 'admin.field.status')
            ->hideOnForm()
            ->renderAsBadges();
    }

    public function persistEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Bookings cannot be created from the back-office');
    }

    public function updateEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Bookings cannot be edited from the back-office');
    }

    public function deleteEntity(\Doctrine\ORM\EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Bookings cannot be deleted from the back-office');
    }

    #[AdminRoute]
    public function cancelTripOfBooking(AdminContext $context, AdminUrlGenerator $adminUrlGenerator): Response
    {
        $booking = $context->getEntity()->getInstance();
        if (!$booking instanceof Booking || $booking->getTrip() === null) {
            throw $this->createNotFoundException();
        }

        $actor = $this->getUser();
        if (!$actor instanceof Admin) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->cancellations->cancelTrip($booking->getTrip(), $actor);
            $this->addFlash('success', 'flash.admin_trip_cancelled');
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }
}
