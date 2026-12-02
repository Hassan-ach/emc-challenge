<?php

declare(strict_types=1);

namespace App\Twig;

use App\I18n\Locales;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class AdminDashboardPathExtension extends AbstractExtension
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_dashboard_path', $this->adminDashboardPath(...)),
        ];
    }

    public function adminDashboardPath(?string $locale = null): string
    {
        if ($locale === null || !Locales::isSupported($locale)) {
            $request = $this->requestStack->getCurrentRequest();
            if ($request !== null) {
                $fromRoute = $request->attributes->get('_locale');
                if (is_string($fromRoute) && Locales::isSupported($fromRoute)) {
                    $locale = $fromRoute;
                } else {
                    $locale = $request->getLocale();
                }
            }
        }
        if ($locale === null || !Locales::isSupported($locale)) {
            $locale = Locales::DEFAULT;
        }

        return $this->urls->generate('admin', ['_locale' => $locale]);
    }
}