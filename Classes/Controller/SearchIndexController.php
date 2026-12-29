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
use Rbc\Polskiberlin\Search\IndexJournal;
use Rbc\Polskiberlin\Search\PortalIndexer;
use Rbc\Polskiberlin\Search\SearchScope;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\HtmlResponse;

#[AsController]
final readonly class SearchIndexController
{
    private const ROUTE = 'polskiberlin_searchindex';

    public function __construct(
        private PortalIndexer $indexer,
        private IndexJournal $journal,
        private SearchScope $scope,
        private UriBuilder $uris,
        private FormProtectionFactory $formProtection,
        private ModuleTemplateFactory $templates,
        private LoggerInterface $logger,
    ) {}

    public function overview(ServerRequestInterface $request): ResponseInterface
    {
        return $this->render($request);
    }

    public function apply(ServerRequestInterface $request): ResponseInterface
    {
        $token = $request->getParsedBody()['formToken'] ?? null;
        if (!is_string($token) || !$this->formProtection->createFromRequest($request)->validateToken($token, self::ROUTE, 'apply')) {
            return new HtmlResponse('Nieprawidłowy token formularza.', 403);
        }

        $operation = $request->getParsedBody()['operation'] ?? 'full';
        if (!in_array($operation, ['full', 'pending'], true)) {
            return new HtmlResponse('Nieznana operacja indeksu.', 400);
        }
        return $this->render($request, $operation);
    }

    private function render(ServerRequestInterface $request, string $operation = ''): ResponseInterface
    {
        if (!$GLOBALS['BE_USER']->isAdmin() || $GLOBALS['BE_USER']->workspace !== 0) {
            return new HtmlResponse('Zarządzanie indeksem wymaga administratora w przestrzeni Live.', 403);
        }
        $view = $this->templates->create($request);
        $view->setTitle('Indeks polski.berlin');
        $view->assignMultiple([
            'action' => (string)$this->uris->buildUriFromRoute(self::ROUTE . '.apply'),
            'formToken' => $this->formProtection->createFromRequest($request)->generateToken(self::ROUTE, 'apply'),
        ]);

        try {
            $view->assign('pid', $this->scope->indexPid());
            if ($operation !== '') {
                $start = microtime(true);
                $result = $operation === 'pending' ? $this->journal->retry() : $this->indexer->refresh();
                $view->assign('result', $result + ['ms' => (int)round((microtime(true) - $start) * 1000)]);
            }
            $view->assign('queue', $this->journal->status());
        } catch (\Throwable $error) {
            $this->logger->error('Aktualizacja indeksu polski.berlin', ['exception' => $error]);
            $view->assign('problem', 'Sprawdź konfigurację magazynu i log TYPO3.');
        }

        return $view->renderResponse('SearchIndex/Index');
    }
}

