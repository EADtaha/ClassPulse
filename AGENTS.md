# ClassPulse — Agent Steering File
 
## 0. Authority
 
- The spec **`docs/ClassPulse_CDC_v4_schematique.pdf`** (Cahier des charges v4, EMSI 3IIR 2026-27) is the **single source of truth** for this project. Treat it as the project's bible.
- Order of precedence: **this file + CDC > explicit user instruction in chat > your own judgment**. If the user's instruction contradicts the CDC, say so and ask before proceeding.
- Never invent features, entities, routes, libraries or thresholds that are not in the CDC. If something is unspecified, **ask**; do not guess and do not silently pick.
- Before starting any task: identify the relevant CDC section / feature ID (F-xx) and state it. After finishing: state which F-xx it satisfies.
- Re-read the relevant CDC section when touching: mastery, risk score, quiz lifecycle, notifications, file storage, security, data model. Do not rely on memory of it.
- Project language: **UI text, flash messages, emails, validation messages, fixtures: French.** Code, identifiers, commits, comments: **English**.
 
## 1. Project in one paragraph
 
ClassPulse = Symfony mini-LMS for teachers (Sujet n°1). Beyond courses/resources/students/quizzes it adds 3 pillars: **(1) Competencies** (mastery per competency + remediation), **(2) Radar** (nightly dropout risk score 0–100, green/orange/red), **(3) Honest quizzes** (random draw, frozen questions, server-side timer). Technical base: **real-time notifications via Centrifugo (WebSocket)** and **object storage for files (Supabase S3 Storage / MinIO in dev)**. Must be deliverable in **4 weeks by 3 students**: scope discipline matters more than ambition.
 
Team zones (do not cross without asking): **Aya** = auth, roles, course/enrollment CRUD, dashboards. **Taha** = entities/migrations/fixtures, question bank, quiz engine, `MasteryCalculator`, tests. **Douaa** = Docker, `FileStorage`, realtime/notifications, `RiskScoreCalculator`, Scheduler.
 
## 2. Scope discipline (MoSCoW — strict)
 
- Implement **M** features only (F-01..F-04, F-08..F-12, F-14..F-17, F-19..F-21, F-24..F-30, F-35..F-37, F-40..F-41, F-45, F-49..F-51).
- **S** features start only after every M is demonstrable. **C** features (F-13, F-22, F-23, F-34, F-44, F-53, F-54) are **out of planning — do not build, do not scaffold**.
- Start simple: **single-choice quiz first**, then multiple-choice and true/false. Direct Centrifugo publish first, then via Messenger.
- Out of scope entirely: video conferencing, online payment, native mobile app, user-to-user chat, auto-graded free-text answers.
- Do not over-engineer. No extra abstraction layers, no generic frameworks, no speculative interfaces. If a service in §6 does the job, use it.
 
## 3. Stack & versions — STABLE ONLY
 
**Rules for every dependency, image and tool:**
1. Use **stable, GA releases only**. No `dev-*`, alpha, beta, RC, nightly, `@dev`, `minimum-stability: dev`.
2. **Verify the current stable version at install time** (Packagist / `composer show --available`, npm registry, Docker Hub / official registry tags, official release notes). Do **not** pin from memory.
3. **No floating Docker tags**: never `latest`, never bare `postgres` / `php`. Pin explicit `major.minor` tags (e.g. `postgres:16-alpine`, `php:8.3-fpm`).
4. Composer: use caret constraints on the right major (`^7.4`), commit `composer.lock`. npm (if used): commit the lockfile.
5. Before adding **any** package not listed below: stop and ask the user. State name, purpose, maintenance status.
6. Check compatibility before installing: Symfony 7.4 ↔ PHP ↔ bundle versions ↔ Doctrine. If a bundle does not officially support Symfony 7.4, flag it; do not force it with `--ignore-platform-reqs`.
7. If an install fails, **diagnose the cause**; do not downgrade/bypass silently.
 
