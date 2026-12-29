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

namespace Rbc\Polskiberlin\Backend;

use Psr\Log\LoggerInterface;
use Rbc\Polskiberlin\Frontend\PortalPages;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\CMS\Redirects\Event\RedirectWasHitEvent;

final class CatalogSlugRedirects
{
    private const TABLES = [
        CatalogTca::EVENT => 'event',
        CatalogTca::ORGANIZATION => 'organization',
        CatalogTca::PLACE => 'place',
    ];
    private \WeakMap $before;

    public function __construct(
        private readonly ConnectionPool $pool,
        private readonly PortalScope $scope,
        private readonly SiteFinder $sites,
        private readonly PortalPages $pages,
        private readonly ErrorController $errors,
        private readonly LoggerInterface $logger,
    ) {
        $this->before = new \WeakMap();
    }

    public function processDatamap_beforeStart(DataHandler $handler): void
    {
        if (!isset($GLOBALS['TCA']['sys_redirect'])) {
            return;
        }
        $records = [];
        foreach (self::TABLES as $table => $kind) {
            foreach ($handler->datamap[$table] ?? [] as $id => $fields) {
                if (!ctype_digit((string)$id) || !isset($fields['slug'])) {
                    continue;
                }
                $row = $this->record($table, (int)$id);
                if ($row && (int)$row['pid'] === $this->scope->catalogPid($kind) && $this->wasPublished($row)) {
                    $records[$table][(int)$id] = $row;
                }
            }
        }
        $this->before[$handler] = $records;
    }

    public function processDatamap_afterAllOperations(DataHandler $handler): void
    {
        $records = $this->before[$handler] ?? [];
        unset($this->before[$handler]);
        foreach ($records as $table => $previous) {
            foreach ($previous as $id => $old) {
                $current = $this->record($table, $id);
                if ($current) {
                    $this->writeRedirect($table, $id, $old, $current, $handler);
                }
            }
        }
    }

    private function writeRedirect(string $table, int $id, array $old, array $current, DataHandler $handler): void
    {
        $slug = trim((string)$current['slug'], '/');
        $oldSlug = trim((string)$old['slug'], '/');
        if ($slug === $oldSlug || $slug === '' || $oldSlug === '') {
            return;
        }
        $kind = self::TABLES[$table];
        $site = $this->sites->getSiteByIdentifier(PortalScope::SITE);
        $page = $this->pages->id($site, PortalPages::SECTIONS[$kind]['detail']);
        if ($page <= 0) {
            return;
        }
        $base = $site->getBase();
        $host = $base->getHost() . ($base->getPort() ? ':' . $base->getPort() : '');
        $path = rawurldecode(rtrim($base->getPath(), '/') . PortalPages::SECTIONS[$kind]['detail'] . '/');
        $query = http_build_query([
            'tx_polskiberlin_' . $kind . 'detail' => ['controller' => 'Catalog', 'action' => 'show' . ucfirst($kind), 'record' => (int)$id],
        ], '', '&', PHP_QUERY_RFC3986);
        $target = 't3://page?uid=' . $page . '&' . $query;
        $connection = $this->pool->getConnectionForTable('sys_redirect');
        $changes = [];
        $oldRedirect = $connection->select(['uid', 'target', 'disabled'], 'sys_redirect', ['source_host' => $host, 'source_path' => $path . $oldSlug, 'deleted' => 0])->fetchAssociative();
        if (!$oldRedirect) {
            $changes[StringUtility::getUniqueId('NEW')] = [
                'pid' => 0, 'source_host' => $host, 'source_path' => $path . $oldSlug,
                'target' => $target, 'target_statuscode' => 301, 'creation_type' => 0,
                'keep_query_parameters' => 0,
            ];
        } elseif ((bool)$oldRedirect['disabled'] && $oldRedirect['target'] === $target) {
            $changes[(int)$oldRedirect['uid']] = ['disabled' => 0];
        }
        $restored = $connection->select(['uid'], 'sys_redirect', ['source_host' => $host, 'source_path' => $path . $slug, 'target' => $target, 'deleted' => 0])->fetchOne();
        if ($restored) {
            $changes[(int)$restored] = ['disabled' => 1];
        }
        if ($changes === []) {
            return;
        }
        $writer = GeneralUtility::makeInstance(DataHandler::class);
        $writer->start(['sys_redirect' => $changes], [], $handler->BE_USER);
        $writer->process_datamap();
        if ($writer->errorLog !== []) {
            $this->logger->warning('Nie udało się zapisać przekierowania slugu katalogu.', ['table' => $table, 'uid' => (int)$id]);
        }
    }

    #[AsEventListener(identifier: 'polskiberlin/catalog-redirect-visibility')]
    public function checkRedirect(RedirectWasHitEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        $target = (string)($event->getMatchedRedirect()['target'] ?? '');
        if (!$site instanceof Site || $site->getIdentifier() !== PortalScope::SITE || !str_starts_with($target, 't3://page?')) {
            return;
        }
        parse_str((string)parse_url($target, PHP_URL_QUERY), $arguments);
        foreach (self::TABLES as $table => $kind) {
            $recordId = (int)($arguments['tx_polskiberlin_' . $kind . 'detail']['record'] ?? 0);
            if ($recordId <= 0) {
                continue;
            }
            $row = $this->record($table, $recordId);
            if (!$row || !$this->wasPublished($row) || (int)$row['pid'] !== $this->scope->catalogPid($kind)) {
                $event->setResponse($this->errors->pageNotFoundAction($request, 'Wpis katalogu jest niedostępny.'));
            } else {
                $canonical = $this->pages->detail($site, $kind, $recordId, true);
                if ($canonical !== '') {
                    $event->setResponse(new RedirectResponse($canonical, 301));
                }
            }
            return;
        }
    }

    private function record(string $table, int $uid): array|false
    {
        return $this->pool->getConnectionForTable($table)->select(
            ['*'], $table, ['uid' => $uid, 'deleted' => 0, 'sys_language_uid' => 0],
        )->fetchAssociative();
    }

    private function wasPublished(array $row): bool
    {
        $now = time();
        return !(bool)$row['hidden'] && (int)$row['starttime'] <= $now
            && ((int)$row['endtime'] === 0 || (int)$row['endtime'] > $now)
            && ($row['cancellation_status'] ?? '') !== 'cancelled';
    }
}
