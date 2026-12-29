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
use Rbc\Polskiberlin\Backend\CatalogTca;
use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Model\CatalogRecord;
use Rbc\Polskiberlin\Domain\Model\Event;
use Rbc\Polskiberlin\Domain\Model\EventOccurrence;
use Rbc\Polskiberlin\Domain\Model\Organization;
use Rbc\Polskiberlin\Domain\Model\Place;
use Rbc\Polskiberlin\Domain\Repository\CatalogSelection;
use Rbc\Polskiberlin\Frontend\ExternalLinks;
use Rbc\Polskiberlin\Frontend\PortalPages;
use Rbc\Polskiberlin\Search\SearchQuery;
use Rbc\Polskiberlin\Search\SearchWorkLimit;
use Rbc\Polskiberlin\Seo\SeoMarkup;
use Rbc\Polskiberlin\Seo\SeoState;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Frontend\Controller\ErrorController;

final class CatalogController extends ActionController
{
    private const EXTRA_PROFILES = ['x' => 'X', 'bluesky' => 'Bluesky', 'threads' => 'Threads',
        'telegram' => 'Telegram', 'whatsapp' => 'WhatsApp'];
    private const SECTION_LABELS = ['event' => 'Najbliższe wydarzenia', 'place' => 'Polecane miejsca', 'organization' => 'Organizacje w dzielnicy'];
    private const FORMATS = ['onsite' => 'Stacjonarne', 'online' => 'Online', 'hybrid' => 'Hybrydowe'];
    private const ACCESS = ['yes' => 'Dostępne', 'partial' => 'Częściowo dostępne', 'no' => 'Niedostępne'];
    private const SORTS = ['name' => 'Alfabetycznie', 'featured' => 'Polecane'];

    public function __construct(
        private readonly CatalogSelection $selection,
        private readonly \Rbc\Polskiberlin\Search\PortalSearch $search,
        private readonly PortalPages $pages,
        private readonly ErrorController $errors,
        private readonly SeoMarkup $seo,
    ) {}

    public function listEventsAction(): ResponseInterface
    {
        return $this->catalogList('event');
    }

    public function listOrganizationsAction(): ResponseInterface
    {
        return $this->catalogList('organization');
    }

    public function listPlacesAction(): ResponseInterface
    {
        return $this->catalogList('place');
    }

    public function showEventAction(int $record = 0): ResponseInterface
    {
        return $this->show('event', $record);
    }

    public function showOrganizationAction(int $record = 0): ResponseInterface
    {
        return $this->show('organization', $record);
    }

    public function showPlaceAction(int $record = 0): ResponseInterface
    {
        return $this->show('place', $record);
    }

    public function statisticsAction(): ResponseInterface
    {
        $district = $this->widgetDistrict();
        $counters = [];
        $chosen = explode(',', (string)($this->settings['counters'] ?? 'event,place,organization'));
        $range = ($this->settings['range'] ?? '') === 'archive' ? 'archive' : 'upcoming';
        if ($district !== '') {
            foreach (array_intersect(['event', 'place', 'organization'], $chosen) as $kind) {
                $section = PortalPages::SECTIONS[$kind];
                $counters[] = [
                    'label' => trim((string)($this->settings[$kind . 'Label'] ?? ''))
                        ?: ['event' => 'Wydarzenia', 'place' => 'Miejsca', 'organization' => 'Organizacje'][$kind],
                    'count' => count($this->matches($kind, ['district' => $district, 'range' => $range])),
                    'icon' => $section['icon'],
                    'url' => $this->listUrl($kind, ['district' => $district, 'range' => $kind === 'event' ? $range : '']),
                ];
            }
        }
        $this->view->assignMultiple(['counters' => $counters, 'heading' => trim((string)($this->settings['heading'] ?? ''))]);
        return $this->htmlResponse();
    }