| Layer | Technology |
|---|---|
| Framework | **Symfony 7.4 LTS** (stay on the 7.4 line — do **not** upgrade to 8.x), PHP **8.3+** (strict types, attributes, enums) |
| ORM / DB | Doctrine ORM + Doctrine Migrations, **PostgreSQL 16** in dev / **Supabase PostgreSQL** in demo/prod |
| Front | Twig, **Bootstrap 5**, Symfony UX (Stimulus, Turbo, Chart.js), Chart.js with **native radar type** |
| Realtime | **Centrifugo** (pin a stable major; check the config schema of that major in the official docs — config format differs between majors) + `centrifuge-js` |
| Files | `league/flysystem-bundle` + Flysystem AWS S3 adapter; **MinIO in dev, Supabase S3-compatible Storage in demo/prod** |
| Security | Symfony Security (firewall, role hierarchy, Voters, `login_throttling`), CSRF |
| Async / scheduled | Symfony Messenger (**Doctrine transport**), Symfony Scheduler |
| Mail / reset | Symfony Mailer (Mailpit in dev), `symfonycasts/reset-password-bundle` |
| JWT | `lcobucci/jwt` (or equivalent maintained lib) — HMAC, 10 min |
| Pagination / fixtures | `KnpPaginatorBundle`, `DoctrineFixturesBundle` + Foundry |
| Tests | PHPUnit + `WebTestCase` |
| Env | Docker Compose, Git/GitHub |
 
**MinIO caveat:** MinIO's community distribution/image availability has changed recently. Verify the image you pull is official, available and pinned. If not available, **stop and ask** before substituting another S3-compatible server (the Flysystem S3 adapter makes it a config-only swap).
 
Week-1 config checklist (do these, they are CDC requirements):
- `upload_max_filesize` and `post_max_size` = **25M** in the PHP image (defaults 2M/8M break the 20 MB upload rule).
- Heatmap (F-39) = colored **Twig table**, not Chart.js.
- Supabase Storage bucket (private) + S3 access keys scoped to that bucket only.
- Docker Compose services (exactly 7): `php`, `nginx`, `database`, `worker` (`messenger:consume`), `centrifugo`, `minio`, `mailpit`. `docker compose up -d` must bring up the whole project.
 
## 4. Architecture rules
 
