<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LocaleController extends AbstractController
{
    #[Route('/locale/{locale}', name: 'app_locale', requirements: ['locale' => 'fr|en|ar'], methods: ['GET'])]
    public function switch(string $locale, Request $request): Response
    {
        $request->getSession()->set('_locale', $locale);

        return $this->redirect($this->safeTarget($request));
    }

    private function safeTarget(Request $request): string
    {
        $home = $this->generateUrl('app_home');
        $referer = $request->headers->get('referer');
        if ($referer === null || $referer === '') {
            return $home;
        }

        $parts = parse_url($referer);
        if ($parts === false) {
            return $home;
        }

        $host = $parts['host'] ?? null;
        if ($host !== null && $host !== $request->getHost()) {
            return $home;
        }

        $path = $parts['path'] ?? '/';
        if (str_starts_with($path, '/locale/')) {
            return $home;
        }

        return $referer;
    }
}
