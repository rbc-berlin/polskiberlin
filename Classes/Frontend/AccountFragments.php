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

use Psr\Http\Message\ServerRequestInterface;
use Rbc\Polskiberlin\Account\AccountForms;
use Rbc\Polskiberlin\Account\AccountScope;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

final readonly class AccountFragments
{
    public function __construct(private AccountScope $scope, private AccountForms $forms,
        private PortalPages $pages, private ViewFactoryInterface $views) {}

    #[AsAllowedCallable]
    public function header(string $content, array $config, ServerRequestInterface $request): string
    {
        $logged = $this->scope->current($request) > 0;
        $url = $this->pages->url($request->getAttribute('site'), $logged ? '/konto' : '/login');
        return $this->render('AccountLink', ['url' => $url, 'logged' => $logged], $request);
    }

    #[AsAllowedCallable]
    public function interactions(string $content, array $config, ServerRequestInterface $request): string
    {
        $data = $request->getAttribute('currentContentObject')->data;
        $kind = $data['kind'] ?? '';
        $uid = (int)($data['uid'] ?? 0);
        if (!isset(PortalPages::SECTIONS[$kind]) || $uid <= 0) {
            return '';
        }
        return $this->render('Interactions', ['kind' => $kind, 'interaction' => $this->forms->detail($request, $kind, $uid)], $request);
    }

    private function render(string $template, array $data, ServerRequestInterface $request): string
    {
        $paths = ['EXT:polskiberlin/Resources/Private/Partials/Page/'];
        $view = $this->views->create(new ViewFactoryData(
            templateRootPaths: $paths, partialRootPaths: $paths, request: $request,
        ));
        $view->assignMultiple($data);
        return $view->render('Portal/' . $template);
    }
}