- **MVC, thin controllers.** Business logic lives in services. Controllers: validate input → call service → render/redirect.
- Stateless Symfony app. No sessions-as-storage hacks, no local file storage.
- Directory layout (follow it, don't reinvent):
```
src/Controller/{Admin,Teacher,Student,Public}/   src/Controller/RealtimeController.php
src/{Entity,Repository,Form,Enum}/
src/Service/  src/Service/Storage/FileStorage.php  src/Service/Realtime/
src/Security/Voter/  src/EventSubscriber/  src/Event/
src/{Message,MessageHandler,Scheduler,Command}/
src/{DataFixtures,Factory}/
templates/{admin,teacher,student,public,emails}/
assets/controllers/   (quiz-timer, answer-autosave, charts, notifications)
config/packages/      docker/{php,nginx,centrifugo/config.json}
tests/{Unit,Functional}/
```
- Required services (names are fixed): `MasteryCalculator`, `RiskScoreCalculator`, `QuizAttemptManager`, `RemediationPathBuilder`, `NotificationService`, `FileStorage`, `RealtimePublisher`, `RealtimeTokenGenerator`.
- Voters (fixed): `CourseVoter`, `QuizVoter`, `ResourceVoter`. Use them for all object-level access; never rely on role alone for object access.
- Events: `QuizSubmittedEvent` (**synchronous**) → triggers mastery recompute + notification.
- Code style: **PSR-12**, `declare(strict_types=1)`, typed properties/returns, PHP enums for statuses. No N+1 queries (use joins / `addSelect`), paginate long lists, **pages < 2 s**.
- Doctrine: migrations only (never `schema:update --force`). Parameterized queries only.
- Commits: explicit, conventional (`feat(quiz): …`, `fix(storage): …`). One branch per member, merge into `develop` **daily**.
 
## 5. Data model (16 business entities + `ResetPasswordRequest`)
 
`User, Category, Course, Chapter, Competency, Enrollment, Resource, ResourceView, Question, Answer, Quiz, QuizRule, QuizAttempt, AttemptAnswer, CompetencyMastery, Notification`
 
- Pivot entities **with attributes** (unique constraints required): `Enrollment` (User×Course), `ResourceView` (Resource×User), `CompetencyMastery` (User×Competency), `AttemptAnswer` (QuizAttempt×Question; N-N with chosen `Answer`s).
- Simple N-N: `Question ↔ Competency`, `Resource ↔ Competency`. 1-N: `Course → Chapter`, etc.
- `Enrollment` stores `status` (enum: pending/validated/refused/…), `enrolledAt`, `riskScore`, `riskIndicators` (json), `riskUpdatedAt`.
- `User.lastActivityAt` updated on authenticated requests, **max 1 write/hour**. **Never use `lastLoginAt`** for inactivity (frozen by "remember me").
- **No binary in DB, none in `public/`.** `Resource` keeps `storageKey, originalName, mimeType, sizeBytes, checksum (SHA-256)`; `url` is for external links only.
- Do **not** create bonus entities (`Certificate`, `StudentGroup`, `RiskSnapshot`).
- Use the attribute list in CDC §9 verbatim for field names and types.
 
## 6. Domain rules — non-negotiable formulas
 
### 6.1 Mastery (per user × competency c)
- Window = the **last 2 attempts that evaluate c**. `S(t) = correct answers on c ÷ questions on c × 100`.
- 0 attempts → "Non évaluée". 1 attempt → `S(last)`. ≥2 → `(2·S(last) + S(previous)) ÷ 3`.
- Status: `< 50` **Non acquise** (triggers remediation) · `50–79` **En cours** · `≥ 80` **Acquise**. Boundary tests: 49 / 50 / 79 / 80.
- Multiple-choice question is correct **only if all** correct answers are ticked and **no** wrong one.
- Recomputed **synchronously** after each attempt finalization.
 
### 6.2 Dropout risk
`Risk = 100 × (0.35·E + 0.25·I + 0.25·N + 0.15·P)`, each term normalized in [0,1]
- **E** = `1 − avgScore/100` · **I** = `min(1, daysWithoutActivity/14)` · **N** = `overdueQuizNotAttempted / overdueQuizzes` · **P** = `1 − resourcesViewed/resourcesPublished`.
- Zones: **green < 35 · orange 35–59 · red ≥ 60**.
- Edge cases: no attempt → `E = 0`; no overdue quiz → `N = 0`; no published resource → `P = 0`; empty `lastActivityAt` → use enrollment date.
- Computed nightly for every **validated** enrollment via Symfony Scheduler, also runnable with `php bin/console app:risk:compute`. Store on `Enrollment`.
 
### 6.3 Quiz attempt lifecycle
- Start only between `opensAt` and `closesAt`, within `maxAttempts`. On start: set `startedAt`, draw questions per `QuizRule`, **freeze** them as one `AttemptAnswer` row per question, shuffled.
- `deadlineAt = startedAt + durationMinutes` (capped by `closesAt`). **Server-side timer only**; the client timer is cosmetic.
- Each answer saved on its own row (autosave). Client may only answer questions of **its own** attempt. An answer arriving after `deadline + 30 s` is **ignored**; a late *submission* is **not refused**.
- Finalization (auto-correction, score, `QuizSubmittedEvent`) has **3 triggers**: student submit · next request on that quiz · scheduled task every 5 min.
- Retained grade default = best attempt. After the first attempt, questions and rules are **locked** (close or duplicate only).
- Integrity = objective indicators for the teacher, **never automatic sanctions**.
 
### 6.4 Real-time notifications
`QuizSubmittedEvent → NotificationService (persist in DB = source of truth) → Messenger PublishNotification → worker calls Centrifugo publish API (internal Docker network, API key) → channel notifications:u<id> → browser (Stimulus bell + toast)`.
- Per-user channel enforced by **JWT (HMAC, 10 min, auto-renewed)** from `GET /realtime/token` (authenticated only; anonymous refused). A client must never be able to subscribe to another user's channel.
- WebSocket is **server → browser push only**. All user actions go over HTTP + CSRF + Voters.
- If Centrifugo is down, the app **must keep working**; notifications appear on reload. On reconnect, reload unread from DB (F-48). Target latency < 2 s.
- Centrifugo publish API reachable **only from the Docker network**; use `wss://` outside dev.
 
### 6.5 File storage
- Upload: form + CSRF → validate **real MIME**, extension, ≤ **20 MB**, PDF/DOCX/PPTX only → `FileStorage` writes to bucket under server-generated key `courses/{courseId}/resources/{uuid}.{ext}` (**never** derived from the original filename) → persist `Resource`. If the DB write fails → **delete the object (compensation)**. Deleting a resource deletes the object.
- Download: `GET /download` → authenticated student → `ResourceVoter` (validated enrollment, else **403**) → record first view in `ResourceView` → **pre-signed URL, 5 min, 302 redirect**. **PHP never streams the file.**
- Bucket private. Keys in Symfony secrets, **never in Git**. MinIO → Supabase Storage switch = env vars only (`STORAGE_ENDPOINT`, `STORAGE_BUCKET`, keys).
 
### 6.6 Other rules
- Teacher sees/edits **only own courses** (`CourseVoter`). Student accesses resources/quizzes **only with validated enrollment**.
- Course with enrollments **cannot be deleted** → archive (soft delete). Course status: draft / published / archived.
- Access code: non-guessable, regenerable; regenerating invalidates the old one.
- Roles: `ROLE_ADMIN`, `ROLE_TEACHER`, `ROLE_STUDENT`, `ROLE_USER`. **`ROLE_TEACHER` does NOT inherit `ROLE_STUDENT`.** Teacher accounts created by admin (time-limited link). Public signup = student only.
- Login throttling: **5 attempts / 15 min**.
 
## 7. Security checklist (apply on every feature)
 
- [ ] Password hashing via Symfony `auto`.
- [ ] CSRF on **every** form and on quiz submission.
- [ ] Access control: firewall + role hierarchy + **Voter** on every object access. Test the 403 paths.
- [ ] Twig auto-escaping kept on (no `|raw` without a written justification).
- [ ] Doctrine parameter binding only; no string-built DQL/SQL.
- [ ] Secrets in `.env.local` / Symfony secrets, **never committed**; `.env` has placeholders only.
- [ ] Loi 09-08 (Morocco data protection): minimal collection, pedagogical purpose, info notice, right of access/deletion.
- [ ] Error pages 403/404/500 exist.
 
## 8. Tests (required)
 
- **Unit:** `MasteryCalculator` (0/1/2+ attempts; 49/50/79/80), `RiskScoreCalculator` (bounds 0/100, zones, no overdue quiz, no resource, no attempt), `QuizAttemptManager` (question count per rules, no duplicates, late answer ignored), `FileStorage` (in-memory adapter: unique key without original name, compensating delete), `RealtimeTokenGenerator` (right user, personal channel only, 10 min expiry).
- **Functional (`WebTestCase`):** non-enrolled student → 403 on course and 403 instead of pre-signed URL · teacher cannot edit another teacher's course nor reach student area · file not reachable except through the controller · `/realtime/token` refuses anonymous · quiz submit creates a DB notification + a publish message · E2E: signup → join → validation → quiz → radar.
- Write the test with the feature, not after. Run the suite before declaring a task done.
 
## 9. Fixtures (demo dataset)
 
1 admin, 3 teachers, **40 students**, 4 courses, resources, quizzes, attempts, covering **all three risk zones** (green/orange/red). Via Foundry. Deterministic (seeded).
 
## 10. How to work
 
1. **Plan first**: for any task > ~30 min, write a short plan (files to touch, F-xx covered, risks) and wait for approval.
2. Small, verifiable steps. Run `composer validate`, linters, migrations and tests after each step. Show the real command output; never claim something works without running it.
3. **Do not touch files outside the task's zone** (§1) without asking.
4. **Plan B rule:** if a block (Centrifugo, Supabase Storage) stalls > 1 day, notifications stay DB-only and MinIO is used for the demo. Propose this fallback; don't sink time.
5. Never run destructive commands (`rm -rf`, `docker system prune`, `git reset --hard`, DB drops, force-push) without explicit confirmation.
6. Don't edit this file or the CDC. Propose changes in chat.
7. When the CDC and reality conflict (library incompatibility, breaking change), report: what the CDC says, what is actually true, options, recommendation. The user decides.
8. Keep answers dense and direct. No filler, no praise, no restating the task.
 
## 11. Definition of done (acceptance criteria from CDC §14)
 
- All **M** features operational and demonstrable.
- No unauthorized access across roles, across teachers, or to files.
- Mastery and risk scores correct on the demo dataset.
- A notification appears in real time for its recipient **and only them**.
- App installs and runs from the README with zero extra manual steps (README: install, demo accounts, storage + realtime env vars).
- Deliverables: Git history, README, Docker Compose, fixtures, design dossier (use cases, class diagram, architecture, sequences for quiz submit / notification / download, mockups), report, defense slides.
 