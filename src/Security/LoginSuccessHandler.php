<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Admin;
use App\I18n\Locales;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    use TargetPathTrait;

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): RedirectResponse
    {
        $target = $this->getTargetPath($request->getSession(), 'main');
        $this->removeTargetPath($request->getSession(), 'main');

        if ($token->getUser() instanceof Admin) {
            return new RedirectResponse(sprintf(
                '/admin/%s',
                $this->localeFromSession($request),
            ));
        }

        $path = $this->path($target);
        if ($path === null || str_starts_with($path, '/admin')) {
            return new RedirectResponse($this->urls->generate('app_home'));
        }

        return new RedirectResponse($target);
    }

    private function path(?string $target): ?string
    {
        if ($target === null || $target === '') {
            return null;
        }

        $path = parse_url($target, PHP_URL_PATH);
        if (!is_string($path) || !str_starts_with($path, '/')) {
            return null;
        }

        return $path;
    }

    private function localeFromSession(Request $request): string
    {
        if ($request->hasSession()) {
            $stored = $request->getSession()->get('_locale');
            if (is_string($stored) && Locales::isSupported($stored)) {
                return $stored;
            }
        }

        return Locales::DEFAULT;
    }
}
