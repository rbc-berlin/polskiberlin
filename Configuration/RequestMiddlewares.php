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

use Rbc\Polskiberlin\Frontend\CatalogQueryMiddleware;

return [
    'frontend' => [
        'polskiberlin/robots' => [
            'target' => \Rbc\Polskiberlin\Seo\RobotsMiddleware::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
        'polskiberlin/seo' => [
            'target' => \Rbc\Polskiberlin\Seo\SeoMiddleware::class,
            'after' => ['typo3/cms-frontend/page-resolver'],
            'before' => ['polskiberlin/catalog-query'],
        ],
        'polskiberlin/account-session' => [
            'target' => \Rbc\Polskiberlin\Account\SessionMiddleware::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['typo3/cms-frontend/authentication'],
        ],
        'polskiberlin/catalog-query' => [
            'target' => CatalogQueryMiddleware::class,
            'after' => ['typo3/cms-frontend/page-resolver'],
            'before' => ['typo3/cms-frontend/page-argument-validator'],
        ],
    ],
];