    public function districtListAction(): ResponseInterface
    {
        $district = $this->widgetDistrict();
        $kind = (string)($this->settings['kind'] ?? 'event');
        if ($district === '' || !isset(PortalPages::SECTIONS[$kind])) {
            return $this->htmlResponse('');
        }
        $filters = $this->filters($kind, $this->settings) + ['district' => $district];
        $filters['district'] = $district;
        $limit = min(30, max(1, (int)($this->settings['limit'] ?? 3)));
        $pagination = !empty($this->settings['pagination']);
        $currentContent = $this->request->getAttribute('currentContentObject');
        $pageKey = 'pbWidget' . (int)($currentContent?->data['uid'] ?? 0);
        $query = $this->request->getAttribute('polskiberlin.catalog.filters', $this->request->getQueryParams());
        $matches = $this->matches($kind, $filters);
        $total = $pagination ? count($matches) : 0;
        $page = $this->pagination($total, $limit, $query[$pageKey] ?? 1, function (int $index) use ($pageKey, $query, $currentContent): string {
            unset($query['cHash']);
            $query[$pageKey] = $index > 1 ? $index : '';
            return $this->withQuery($this->request->getUri()->getPath(), $query) . '#c' . (int)($currentContent?->data['uid'] ?? 0);
        });
        $entries = $this->matchedRecords($kind, $matches, $page['offset'], $limit);
        $this->view->assignMultiple([
            'heading' => trim((string)($this->settings['heading'] ?? '')) ?: self::SECTION_LABELS[$kind],
            'cards' => $this->cards($kind, $entries, $filters),
            'allUrl' => !empty($this->settings['showAll'] ?? 1) ? $this->listUrl($kind, $filters) : '',
            'withImages' => !empty($this->settings['images'] ?? 1),
            'page' => $page,
        ]);
        return $this->htmlResponse();
    }

    private function catalogList(string $kind): ResponseInterface
    {
        $query = $this->request->getAttribute('polskiberlin.catalog.filters', $this->request->getQueryParams());
        $types = $this->selection->categoryOptions($kind, true);
        $topics = $this->selection->categoryOptions($kind, false);
        $filters = $this->filters($kind, $query, $types, $topics);
        $matches = $this->matches($kind, $filters);
        $total = count($matches);
        $seoState = $this->request->getAttribute(SeoState::ATTRIBUTE);
        if ($seoState instanceof SeoState && $seoState->pageNumber > 1
            && $seoState->pageNumber > max(1, (int)ceil($total / 9))) {
            $seoState->exclude();
            throw new PropagateResponseException($this->errors->pageNotFoundAction($this->request, 'Strona wyników jest niedostępna.'));
        }
        $page = $this->pagination($total, 9, $query['p'] ?? 1, fn(int $index): string => $this->listUrl($kind, $filters + ['p' => $index > 1 ? $index : '']));
        $record = $this->request->getAttribute('frontend.page.information')->getPageRecord();
        $section = PortalPages::SECTIONS[$kind];
        $section['title'] = trim((string)($record['subtitle'] ?? '')) ?: $section['title'];
        $section['description'] = trim((string)($record['abstract'] ?? '')) ?: $section['description'];
        $cards = $this->cards($kind, $this->matchedRecords($kind, $matches, $page['offset'], 9), $filters);
        $this->seo->listing($this->request, $record, $cards);
        $this->view->assignMultiple([
            'kind' => $kind,
            'section' => $section,
            'root' => $this->site()->getRootPageId(),
            'url' => $this->listUrl($kind),
            'filters' => $filters,
            'mapUrl' => $this->exploreUrl('/mapa', $kind, $filters),
            'searchUrl' => $this->exploreUrl('/szukaj', $kind, $filters),
            'calendarUrl' => $kind === 'event' ? $this->exploreUrl('/kalendarz', $kind, $filters) : '',
            'selectors' => $this->selectors($kind, $filters, $types, $topics),
            'total' => $total,
            'page' => $page,
            'cards' => $cards,
        ]);
        return $this->htmlResponse($this->view->render('Catalog/List'));
    }

    private function matches(string $kind, array $filters): array
    {
        $filters = array_filter($filters, static fn($value): bool => $value !== '' && $value !== null);
        $query = SearchQuery::parse(['kinds' => $kind] + $filters, 'search');
        try {
            return $this->search->search($this->site(), $query['state']['q'] ?? '', $query['filters']);
        } catch (SearchWorkLimit $error) {
            throw new PropagateResponseException(new \TYPO3\CMS\Core\Http\HtmlResponse(
                '<!doctype html><html lang="pl"><meta charset="utf-8"><title>Zakres wyszukiwania</title><p>'
                . htmlspecialchars($error->getMessage()) . '</p></html>',
                422,
                ['Cache-Control' => 'private, no-store'],
            ));
        }
    }

