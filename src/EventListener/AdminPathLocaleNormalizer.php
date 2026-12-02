<?php

declare(strict_types=1);

namespace App\EventListener;

use App\I18n\Locales;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 100)]
final class AdminPathLocaleNormalizer
{
    private const CRUD_SEGMENTS = ['review', 'trip', 'booking', 'city', 'settings'];

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if ($path === '/admin') {
            $event->setResponse(new RedirectResponse(
                sprintf('/admin/%s', $this->resolveLocale($request)),
                302,
            ));

            return;
        }

        if (!preg_match('#^/admin/(?P<tail>.+)$#', $path, $matches)) {
            return;
        }

        $tail = $matches['tail'];
        if (preg_match('#^(fr|en|ar)(/|$)#', $tail)) {
            return;
        }

        $parts = explode('/', $tail, 2);
        $segment = $parts[0];
        if (!in_array($segment, self::CRUD_SEGMENTS, true)) {
            return;
        }

        $locale = $this->resolveLocale($request);

        $suffix = $parts[1] ?? '';
        $target = sprintf('/admin/%s/%s', $locale, $segment);
        if ($suffix !== '') {
            $target .= '/'.$suffix;
        }

        $query = $request->query->all();
        unset($query['_locale']);
        if ($query !== []) {
            $target .= '?'.http_build_query($query);
        }

        $event->setResponse(new RedirectResponse($target, 302));
    }

    private function resolveLocale(Request $request): string
    {
        $locale = $request->query->get('_locale');
        if (is_string($locale) && Locales::isSupported($locale)) {
            return $locale;
        }

        if ($request->hasSession() && $request->hasPreviousSession()) {
            $stored = $request->getSession()->get('_locale');
            if (is_string($stored) && Locales::isSupported($stored)) {
                return $stored;
            }
        }

        return Locales::DEFAULT;
    }
}