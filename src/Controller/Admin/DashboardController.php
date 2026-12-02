<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Rihla — back-office')
            ->setLocales(['fr', 'en', 'ar']);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('admin.dashboard', 'fa fa-home');
        yield MenuItem::linkTo(CityCrudController::class, 'admin.cities', 'fa fa-map-marker');
        yield MenuItem::linkTo(SettingsCrudController::class, 'admin.settings', 'fa fa-sliders');
        yield MenuItem::linkTo(TripCrudController::class, 'admin.trips', 'fa fa-route');
        yield MenuItem::linkTo(BookingCrudController::class, 'admin.bookings', 'fa fa-ticket');
        yield MenuItem::linkTo(ReviewCrudController::class, 'admin.reviews', 'fa fa-star');
        yield MenuItem::linkToUrl('admin.public', 'fa fa-globe', '/');
    }
}
