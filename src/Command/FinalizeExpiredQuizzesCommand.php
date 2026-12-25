<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\QuizAttemptManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:quiz:finalize-expired',
    description: 'Finalise automatiquement les tentatives de quiz expirées (échéance + 30 s).',
)]
class FinalizeExpiredQuizzesCommand extends Command
{
    public function __construct(private readonly QuizAttemptManager $attemptManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = $this->attemptManager->finalizeExpiredAttempts();

        $io->success(sprintf('%d tentative(s) expirée(s) finalisée(s).', $count));

        return Command::SUCCESS;
    }
}
