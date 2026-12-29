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
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Search\SearchQuery;
use Rbc\Polskiberlin\Search\SearchResults;
use Rbc\Polskiberlin\Search\SearchTaxonomy;
use Rbc\Polskiberlin\Search\SearchWorkLimit;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class SearchView
{
    public function __construct(private SearchResults $results, private SearchTaxonomy $taxonomy, private PortalPages $pages) {}

    public function data(ServerRequestInterface $request, Site $site, string $slug): array
    {
        $mode = SearchQuery::VIEWS[$slug];
        $params = array_intersect_key($request->getQueryParams(), array_flip(SearchQuery::FIELDS));
        $query = SearchQuery::parse($params, $mode);
        $projection = $mode === 'calendar' ? 'calendar' : 'map';
        $anchor = $query['state']['anchor'] ?? $query['state']['from'] ?? $query['state']['to'] ?? $query['today'];
        $month = $mode === 'search' ? SearchResults::monthQuery($query, $anchor) : null;
        try {
            $result = $this->results->get($site, $query, $projection, $month);
        } catch (SearchWorkLimit $error) {
            $result = SearchResults::project([], $query, [], $projection);
            $result['error'] = $error->getMessage();
        }
        $state = $result['query'];
        $options = [
            'district' => ['Dzielnica', PortalScope::DISTRICTS],
            'topic' => ['Tematyka', $this->taxonomy->labels('topics')],
            'audience' => ['Odbiorcy', $this->taxonomy->labels('audiences')],
            'format' => ['Forma wydarzenia', ['onsite' => 'Stacjonarne', 'online' => 'Online', 'hybrid' => 'Hybrydowe']],
            'price' => ['Wstęp na wydarzenie', ['free' => 'Bezpłatny', 'paid' => 'Płatny', 'donation' => 'Dobrowolna wpłata']],
            'sort' => ['Kolejność', ['name' => 'Alfabetycznie', 'featured' => 'Polecane']],
        ];
        if ($mode === 'calendar') {
            $types = $this->taxonomy->labels('event_types');
        } else {
            $types = [];
            foreach (['event_types' => 'Wydarzenie', 'organization_types' => 'Organizacja', 'place_types' => 'Miejsce'] as $branch => $label) {
                foreach ($this->taxonomy->labels($branch) as $id => $name) {
                    $types[$id] = $label . ' · ' . $name;
                }
            }
            $options['access'] = ['Dostęp dla wózków w miejscach', ['yes' => 'Dostępne', 'partial' => 'Częściowo dostępne']];
            $options['range'] = ['Terminy wydarzeń', ['all' => 'Także archiwalne', 'archive' => 'Tylko archiwalne']];
        }
        $options['categoryType'] = ['Typ katalogowy', $types];
        $selects = [];
        foreach ($options as $key => [$label, $values]) {
            $choices = [];
            foreach ($values as $id => $name) {
                $choices[] = ['value' => $id, 'label' => $name, 'selected' => (string)$id === ($state[$key] ?? '')];
            }
            $selects[$key] = ['name' => $key, 'label' => $label, 'choices' => $choices,
                'default' => match ($key) { 'range' => 'Nadchodzące', 'sort' => 'Domyślna', default => 'Wszystkie' }];
        }
        $kinds = [];
        $selected = explode(',', $state['kinds'] ?? '');
        foreach (SearchQuery::LABELS as $key => $label) {
            if ($key !== 'page' || $mode === 'search') {
                $kinds[] = ['value' => $key, 'label' => $label, 'checked' => in_array($key, $selected, true)];
            }
        }
        $url = $this->pages->url($site, $slug);
        $page = $result['pagination'];
        $pageUrl = static fn(int $number): string => $url . '?' . http_build_query(array_merge($state, ['p' => $number]));
        return [
            'mode' => $mode, 'url' => $url, 'endpoint' => $this->pages->url($site, '/szukaj'),
            'mapStyle' => $site->getSettings()->get('polskiberlin.map.style', 'https://tiles.openfreemap.org/styles/liberty'),
            'heading' => ['map' => 'Mapa Berlina', 'calendar' => 'Kalendarz wydarzeń', 'search' => 'Szukaj w polskim Berlinie'][$mode],
            'intro' => ['map' => 'Odkryj wydarzenia, organizacje i miejsca w swojej okolicy.',
                'calendar' => 'Sprawdź, co dzieje się w Berlinie i wybierz termin spotkania.',
                'search' => 'Znajdź wydarzenia, miejsca, organizacje i materiały portalu.'][$mode],
            'state' => $state, 'selects' => $selects, 'kinds' => $kinds, 'result' => $result,
            'prev' => $page['page'] > 1 ? $pageUrl($page['page'] - 1) : '',
            'next' => $page['page'] < $page['pages'] ? $pageUrl($page['page'] + 1) : '',
            'json' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

}