    private function matchedRecords(string $kind, array $matches, int $offset, int $limit): array
    {
        $uids = array_column(array_slice($matches, $offset, $limit), 'uid');
        if (!$uids) {
            return [];
        }
        $records = $this->selection->recordsByIds($kind, $uids);
        $indexed = [];
        foreach ($records as $record) {
            $indexed[$record->getUid()] = $record;
        }
        return array_values(array_intersect_key(array_replace(array_fill_keys($uids, null), $indexed), $indexed));
    }

    private function exploreUrl(string $slug, string $kind, array $filters): string
    {
        return $this->withQuery($this->pages->url($this->site(), $slug), ['kinds' => $kind] + $filters);
    }

    private function show(string $kind, int $uid): ResponseInterface
    {
        $section = PortalPages::SECTIONS[$kind];
        $expectedPage = $this->pages->id($this->site(), $section['detail']);
        $record = $uid > 0 ? $this->selection->detail($kind, $uid) : null;
        if ($record === null || $expectedPage !== (int)$this->request->getAttribute('routing')->getPageId()) {
            throw new PropagateResponseException($this->errors->pageNotFoundAction($this->request, 'Wpis katalogu jest niedostępny.'));
        }

        $canonical = $this->pages->detail($this->site(), $kind, $uid, true);
        parse_str($this->request->getUri()->getQuery(), $rawQuery);
        if ($this->request->getUri()->getPath() !== parse_url($canonical, PHP_URL_PATH)
            || isset($rawQuery['tx_polskiberlin_' . $kind . 'detail'])
        ) {
            throw new PropagateResponseException(new RedirectResponse($canonical, 301));
        }

        $this->seo->detail($this->request, $this->site(), $kind, $record, $canonical);
        $host = $this->request->getUri()->getHost();
        $terms = $record instanceof Event ? array_map($this->term(...), $record->getActiveOccurrences()) : [];
        $localities = $this->localities($record);
        $points = self::mapPoints($terms ?: $localities);
        foreach ($terms as $index => $term) {
            $url = trim($term['onlineUrl']);
            $terms[$index]['onlineUrl'] = preg_match('~^https?://~i', $url) ? $url : '';
            $terms[$index]['external'] = ExternalLinks::isExternal($url, $host);
        }
        [$contact, $profiles] = $this->contact($record, $host);
        $this->view->assignMultiple([
            'kind' => $kind,
            'section' => $section,
            'root' => $this->site()->getRootPageId(),
            'listUrl' => $this->listUrl($kind),
            'record' => $record,
            'canonical' => $canonical,
            'reportUrl' => $this->pages->url($this->site(), '/kontakt', ['kind' => $kind, 'target' => $uid]),
            'correctionUrl' => $this->pages->url($this->site(), '/dodaj', ['kind' => $kind, 'action' => 'correction', 'target' => $uid]),
            'properties' => $this->properties($record),
            'contact' => $contact,
            'profiles' => $profiles,
            'externalRel' => ExternalLinks::REL,
            'mapPoints' => $points ? json_encode($points, JSON_THROW_ON_ERROR) : '',
            'mapStyle' => $this->site()->getSettings()->get('polskiberlin.map.style', 'https://tiles.openfreemap.org/styles/liberty'),
            'related' => $this->related($kind, $record),
            'terms' => $terms,
            'localities' => $localities,
        ]);
        return $this->htmlResponse($this->view->render('Catalog/Detail'));
    }

