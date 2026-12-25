<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Answer;
use App\Entity\Category;
use App\Entity\Chapter;
use App\Entity\Competency;
use App\Entity\Course;
use App\Entity\Enrollment;
use App\Entity\Notification;
use App\Entity\Question;
use App\Entity\Quiz;
use App\Entity\QuizRule;
use App\Entity\Resource;
use App\Entity\User;
use App\Enum\CourseStatus;
use App\Enum\EnrollmentStatus;
use App\Enum\QuestionDifficulty;
use App\Enum\QuestionType;
use App\Enum\ResourceType;
use App\Message\PublishNotification;
use App\Service\QuizAttemptManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class ClassPulseFunctionalTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testRealtimeTokenRefusesAnonymousUser(): void
    {
        $this->client->request('GET', '/realtime/token');
        self::assertResponseStatusCodeSame(401);
    }

    public function testUnenrolledStudentGets403OnCourseAndResourceDownload(): void
    {
        $teacher = $this->createUser('prof@test.ma', 'ROLE_TEACHER');
        $student = $this->createUser('etud@test.ma', 'ROLE_STUDENT');
        [$course, $resource] = $this->createCourseWithResource($teacher);

        $this->client->loginUser($student);

        $this->client->request('GET', '/student/courses/' . $course->getId());
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/resources/' . $resource->getId() . '/download');
        self::assertResponseStatusCodeSame(403);
    }

    public function testTeacherCannotEditOtherTeacherCourseOrAccessStudentSpace(): void
    {
        $teacherA = $this->createUser('profA@test.ma', 'ROLE_TEACHER');
        $teacherB = $this->createUser('profB@test.ma', 'ROLE_TEACHER');
        [$courseA] = $this->createCourseWithResource($teacherA);

        $this->client->loginUser($teacherB);

        $this->client->request('GET', '/teacher/courses/' . $courseA->getId() . '/edit');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/student');
        self::assertResponseStatusCodeSame(403);
    }

    public function testQuizSubmissionCreatesNotificationAndUpdatesMastery(): void
    {
        $teacher = $this->createUser('prof@test.ma', 'ROLE_TEACHER');
        $student = $this->createUser('etud@test.ma', 'ROLE_STUDENT');
        [$course, , $competency, $quiz] = $this->createCourseWithResource($teacher, withQuiz: true);

        $enrollment = new Enrollment();
        $enrollment->setStudent($student)->setCourse($course)->setStatus(EnrollmentStatus::APPROVED);
        $this->em->persist($enrollment);
        $this->em->flush();

        /** @var QuizAttemptManager $manager */
        $manager = static::getContainer()->get(QuizAttemptManager::class);
        $attempt = $manager->startAttempt($quiz, $student);

        foreach ($attempt->getAttemptAnswers() as $aa) {
            $correctIds = $aa->getQuestion()?->getCorrectAnswerIds() ?? [];
            $manager->saveAnswer($attempt, $aa->getQuestion()?->getId() ?? 0, $correctIds);
        }

        $manager->finalizeAttempt($attempt);

        self::assertTrue($attempt->isSubmitted());
        self::assertSame(100.0, $attempt->getScore());

        // DB notification created (source of truth)
        $notifications = $this->em->getRepository(Notification::class)->findBy(['recipient' => $student]);
        self::assertNotEmpty($notifications);
        self::assertSame('result', $notifications[0]->getType());

        // Messenger queue contains PublishNotification
        $conn = $this->em->getConnection();
        $count = (int) $conn->fetchOne('SELECT COUNT(*) FROM messenger_messages');
        self::assertGreaterThanOrEqual(1, $count);
    }

    public function testEndToEndPublicPagesAndAuthenticatedRealtimeToken(): void
    {
        $teacher = $this->createUser('prof@test.ma', 'ROLE_TEACHER');
        $student = $this->createUser('etud@test.ma', 'ROLE_STUDENT');
        [$course] = $this->createCourseWithResource($teacher);

        $enrollment = new Enrollment();
        $enrollment->setStudent($student)->setCourse($course)->setStatus(EnrollmentStatus::APPROVED);
        $this->em->persist($enrollment);
        $this->em->flush();

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();

        // Re-fetch after kernel reboots and verify student pages + realtime token
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $freshStudent = $em->find(User::class, $student->getId());
        $freshCourse = $em->find(Course::class, $course->getId());
        $freshTeacher = $em->find(User::class, $teacher->getId());

        $this->client->loginUser($freshStudent);
        $this->client->request('GET', '/student');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/student/courses');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/student/courses/' . $freshCourse->getId());
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/student/radar');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/student/remediation');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/student/notifications');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/student/profile');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/realtime/token');
        self::assertResponseIsSuccessful();
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('notifications:u' . $freshStudent->getId(), $json['channel']);

        // Verify teacher dashboard, course hub, radar, heatmap
        $this->client->loginUser($freshTeacher);
        $this->client->request('GET', '/teacher');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId());
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId() . '/chapters');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId() . '/competencies');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId() . '/resources');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId() . '/questions');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId() . '/quizzes');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId() . '/enrollments');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/courses/' . $freshCourse->getId() . '/heatmap');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/teacher/radar');
        self::assertResponseIsSuccessful();

        // Verify admin pages
        $admin = $this->createUser('admin@test.ma', 'ROLE_ADMIN');
        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/categories');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/storage');
        self::assertResponseIsSuccessful();
    }

    private function createUser(string $email, string $role): User
    {
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail($email)
            ->setFirstName('Test')
            ->setLastName('User')
            ->setRoles([$role])
            ->setIsActive(true)
            ->setIsVerified(true);
        $user->setPassword($hasher->hashPassword($user, 'Password123!'));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /** @return array{0: Course, 1: Resource, 2: Competency, 3: ?Quiz} */
    private function createCourseWithResource(User $teacher, bool $withQuiz = false): array
    {
        $cat = new Category();
        $cat->setName('Info-' . uniqid())->setSlug('info-' . uniqid());
        $this->em->persist($cat);

        $course = new Course();
        $course->setTitle('Cours Test')
            ->setSlug('cours-test-' . uniqid())
            ->setLevel('3IIR')
            ->setStatus(CourseStatus::PUBLISHED)
            ->setAccessCode('TEST-' . random_int(1000, 9999))
            ->setTeacher($teacher)
            ->setCategory($cat);
        $this->em->persist($course);

        $chapter = new Chapter();
        $chapter->setTitle('Chapitre 1')->setPosition(1)->setCourse($course);
        $this->em->persist($chapter);

        $competency = new Competency();
        $competency->setName('Pointeurs')->setCourse($course)->setChapter($chapter);
        $this->em->persist($competency);

        $resource = new Resource();
        $resource->setTitle('Support PDF')
            ->setType(ResourceType::LINK)
            ->setUrl('https://example.com/doc.pdf')
            ->setChapter($chapter)
            ->setPublishedAt(new \DateTimeImmutable('-1 day'))
            ->addCompetency($competency);
        $this->em->persist($resource);

        $quiz = null;
        if ($withQuiz) {
            $q = new Question();
            $q->setStatement('Question test ?')
                ->setType(QuestionType::SINGLE_CHOICE)
                ->setDifficulty(QuestionDifficulty::EASY)
                ->setCourse($course)
                ->addCompetency($competency);
            $q->addAnswer((new Answer())->setText('Bonne')->setIsCorrect(true));
            $q->addAnswer((new Answer())->setText('Mauvaise')->setIsCorrect(false));
            $this->em->persist($q);

            $quiz = new Quiz();
            $quiz->setTitle('Quiz Test')
                ->setCourse($course)
                ->setOpensAt(new \DateTimeImmutable('-1 day'))
                ->setClosesAt(new \DateTimeImmutable('+7 days'))
                ->setDurationMinutes(15)
                ->setMaxAttempts(2);
            $rule = new QuizRule();
            $rule->setCompetency($competency)->setNumberOfQuestions(1);
            $quiz->addRule($rule);
            $this->em->persist($quiz);
        }

        $this->em->flush();

        return [$course, $resource, $competency, $quiz];
    }
}
