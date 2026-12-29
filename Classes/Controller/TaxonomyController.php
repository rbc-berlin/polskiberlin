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

namespace Rbc\Polskiberlin\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Backend\TaxonomySynchronizer;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\HtmlResponse;

#[AsController]
final readonly class TaxonomyController
{
    private const ROUTE = 'polskiberlin_taxonomy';

    public function __construct(
        private TaxonomySynchronizer $synchronizer,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private UriBuilder $uriBuilder,
        private FormProtectionFactory $formProtectionFactory,
        private LoggerInterface $logger,
    ) {}

    public function previewAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->render($request, false);
    }

    public function applyAction(ServerRequestInterface $request): ResponseInterface
    {
        $token = $request->getParsedBody()['formToken'] ?? null;
        if (!is_string($token) || !$this->formProtectionFactory->createFromRequest($request)->validateToken($token, self::ROUTE, 'apply')) {
            return new HtmlResponse('Nieprawidłowy token formularza.', 403);
        }

        return $this->render($request, true);
    }

    private function render(ServerRequestInterface $request, bool $apply): ResponseInterface
    {
        if (!$GLOBALS['BE_USER']->isAdmin() || $GLOBALS['BE_USER']->workspace !== 0) {
            return new HtmlResponse('Synchronizacja wymaga administratora w przestrzeni Live.', 403);
        }
        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle('Taksonomia polski.berlin');
        $view->assignMultiple([
            'action' => (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE . '.apply'),
            'formToken' => $this->formProtectionFactory->createFromRequest($request)->generateToken(self::ROUTE, 'apply'),
            'applied' => $apply,
        ]);
        try {
            $view->assign('result', $this->synchronizer->synchronize($apply));
        } catch (\RuntimeException $exception) {
            $this->logger->error('Synchronizacja taksonomii polski.berlin.', ['exception' => $exception]);
            $view->assign('problem', $exception->getMessage());
        } catch (\Throwable $exception) {
            $this->logger->error('Synchronizacja taksonomii polski.berlin.', ['exception' => $exception]);
            $view->assign('problem', 'Sprawdź schemat bazy i log TYPO3.');
        }

        return $view->renderResponse('Taxonomy/Index');
    }
}
