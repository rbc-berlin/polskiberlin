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

final class CatalogTca
{
    public const PREFIX = 'tx_polskiberlin_domain_model_';
    public const EVENT = self::PREFIX . 'event';
    public const EVENT_OCCURRENCE = self::PREFIX . 'eventoccurrence';
    public const EVENT_ORGANIZERS = 'tx_polskiberlin_event_organizer_mm';
    public const PLACE = self::PREFIX . 'place';
    public const ORGANIZATION = self::PREFIX . 'organization';
    public const ORGANIZATION_PLACE = self::PREFIX . 'organizationplace';
    public const PLACE_SOCIAL_LINK = self::PREFIX . 'placesociallink';
    public const ORGANIZATION_SOCIAL_LINK = self::PREFIX . 'organizationsociallink';

    public const LOCATION_ROLES = [
        'headquarters' => 'Siedziba',
        'branch' => 'Oddział',
        'operator' => 'Operator',
        'service_point' => 'Punkt usługowy',
        'activity_venue' => 'Miejsce działalności',
        'other' => 'Inna funkcja',
    ];

    public const PLATFORMS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'youtube' => 'YouTube',
        'linkedin' => 'LinkedIn',
        'tiktok' => 'TikTok',
        'mastodon' => 'Mastodon',
        'other' => 'Inna platforma',
    ];

    public const LEGAL_FORMS = [
        '' => 'Nie podano',
        'eV' => 'e.V.',
        'GmbH' => 'GmbH',
        'UG' => 'UG',
        'GbR' => 'GbR',
        'gGmbH' => 'gGmbH',
        'other' => 'Inna forma prawna',
    ];

    public const ADDRESS_VISIBILITY = [
        'hidden' => 'Ukryty adres',
        'approximate' => 'Tylko opis ogólny',
        'public' => 'Publiczny adres',
    ];

    public const GEO_PRECISION = [
        'unknown' => 'Nieznana',
        'hidden' => 'Ukryta',
        'approximate' => 'Zatwierdzona pozycja przybliżona',
        'exact' => 'Dokładna',
    ];

    /** Wspólny zestaw dla formularza wydarzenia i jego terminów IRRE. */
    public static function eventLocation(bool $term): array
    {
        $mode = self::select('Rodzaj lokalizacji', $term ? EventValidation::TERM_MODES : EventValidation::MODES,
            $term ? 'inherit' : 'catalog');
        $catalog = self::foreign($term ? 'Inne miejsce tego terminu' : 'Miejsce domyślne', self::PLACE);
        $fields = [
            'location_mode' => $mode,
            ($term ? 'place_override' : 'default_place') => $catalog,
        ];
        if (!$term) {
            $fields['location_note'] = self::text('Dojście do miejsca domyślnego', 'Opis wejścia lub dojazdu, bez prywatnego adresu.');
        }
        $coordinate = ['type' => 'input', 'max' => 12, 'nullable' => true, 'default' => null];
        $custom = [
            'address_visibility' => self::select('Widoczność adresu', self::ADDRESS_VISIBILITY, 'hidden',
                'Tylko publiczny adres pozwala pokazać nazwę, ulicę i wskazówki. Ukryty adres wyłącza też pinezkę.'),
            'location_name' => self::input('Nazwa obiektu (opcjonalnie)'),
            'street' => self::input('Ulica'),
            'house_number' => self::input('Numer budynku', 32),
            'postal_code' => self::input('Kod pocztowy', 32),
            'city' => self::input('Miasto', 255, 'Berlin'),
            'country_code' => self::column('Kraj', ['type' => 'country', 'default' => 'DE']),
            'district' => self::select('Dzielnica Berlina', ['' => 'Nie przypisano'] + PortalScope::DISTRICTS),
            'access_note' => self::text('Miejsce spotkania lub dojście', 'Np. przy bramie parku od strony jeziora.'),
            'geo_precision' => self::select('Dokładność pinezki', self::GEO_PRECISION, 'unknown',
                'Wybierz dokładną lub zatwierdzoną przybliżoną pozycję, aby opublikować punkt.'),
            'latitude' => self::column('Szerokość geograficzna', $coordinate, 'WGS84 od -90 do 90.'),
            'longitude' => self::column('Długość geograficzna', ['renderType' => 'polskiberlinPlacePoint'] + $coordinate,
                'WGS84 od -180 do 180. Użyj kropki i maksymalnie 7 miejsc po niej, dla punktu przybliżonego 2.'),
        ];
        return $fields + $custom;
    }

    public static function parent(string $kind, array $fields, string $showitem): array
    {
        [$label, $title, $icon] = match ($kind) {
            'event' => ['Wydarzenie', 'title', 'actions-calendar'],
            'place' => ['Miejsce', 'name', 'actions-map-marker'],
            default => ['Organizacja', 'name', 'actions-users'],
        };
        $classification = $kind === 'event'
            ? ['event_type' => self::category('Typ wydarzenia', 'event_types', 1, true)]
            : [
                'primary_' . $kind . '_type' => self::category('Typ główny', $kind . '_types', 1, true),
                'additional_' . $kind . '_types' => self::category('Typy dodatkowe', $kind . '_types', 3),
            ];
        return [
            'ctrl' => self::ctrl($label, $title, $icon) + [
                'delete' => 'deleted',
                'enablecolumns' => ['disabled' => 'hidden', 'starttime' => 'starttime', 'endtime' => 'endtime'],
                'searchFields' => $title . ',summary,description,search_aliases',
                'languageField' => 'sys_language_uid',
                'transOrigPointerField' => 'l10n_parent',
                'transOrigDiffSourceField' => 'l10n_diffsource',
                'translationSource' => 'l10n_source',
            ],
            'columns' => $fields + $classification + [
                $title => self::input($kind === 'event' ? 'Tytuł wydarzenia' : 'Nazwa publiczna', 200),
                'summary' => self::text('Krótki opis'),
                'description' => self::column('Opis', [
                    'type' => 'text', 'enableRichtext' => true, 'richtextConfiguration' => 'polskiberlin',
                ]),
                'slug' => self::column('Identyfikator adresu URL', [
                    'type' => 'slug',
                    'generatorOptions' => ['fields' => [$title], 'prefixParentPageSlug' => false],
                    'fallbackCharacter' => '-',
                    'eval' => 'uniqueInSite',
                    'default' => '',
                ], 'Zmianę opublikowanego identyfikatora wprowadzaj razem z przekierowaniem.'),
                'topic_categories' => self::category('Tematy', 'topics', $kind === 'event' ? 5 : 10),
                'audience_categories' => self::category('Odbiorcy', 'audiences', 15),
                'main_image' => self::image('Zdjęcie główne', 1),
                'gallery' => self::image('Galeria'),
                'search_aliases' => self::text('Synonimy wyszukiwania (redakcyjne)'),
                'is_featured' => self::check('Wyróżniony wpis'),
                'origin_kind' => self::column('Źródło wpisu', [
                    'type' => 'select', 'renderType' => 'selectSingle',
                    'items' => self::items(['backend' => 'Redakcja TYPO3', 'frontend' => 'Zatwierdzone zgłoszenie']),
                    'default' => 'backend', 'readOnly' => true,
                ]),
                'last_verified_at' => self::column('Data ostatniej weryfikacji', [
                    'type' => 'datetime', 'renderType' => 'polskiberlinEventDatetime', 'nullable' => true, 'default' => null,
                ], 'Czas lokalny w Berlinie.'),
                'starttime' => ['exclude' => true] + self::column('Początek publikacji', [
                    'type' => 'datetime', 'renderType' => 'polskiberlinEventDatetime', 'default' => 0,
                ], 'Czas lokalny w Berlinie.'),
                'endtime' => ['exclude' => true] + self::column('Koniec publikacji', [
                    'type' => 'datetime', 'renderType' => 'polskiberlinEventDatetime', 'default' => 0,
                    'range' => ['upper' => 4291747200],
                ], 'Czas lokalny w Berlinie.'),
                'hidden' => self::check('Ukryty wpis', true),
            ] + ($kind === 'event' ? [] : self::contact()),
            'types' => ['0' => ['showitem' => '--div--;Dane podstawowe,' . $showitem
                . ',--div--;Media,main_image,gallery'
                . ',--div--;Redakcja,search_aliases,is_featured,origin_kind,last_verified_at'
                . ',--div--;Widoczność,hidden,starttime,endtime'
                . ',--div--;Język,sys_language_uid,l10n_parent']],
        ];
    }

    public static function child(string $label, string $titleField, string $owner, array $fields): array
    {
        return [
            'ctrl' => self::ctrl($label, $titleField, 'actions-link') + ['hideTable' => true],
            'columns' => $fields + [$owner => self::foreign('Właściciel relacji', self::PREFIX . $owner)],
            'types' => ['0' => ['showitem' => implode(',', array_keys($fields))]],
        ];
    }

    public static function social(string $owner): array
    {
        return self::child('Link społecznościowy', 'platform', $owner, [
            'platform' => self::select('Platforma', self::PLATFORMS, 'other'),
            'url' => self::externalUrl('Publiczny adres profilu'),
            'label' => self::input('Etykieta linku'),
        ]);
    }

    public static function input(string $label, int $length = 255, string $default = '', string $help = ''): array
    {
        return self::column($label, ['type' => 'input', 'max' => $length, 'eval' => 'trim', 'default' => $default], $help);
    }

    public static function text(string $label, string $help = ''): array
    {
        return self::column($label, ['type' => 'text', 'rows' => 4], $help);
    }

    public static function externalUrl(string $label): array
    {
        return self::column($label, [
            'type' => 'link', 'allowedTypes' => ['url'], 'appearance' => ['allowedOptions' => []],
        ], 'Pełny adres zaczynający się od https:// lub http://.');
    }

    public static function check(string $label, bool $default = false): array
    {
        return self::column($label, ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => (int)$default]);
    }

    public static function select(string $label, array $values, string $default = '', string $help = ''): array
    {
        return self::column($label, [
            'type' => 'select', 'renderType' => 'selectSingle', 'items' => self::items($values), 'default' => $default,
        ], $help);
    }

    public static function foreign(string $label, string $table): array
    {
        return self::column($label, [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [['label' => 'Wybierz rekord', 'value' => 0]],
            'foreign_table' => $table,
            'foreign_table_where' => ' ORDER BY ' . $table . ($table === self::EVENT ? '.title' : '.name'),
            'default' => 0,
        ]);
    }

    public static function inline(string $label, string $table, string $owner): array
    {
        return self::column($label, [
            'type' => 'inline',
            'foreign_table' => $table,
            'foreign_field' => $owner,
            'foreign_sortby' => 'sorting',
            'appearance' => [
                'useSortable' => true, 'collapseAll' => true, 'expandSingle' => true,
                'enabledControls' => ['hide' => false, 'localize' => false],
            ],
            'behaviour' => ['allowLanguageSynchronization' => false],
        ]);
    }

    public static function column(string $label, array $config, string $help = ''): array
    {
        $column = ['label' => $label, 'config' => $config];
        if ($help !== '') {
            $column['description'] = $help;
        }
        return $column;
    }

    private static function ctrl(string $title, string $label, string $icon): array
    {
        return [
            'title' => $title, 'label' => $label, 'iconIdentifier' => $icon,
            'tstamp' => 'tstamp', 'crdate' => 'crdate', 'sortby' => 'sorting',
        ];
    }

    public static function pageTopics(): array
    {
        return self::category('Tematy polski.berlin', 'topics', 999);
    }

    private static function category(string $label, string $branch, int $limit, bool $single = false): array
    {
        return self::column($label, [
            'type' => 'category',
            'relationship' => $single ? 'oneToOne' : 'manyToMany',
            'maxitems' => $limit,
            'foreign_table_where' => " AND {#sys_category}.{#hidden}=0 AND {#sys_category}.{#sys_language_uid}=0"
                . " AND {#sys_category}.{#tx_polskiberlin_key} LIKE '" . $branch . ".%'",
            'treeConfig' => [
                'parentField' => 'parent',
                'dataProvider' => TaxonomyTreeProvider::class,
                'appearance' => ['nonSelectableLevels' => '0', 'expandAll' => false, 'showHeader' => true],
            ],
            'polskiberlinBranch' => $branch,
        ]);
    }

    private static function image(string $label, ?int $limit = null): array
    {
        $config = [
            'type' => 'file',
            'allowed' => 'common-image-types',
            'overrideChildTca' => [
                'columns' => [
                    'description' => [
                        'label' => 'Podpis i prawa do zdjęcia',
                        'description' => 'Podaj autora lub źródło oraz licencję albo zakres zgody na publikację.',
                    ],
                ],
            ],
        ];
        if ($limit !== null) {
            $config['maxitems'] = $limit;
        }

        return self::column($label, $config, 'Podaj tekst alternatywny i prawa do zdjęcia w metadanych powiązanego pliku.');
    }

    private static function contact(): array
    {
        return [
            'website_url' => self::externalUrl('Publiczna strona internetowa'),
            'public_email' => self::column('Publiczny e-mail', ['type' => 'email']),
            'public_phone' => self::input('Publiczny telefon', 60),
        ];
    }

    public static function items(array $values): array
    {
        $items = [];
        foreach ($values as $value => $label) {
            $items[] = ['label' => $label, 'value' => $value];
        }
        return $items;
    }
}
