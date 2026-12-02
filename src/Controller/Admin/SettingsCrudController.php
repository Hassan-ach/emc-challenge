<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\PlatformSetting;
use App\Service\Settings\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<PlatformSetting>
 */
#[IsGranted('ROLE_ADMIN')]
final class SettingsCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return PlatformSetting::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Paramètres')
            ->setEntityLabelInPlural('Paramètres')
            ->setPageTitle(Crud::PAGE_INDEX, 'Paramètres plateforme')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier les paramètres');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('suggestedPricePerKm', 'Prix suggéré / km (MAD)');
        yield TextField::new('minPricePerKm', 'Plancher / km');
        yield TextField::new('maxPricePerKm', 'Plafond / km');
        yield IntegerField::new('timeMarginMinutes', 'Marge d’affichage (min)');
        yield IntegerField::new('autoCompleteAfterMinutes', 'Délai de clôture auto (min)');
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->settings->update(
            (string) $entityInstance->getSuggestedPricePerKm(),
            (string) $entityInstance->getMinPricePerKm(),
            (string) $entityInstance->getMaxPricePerKm(),
            (int) $entityInstance->getTimeMarginMinutes(),
            (int) $entityInstance->getAutoCompleteAfterMinutes(),
        );
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Platform settings cannot be created from the back-office');
    }

    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        throw new \DomainException('Platform settings cannot be deleted');
    }
}
