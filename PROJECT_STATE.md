# ClassPulse — Project State

**Date:** 2026-12-23  
**Repository:** `https://github.com/EADtaha/ClassPulse.git` (branch `main`)  
**Runtime:** PHP 8.5.14 | PHPUnit 13.5.1

---

## 1. Current Summary

The repository is currently a **fresh Symfony 7.0 skeleton** ("Customer Portfolio") with the **ClassPulse** specification and steering rules added locally (`AGENTS.md` and `docs/ClassPulse_CDC_v4_schematique.pdf`, both untracked in Git). No domain entities, services, security rules, fixtures, or tests have been implemented yet.

### Git Status
- **Committed (`main`):**
  - `a1b1686` — Initial commit: Customer Portfolio Symfony app
  - `b82c5b3` — Add remaining Symfony configuration and asset files
- **Untracked:**
  - `AGENTS.md`
  - `docs/ClassPulse_CDC_v4_schematique.pdf`
- **Misc:** Stray file `cd home nouveau customer.txt` present at the repository root.

---

## 2. What Exists

- **Controllers & Templates:**
  - `src/Controller/HomeController.php` (`app_home` at `/`)
  - `templates/base.html.twig` and `templates/home/index.html.twig` (placeholder welcome page)
- **Core Symfony Skeleton:**
  - `src/Kernel.php`
  - `config/` (standard Symfony 7.0 packages: Doctrine, Messenger, Mailer, Security, Twig, Validator, AssetMapper, Stimulus, Turbo, WebProfiler)
  - `assets/` (default Stimulus/Turbo bootstrap + `hello_controller.js` + `app.css`)
- **Database & Infrastructure:**
  - `compose.yaml` with a single `database` service (PostgreSQL 16)
  - `.env` configured with `postgresql://...`, `doctrine://default`, and `null://null` mailer

---

## 3. What Is Not Implemented Yet (vs. `AGENTS.md` & CDC)

### Stack & Infrastructure Gaps
| Area | Current State | Target (`AGENTS.md` / CDC) |
|---|---|---|
| Framework | `symfony/*` pinned at `7.0.*` | **Symfony 7.4 LTS** |
| Database | PostgreSQL 16 (`compose.yaml` / `.env`) | **PostgreSQL 16** (dev) / **Supabase PostgreSQL** (demo/prod) *(aligned)* |
| Object Storage | Not configured yet | `league/flysystem-bundle` + AWS S3 adapter (**MinIO** dev / **Supabase S3 Storage** demo/prod) |
| Docker Compose | `database` only | 7 services: `php`, `nginx`, `database`, `worker`, `centrifugo`, `minio`, `mailpit` |
| Missing Packages | Base Symfony + Doctrine + UX Stimulus/Turbo | `league/flysystem-bundle` + AWS S3 adapter, `symfony/scheduler`, `symfonycasts/reset-password-bundle`, `lcobucci/jwt`, `knplabs/knp-paginator-bundle`, `doctrine/doctrine-fixtures-bundle`, `zenstruck/foundry`, Chart.js, Bootstrap 5, `centrifuge-js` |

### Application & Domain Gaps
- **Entities & Migrations (`src/Entity/`, `src/Repository/`, `migrations/`):** Empty — 0 of 16 business entities (`User`, `Category`, `Course`, `Chapter`, `Competency`, `Enrollment`, `Resource`, `ResourceView`, `Question`, `Answer`, `Quiz`, `QuizRule`, `QuizAttempt`, `AttemptAnswer`, `CompetencyMastery`, `Notification`) + `ResetPasswordRequest`.
- **Services (`src/Service/`):** None created (`MasteryCalculator`, `RiskScoreCalculator`, `QuizAttemptManager`, `RemediationPathBuilder`, `NotificationService`, `FileStorage`, `RealtimePublisher`, `RealtimeTokenGenerator`).
- **Security (`src/Security/Voter/`):** No Voters (`CourseVoter`, `QuizVoter`, `ResourceVoter`), no role/firewall configuration for `ROLE_ADMIN`, `ROLE_TEACHER`, `ROLE_STUDENT`.
- **Async / Realtime / Events:** No `QuizSubmittedEvent`, no Messenger handlers, no Symfony Scheduler tasks, no `RealtimeController`.
- **Fixtures (`src/DataFixtures/`, `src/Factory/`):** None created.
- **Tests (`tests/`):** Only `tests/bootstrap.php` exists; `./bin/phpunit` reports `No tests executed!`.

---

## 4. Recommended Next Steps

1. Align `composer.json` to **Symfony 7.4 LTS** and install required CDC dependencies.
2. Set up the **7-service Docker Compose** stack (`php` with 25M upload limits, `nginx`, `postgres:16-alpine`, `worker`, `centrifugo`, `minio`, `mailpit`).
3. Implement the **16 entities + migrations** and **Foundry fixtures** (Taha's zone).
4. Build auth/roles/Voters/course CRUD (Aya's zone) and storage/realtime/risk/scheduler (Douaa's zone) alongside unit and `WebTestCase` tests.
