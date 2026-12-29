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

namespace Rbc\Polskiberlin\Search;

final readonly class PortalIndexer
{
    public function __construct(
        private IndexStorage $index,
        private EditorialSearchSource $pages,
        private CatalogSearchSource $catalog,
        private SearchTaxonomy $taxonomy,
        private \Rbc\Polskiberlin\Frontend\PortalPages $routes,
    ) {}

    public function refresh(): array
    {
        $this->taxonomy->reset();
        $this->routes->reset();
        return $this->index->refresh(function (): iterable {
            yield from $this->pages->documents();
            foreach (['event', 'organization', 'place'] as $kind) {
                yield from $this->catalog->documents($kind, withImages: false);
            }
        });
    }

    /** @param array<string, list<int>> $targets */
    public function refreshDocuments(array $targets): array
    {
        $this->taxonomy->reset();
        $this->routes->reset();
        return $this->index->refresh(function () use ($targets): iterable {
            foreach (array_intersect_key($targets, SearchDocument::INDEX_TYPES) as $kind => $uids) {
                foreach (array_chunk($uids, 250) as $batch) {
                    if ($kind === 'page') {
                        yield from $this->pages->documents($batch);
                    } else {
                        yield from $this->catalog->documents($kind, $batch, withImages: false);
                    }
                }
            }
        }, $targets);
    }
}

