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
use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Event\EventTime;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Event\BeforePageCacheIdentifierIsHashedEvent;

final class PublicPageCache
{
    public const ATTRIBUTE = 'polskiberlin.public-page-cache';
    private const PREFIX = 'pb_public_v6_';
    private const LIFETIME = 120;
    private ?string $version = null;
    private bool $lookedUp = false;
    private bool $generated = false;

    public function __construct(
        #[Autowire(service: 'cache.hash')] private readonly FrontendInterface $hash,
        #[Autowire(service: 'cache.pages')] private readonly FrontendInterface $pages,
        private readonly ConnectionPool $pool,
        private readonly PortalScope $scope,
        private readonly LockFactory $locks,
    ) {}

    public function begin(): void
    {
        $this->version = null;
        $this->lookedUp = $this->generated = false;
    }

    public function status(): ?string
    {
        return $this->lookedUp ? ($this->generated ? 'miss' : 'hit') : null;
    }

    public function invalidate(Site $site): void
    {
        $tag = $this->tag($site);
        $this->lock($tag, function () use ($tag): void {
            $this->hash->set($tag, bin2hex(random_bytes(12)), [], 0);
        });
        $this->hash->flushByTag($tag);
        $this->pages->flushByTag($tag);
    }

    /** @return array{array, string} */
    public function defaultProjection(Site $site, SiteLanguage $language, string $mode, callable $render): array
    {
        $version = $this->versionFor($site);
        $tag = $this->tag($site);
        $key = $tag . '_api_' . $language->getLanguageId() . '_' . $mode . '_' . $version;
        $saved = $this->hash->get($key);
        if (is_array($saved)) {
            return [$saved, 'hit'];
        }
        return $this->lock($key, function () use ($key, $version, $site, $tag, $render): array {
            $saved = $this->hash->get($key);
            if (is_array($saved)) {
                return [$saved, 'hit'];
            }
            $now = time();
            $end = $this->expiresAt($site, $now, $version);
            $data = $render();
            $lifetime = min(30, $end - time());
            if ($lifetime > 0 && $version === $this->hash->get($tag)
                && strlen(json_encode($data, JSON_THROW_ON_ERROR)) <= 262144) {
                $this->hash->set($key, $data, [$tag], $lifetime);
            }
            return [$data, 'miss'];
        });
    }

    private function versionFor(Site $site): string
    {
        $tag = $this->tag($site);
        $version = $this->hash->get($tag);
        if (is_string($version)) {
            return $version;
        }
        return $this->lock($tag, function () use ($tag): string {
            $version = $this->hash->get($tag);
            if (!is_string($version)) {
                $version = bin2hex(random_bytes(12));
                $this->hash->set($tag, $version, [], 0);
            }
            return $version;
        });
    }

    private function lock(string $key, callable $operation): mixed
    {
        $lock = $this->locks->createLocker($key);
        $lock->acquire();
        try {
            return $operation();
        } finally {
            $lock->release();
        }
    }

    #[AsEventListener]
    public function identify(BeforePageCacheIdentifierIsHashedEvent $event): void
    {
        $request = $event->getRequest();
        $site = $this->site($request);
        if ($site === null) {
            return;
        }
        $tag = $this->tag($site);
        $version = $this->versionFor($site);
        $this->version = $version;
        $this->lookedUp = $request->getAttribute('frontend.cache.instruction')->isCachingAllowed();
        $parameters = $event->getPageCacheIdentifierParameters();
        $parameters['polskiberlinPublic'] = [$tag, $version];
        $event->setPageCacheIdentifierParameters($parameters);
    }

    #[AsEventListener]
    public function generated(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $site = $this->site($request);
        if ($site === null) {
            return;
        }
        $this->generated = true;
        if (!$event->isCachingEnabled() || $this->version !== $this->hash->get($this->tag($site))) {
            $event->disableCaching();
            return;
        }
        $now = time();
        $lifetime = $this->expiresAt($site, $now, $this->version) - time();
        if ($lifetime <= 0) {
            $event->disableCaching();
            return;
        }
        $request->getAttribute('frontend.cache.collector')->addCacheTags(new CacheTag($this->tag($site), $lifetime));
        $request->getAttribute('frontend.cache.collector')->restrictMaximumLifetime($lifetime);
    }

