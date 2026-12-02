<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\I18n\Locales;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
final class LocaleSubscriber
{
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $locale = Locales::DEFAULT;
        if ($request->hasSession() && $request->hasPreviousSession()) {
            $stored = $request->getSession()->get('_locale');
            if (is_string($stored) && Locales::isSupported($stored)) {
                $locale = $stored;
            }
        }

        $request->setLocale($locale);
    }
}
