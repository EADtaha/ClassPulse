# ClassPulse — Plateforme d'apprentissage par compétences

**EMSI · Filière 3IIR · 2026–2027**  
Module : Développement Web avec PHP – Symfony 7.4 LTS  
Équipe : **Aya Rochdi · Taha El Adlaoui · Douaa Ait Bachtou**

ClassPulse est un mini-LMS construit sous **Symfony 7.4 LTS** qui transforme les résultats des quiz en indicateurs pédagogiques exploitables :
1. **Maîtrise par compétence & remédiation ciblée** (fenêtre glissante `(2 × dernière + précédente) ÷ 3`).
2. **Radar de décrochage** (score 0–100 pondéré : Échec 35 %, Inactivité 25 %, Non-participation 25 %, Progression 15 % → zones Vert / Orange / Rouge).
3. **Quiz intègres** (tirage aléatoire sans doublon, questions figées, verrouillage dès la 1re tentative, chronomètre serveur + 30 s de tolérance, autosave réponse par réponse).
4. **Notifications temps réel** (base de données = source de vérité + Symfony Messenger + Centrifugo WebSocket avec jeton JWT HMAC-SHA256 court de 10 min et reconnexion/rattrapage automatique).
5. **Stockage objet privé** (local privé `var/storage/` avec URL signées en dév. rapide, ou **MinIO / Cloudflare R2** via signature AWS S3 V4 sans changer de code).

---

## Démarrage rapide (local, sans Docker)

```bash
cd classpulse
php bin/console doctrine:schema:create
php bin/console messenger:setup-transports
php bin/console app:demo:seed
symfony server:start --no-tls
# ou : php -S 127.0.0.1:8000 -t public
```

La base SQLite `var/data_dev.db` et les fichiers de démonstration sont **déjà initialisés et peuplés**.

---

## Démarrage complet avec Docker Compose (7 services)

```bash
cd classpulse
docker compose up -d --build
docker compose exec php php bin/console doctrine:schema:create
docker compose exec php php bin/console messenger:setup-transports
docker compose exec php php bin/console app:demo:seed
```

Services inclus (`compose.yaml`) :
- `nginx` : `http://localhost:8080`
- `php` : PHP-FPM 8.3 (`upload_max_filesize=25M`, `post_max_size=25M`)
- `database` : MySQL 8.0 (`localhost:3307`)
- `worker` : `messenger:consume async`
- `centrifugo` : WebSocket (`ws://localhost:8008/connection/websocket`)
- `minio` : S3 local (`http://localhost:9000`, console `http://localhost:9001`)
- `mailpit` : SMTP local (`http://localhost:8025`)

Pour basculer de **MinIO → Cloudflare R2**, il suffit de modifier les variables d'environnement :
```env
STORAGE_DRIVER=s3
STORAGE_ENDPOINT=https://<account_id>.r2.cloudflarestorage.com
STORAGE_PUBLIC_ENDPOINT=https://<account_id>.r2.cloudflarestorage.com
STORAGE_BUCKET=classpulse-resources
STORAGE_KEY=<votre_cle_acces_r2>
STORAGE_SECRET=<votre_secret_r2>
STORAGE_REGION=auto
```

---

## Comptes de démonstration (`app:demo:seed`)

| Rôle | E-mail | Mot de passe |
|---|---|---|
| Administrateur | `admin@classpulse.emsi.ma` | `Admin123!` |
| Enseignant 1 (C++) | `aya.rochdi@classpulse.emsi.ma` | `Prof123!` |
| Enseignant 2 (Symfony) | `taha.eladlaoui@classpulse.emsi.ma` | `Prof123!` |
| Enseignant 3 (SQL & Sécurité) | `douaa.aitbachtou@classpulse.emsi.ma` | `Prof123!` |
| Étudiant (Zone Verte) | `etudiant1@emsi.ma` | `Etudiant123!` |
| Étudiant (Zone Orange) | `etudiant20@emsi.ma` | `Etudiant123!` |
| Étudiant (Zone Rouge) | `etudiant35@emsi.ma` | `Etudiant123!` |

