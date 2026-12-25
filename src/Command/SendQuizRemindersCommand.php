<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\EnrollmentStatus;
use App\Repository\QuizAttemptRepository;
use App\Repository\QuizRepository;
use App\Service\NotificationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:notifications:remind',
    description: 'Envoie un rappel aux étudiants inscrits pour les quiz fermant dans moins de 24 h.',
)]
class SendQuizRemindersCommand extends Command
{
    public function __construct(
        private readonly QuizRepository $quizRepository,
        private readonly QuizAttemptRepository $attemptRepository,
        private readonly NotificationService $notificationService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $quizzes = $this->quizRepository->findClosingWithinHours(24);
        $sent = 0;

        foreach ($quizzes as $quiz) {
            $course = $quiz->getCourse();
            if ($course === null) {
                continue;
            }
            foreach ($course->getEnrollments() as $enrollment) {
                if ($enrollment->getStatus() !== EnrollmentStatus::APPROVED) {
                    continue;
                }
                $student = $enrollment->getStudent();
                if ($student === null) {
                    continue;
                }
                if ($this->attemptRepository->countAttemptsForStudentAndQuiz($student, $quiz) > 0) {
                    continue;
                }
                $this->notificationService->notify(
                    $student,
                    'quiz',
                    sprintf('Rappel : le quiz « %s » ferme le %s.', $quiz->getTitle(), $quiz->getClosesAt()->format('d/m à H:i')),
                    '/student/courses/' . $course->getId(),
                );
                $sent++;
            }
        }

        $io->success(sprintf('%d rappel(s) envoyé(s).', $sent));

        return Command::SUCCESS;
    }
}
