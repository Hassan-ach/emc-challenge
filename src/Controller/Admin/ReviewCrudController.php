<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Review;
use App\Service\Review\ReviewService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<Review>
 */
#[IsGranted('ROLE_ADMIN')]
final class ReviewCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ReviewService $reviews,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Review::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('admin.entity.review.singular')
            ->setEntityLabelInPlural('admin.entity.review.plural')
            ->setDefaultSort(['id' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('author', 'admin.field.author');
        yield AssociationField::new('target', 'admin.field.target');
        yield AssociationField::new('booking', 'admin.field.booking');
        yield IntegerField::new('rating', 'admin.field.rating');
        yield TextareaField::new('comment', 'admin.field.comment')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'admin.field.created_at');
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Reviews cannot be created from the back-office');
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Reviews cannot be edited from the back-office');
    }

    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->reviews->delete($entityInstance);
    }
}
