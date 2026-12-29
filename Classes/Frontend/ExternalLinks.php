<?php
/**
 * polski.berlin - TYPO3 Extension
 *
 * Author: Dipl.-Inform. Michał Murawicki
 * Rights holder: Roter Ballonchen-Club e.V.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Oprogramowanie powstało w ramach projektu
 * "polski.berlin - Informacyjny portal polonijny
 * dla Polaków w Berlinie (2026)".
 *
 * Utwór powstał w ramach zlecania przez Kancelarię
 * Senatu realizacji zadań w zakresie opieki nad
 * Polonią i Polakami za granicą w 2026 roku.
 *
 * Projekt współfinansowany ze środków Kancelarii
 * Senatu RP za pośrednictwem Fundacji Wolność
 * i Demokracja, w ramach konkursu
 * "Senat - Polonia 2026".
 */

declare(strict_types=1);

namespace Rbc\Polskiberlin\Frontend;

use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Frontend\Event\AfterLinkIsGeneratedEvent;

final class ExternalLinks
{
    public const REL = 'nofollow noopener noreferrer';

    public static function isExternal(string $url, string $portalHost): bool
    {
        $url = trim($url);
        if (!preg_match('~^(?:https?:)?//~i', $url)) {
            return false;
        }
        $host = strtolower(rtrim((string)parse_url($url, PHP_URL_HOST), '.'));
        return $host !== '' && !in_array($host, [strtolower($portalHost), 'polski.berlin', 'www.polski.berlin'], true);
    }

    // Obejmuje również linki w RTE, elementach treści i multimediach TYPO3.
    #[AsEventListener]
    public function onLink(AfterLinkIsGeneratedEvent $event): void
    {
        $request = $event->getContentObjectRenderer()->getRequest();
        if ($request->getAttribute('site')?->getIdentifier() !== PortalScope::SITE) {
            return;
        }
        $link = $event->getLinkResult();
        if (!self::isExternal($link->getUrl(), $request->getUri()->getHost())) {
            return;
        }
        $tokens = preg_split('/\s+/', strtolower((string)$link->getAttribute('rel')), -1, PREG_SPLIT_NO_EMPTY);
        $rel = array_unique([...explode(' ', self::REL), ...array_diff($tokens, ['opener'])]);
        $event->setLinkResult($link->withTarget('_blank')->withAttribute('rel', implode(' ', $rel)));
    }
}
