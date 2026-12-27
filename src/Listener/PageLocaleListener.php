<?php

namespace App\Listener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Les routes sans _locale (/api/…) utilisent la locale de la page qui les appelle, lue dans le Referer.
 * Priorité : après RouterListener (32), avant LocaleListener (16) qui applique l'attribut _locale
 * à la requête, au traducteur, aux filtres de date de Twig et aux URL générées.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
readonly class PageLocaleListener
{
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->attributes->has('_locale')) {
            return;
        }

        $locale = $this->pageLocale($request);
        if ($locale) {
            $request->attributes->set('_locale', $locale);
        }
    }

    private function pageLocale(Request $request): ?string
    {
        $referer = parse_url($request->headers->get('referer', ''));
        if (!$referer || ($referer['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        return preg_match('~^/(fr|en|es|de|ko)(/|$)~', $referer['path'] ?? '', $matches) ? $matches[1] : null;
    }
}
