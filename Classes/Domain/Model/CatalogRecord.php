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

namespace Rbc\Polskiberlin\Domain\Model;

use TYPO3\CMS\Extbase\Domain\Model\Category;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

abstract class CatalogRecord extends AbstractEntity
{
    protected string $name = '';

    protected string $slug = '';

    protected string $summary = '';

    protected string $description = '';

    protected ?FileReference $mainImage = null;

    /** @var ObjectStorage<FileReference> */
    protected ObjectStorage $gallery;

    /** @var ObjectStorage<Category> */
    protected ObjectStorage $topicCategories;

    /** @var ObjectStorage<Category> */
    protected ObjectStorage $audienceCategories;

    protected string $searchAliases = '';

    protected bool $isFeatured = false;

    protected string $originKind = 'backend';

    protected ?\DateTime $lastVerifiedAt = null;

    protected bool $hidden = true;

    protected int $starttime = 0;

    protected int $endtime = 0;

    public function __construct()
    {
        $this->initializeObject();
    }

    public function initializeObject(): void
    {
        $this->gallery ??= new ObjectStorage();
        $this->topicCategories ??= new ObjectStorage();
        $this->audienceCategories ??= new ObjectStorage();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getSearchAliases(): string
    {
        return $this->searchAliases;
    }

    public function getMainImage(): ?FileReference
    {
        return $this->mainImage;
    }

    /** @return ObjectStorage<FileReference> */
    public function getGallery(): ObjectStorage
    {
        return $this->gallery;
    }

    /** @return ObjectStorage<Category> */
    public function getTopicCategories(): ObjectStorage
    {
        return $this->topicCategories;
    }

    /** @return ObjectStorage<Category> */
    public function getAudienceCategories(): ObjectStorage
    {
        return $this->audienceCategories;
    }

    public function getIsFeatured(): bool
    {
        return $this->isFeatured;
    }

    public function getLastVerifiedAt(): ?\DateTime
    {
        return $this->lastVerifiedAt;
    }

    public function isPublicAt(?int $timestamp = null): bool
    {
        $timestamp ??= time();

        return !$this->hidden && $this->starttime <= $timestamp
            && ($this->endtime === 0 || $this->endtime > $timestamp);
    }
}