    private function cards(string $kind, array $records, array $filters = []): array
    {
        $cards = [];
        foreach ($records as $record) {
            $term = null;
            $districts = [];
            $type = null;
            if ($record instanceof Event) {
                $term = $this->matchingTerm($record, $filters);
                $districts[] = $term?->getPublicLocation()->district;
                $type = $record->getEventType();
            } elseif ($record instanceof Organization) {
                $districts = $record->getPublicActivityDistricts();
                $type = $record->getPrimaryOrganizationType();
            } elseif ($record instanceof Place) {
                $districts[] = $record->getDistrictForActivity();
                $type = $record->getPrimaryPlaceType();
            }
            $cards[] = [
                'record' => $record,
                'url' => $this->pages->detail($this->site(), $kind, $record->getUid()),
                'action' => PortalPages::SECTIONS[$kind]['action'],
                'icon' => PortalPages::SECTIONS[$kind]['icon'],
                'category' => $type?->getTitle(),
                'district' => implode(', ', array_intersect_key(PortalScope::DISTRICTS, array_flip(array_filter($districts)))),
                'term' => $term !== null ? $this->term($term) : [],
            ];
        }
        return $cards;
    }

    private function matchingTerm(Event $event, array $filters): ?EventOccurrence
    {
        $range = ($filters['range'] ?? '') ?: 'upcoming';
        $terms = $event->getActiveOccurrences();
        if ($range === 'archive') {
            $terms = array_reverse($terms);
        }
        $now = time();
        foreach ($terms as $term) {
            $ended = $term->filterEnd() <= $now;
            if (($range === 'upcoming' && $ended) || ($range === 'archive' && !$ended)) {
                continue;
            }
            if (!empty($filters['district']) && $term->getPublicLocation()->district !== $filters['district']) {
                continue;
            }
            if (isset($filters['place']) && $term->getPublicPlace()?->getUid() !== $filters['place']) {
                continue;
            }
            return $term;
        }
        return null;
    }

    private function term(EventOccurrence $term): array
    {
        $start = $term->getStartsAt();
        $end = $term->getEndsAt();
        $displayEnd = $term->getIsAllDay() ? $end?->modify('-1 day') : $end;
        $date = new \IntlDateFormatter('pl_PL', \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, 'Europe/Berlin');
        $day = $date->format($start);
        if ($displayEnd !== null && $start->format('Y-m-d') !== $displayEnd->format('Y-m-d')) {
            $day .= ' - ' . $date->format($displayEnd);
        }
        $resolved = $term->resolveLocation();
        $place = $resolved->place;
        $location = $resolved->location;
        return [
            'day' => $day,
            'startDay' => $start->format('j'),
            'month' => (new \IntlDateFormatter('pl_PL', 0, 0, 'Europe/Berlin', null, 'LLL'))->format($start),
            'iso' => $term->getIsAllDay() ? $start->format('Y-m-d') : $start->format(DATE_ATOM),
            'time' => $term->getIsAllDay() ? 'Cały dzień' : ($end ? $this->timeRange($start, $end) : $start->format('H:i')),
            'place' => $resolved->name,
            'placeUrl' => $place ? $this->pages->detail($this->site(), 'place', $place->getUid()) : '',
            'address' => $location->formattedAddress(),
            'district' => PortalScope::DISTRICTS[$location->district ?? ''] ?? '',
            'locationNote' => $resolved->note,
            'coordinates' => $location->coordinates,
            'onlineUrl' => $term->getPublicOnlineUrl(),
            'note' => $term->getOccurrenceNote(),
        ];
    }

    private function timeRange(\DateTimeImmutable $start, \DateTimeImmutable $end): string
    {
        $format = $start->getOffset() === $end->getOffset() ? 'H:i' : 'H:i T';
        return $start->format($format) . ' - ' . $end->format($format);
    }

