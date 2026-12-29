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

use Rbc\Polskiberlin\Submission\Retention;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'polskiberlin:submissions:retention', description: 'Czyści prywatne dane zamkniętych zgłoszeń polski.berlin.')]
final class RetentionCommand extends Command
{
    public function __construct(private readonly Retention $retention, private readonly \Rbc\Polskiberlin\Account\AccountScope $accounts) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->retention->run();
        $db = $this->accounts->db();
        $result['wygasłeTokeny'] = $db->executeStatement(
            'DELETE FROM tx_polskiberlin_accounttoken WHERE expires <= ? AND fe_user IN (SELECT uid FROM fe_users WHERE pid=? AND tx_polskiberlin_email IS NOT NULL)',
            [time(), $this->accounts->pid()]
        );
        $output->writeln(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return Command::SUCCESS;
    }
}
