<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Admin;
use App\Entity\Trip;
use App\Entity\TripStatus;
use App\Service\Booking\CancellationService;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<Trip>
 */
#[IsGranted('ROLE_ADMIN')]
final class TripCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CancellationService $cancellations,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Trip::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Trajet')
            ->setEntityLabelInPlural('Trajets')
            ->setDefaultSort(['departureAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $cancel = Action::new('cancelTrip', 'Annuler le trajet')
            ->linkToCrudAction('cancelTrip')
            ->displayIf(static fn (Trip $trip): bool => $trip->getStatus() === TripStatus::Published && $trip->getCompletedAt() === null);

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $cancel)
            ->add(Crud::PAGE_DETAIL, $cancel);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('driver', 'Conducteur');
        yield AssociationField::new('departureCity', 'Départ');
        yield AssociationField::new('arrivalCity', 'Arrivée');
        yield DateTimeField::new('departureAt', 'Départ (UTC)');
        yield DateTimeField::new('arrivalAt', 'Arrivée (UTC)');
        yield IntegerField::new('seatsOffered', 'Places');
        yield TextField::new('pricePerSeat', 'Prix / place');
        yield ChoiceField::new('status', 'Statut')
            ->hideOnForm()
            ->renderAsBadges();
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
