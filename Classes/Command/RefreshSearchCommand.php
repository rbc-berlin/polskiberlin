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

namespace Rbc\Polskiberlin\Command;

use Rbc\Polskiberlin\Search\PortalIndexer;
use Rbc\Polskiberlin\Search\IndexJournal;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'polskiberlin:search:refresh', description: 'Aktualizuje indeks wyszukiwarki wyłącznie dla polski.berlin.')]
final class RefreshSearchCommand extends Command
{
    public function __construct(private readonly PortalIndexer $indexer, private readonly IndexJournal $journal)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('pending', null, InputOption::VALUE_NONE, 'Ponawia zaległe aktualizacje przyrostowe.');
        $this->addOption('status', null, InputOption::VALUE_NONE, 'Pokazuje liczbę i wiek zaległych partii.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $start = microtime(true);
        $result = $input->getOption('status') ? $this->journal->status()
            : ($input->getOption('pending') ? $this->journal->retry() : $this->indexer->refresh());
        $output->writeln(json_encode($result + ['ms' => (int)round((microtime(true) - $start) * 1000)], JSON_THROW_ON_ERROR));

        return Command::SUCCESS;
    }
}