    private function expiresAt(Site $site, int $now, string $version): int
    {
        // Używamy czasu początku renderowania, także gdy przejście przypada w trakcie generowania HTML.
        $now = min($now, (int)($GLOBALS['EXEC_TIME'] ?? $now));
        $tomorrow = EventTime::filterEnd($now, null);
        $next = min($now + self::LIFETIME, $tomorrow);
        $tag = $this->tag($site);
        $key = $tag . '_time_' . $version;
        $cached = $this->hash->get($key);
        if (is_int($cached) && $cached > $now) {
            return $cached;
        }
        $eventPid = $this->scope->catalogPid('event');
        foreach ([
            CatalogTca::EVENT => $eventPid, CatalogTca::EVENT_OCCURRENCE => $eventPid,
            CatalogTca::PLACE => $this->scope->catalogPid('place'), CatalogTca::ORGANIZATION => $this->scope->catalogPid('organization'),
            CatalogTca::ORGANIZATION_PLACE => $this->scope->catalogPid('organization'), 'sys_category' => $this->scope->taxonomyPid(),
        ] as $table => $pid) {
            if ($pid > 0) {
                $next = $this->boundary($table, 'pid', [$pid], $now, $next);
            }
        }
        $pageIds = $this->sitePages($site);
        foreach (array_chunk($pageIds, 500) as $ids) {
            $next = $this->boundary('pages', 'uid', $ids, $now, $next);
            $next = $this->boundary('tt_content', 'pid', $ids, $now, $next);
            $next = $this->boundary('sys_file_reference', 'pid', $ids, $now, $next);
        }
        $this->hash->set($key, $next, [$tag], max(1, $next - time()));
        return $next;
    }

    private function boundary(string $table, string $scopeField, array $ids, int $from, int $until): int
    {
        $ctrl = $GLOBALS['TCA'][$table]['ctrl'] ?? [];
        $columns = array_intersect_key($ctrl['enablecolumns'] ?? [], ['starttime' => true, 'endtime' => true]);
        if ($table === CatalogTca::EVENT_OCCURRENCE) {
            $columns[] = 'starts_at';
            $columns[] = 'ends_at';
        }
        $db = $this->pool->getConnectionForTable($table);
        foreach ($columns as $column) {
            $where = $scopeField . ' IN (?) AND ' . $column . ' > ? AND ' . $column . ' < ?';
            if (isset($ctrl['delete'])) {
                $where .= ' AND ' . $ctrl['delete'] . ' = 0';
            }
            if (!empty($ctrl['versioningWS'])) {
                $where .= ' AND t3ver_wsid = 0';
            }
            $value = (int)$db->fetchOne('SELECT MIN(' . $column . ') FROM ' . $table . ' WHERE ' . $where,
                [$ids, $from, $until], [Connection::PARAM_INT_ARRAY, Connection::PARAM_INT, Connection::PARAM_INT]);
            if ($value > 0) {
                $until = $value;
            }
        }
        return $until;
    }

    private function sitePages(Site $site): array
    {
        $root = $site->getRootPageId();
        $ids = $parents = [$root];
        $db = $this->pool->getConnectionForTable('pages');
        while ($parents !== []) {
            $next = [];
            foreach (array_chunk($parents, 500) as $batch) {
                $rows = $db->fetchFirstColumn(
                    'SELECT uid FROM pages WHERE pid IN (?) AND deleted=0 AND t3ver_wsid=0 AND is_siteroot=0',
                    [$batch], [Connection::PARAM_INT_ARRAY]);
                $next = [...$next, ...array_map('intval', $rows)];
            }
            $parents = array_values(array_diff($next, $ids));
            $ids = [...$ids, ...$parents];
        }
        return $ids;
    }

    private function site(ServerRequestInterface $request): ?Site
    {
        $site = $request->getAttribute('site');
        return $request->getAttribute(self::ATTRIBUTE) && $site instanceof Site && $site->getIdentifier() === PortalScope::SITE
            ? $site : null;
    }

    private function tag(Site $site): string
    {
        return self::PREFIX . $site->getIdentifier() . '_' . $site->getRootPageId();
    }
}
