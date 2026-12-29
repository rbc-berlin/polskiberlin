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

use Rbc\Polskiberlin\Backend\PortalScope;
use Rbc\Polskiberlin\Domain\Location\PlaceLocation;
use Rbc\Polskiberlin\Domain\Model\CatalogRecord;
use Rbc\Polskiberlin\Domain\Model\Event;
use Rbc\Polskiberlin\Domain\Model\EventOccurrence;
use Rbc\Polskiberlin\Domain\Model\Organization;
use Rbc\Polskiberlin\Domain\Model\Place;
use Rbc\Polskiberlin\Frontend\PortalPages;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class CatalogMetadata
{
    private const FORMATS = ['onsite' => 'stacjonarnie', 'online' => 'online', 'hybrid' => 'stacjonarnie i online'];

    public function __construct(private PortalPages $pages) {}

    public static function isIndexable(CatalogRecord $record): bool
    {
        $name = SeoText::plain($record->getName());
        if ($name === '' || !preg_match('~^[\pL\pN][\pL\pN._\\~-]*$~uD', ltrim($record->getSlug(), '/'))
            || SeoPolicy::isDemo($record->getSlug(), $name) || !$record->isPublicAt()) {
            return false;
        }
        if ($record instanceof Event && !$record->isPublicDetailAt()) {
            return false;
        }
        if (self::editorialDescription($record) !== '') {
            return true;
        }
        if ($record instanceof Event) {
            return $record->getNextOccurrence() !== null && $record->getEventType() !== null;
        }
        return self::type($record) !== '' && self::area($record) !== '';
    }

    public static function hasMapLocation(CatalogRecord $record): bool
    {
        if ($record instanceof Event) {
            return (bool)array_filter($record->getActiveOccurrences(), static fn(EventOccurrence $term): bool => $term->getPublicLocation()->coordinates !== null);
        }
        if ($record instanceof Organization) {
            return (bool)array_filter($record->getPublicOrganizationPlaces(), static fn($link): bool => $link->getPublicPlace()?->getPublicLocation()->coordinates !== null);
        }
        return $record instanceof Place && $record->getPublicLocation()->coordinates !== null;
    }

    public function metadata(CatalogRecord $record): array
    {
        $name = SeoText::plain($record->getName());
        $area = self::area($record);
        $format = $record instanceof Event ? (self::FORMATS[$record->getFormat()] ?? '') : '';
        $type = self::type($record);
        $qualifier = $area ?: ($format ?: $type);
        $title = $name;
        $archived = $record instanceof Event && !$record->isAwaitingNewDate() && $record->getNextOccurrence() === null;
        if ($record instanceof Event && $record->isAwaitingNewDate()) {
            $qualifier = 'wydarzenie przełożone';
        } elseif ($archived) {
            $qualifier = 'archiwum';
        }
        if ($qualifier !== '' && !str_contains(mb_strtolower($name), mb_strtolower($qualifier))
            && mb_strlen($name . ' - ' . $qualifier) <= 58) {
            $title .= ' - ' . $qualifier;
        }

        $description = self::editorialDescription($record);
        if ($description === '' && self::isIndexable($record)) {
            $label = $type ?: $name;
            $description = SeoText::sentence(mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1));
        }
        $status = '';
        if ($record instanceof Event) {
            $status = $this->eventContext($record, $archived, $format);
        } elseif ($area !== '' && !str_contains(mb_strtolower($description), mb_strtolower($area))) {
            $area = SeoText::short($area, 75);
            $status = SeoText::sentence(($record instanceof Organization ? 'Obszar działalności: ' : 'Lokalizacja: ') . $area);
        }
        $limit = 158 - mb_strlen($status);
        $description = trim(SeoText::sentence(SeoText::short($description, $limit)) . ' ' . $status);
        return ['name' => $name, 'title' => $title, 'description' => $description];
    }

    public function entity(CatalogRecord $record, Site $site, string $url, string $description, string $image): ?array
    {
        $entity = array_filter([
            '@id' => $url . '#wpis', 'name' => SeoText::plain($record->getName()),
            'description' => $description, 'url' => $url, 'image' => $image,
        ]);
        if ($record instanceof Event) {
            return $this->eventEntity($record, $site, $entity);
        }
        if ($record instanceof Organization) {
            $area = self::area($record);
            $type = self::type($record);
            $schema = preg_match('/stowarzyszen|fundacj|organizacja pozarządowa/iu', $type) ? 'NGO' : 'Organization';
            if (preg_match('/osoba fizyczna|indywidualny specjalist/iu', $type)) {
                return null;
            }
            return $entity + array_filter([
                '@type' => $schema, 'areaServed' => $area,
                'sameAs' => array_values(array_filter([self::publicLink($record->getWebsiteUrl())])),
            ]);
        }
        if ($record instanceof Place) {
            $location = $record->getPublicLocation();
            if ($location->address === [] && $location->district === null) {
                return null;
            }
            return $entity + array_filter([
                '@type' => preg_match('/bibliotek|czytelni/iu', self::type($record)) ? 'Library' : 'Place',
                'address' => $record->allowsPublicAddress() ? self::postalAddress($location) : null,
            ]);
        }
        return null;
    }

    private function eventEntity(Event $event, Site $site, array $entity): ?array
    {
        $term = $event->getNextOccurrence();
        if ($term === null || $event->hasMultipleOccurrences()) {
            return null;
        }
        $format = $event->getFormat();
        $locations = [];
        if (in_array($format, ['onsite', 'hybrid'], true)) {
            $resolved = $term->resolveLocation();
            $point = $resolved->location;
            $address = self::postalAddress($point);
            $geo = $resolved->place === null && $point->precision === 'exact' && $point->coordinates !== null
                ? ['@type' => 'GeoCoordinates'] + $point->coordinates : null;
            if ($point->visibility !== 'public' || ($address === null && $geo === null)) {
                return null;
            }
            $locations[] = array_filter(['@type' => 'Place', 'name' => SeoText::plain($resolved->name),
                'address' => $address, 'geo' => $geo]);
        }
        if (in_array($format, ['online', 'hybrid'], true)) {
            $online = self::publicLink($term->getPublicOnlineUrl());
            if ($online === '') {
                return null;
            }
            $locations[] = ['@type' => 'VirtualLocation', 'url' => $online];
        }
        if ($locations === []) {
            return null;
        }

        $organizers = [];
        foreach ($event->getPublicOrganizers() as $organization) {
            $organizers[] = array_filter([
                '@type' => 'Organization', 'name' => SeoText::plain($organization->getName()),
                'url' => $this->pages->detail($site, 'organization', $organization->getUid(), true),
            ]);
        }
        if ($organizers === [] && $event->getUnlistedOrganizerName() !== '') {
            $organizers[] = ['@type' => 'Organization', 'name' => SeoText::plain($event->getUnlistedOrganizerName())];
        }
        $allDay = $term->getIsAllDay();
        $start = $term->getStartsAt();
        $end = $term->getEndsAt();
        return $entity + array_filter([
            '@type' => 'Event',
            'startDate' => $start?->format($allDay ? 'Y-m-d' : DATE_ATOM),
            'endDate' => $allDay ? $end?->modify('-1 day')->format('Y-m-d') : $end?->format(DATE_ATOM),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/' . ['onsite' => 'OfflineEventAttendanceMode',
                'online' => 'OnlineEventAttendanceMode', 'hybrid' => 'MixedEventAttendanceMode'][$format],
            'location' => count($locations) === 1 ? $locations[0] : $locations,
            'organizer' => $organizers,
        ]);
    }

    private function eventContext(Event $event, bool $archived, string $format): string
    {
        if ($event->isAwaitingNewDate()) {
            return 'Wydarzenie przełożone. Nowy termin nie został jeszcze podany.';
        }
        $terms = $event->getActiveOccurrences();
        $term = $event->getNextOccurrence() ?? ($terms === [] ? null : $terms[array_key_last($terms)]);
        $starts = $term?->getStartsAt();
        if ($starts === null) {
            return '';
        }
        if ($archived && count($terms) > 1) {
            return 'Wydarzenie archiwalne. Ostatni termin: ' . $this->date($starts, 'd MMMM y') . '.';
        }
        $day = $this->date($starts, 'd MMMM y');
        if ($term->getIsAllDay()) {
            $end = $term->getEndsAt()?->modify('-1 day');
            if ($end !== null && $end->format('Y-m-d') !== $starts->format('Y-m-d')) {
                $day .= ' - ' . $this->date($end, 'd MMMM y');
            }
        } else {
            $day .= ' o ' . $starts->format('H:i');
        }
        if ($archived) {
            return 'Wydarzenie odbyło się ' . $day . '.';
        }
        $area = self::label($term->getPublicLocation());
        $where = implode(', ', array_filter([$area, $format]));
        return (count($terms) > 1 ? 'Najbliższy termin: ' : 'Termin: ') . $day . ($where === '' ? '.' : ' (' . $where . ').');
    }

    private function date(\DateTimeImmutable $date, string $pattern): string
    {
        return (new \IntlDateFormatter('pl_PL', 0, 0, 'Europe/Berlin', null, $pattern))->format($date) ?: $date->format('d.m.Y');
    }

    private static function postalAddress(PlaceLocation $location): ?array
    {
        $address = $location->address;
        if (empty($address['street']) || empty($address['houseNumber']) || empty($address['city']) || empty($address['countryCode'])) {
            return null;
        }
        return array_filter([
            '@type' => 'PostalAddress', 'streetAddress' => SeoText::plain($address['street'] . ' ' . $address['houseNumber']),
            'postalCode' => $address['postalCode'] ?? '', 'addressLocality' => $address['city'],
            'addressCountry' => $address['countryCode'],
        ]);
    }

    private static function editorialDescription(CatalogRecord $record): string
    {
        foreach ([$record->getSummary(), $record->getDescription()] as $text) {
            $plain = SeoText::plain($text);
            $plain = trim(preg_replace('~(?:https?://|www\.)\S+|[\w.+-]+@[\w.-]+\.[a-z]{2,}~iu', '', $plain) ?? '');
            if (mb_strlen($plain) >= 24) {
                return $plain;
            }
        }
        return '';
    }

    private static function area(CatalogRecord $record): string
    {
        if ($record instanceof Event) {
            $location = $record->getNextOccurrence()?->getPublicLocation();
            return $location === null ? '' : self::label($location);
        }
        if ($record instanceof Organization) {
            return implode(', ', array_intersect_key(PortalScope::DISTRICTS, array_flip($record->getPublicActivityDistricts())));
        }
        return $record instanceof Place ? self::label($record->getPublicLocation()) : '';
    }

    private static function label(PlaceLocation $location): string
    {
        return PortalScope::DISTRICTS[$location->district ?? ''] ?? SeoText::plain($location->address['city'] ?? '');
    }

    private static function type(CatalogRecord $record): string
    {
        return SeoText::plain(match (true) {
            $record instanceof Event => $record->getEventType()?->getTitle() ?? '',
            $record instanceof Organization => $record->getPrimaryOrganizationType()?->getTitle() ?? '',
            $record instanceof Place => $record->getPrimaryPlaceType()?->getTitle() ?? '',
            default => '',
        });
    }

    private static function publicLink(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (!in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match('/\.(?:localhost|local|internal|test|invalid|lan|home)$/iD', $host)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('~(?:^|\.)(?:zoom\.us|meet\.google\.com|teams\.microsoft\.com|webex\.com)$~iD', $host)
            || preg_match('~/(?:join|invite|login|token|meeting)(?:/|$)~i', $parts['path'] ?? '')) {
            return '';
        }
        return $url;
    }
}
