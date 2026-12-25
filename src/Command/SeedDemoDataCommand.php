<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Answer;
use App\Entity\AttemptAnswer;
use App\Entity\Category;
use App\Entity\Chapter;
use App\Entity\Competency;
use App\Entity\Course;
use App\Entity\Enrollment;
use App\Entity\Notification;
use App\Entity\Question;
use App\Entity\Quiz;
use App\Entity\QuizAttempt;
use App\Entity\QuizRule;
use App\Entity\Resource;
use App\Entity\ResourceView;
use App\Entity\User;
use App\Enum\AttemptStatus;
use App\Enum\CourseStatus;
use App\Enum\EnrollmentStatus;
use App\Enum\QuestionDifficulty;
use App\Enum\QuestionType;
use App\Enum\ResourceType;
use App\Service\AccessCodeGenerator;
use App\Service\MasteryCalculator;
use App\Service\RiskScoreCalculator;
use App\Service\SlugGenerator;
use App\Service\Storage\FileStorage;
use App\Service\Storage\FileStorageInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:demo:seed',
    description: 'Charge le jeu de démonstration ClassPulse (1 admin, 3 enseignants, 40 étudiants, 4 cours, 3 zones de risque).',
)]
class SeedDemoDataCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly SlugGenerator $slugGenerator,
        private readonly AccessCodeGenerator $accessCodeGenerator,
        private readonly MasteryCalculator $masteryCalculator,
        private readonly RiskScoreCalculator $riskScoreCalculator,
        private readonly FileStorage $fileStorage,
        private readonly FileStorageInterface $storageAdapter,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Réinitialise et recharge même si des données existent.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $existingUsers = (int) $this->em->createQuery('SELECT COUNT(u.id) FROM App\Entity\User u')->getSingleScalarResult();

        if ($existingUsers > 0 && !$input->getOption('force')) {
            $io->note('La base contient déjà des utilisateurs. Utilisez --force pour recharger.');

            return Command::SUCCESS;
        }

        if ($existingUsers > 0 && $input->getOption('force')) {
            $this->truncateAll();
        }

        $now = new \DateTimeImmutable();

        // 1. Admin
        $admin = $this->createUser('admin@classpulse.emsi.ma', 'Nadia', 'Bennani', ['ROLE_ADMIN', 'ROLE_TEACHER'], 'Admin123!', $now->modify('-1 hour'));

        // 2. 3 Teachers
        $teachers = [
            $this->createUser('aya.rochdi@classpulse.emsi.ma', 'Aya', 'Rochdi', ['ROLE_TEACHER'], 'Prof123!', $now->modify('-2 hours')),
            $this->createUser('taha.eladlaoui@classpulse.emsi.ma', 'Taha', 'El Adlaoui', ['ROLE_TEACHER'], 'Prof123!', $now->modify('-3 hours')),
            $this->createUser('douaa.aitbachtou@classpulse.emsi.ma', 'Douaa', 'Ait Bachtou', ['ROLE_TEACHER'], 'Prof123!', $now->modify('-30 minutes')),
        ];

        // 3. 40 Students
        $firstNames = [
            'Youssef', 'Salma', 'Omar', 'Hiba', 'Amine', 'Lina', 'Mehdi', 'Ines', 'Hamza', 'Sara',
            'Adam', 'Rania', 'Ziad', 'Kenza', 'Ilyas', 'Nour', 'Anas', 'Chaimae', 'Walid', 'Meryem',
            'Soufiane', 'Imane', 'Karim', 'Yasmine', 'Bilal', 'Houda', 'Reda', 'Dina', 'Ayoub', 'Malak',
            'Rachid', 'Fatima', 'Saad', 'Zineb', 'Tarik', 'Nisrine', 'Othmane', 'Safae', 'Ismail', 'Ghita',
        ];
        $lastNames = [
            'Alami', 'Berrada', 'Chraibi', 'Daoudi', 'El Fassi', 'Filali', 'Gharbi', 'Hassani', 'Idrissi', 'Jabri',
            'Kettani', 'Lahlou', 'Mansouri', 'Naciri', 'Ouali', 'Qadiri', 'Rami', 'Sefrioui', 'Tazi', 'Zahidi',
            'Benali', 'Amrani', 'Bakkali', 'Cherkaoui', 'Drissi', 'El Amrani', 'Fassi', 'Guennoun', 'Haddad', 'Jilali',
            'Karimi', 'Lamrani', 'Mekouar', 'Naji', 'Ouazzani', 'Rahmani', 'Skalli', 'Toumi', 'Zouhair', 'Benjelloun',
        ];

        $students = [];
        for ($i = 0; $i < 40; $i++) {
            $num = $i + 1;
            // Spread lastActivityAt across green (<3j), orange (4-9j), red (11-20j) profiles
            $daysAgo = match (true) {
                $i < 18 => ($i % 3),
                $i < 30 => 4 + ($i % 6),
                default => 12 + ($i % 9),
            };
            $students[] = $this->createUser(
                sprintf('etudiant%d@emsi.ma', $num),
                $firstNames[$i],
                $lastNames[$i],
                ['ROLE_STUDENT'],
                'Etudiant123!',
                $now->modify(sprintf('-%d days', $daysAgo)),
            );
        }

        // 4. Categories
        $catDev = $this->createCategory('Développement Web');
        $catAlgo = $this->createCategory('Algorithmique & C++');
        $catData = $this->createCategory('Bases de Données');
        $catSec = $this->createCategory('Réseaux & Sécurité');

        // 5. 4 Courses
        $coursesSpec = [
            [
                'title' => 'Programmation C++ avancée',
                'teacher' => $teachers[0],
                'category' => $catAlgo,
                'level' => '3IIR',
                'code' => 'CPP3-2026',
                'description' => 'Maîtrisez les pointeurs, la gestion mémoire, la programmation orientée objet et la STL en C++ moderne.',
                'chapters' => ['Bases & Mémoire', 'Programmation Orientée Objet', 'STL & Conteneurs'],
                'competencies' => ['Pointeurs', 'Boucles & Conditions', 'Classes & Objets', 'Héritage', 'Polymorphisme', 'Conteneurs STL'],
            ],
            [
                'title' => 'Développement Web PHP & Symfony 7',
                'teacher' => $teachers[1],
                'category' => $catDev,
                'level' => '3IIR',
                'code' => 'SYMF-7401',
                'description' => 'Architecture MVC, Doctrine ORM, sécurité (Voters, CSRF), Twig, Stimulus et tests automatisés sous Symfony 7.4 LTS.',
                'chapters' => ['Socle MVC & Routing', 'Doctrine ORM & Relations', 'Sécurité & Services'],
                'competencies' => ['Contrôleurs & Routes', 'Twig & Templates', 'Doctrine ORM', 'Formulaires & Validation', 'Sécurité & Voters', 'Tests PHPUnit'],
            ],
            [
                'title' => 'Bases de Données Relationnelles & SQL',
                'teacher' => $teachers[2],
                'category' => $catData,
                'level' => '3IIR',
                'code' => 'SQL8-3021',
                'description' => 'Modélisation Merise/UML, normalisation, requêtes SQL complexes, indexation, transactions et optimisation.',
                'chapters' => ['Modélisation & Normalisation', 'SQL Avancé', 'Index & Transactions'],
                'competencies' => ['Modèle E/A', 'Formes Normales', 'Jointures SQL', 'Agrégations', 'Indexation', 'Transactions ACID'],
            ],
            [
                'title' => 'Architecture Réseaux & Sécurité Web',
                'teacher' => $teachers[2],
                'category' => $catSec,
                'level' => '3IIR',
                'code' => 'SECW-4099',
                'description' => 'Protocoles HTTP/TLS, OWASP Top 10, authentification JWT, protection XSS/CSRF et bonnes pratiques DevSecOps.',
                'chapters' => ['Protocoles & TLS', 'Vulnérabilités OWASP', 'Authentification & JWT'],
                'competencies' => ['HTTP & TLS', 'Protection XSS', 'Protection CSRF', 'Injections SQL', 'JWT & WebSocket', 'Stockage sécurisé'],
            ],
        ];

        $this->em->flush();

        $allCourses = [];
        $allCourseCompetencies = [];
        $allCourseResources = [];
        $allCourseQuizzes = [];

        foreach ($coursesSpec as $spec) {
            $course = new Course();
            $course
                ->setTitle($spec['title'])
                ->setSlug($this->slugGenerator->slugify($spec['title'], true))
                ->setDescription($spec['description'])
                ->setLevel($spec['level'])
                ->setStatus(CourseStatus::PUBLISHED)
                ->setAccessCode($spec['code'])
                ->setTeacher($spec['teacher'])
                ->setCategory($spec['category']);
            $this->em->persist($course);
            $this->em->flush();

            $chapters = [];
            foreach ($spec['chapters'] as $pos => $chTitle) {
                $ch = new Chapter();
                $ch->setTitle($chTitle)
                    ->setDescription(sprintf('Contenu pédagogique du chapitre « %s » pour le cours %s.', $chTitle, $spec['title']))
                    ->setPosition($pos + 1)
                    ->setCourse($course);
                $this->em->persist($ch);
                $chapters[] = $ch;
            }

            $competencies = [];
            foreach ($spec['competencies'] as $ci => $compName) {
                $comp = new Competency();
                $comp->setName($compName)
                    ->setDescription(sprintf('Maîtrise opérationnelle de la notion « %s ».', $compName))
                    ->setCourse($course)
                    ->setChapter($chapters[$ci % count($chapters)]);
                $this->em->persist($comp);
                $competencies[] = $comp;
            }

            // Resources: 1 real tiny PDF + 1 external link per chapter linked to 2 competencies
            $resources = [];
            foreach ($chapters as $chi => $ch) {
                $c1 = $competencies[($chi * 2) % count($competencies)];
                $c2 = $competencies[($chi * 2 + 1) % count($competencies)];

                $pdfRes = new Resource();
                $pdfRes->setTitle(sprintf('Support PDF — %s', $ch->getTitle()))
                    ->setType(ResourceType::FILE)
                    ->setChapter($ch)
                    ->setPublishedAt($now->modify('-18 days'))
                    ->addCompetency($c1)
                    ->addCompetency($c2);

                $key = $this->fileStorage->generateKey($course->getId() ?? 0, 'pdf');
                $tmpPdf = $this->createMinimalPdf(sprintf('ClassPulse - %s - %s', $course->getTitle(), $ch->getTitle()));
                $this->storageAdapter->put($key, $tmpPdf, 'application/pdf');
                $pdfRes->setStorageKey($key)
                    ->setOriginalName(sprintf('support-%s-ch%d.pdf', $this->slugGenerator->slugify($course->getLevel()), $chi + 1))
                    ->setMimeType('application/pdf')
                    ->setSizeBytes((int) filesize($tmpPdf))
                    ->setChecksum(hash_file('sha256', $tmpPdf) ?: null);
                @unlink($tmpPdf);
                $this->em->persist($pdfRes);
                $resources[] = $pdfRes;

                $linkRes = new Resource();
                $linkRes->setTitle(sprintf('Fiche de révision — %s', $c1->getName()))
                    ->setType(ResourceType::LINK)
                    ->setUrl('https://symfony.com/doc/7.4/index.html')
                    ->setChapter($ch)
                    ->setPublishedAt($now->modify('-15 days'))
                    ->addCompetency($c1)
                    ->addCompetency($c2);
                $this->em->persist($linkRes);
                $resources[] = $linkRes;
            }

            // Question bank: 3 questions per competency (18 questions per course, all 3 types!)
            $questionsByComp = [];
            foreach ($competencies as $comp) {
                $questionsByComp[$comp->getName()] = [];
                $defs = [
                    [
                        'type' => QuestionType::SINGLE_CHOICE,
                        'difficulty' => QuestionDifficulty::EASY,
                        'statement' => sprintf('[%s] Quelle affirmation décrit le mieux la bonne pratique liée à « %s » ?', $spec['level'], $comp->getName()),
                        'answers' => [
                            ['Appliquer un principe clair, vérifiable et modulaire.', true],
                            ['Ignorer les contraintes techniques lors de l\'implémentation.', false],
                            ['Dupliquer la logique dans chaque fichier du projet.', false],
                            ['Désactiver toute validation côté serveur.', false],
                        ],
                        'explanation' => sprintf('Une approche structurée et vérifiée garantit la fiabilité sur « %s ».', $comp->getName()),
                    ],
                    [
                        'type' => QuestionType::TRUE_FALSE,
                        'difficulty' => QuestionDifficulty::MEDIUM,
                        'statement' => sprintf('Vrai ou Faux : maîtriser « %s » permet de limiter les erreurs et d\'améliorer la maintenabilité.', $comp->getName()),
                        'answers' => [
                            ['Vrai', true],
                            ['Faux', false],
                        ],
                        'explanation' => 'Exact ! C\'est un pilier fondamental évalué dans ce module.',
                    ],
                    [
                        'type' => QuestionType::MULTIPLE_CHOICE,
                        'difficulty' => QuestionDifficulty::HARD,
                        'statement' => sprintf('Parmi ces éléments, lesquels sont recommandés concernant « %s » ? (plusieurs réponses)', $comp->getName()),
                        'answers' => [
                            ['Tester les cas limites systématiquement.', true],
                            ['Documenter les choix de conception clés.', true],
                            ['Laisser les erreurs silencieuses sans journalisation.', false],
                            ['Mélanger présentation et logique métier.', false],
                        ],
                        'explanation' => 'Les bonnes pratiques exigent des tests rigoureux et une documentation claire.',
                    ],
                ];

                foreach ($defs as $def) {
                    $q = new Question();
                    $q->setStatement($def['statement'])
                        ->setType($def['type'])
                        ->setDifficulty($def['difficulty'])
                        ->setExplanation($def['explanation'])
                        ->setCourse($course)
                        ->addCompetency($comp);
                    foreach ($def['answers'] as [$txt, $correct]) {
                        $a = new Answer();
                        $a->setText($txt)->setIsCorrect($correct);
                        $q->addAnswer($a);
                    }
                    $this->em->persist($q);
                    $questionsByComp[$comp->getName()][] = $q;
                }
            }

            $this->em->flush();

            // 2 Quizzes per course: 1 past due quiz + 1 currently open quiz
            $dueQuiz = new Quiz();
            $dueQuiz->setTitle('Évaluation continue n°1 — Fondamentaux')
                ->setDescription('Quiz de contrôle continu évaluant les compétences clés du module.')
                ->setCourse($course)
                ->setOpensAt($now->modify('-14 days'))
                ->setClosesAt($now->modify('-3 days'))
                ->setDurationMinutes(20)
                ->setMaxAttempts(2)
                ->setIsLocked(true);
            foreach ($competencies as $comp) {
                $rule = new QuizRule();
                $rule->setCompetency($comp)->setNumberOfQuestions(2);
                $dueQuiz->addRule($rule);
            }
            $this->em->persist($dueQuiz);

            $openQuiz = new Quiz();
            $openQuiz->setTitle('Quiz d\'entraînement & remédiation')
                ->setDescription('Quiz ouvert pour consolider vos acquis et améliorer votre maîtrise par fenêtre glissante.')
                ->setCourse($course)
                ->setOpensAt($now->modify('-2 days'))
                ->setClosesAt($now->modify('+14 days'))
                ->setDurationMinutes(15)
                ->setMaxAttempts(3)
                ->setIsRemediation(true);
            foreach ($competencies as $comp) {
                $rule = new QuizRule();
                $rule->setCompetency($comp)->setNumberOfQuestions(1);
                $openQuiz->addRule($rule);
            }
            $this->em->persist($openQuiz);

            $this->em->flush();

            $allCourses[] = $course;
            $allCourseCompetencies[$course->getId() ?? 0] = $competencies;
            $allCourseResources[$course->getId() ?? 0] = $resources;
            $allCourseQuizzes[$course->getId() ?? 0] = ['due' => $dueQuiz, 'open' => $openQuiz, 'questionsByComp' => $questionsByComp];
        }

        // 6. Enroll all 40 students in course 0 (C++), and subsets in other courses
        foreach ($students as $idx => $student) {
            $enrolledCourses = [$allCourses[0]];
            if ($idx < 30) {
                $enrolledCourses[] = $allCourses[1];
            }
            if ($idx >= 10 && $idx < 35) {
                $enrolledCourses[] = $allCourses[2];
            }
            if ($idx >= 20) {
                $enrolledCourses[] = $allCourses[3];
            }

            foreach ($enrolledCourses as $course) {
                $enrollment = new Enrollment();
                $enrollment->setStudent($student)
                    ->setCourse($course)
                    ->setStatus($idx === 39 && $course === $allCourses[1] ? EnrollmentStatus::PENDING : EnrollmentStatus::APPROVED)
                    ->setEnrolledAt($now->modify('-22 days'));
                $this->em->persist($enrollment);

                if ($enrollment->getStatus() !== EnrollmentStatus::APPROVED) {
                    continue;
                }

                $cid = $course->getId() ?? 0;
                $resources = $allCourseResources[$cid];
                $comps = $allCourseCompetencies[$cid];
                $quizData = $allCourseQuizzes[$cid];

                // Profile determines risk zone cleanly!
                $profile = match (true) {
                    $idx < 18 => 'green',
                    $idx < 30 => 'orange',
                    default => 'red',
                };

                // Resource views
                $viewsTarget = match ($profile) {
                    'green' => count($resources),
                    'orange' => (int) ceil(count($resources) * 0.5),
                    default => $idx % 2 === 0 ? 1 : 0,
                };
                for ($rv = 0; $rv < $viewsTarget; $rv++) {
                    $view = new ResourceView();
                    $view->setResource($resources[$rv])
                        ->setStudent($student)
                        ->setFirstViewedAt($now->modify(sprintf('-%d days', 10 - ($rv % 5))));
                    $this->em->persist($view);
                }

                // Quiz attempts (red students mostly miss due quiz or score very low)
                $shouldTakeDue = match ($profile) {
                    'green' => true,
                    'orange' => $idx % 2 === 0,
                    default => $idx % 3 === 0,
                };

                if ($shouldTakeDue) {
                    $accuracy = match ($profile) {
                        'green' => 0.85,
                        'orange' => 0.52,
                        default => 0.22,
                    };
                    $this->createSeededAttempt(
                        $quizData['due'],
                        $student,
                        $comps,
                        $quizData['questionsByComp'],
                        $accuracy,
                        $now->modify('-6 days'),
                        $idx,
                    );
                }

                // Green students also took open quiz showing improvement (sliding window!)
                if ($profile === 'green' && $idx < 12) {
                    $this->createSeededAttempt(
                        $quizData['open'],
                        $student,
                        $comps,
                        $quizData['questionsByComp'],
                        0.92,
                        $now->modify('-1 day'),
                        $idx + 100,
                    );
                }
            }
        }

        // Add a few realistic pending enrollments
        $pending = new Enrollment();
        $pending->setStudent($students[0])->setCourse($allCourses[3])->setStatus(EnrollmentStatus::PENDING)->setEnrolledAt($now->modify('-2 hours'));
        $this->em->persist($pending);

        // Welcome notifications
        foreach ([$admin, ...$teachers, $students[0], $students[1], $students[31]] as $u) {
            $n = new Notification();
            $n->setRecipient($u)
                ->setType('system')
                ->setMessage('Bienvenue sur ClassPulse ! Vos tableaux de bord et indicateurs pédagogiques sont prêts.')
                ->setLink('/dashboard')
                ->setIsRead(false);
            $this->em->persist($n);
        }

        $this->em->flush();

        // 7. Compute mastery for all submitted attempts
        /** @var list<QuizAttempt> $allAttempts */
        $allAttempts = $this->em->getRepository(QuizAttempt::class)->findAll();
        foreach ($allAttempts as $attempt) {
            $this->masteryCalculator->recalculateForAttempt($attempt);
        }

        // 8. Compute risk scores for all approved enrollments
        $stats = $this->riskScoreCalculator->computeAllApproved($now);

        $io->success('Jeu de démonstration ClassPulse chargé avec succès !');
        $io->table(
            ['Rôle', 'E-mail', 'Mot de passe'],
            [
                ['Administrateur', 'admin@classpulse.emsi.ma', 'Admin123!'],
                ['Enseignant 1', 'aya.rochdi@classpulse.emsi.ma', 'Prof123!'],
                ['Enseignant 2', 'taha.eladlaoui@classpulse.emsi.ma', 'Prof123!'],
                ['Enseignant 3', 'douaa.aitbachtou@classpulse.emsi.ma', 'Prof123!'],
                ['Étudiant (Vert)', 'etudiant1@emsi.ma', 'Etudiant123!'],
                ['Étudiant (Orange)', 'etudiant20@emsi.ma', 'Etudiant123!'],
                ['Étudiant (Rouge)', 'etudiant35@emsi.ma', 'Etudiant123!'],
            ],
        );
        $io->info(sprintf(
            'Inscriptions validées analysées : %d (Vert : %d · Orange : %d · Rouge : %d)',
            $stats['total'],
            $stats['green'],
            $stats['orange'],
            $stats['red'],
        ));

        return Command::SUCCESS;
    }

    /** @param list<string> $roles */
    private function createUser(
        string $email,
        string $firstName,
        string $lastName,
        array $roles,
        string $plainPassword,
        \DateTimeImmutable $lastActivity,
    ): User {
        $user = new User();
        $user->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setRoles($roles)
            ->setIsActive(true)
            ->setIsVerified(true)
            ->setLastActivityAt($lastActivity);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $this->em->persist($user);

        return $user;
    }

    private function createCategory(string $name): Category
    {
        $cat = new Category();
        $cat->setName($name)->setSlug($this->slugGenerator->slugify($name));
        $this->em->persist($cat);

        return $cat;
    }

    /**
     * @param list<Competency> $competencies
     * @param array<string, list<Question>> $questionsByComp
     */
    private function createSeededAttempt(
        Quiz $quiz,
        User $student,
        array $competencies,
        array $questionsByComp,
        float $accuracy,
        \DateTimeImmutable $submittedAt,
        int $seed,
    ): void {
        $attempt = new QuizAttempt();
        $attempt->setQuiz($quiz)
            ->setStudent($student)
            ->setStartedAt($submittedAt->modify('-12 minutes'))
            ->setDeadlineAt($submittedAt->modify('+8 minutes'))
            ->setSubmittedAt($submittedAt)
            ->setStatus(AttemptStatus::SUBMITTED);

        $pos = 1;
        $correctTotal = 0;
        $total = 0;

        foreach ($competencies as $ci => $comp) {
            $pool = $questionsByComp[$comp->getName()] ?? [];
            $pickCount = $quiz->isRemediation() ? 1 : 2;
            $picked = array_slice($pool, 0, $pickCount);

            foreach ($picked as $qi => $question) {
                $total++;
                // Make first competency ("Pointeurs" etc.) slightly weaker for demo remediation!
                $compBias = $ci === 0 ? -0.35 : 0.0;
                $hash = (($seed * 31 + $ci * 17 + $qi * 13) % 100) / 100.0;
                $shouldBeCorrect = $hash < max(0.05, min(0.98, $accuracy + $compBias));

                $aa = new AttemptAnswer();
                $aa->setQuestion($question)
                    ->setPosition($pos++)
                    ->setAnsweredAt($submittedAt->modify('-2 minutes'))
                    ->setIsCorrect($shouldBeCorrect);

                if ($shouldBeCorrect) {
                    $correctTotal++;
                    foreach ($question->getAnswers() as $ans) {
                        if ($ans->isCorrect()) {
                            $aa->addSelectedAnswer($ans);
                        }
                    }
                } else {
                    foreach ($question->getAnswers() as $ans) {
                        if (!$ans->isCorrect()) {
                            $aa->addSelectedAnswer($ans);
                            break;
                        }
                    }
                }

                $attempt->addAttemptAnswer($aa);
            }
        }

        $score = $total > 0 ? round(($correctTotal / $total) * 100.0, 1) : 0.0;
        $attempt->setScore($score);
        $this->em->persist($attempt);
    }

    private function createMinimalPdf(string $title): string
    {
        $safeTitle = preg_replace('/[^a-zA-Z0-9 _.-]/', '', $title) ?: 'ClassPulse Document';
        $stream = "BT /F1 18 Tf 50 750 Td ({$safeTitle}) Tj 0 -30 Td /F1 12 Tf (Document pedagogique de demonstration ClassPulse - EMSI 3IIR) Tj ET";
        $pdf = "%PDF-1.4\n"
            . "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            . "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
            . "3 0 obj << /Type /Page /Parent 2 0 R /Resources << /Font << /F1 4 0 R >> >> /MediaBox [0 0 612 792] /Contents 5 0 R >> endobj\n"
            . "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n"
            . "5 0 obj << /Length " . strlen($stream) . " >> stream\n{$stream}\nendstream endobj\n"
            . "xref\n0 6\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000241 00000 n \n0000000309 00000 n \n"
            . "trailer << /Size 6 /Root 1 0 R >>\nstartxref\n" . (370 + strlen($stream)) . "\n%%EOF";

        $path = tempnam(sys_get_temp_dir(), 'cp_pdf_');
        file_put_contents($path, $pdf);

        return $path;
    }

    private function truncateAll(): void
    {
        $conn = $this->em->getConnection();
        $platform = $conn->getDatabasePlatform()->getName();
        if ($platform === 'sqlite') {
            $conn->executeStatement('PRAGMA foreign_keys = OFF');
        } else {
            $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        }

        $tables = [
            'attempt_answer_selected',
            'attempt_answer',
            'quiz_attempt',
            'quiz_rule',
            'quiz',
            'answer',
            'question_competency',
            'question',
            'resource_competency',
            'resource_view',
            'resource',
            'competency_mastery',
            'competency',
            'chapter',
            'enrollment',
            'course',
            'category',
            'notification',
            'reset_password_request',
            'user',
        ];
        foreach ($tables as $t) {
            try {
                $quoted = $conn->quoteIdentifier($t);
                $conn->executeStatement("DELETE FROM {$quoted}");
            } catch (\Throwable) {
            }
        }

        if ($platform === 'sqlite') {
            $conn->executeStatement('PRAGMA foreign_keys = ON');
        } else {
            $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }

        $this->em->clear();
    }
}
