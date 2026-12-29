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

namespace Rbc\Polskiberlin\Seo;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rbc\Polskiberlin\Backend\PortalScope;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;

final class RobotsMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE) {
            return $handler->handle($request);
        }
        $base = $site->getBase();
        $path = rtrim($base->getPath(), '/');
        if ($request->getUri()->getPath() !== $path . '/robots.txt' || !in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $handler->handle($request);
        }
        $sitemap = $base->withPath($path . '/sitemap.xml')->withQuery('')->withFragment('');
        if ($sitemap->getHost() === '') {
            $sitemap = $sitemap->withHost($request->getUri()->getHost())->withPort($request->getUri()->getPort())
                ->withScheme($request->getUri()->getScheme());
        }
        $response = new Response('php://temp', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        if ($request->getMethod() !== 'HEAD') {
            $response->getBody()->write("User-agent: *\nAllow: /\nSitemap: " . $sitemap . "\n");
        }
        return $response;
    }
}
