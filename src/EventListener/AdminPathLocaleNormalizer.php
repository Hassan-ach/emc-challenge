<?php

declare(strict_types=1);

namespace App\EventListener;

use App\I18n\Locales;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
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

        $locale = $request->query->get('_locale');
        if (!is_string($locale) || !Locales::isSupported($locale)) {
            $locale = Locales::DEFAULT;
            if ($request->hasSession() && $request->hasPreviousSession()) {
                $stored = $request->getSession()->get('_locale');
                if (is_string($stored) && Locales::isSupported($stored)) {
                    $locale = $stored;
                }
            }
        }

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
}