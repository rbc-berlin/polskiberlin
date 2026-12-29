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

use Psr\Http\Message\ServerRequestInterface;
use Rbc\Polskiberlin\Domain\Model\CatalogRecord;
use Rbc\Polskiberlin\Domain\Model\Organization;
use Rbc\Polskiberlin\Frontend\PortalPages;
use Rbc\Polskiberlin\Frontend\RecordTitleProvider;
use TYPO3\CMS\Core\MetaTag\MetaTagManagerRegistry;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Service\ImageService;

final readonly class SeoMarkup
{
    public const SITE_NAME = 'polski.berlin';

    public function __construct(
        private MetaTagManagerRegistry $meta,
        private PageRenderer $renderer,
        private RecordTitleProvider $titles,
        private PortalPages $pages,
        private CatalogMetadata $catalog,
        private FileRepository $files,
        private ImageService $images,
    ) {}

    public function page(ServerRequestInterface $request, Site $site, array $page, array $districts): void
    {
        $state = $request->getAttribute(SeoState::ATTRIBUTE);
        if (!$state instanceof SeoState) {
            return;
        }
        $this->tag('robots', $state->robots());
        $slug = (string)$page['slug'];
        $base = $this->pages->url($site, '/', [], true);
        $url = $state->canonical ?: $this->pageUri($site, (int)$page['uid']);
        if (($page['og_title'] ?? '') !== '') {
            $this->social($url);
        }
        if (!$state->index || SeoPolicy::kindFor($slug, 'list') !== null) {
            return;
        }
        $name = trim((string)($page['subtitle'] ?? '')) ?: $page['title'];
        $node = match ($slug) {
            '/kontakt' => 'ContactPage',
            '/o-nas' => 'AboutPage',
            '/dzielnica', '/kalendarz' => 'CollectionPage',
            default => str_starts_with($slug, '/dzielnica/') ? 'CollectionPage' : 'WebPage',
        };
        $graph = [['@type' => $node, '@id' => $url . '#strona', 'url' => $url, 'name' => $name, 'inLanguage' => 'pl-PL']];
        if ($slug === '/') {
            $graph[] = ['@type' => 'WebSite', '@id' => $base . '#witryna', 'url' => $base, 'name' => self::SITE_NAME, 'inLanguage' => 'pl-PL'];
            $graph[0]['isPartOf'] = ['@id' => $base . '#witryna'];
        } elseif ($slug === '/dzielnica') {
            $list = [];
            foreach ($districts as $district) {
                $list[] = ['name' => $district['name'], 'url' => $this->pageUri($site, $district['uid'])];
            }
            $graph[] = $this->itemList($list);
        } elseif (str_starts_with($slug, '/dzielnica/')) {
            $graph[] = $this->breadcrumbs($base, 'Dzielnice', $this->pages->url($site, '/dzielnica', [], true), $name, $url);
        }
        $this->jsonLd($graph);
    }

    public function listing(ServerRequestInterface $request, array $page, array $cards): void
    {
        $state = $request->getAttribute(SeoState::ATTRIBUTE);
        if (!$state instanceof SeoState) {
            return;
        }
        if ($state->pageNumber > 1 && !array_filter($cards, static fn(array $card): bool => CatalogMetadata::isIndexable($card['record']))) {
            $state->exclude();
        }
        $this->tag('robots', $state->robots());
        if (!$state->index) {
            return;
        }
        $title = (string)($page['seo_title'] ?? $page['title']);
        $description = (string)($page['description'] ?? '');
        if ($state->pageNumber > 1) {
            $suffix = ' - strona ' . $state->pageNumber;
            $stem = str_ends_with($title, ' - ' . self::SITE_NAME)
                ? substr($title, 0, -strlen(' - ' . self::SITE_NAME)) : $title;
            $this->titles->setTitle($stem . $suffix . ' - ' . self::SITE_NAME);
            $this->tag('description', 'Strona ' . $state->pageNumber . '. ' . SeoText::short($description, 145));
            $this->tag('og:title', (string)($page['og_title'] ?? $stem) . $suffix);
            $this->tag('twitter:title', SeoText::short((string)($page['twitter_title'] ?? $stem) . $suffix, 70));
        }
        $site = $request->getAttribute('site');
        $list = [];
        foreach ($cards as $card) {
            $record = $card['record'];
            if (CatalogMetadata::isIndexable($record)) {
                $kind = SeoPolicy::kindFor($page['slug'], 'list');
                $list[] = ['name' => SeoText::plain($record->getName()), 'url' => $this->pages->detail($site, $kind, $record->getUid(), true)];
            }
        }
        $graph = [['@type' => 'CollectionPage', 'url' => $state->canonical, 'name' => $page['subtitle'] ?: $page['title'], 'inLanguage' => 'pl-PL']];
        if ($list !== []) {
            $graph[] = $this->itemList($list, 9 * ($state->pageNumber - 1));
        }
        $this->jsonLd($graph);
    }

    public function detail(ServerRequestInterface $request, Site $site, string $kind, CatalogRecord $record, string $canonical): void
    {
        $state = $request->getAttribute(SeoState::ATTRIBUTE);
        if (!$state instanceof SeoState) {
            return;
        }
        $state->index = CatalogMetadata::isIndexable($record);
        $state->canonical = $state->index ? $canonical : '';
        $this->tag('robots', $state->robots());
        $copy = $this->catalog->metadata($record);
        $title = $copy['title'];
        if (!str_contains(mb_strtolower($title), self::SITE_NAME)) {
            $title .= ' - ' . self::SITE_NAME;
        }
        $this->titles->setTitle($title);
        $this->tag('description', $copy['description']);
        $this->tag('og:title', $copy['title']);
        $this->tag('og:description', $copy['description']);
        $this->tag('twitter:title', SeoText::short($copy['title'], 70));
        $this->tag('twitter:description', $copy['description']);
        $this->social($canonical);

        $image = $this->socialImage($record->getMainImage()?->getOriginalResource(), $copy['name']);
        if ($image === []) {
            $defaults = $this->files->findByRelation('pages', 'og_image', $site->getRootPageId());
            $image = $this->socialImage($defaults[0] ?? null, 'Logo polski.berlin i mapa Berlina');
        }
        if ($image !== []) {
            $this->tag('og:image', $image['url'], [
                'width' => $image['width'], 'height' => $image['height'], 'alt' => $image['alt'],
            ]);
            $this->tag('twitter:image', $image['url'], ['alt' => $image['alt']]);
        }
        $this->tag('twitter:card', $image === [] ? 'summary' : 'summary_large_image');

        if (!$state->index) {
            return;
        }
        $entity = $this->catalog->entity($record, $site, $canonical, $copy['description'], $image['url'] ?? '');
        $node = ['@type' => $entity !== null && $record instanceof Organization ? 'ProfilePage' : 'WebPage',
            '@id' => $canonical . '#strona', 'url' => $canonical, 'name' => $copy['name'], 'inLanguage' => 'pl-PL'];
        $section = PortalPages::SECTIONS[$kind];
        $graph = [$node, $this->breadcrumbs($this->pages->url($site, '/', [], true), $section['title'],
            $this->pages->url($site, $section['list'], [], true), $copy['name'], $canonical)];
        if ($entity !== null) {
            $graph[0]['mainEntity'] = ['@id' => $entity['@id']];
            $graph[] = $entity;
        }
        $this->jsonLd($graph);
    }

    private function socialImage(?FileReference $reference, string $alt): array
    {
        if ($reference === null) {
            return [];
        }
        $file = $reference->getOriginalFile();
        if (!$file->getStorage()->isPublic() || !$file->getStorage()->isOnline() || $file->isMissing()
            || !in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return [];
        }
        try {
            $processed = $file;
            if ((int)$file->getProperty('width') !== 1200 || (int)$file->getProperty('height') !== 630) {
                $processed = $this->images->applyProcessingInstructions($file, ['width' => '1200c', 'height' => '630c']);
            }
            $url = $this->images->getImageUri($processed, true);
            return $url === '' ? [] : ['url' => $url, 'width' => (int)$processed->getProperty('width'),
                'height' => (int)$processed->getProperty('height'), 'alt' => SeoText::plain((string)$reference->getAlternative()) ?: $alt];
        } catch (\Exception) {
            return [];
        }
    }

    private function pageUri(Site $site, int $uid): string
    {
        return (string)$site->getRouter()->generateUri($uid, [], '', \TYPO3\CMS\Core\Routing\RouterInterface::ABSOLUTE_URL);
    }

    private function social(string $url): void
    {
        $this->tag('og:url', $url);
        $this->tag('og:type', 'website');
        $this->tag('og:site_name', self::SITE_NAME);
        $this->tag('og:locale', 'pl_PL');
    }

    private function tag(string $property, string $value, array $attributes = []): void
    {
        if ($value !== '') {
            $this->meta->getManagerForProperty($property)->addProperty($property, $value, $attributes, true);
        }
    }

    private function breadcrumbs(string $home, string $section, string $sectionUrl, string $name, string $url): array
    {
        return ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Strona główna', 'item' => $home],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $section, 'item' => $sectionUrl],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $name, 'item' => $url],
        ]];
    }

    private function itemList(array $entries, int $offset = 0): array
    {
        $items = [];
        foreach ($entries as $entry) {
            $items[] = ['@type' => 'ListItem', 'position' => ++$offset] + $entry;
        }
        return ['@type' => 'ItemList', 'itemListElement' => $items];
    }

    private function jsonLd(array $graph): void
    {
        $json = json_encode(['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->renderer->addHeaderData('<script type="application/ld+json">' . $json . '</script>');
    }
}