    private function properties(CatalogRecord $record): array
    {
        if ($record instanceof Event) {
            $price = match ($record->getPricePolicy()) {
                'free' => 'Bezpłatne',
                'paid' => $record->getPriceAmount() === null ? 'Wydarzenie płatne, cena do ustalenia'
                    : 'Od ' . rtrim(rtrim(number_format((float)$record->getPriceAmount(), 2, ',', ' '), '0'), ',') . ' ' . $record->getPriceCurrency(),
                'donation' => 'Dobrowolna wpłata',
                default => '',
            };
            $age = array_filter([$record->getAgeMin() !== null ? 'od ' . $record->getAgeMin() : '', $record->getAgeMax() !== null ? 'do ' . $record->getAgeMax() : '']);
            return array_filter([
                'Cena' => $price,
                'Informacje o cenie' => $record->getPriceNote(),
                'Forma' => self::FORMATS[$record->getFormat()] ?? '',
                'Lokalizacja' => match ($record->getLocationStatus()) {
                    'tba' => 'Miejsce zostanie podane później.',
                    'undisclosed' => 'Adres jest przekazywany uczestnikom.',
                    default => '',
                },
                'Typ wydarzenia' => $record->getEventType()?->getTitle(),
                'Języki' => $record->getEventLanguages(),
                'Wiek uczestników' => $age !== [] ? implode(' ', $age) . ' lat' : '',
                'Dostępność' => $record->getAccessibilityNote(),
                'Uczestnictwo' => $record->getParticipationNote(),
                'Prowadzący i artyści' => $record->getContributorsNote(),
            ]);
        }
        if ($record instanceof Organization) {
            return array_filter([
                'Dzielnice' => implode(', ', array_intersect_key(PortalScope::DISTRICTS, array_flip($record->getPublicActivityDistricts()))),
                'Typ organizacji' => $record->getPrimaryOrganizationType()?->getTitle(),
                'Pozostałe typy' => $this->categoryNames($record->getAdditionalOrganizationTypes()),
                'Pełna nazwa' => $record->getOfficialName(),
                'Nazwa skrócona' => $record->getShortName(),
                'Forma prawna' => $record->getLegalForm() === 'other' ? $record->getLegalFormOther()
                    : ($record->getLegalForm() !== '' ? (CatalogTca::LEGAL_FORMS[$record->getLegalForm()] ?? '') : ''),
                'Numer rejestracyjny' => $record->getRegistrationNumber(),
                'Rok założenia' => $record->getFoundedYear(),
                'Języki obsługi' => $record->getServiceLanguages(),
                'Godziny kontaktu' => $record->getContactHoursNote(),
                'Członkostwo' => $record->getMembershipInfo(),
                'Związek z Polską' => $record->getPolishConnection(),
            ]);
        }
        if ($record instanceof Place) {
            return array_filter([
                'Dzielnica' => PortalScope::DISTRICTS[$record->getDistrictForActivity() ?? ''] ?? '',
                'Typ miejsca' => $record->getPrimaryPlaceType()?->getTitle(),
                'Pozostałe typy' => $this->categoryNames($record->getAdditionalPlaceTypes()),
                'Godziny otwarcia' => $record->getOpeningHoursNote(),
                'Dostęp dla wózków' => self::ACCESS[$record->getWheelchairAccess()] ?? '',
                'Dostępność' => $record->getAccessibilityNote(),
                'Wynajem' => ['yes' => 'Możliwy', 'no' => 'Niedostępny'][$record->getRentalAvailable()] ?? '',
                'Związek z Polską' => $record->getPolishConnection(),
            ]);
        }
        return [];
    }

    private function categoryNames(iterable $categories): string
    {
        $titles = [];
        foreach ($categories as $category) {
            $titles[] = $category->getTitle();
        }
        return implode(', ', $titles);
    }

    private static function mapPoints(array $rows): array
    {
        $points = [];
        foreach ($rows as $row) {
            if ($row['coordinates'] !== null) {
                $point = $row['coordinates'];
                $points[$point['longitude'] . ',' . $point['latitude']] = [$point['longitude'], $point['latitude']];
            }
        }
        return array_values($points);
    }