Codes d'accès des cours : `CPP3-2026`, `SYMF-7401`, `SQL8-3021`, `SECW-4099`.

---

## Commandes console utiles

```bash
php bin/console app:risk:compute              # Recalcule le score de risque de toutes les inscriptions validées
php bin/console app:quiz:finalize-expired     # Finalise les tentatives expirées (échéance + 30 s)
php bin/console app:notifications:remind      # Envoie les rappels pour les quiz fermant sous 24 h
php bin/console app:demo:seed --force         # Réinitialise et recharge les données de démonstration
php bin/console messenger:consume async       # Lance le worker Messenger (notifications temps réel / e-mails)
```

---

## Tests automatisés (PHPUnit & WebTestCase)

```bash
php bin/phpunit --testdox
```

Tests inclus (`tests/Unit/` et `tests/Functional/`) :
- `MasteryCalculatorTest` : 0, 1, 2+ tentatives ; seuils exacts 49 / 50 / 79 / 80 %.
- `RiskScoreCalculatorTest` : bornes 0 et 100, zones, cas sans quiz échu / sans ressource / sans tentative.
- `QuizAttemptManagerTest` : tirage aléatoire sans doublon, correction exacte à choix multiple, réponse après échéance + 30 s ignorée.
- `FileStorageTest` : clé UUID unique sans nom d'origine, suppression compensatoire en cas d'échec BDD.
- `RealtimeTokenGeneratorTest` : sujet utilisateur, canal personnel unique, expiration à 10 min, rejet des jetons altérés.
- `ClassPulseFunctionalTest` : 401 sur `/realtime/token` anonyme, 403 étudiant non inscrit sur cours et ressource, isolement entre enseignants et rôles, soumission de quiz créant notification DB + message Messenger, parcours smoke complet sur toutes les pages publiques, étudiantes, enseignantes et administrateur.

---

## Architecture du projet

```text
src/
├── Command/              # app:demo:seed, app:risk:compute, app:quiz:finalize-expired, app:notifications:remind
├── Controller/
│   ├── Admin/            # Tableau de bord, utilisateurs, invitations prof, catégories, stockage
│   ├── Teacher/          # Tableau de bord, cours, chapitres, compétences, ressources, banque, quiz, radar, heatmap
│   ├── Student/          # Tableau de bord, cours, quiz, radar, remédiation, notifications, profil
│   ├── Public/           # Accueil, connexion, inscription, invitation, mot de passe oublié
│   ├── RealtimeController.php
│   └── ResourceDownloadController.php
├── Entity/               # 16 entités métier + ResetPasswordRequest
├── Enum/                 # CourseStatus, EnrollmentStatus, ResourceType, QuestionType, QuestionDifficulty, AttemptStatus, MasteryStatus, RiskZone
├── Event/ & EventSubscriber/  # QuizSubmittedEvent, LastActivitySubscriber, LoginThrottleSubscriber
├── Form/                 # Registration, Profile, Course, Chapter, Competency, Category, Quiz
├── Message/ & MessageHandler/ # PublishNotification (Messenger)
├── Repository/           # Requêtes Doctrine optimisées
├── Security/Voter/       # CourseVoter, QuizVoter, ResourceVoter + UserChecker
└── Service/
    ├── MasteryCalculator.php
    ├── RiskScoreCalculator.php
    ├── QuizAttemptManager.php
    ├── RemediationPathBuilder.php
    ├── NotificationService.php
    ├── Storage/          # LocalPrivateFileStorage, S3CompatibleFileStorage (MinIO/R2), InMemoryFileStorage
    └── Realtime/         # RealtimeTokenGenerator (JWT HS256), RealtimePublisher (Centrifugo)
assets/controllers/       # Stimulus : quiz_timer, answer_autosave, notifications, charts
docker/                   # Dockerfile PHP 8.3 + uploads.ini 25M, Nginx, Centrifugo config.json
compose.yaml              # Orchestration complète des 7 services
```
