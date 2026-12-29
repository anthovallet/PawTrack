# 🐾 PawTrack

**Suivi médical pour animaux de compagnie.** Vaccins, antiparasitaires, visites
vétérinaires : PawTrack centralise le carnet de santé et signale ce qui arrive à
échéance.

Application web construite autour d'une API REST Symfony et d'un front React
entièrement découplé.

---

## Fonctionnalités

**Disponibles**

- Inscription, connexion et déconnexion, JWT stocké en cookie `httpOnly`
- Gestion multi-animaux (espèce, race, sexe, date de naissance)
- Carnet médical par animal : événements à faire, historique paginé, détection
  des retards
- Soins récurrents configurables (« tous les 3 mois »), qui génèrent leurs
  échéances
- Statut des protections par animal (vaccins, antiparasitaires) : à jour, à
  renouveler, expirée ou jamais faite
- Saisie d'une visite : plusieurs échéances validées en une fois
- Rappels par e-mail à J-7 et J-1, regroupés en un seul message par utilisateur
- Cloisonnement des données : un utilisateur ne voit et ne modifie que ses
  animaux

**Prévues**

- Notifications push
- Export PDF du carnet de santé
- Partage d'une fiche animal avec un vétérinaire via code temporaire

---

## Stack

| Backend (`api/`) | | Frontend (`app/`) | |
|---|---|---|---|
| PHP | ≥ 8.2 | React | 19 |
| Symfony | 7.4 | Vite | 8 |
| API Platform | 4.3 | React Router | 7 |
| Doctrine ORM | 3.6 | React Hook Form | 7 |
| MySQL | 8.0 | CSS Modules | — |
| LexikJWTAuthenticationBundle | 3.2 | | |

Les deux applications sont indépendantes et ne communiquent qu'en HTTP/JSON.

---

## Architecture

```
pawtrack/
├── api/     Application Symfony — API REST (port 8000)
├── app/     Application React — client web (port 5173)
└── docker/  Images PHP-FPM et configuration Nginx
```

### Modèle de données

```
User ──< Animal ──< MedicalEvent ──< Reminder
              │            ├──> MedicalType
              │            └──> Protection
              ├──< MedicalPlan ──> Protection   (soins récurrents)
              ├──< WeightRecord
              └──> AnimalType, Breed            (référentiel)
```

`Protection` est un référentiel en lecture seule, chargé par migration.
`ProtectionStatus` est une ressource calculée à la volée, sans table.

`Animal` porte un `owner`, et les ressources qui en dépendent héritent de cette
relation pour les contrôles d'accès.

---

## Installation locale

**Prérequis :** Docker et Docker Compose.

```bash
git clone https://github.com/Fr0stFR/PawTrack.git
cd PawTrack
```

Créer `api/.env.local` :

```dotenv
DATABASE_URL="mysql://<user>:<password>@mysql:3306/pawtrack?serverVersion=8.0&charset=utf8mb4"
APP_SECRET=<32 caractères hexadécimaux, ex. `openssl rand -hex 16`>
JWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem
JWT_PUBLIC_KEY=%kernel.project_dir%/config/jwt/public.pem
JWT_PASSPHRASE=<passphrase de votre choix>
CORS_ALLOW_ORIGIN='^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?$'
MAILER_DSN=smtp://mailpit:1025
```

Le front n'a pas besoin de configuration : `app/.env` pointe déjà sur l'API
locale.

Démarrer et initialiser :

```bash
docker compose up -d
docker compose exec php composer install
docker compose exec php php bin/console lexik:jwt:generate-keypair
docker compose exec php php bin/console doctrine:migrations:migrate
```

| Service | URL |
|---|---|
| Front React | http://localhost:5173 |
| API | http://localhost:8000 |
| Documentation OpenAPI | http://localhost:8000/api/docs |
| Mailpit (e-mails de dev) | http://localhost:8025 |

### Traitements planifiés

Trois commandes, à lancer dans cet ordre (l'envoi à partir de 8 h, heure de Paris) :

```bash
docker compose exec php php bin/console app:plans:run        # échéances des soins récurrents
docker compose exec php php bin/console app:reminders:sync   # rappels des échéances
docker compose exec php php bin/console app:reminders:send   # envoi des e-mails dus
```

Elles sont rejouables sans effet de bord.

### Tests

Les tests d'API utilisent une base dédiée, à créer une fois (`DATABASE_URL`
dans `api/.env.test.local`) :

```bash
docker compose exec mysql mysql -uroot -p -e "CREATE DATABASE pawtrack_test; GRANT ALL ON pawtrack_test.* TO 'pawtrack'@'%';"
docker compose exec php php bin/console doctrine:migrations:migrate --env=test
docker compose exec php php bin/phpunit
```

La CI GitHub Actions lance PHPUnit, ESLint et le build du front sur chaque PR.

---

## Licence

Code source consultable, réutilisation non autorisée. Voir [LICENSE](LICENSE).