    private function contact(CatalogRecord $record, string $host): array
    {
        $links = $record instanceof Event ? [
            ['url' => $record->getExternalUrl(), 'text' => $record->getExternalLinkLabel() ?: 'Strona wydarzenia'],
        ] : [
            ['url' => $record->getWebsiteUrl(), 'text' => $record->getWebsiteUrl()],
            ['url' => $record->getPublicEmail() !== '' ? 'mailto:' . $record->getPublicEmail() : '', 'text' => $record->getPublicEmail()],
            ['url' => $record->getPublicPhone() !== '' ? 'tel:' . preg_replace('/[^+0-9]/', '', $record->getPublicPhone()) : '', 'text' => $record->getPublicPhone()],
        ];
        if ($record instanceof Place) {
            $links[] = ['url' => $record->getRentalInfoUrl(), 'text' => 'Informacje o wynajmie'];
        }
        if (!$record instanceof Event) {
            foreach ($record->getSocialLinks() as $link) {
                $links[] = ['url' => $link->getUrl(), 'text' => $link->getLabel(), 'platform' => $link->getPlatform()];
            }
        }
        $contact = $profiles = [];
        foreach ($links as $link) {
            $url = trim($link['url']);
            if ($url === '' || !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['https', 'http', 'mailto', 'tel'], true)) {
                continue;
            }
            $link['external'] = ExternalLinks::isExternal($url, $host);
            $platform = $link['platform'] ?? '';
            if ($platform === '' || $platform === 'other') {
                $platform = self::socialPlatform($url) ?: $platform;
            }
            if ($platform === '') {
                $contact[] = $link;
                continue;
            }
            $name = CatalogTca::PLATFORMS[$platform] ?? self::EXTRA_PROFILES[$platform] ?? 'Profil społecznościowy';
            $label = trim($link['text']);
            $profiles[$url] = [
                'url' => $url, 'external' => $link['external'],
                'icon' => isset(CatalogTca::PLATFORMS[$platform]) || isset(self::EXTRA_PROFILES[$platform]) ? $platform : 'other',
                'label' => $label === '' || $label === $url || strcasecmp($label, $name) === 0 ? $name : $name . ' - ' . $label,
            ];
        }
        return [$contact, array_values($profiles)];
    }

    private static function socialPlatform(string $url): string
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        foreach (['facebook.com' => 'facebook', 'fb.com' => 'facebook', 'instagram.com' => 'instagram',
            'youtube.com' => 'youtube', 'youtu.be' => 'youtube', 'linkedin.com' => 'linkedin', 'tiktok.com' => 'tiktok',
            'mastodon.social' => 'mastodon', 'x.com' => 'x', 'twitter.com' => 'x', 'bsky.app' => 'bluesky',
            'threads.net' => 'threads', 'threads.com' => 'threads', 't.me' => 'telegram', 'whatsapp.com' => 'whatsapp',
            'wa.me' => 'whatsapp'] as $domain => $platform) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return $platform;
            }
        }
        return '';
    }

    private function localities(CatalogRecord $record): array
    {
        if ($record instanceof Place) {
            $location = $record->getPublicLocation();
            return [[
                'address' => $location->formattedAddress() ?: 'Adres nie jest udostępniony.',
                'access' => $location->address['accessNote'] ?? '',
                'coordinates' => $location->coordinates,
            ]];
        }
        if ($record instanceof Organization) {
            $locations = [];
            foreach ($record->getPublicOrganizationPlaces() as $relation) {
                $place = $relation->getPublicPlace();
                $location = $place->getPublicLocation();
                $locations[] = [
                    'name' => $place->getName(),
                    'url' => $this->pages->detail($this->site(), 'place', $place->getUid()),
                    'address' => $location->formattedAddress(),
                    'coordinates' => $location->coordinates,
                    'primary' => $relation->getIsPrimary(),
                    'role' => CatalogTca::LOCATION_ROLES[$relation->getRelationRole()] ?? '',
                ];
            }
            return $locations;
        }
        return [];
    }

    private function related(string $kind, CatalogRecord $record): array
    {
        if ($record instanceof Event) {
            return $this->linkGroup('Organizatorzy', 'organization', $record->getPublicOrganizers());
        }
        $uid = $record->getUid();
        $groups = $this->linkGroup('Powiązane wydarzenia', 'event', $this->selection->records('event', [$kind => $uid, 'range' => 'all'], 6));
        if ($record instanceof Place) {
            $groups = array_merge($groups, $this->linkGroup('Powiązane organizacje', 'organization', $this->selection->records('organization', ['place' => $uid], 6)));
        }
        return $groups;
    }

    private function linkGroup(string $title, string $kind, array $records): array
    {
        return $records === [] ? [] : [['title' => $title, 'cards' => $this->cards($kind, $records, ['range' => 'all'])]];
    }

    private function widgetDistrict(): string
    {
        $explicit = (string)($this->settings['district'] ?? '');
        $page = $this->request->getAttribute('frontend.page.information')->getPageRecord();
        $code = $explicit !== '' ? $explicit : (string)($page[PortalScope::DISTRICT_FIELD] ?? '');
        return isset(PortalScope::DISTRICTS[$code]) ? $code : '';
    }

    private function filters(string $kind, array $query, ?array $types = null, ?array $topics = null): array
    {
        $district = $this->string($query, 'district');
        $sort = $this->string($query, 'sort');
        $type = (int)$this->string($query, 'categoryType');
        $topic = (int)$this->string($query, 'topic');
        $typeOptions = $type > 0 ? ($types ?? $this->selection->categoryOptions($kind, true)) : [];
        $topicOptions = $topic > 0 ? ($topics ?? $this->selection->categoryOptions($kind, false)) : [];
        return [
            'q' => mb_substr(trim($this->string($query, 'q')), 0, 100),
            'district' => isset(PortalScope::DISTRICTS[$district]) ? $district : '',
            'categoryType' => isset($typeOptions[$type]) ? $type : '',
            'topic' => isset($topicOptions[$topic]) ? $topic : '',
            'range' => $kind === 'event' && $this->string($query, 'range') === 'archive' ? 'archive' : '',
            'sort' => isset(self::SORTS[$sort]) ? $sort : '',
            'format' => $kind === 'event' && isset(self::FORMATS[$this->string($query, 'format')]) ? $this->string($query, 'format') : '',
            'access' => $kind === 'place' && isset(self::ACCESS[$this->string($query, 'access')]) ? $this->string($query, 'access') : '',
        ];
    }

    private function selectors(string $kind, array $filters, array $types, array $topics): array
    {
        $definitions = [
            'district' => ['Dzielnica', ['' => 'Wszystkie'] + PortalScope::DISTRICTS],
            'categoryType' => ['Typ', ['' => 'Wszystkie'] + $types],
            'topic' => ['Tematyka', ['' => 'Wszystkie'] + $topics],
            'sort' => ['Sortuj', ['' => $filters['q'] !== '' ? 'Według trafności' : ($kind === 'event' ? 'Według terminu' : 'Domyślnie')] + self::SORTS],
        ];
        if ($kind === 'event') {
            $definitions['range'] = ['Zakres', ['' => 'Nadchodzące', 'archive' => 'Archiwum']];
            $definitions['format'] = ['Forma', ['' => 'Wszystkie'] + self::FORMATS];
        } elseif ($kind === 'place') {
            $definitions['access'] = ['Dostęp dla wózków', ['' => 'Wszystkie'] + self::ACCESS];
        }
        $selectors = [];
        foreach ($definitions as $key => [$label, $options]) {
            foreach ($options as $value => $title) {
                $selectors[$key]['options'][] = ['value' => $value, 'title' => $title, 'selected' => (string)$value === (string)$filters[$key]];
            }
            $selectors[$key]['label'] = $label;
        }
        return $selectors;
    }

    private function pagination(int $total, int $limit, mixed $requested, callable $url): array
    {
        $last = max(1, (int)ceil($total / $limit));
        $current = min($last, max(1, is_scalar($requested) ? (int)$requested : 1));
        $numbers = array_unique([1, ...range(max(1, $current - 2), min($last, $current + 2)), $last]);
        $items = [];
        $previous = 0;
        foreach ($numbers as $number) {
            if ($number - $previous > 1) {
                $items[] = ['gap' => true];
            }
            $items[] = ['number' => $number, 'url' => $url($number), 'active' => $number === $current];
            $previous = $number;
        }
        return [
            'offset' => ($current - 1) * $limit,
            'items' => $last > 1 ? $items : [],
            'prev' => $current > 1 ? $url($current - 1) : '',
            'next' => $current < $last ? $url($current + 1) : '',
        ];
    }

    private function string(array $values, string $key): string
    {
        return is_scalar($values[$key] ?? null) ? (string)$values[$key] : '';
    }

    private function listUrl(string $kind, array $query = []): string
    {
        return $this->withQuery($this->pages->url($this->site(), PortalPages::SECTIONS[$kind]['list']), $query);
    }

    private function withQuery(string $url, array $query): string
    {
        $queryString = http_build_query(array_filter($query, static fn(mixed $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986);
        return $queryString === '' ? $url : $url . '?' . $queryString;
    }

    private function site(): Site
    {
        return $this->request->getAttribute('site');
    }
}
