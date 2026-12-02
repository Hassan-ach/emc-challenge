<?php

declare(strict_types=1);

namespace App\Router;

use App\I18n\Locales;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\HttpFoundation\RequestStack;

#[AsDecorator(decorates: AdminUrlGenerator::class)]
final class AdminUrlGeneratorLocaleDecorator implements AdminUrlGeneratorInterface
{
    public function __construct(
        private readonly AdminUrlGeneratorInterface $inner,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function setDashboard(string $dashboardControllerFqcn): self
    {
        $this->inner->setDashboard($dashboardControllerFqcn);

        return $this;
    }

    public function setController(string $crudControllerFqcn): self
    {
        $this->inner->setController($crudControllerFqcn);

        return $this;
    }

    public function setAction(string $action): self
    {
        $this->inner->setAction($action);

        return $this;
    }

    public function setRoute(string $routeName, array $routeParameters = []): self
    {
        $this->inner->setRoute($routeName, $routeParameters);

        return $this;
    }

    public function setEntityId(mixed $entityId): self
    {
        $this->inner->setEntityId($entityId);

        return $this;
    }

    public function get(string $paramName): mixed
    {
        return $this->inner->get($paramName);
    }

    public function set(string $paramName, mixed $paramValue): self
    {
        $this->inner->set($paramName, $paramValue);

        return $this;
    }

    public function setAll(array $parameters): self
    {
        $this->inner->setAll($parameters);

        return $this;
    }

    public function unset(string $paramName): self
    {
        $this->inner->unset($paramName);

        return $this;
    }

    public function unsetAll(): self
    {
        $this->inner->unsetAll();

        return $this;
    }

    public function unsetAllExcept(string ...$namesOfParamsToKeep): self
    {
        $this->inner->unsetAllExcept(...$namesOfParamsToKeep);

        return $this;
    }

    public function generateUrl(): string
    {
        $this->ensureLocaleInPath();

        return $this->inner->generateUrl();
    }

    public function __toString(): string
    {
        return $this->generateUrl();
    }

    private function ensureLocaleInPath(): void
    {
        if ($this->inner->get('_locale') !== null) {
            return;
        }

        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return;
        }

        $locale = $request->attributes->get('_locale');
        if (!is_string($locale) || !Locales::isSupported($locale)) {
            $locale = $request->getLocale();
        }
        if (!Locales::isSupported($locale)) {
            $locale = Locales::DEFAULT;
        }

        $this->inner->set('_locale', $locale);
    }
}