<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\RiskScoreCalculator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:risk:compute',
    description: 'Calcule le score de risque de décrochage pour toutes les inscriptions validées.',
)]
class ComputeRiskScoresCommand extends Command
{
    public function __construct(private readonly RiskScoreCalculator $riskScoreCalculator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $stats = $this->riskScoreCalculator->computeAllApproved();

        $io->success(sprintf(
            'Calcul terminé : %d inscriptions traitées (%d vert, %d orange, %d rouge).',
            $stats['total'],
            $stats['green'],
            $stats['orange'],
            $stats['red'],
        ));

        return Command::SUCCESS;
    }
}
