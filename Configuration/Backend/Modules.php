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

use Rbc\Polskiberlin\Controller\TaxonomyController;
use Rbc\Polskiberlin\Controller\SearchIndexController;

return [
    'polskiberlin_submissions' => [
        'parent' => 'content', 'access' => 'user', 'path' => '/module/content/polski-berlin-zgloszenia',
        'iconIdentifier' => 'actions-document', 'labels' => 'LLL:EXT:polskiberlin/Resources/Private/Language/submissions.xlf',
        'routes' => [
            '_default' => ['target' => \Rbc\Polskiberlin\Controller\SubmissionController::class . '::overview', 'methods' => ['GET']],
            'change' => ['target' => \Rbc\Polskiberlin\Controller\SubmissionController::class . '::overview', 'methods' => ['POST']],
            'photo' => ['target' => \Rbc\Polskiberlin\Controller\SubmissionController::class . '::photo', 'methods' => ['GET']],
        ],
    ],
    'polskiberlin_searchindex' => [
        'parent' => 'site',
        'access' => 'admin',
        'path' => '/module/site/polskiberlin-search',
        'iconIdentifier' => 'actions-search',
        'labels' => 'LLL:EXT:polskiberlin/Resources/Private/Language/search_module.xlf',
        'routes' => [
            '_default' => [
                'target' => SearchIndexController::class . '::overview',
                'methods' => ['GET'],
            ],
            'apply' => [
                'target' => SearchIndexController::class . '::apply',
                'methods' => ['POST'],
            ],
        ],
    ],
    'polskiberlin_taxonomy' => [
        'parent' => 'site',
        'access' => 'admin',
        'path' => '/module/site/polskiberlin-taxonomy',
        'iconIdentifier' => 'mimetypes-x-sys_category',
        'labels' => 'LLL:EXT:polskiberlin/Resources/Private/Language/taxonomy_module.xlf',
        'routes' => [
            '_default' => [
                'target' => TaxonomyController::class . '::previewAction',
                'methods' => ['GET'],
            ],
            'apply' => [
                'target' => TaxonomyController::class . '::applyAction',
                'methods' => ['POST'],
            ],
        ],
    ],
];
