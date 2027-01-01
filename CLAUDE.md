# PawTrack

Application web de suivi médical pour animaux de compagnie : carnet de santé,
soins récurrents, statut des protections et rappels par e-mail.

Le dépôt contient deux applications indépendantes, qui communiquent uniquement
en HTTP/JSON.

```
api/     API REST Symfony + API Platform (port 8000)
app/     Client React + Vite (port 5173)
docker/  Image PHP-FPM et configuration Nginx
```

## Stack

| Domaine | Technologies |
|---|---|
| Backend | PHP 8.4 minimum, Symfony 7.4, API Platform 4.4, Doctrine ORM 3.8 |
| Base de données | MySQL 8.0 |
| Authentification | LexikJWTAuthenticationBundle, JWT en cookie `httpOnly` |
| E-mails | Symfony Mailer, Twig, Mailpit en développement |
| Frontend | React 19, Vite 8, React Router 7, React Hook Form 7, CSS Modules |
| Qualité | PHPUnit 13, ESLint 10 |
| Environnement | Docker Compose |

Le frontend est en JavaScript. Ne pas introduire TypeScript ni une nouvelle
dépendance sans validation préalable.

## Commandes

```bash
# Environnement
docker compose up -d

# Backend
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate
docker compose exec php php bin/console cache:clear
docker compose exec php php bin/phpunit

# Base de test, une seule fois (DATABASE_URL dans api/.env.test.local)
docker compose exec mysql mysql -uroot -p -e "CREATE DATABASE pawtrack_test; GRANT ALL ON pawtrack_test.* TO 'pawtrack'@'%';"
docker compose exec php php bin/console doctrine:migrations:migrate --env=test

# Frontend
docker compose exec node npm run lint
docker compose exec node npm run build

# Traitements planifiés
docker compose exec php php bin/console app:plans:run
docker compose exec php php bin/console app:reminders:sync
docker compose exec php php bin/console app:reminders:send
```

Services locaux : front `localhost:5173`, API `localhost:8000`, documentation
OpenAPI `localhost:8000/api/docs`, Mailpit `localhost:8025`.

## Architecture

### Modèle de domaine

```
User ──< Animal ──< MedicalEvent ──< Reminder
             │           ├──> MedicalType
             │           └──> Protection
             ├──< MedicalPlan ──> Protection
             ├──< WeightRecord
             └──> AnimalType, Breed
```

- `MedicalEvent` est une échéance ou un acte. `date` est la date prévue, `doneAt`
  la date de réalisation.
- `MedicalPlan` est une récurrence qui engendre des `MedicalEvent`.
- `Protection` est un référentiel en lecture seule, alimenté par migration.
- `ProtectionStatus` est une ressource calculée, sans table.
- `Reminder` représente un envoi prévu (`scheduledAt`) ou effectué (`sentAt`).

### Règles métier

- Un plan a toujours exactement une occurrence ouverte.
- La récurrence s'ancre sur la date de réalisation réelle, jamais sur la date de
  saisie.
- Une échéance à faire porte un rappel en attente à J-7 et J-1, envoyé à 8 h,
  heure de Paris.
- Une échéance faite n'a plus de rappel en attente. Un rappel déjà envoyé n'est
  jamais modifié.
- Une échéance non faite est en retard à partir du lendemain de sa date. Une
  protection reste valable jusqu'à la fin du jour où elle expire.
- Les rappels en retard de plus de 2 jours ne sont plus envoyés.
- `sentAt` s'écrit après l'envoi : un doublon est préférable à un rappel perdu.
- Les jobs sont convergents : ils comparent l'état attendu à l'état réel et
  doivent pouvoir être rejoués sans effet de bord.

### Organisation backend

- `src/Entity` : entités Doctrine et configuration `#[ApiResource]`.
- `src/State` : processors et providers API Platform.
- `src/Extension` : filtrage des collections par propriétaire.
- `src/Service` : logique métier.
- `src/Command` : points d'entrée CLI, sans logique métier.

### Organisation frontend

```
app/src/
├── components/ui/  Kit générique, sans notion métier
├── features/       Un dossier par domaine métier
├── hooks/          Hooks réutilisables (données, thème, défilement)
├── layout/         Layout et routes protégées
├── pages/          Une page par route
├── context/        Contextes React
├── styles/         CSS partagé
├── utils/          Fonctions pures partagées (dates)
└── api.js          Appels HTTP centralisés
```

- Une feature n'importe jamais depuis une autre feature. Le code commun remonte
  dans `components/ui/`, `hooks/` ou `styles/`.
- Importer avec l'alias `@/`, sauf pour un voisin direct.
- Un composant par fichier en PascalCase, avec son CSS Module à côté.

## Consignes de développement

- Faire de petits changements ciblés, cohérents avec le code existant.
- Lancer les tests et le lint concernés avant de considérer une tâche terminée.
  La CI (`.github/workflows/ci.yml`) les relance sur chaque PR.
- Tester la logique métier en injectant l'instant courant plutôt qu'en appelant
  l'horloge système dans les services.
- Le fuseau de PHP est `Europe/Paris`, fixé dans `Kernel` : les dates sont stockées
  sans fuseau, en heure française.
- Toute modification de schéma passe par une migration Doctrine.
- Après un changement de propriété ou de `#[Groups]`, lancer `cache:clear` :
  API Platform met en cache la forme des ressources.
- Définir un `denormalizationContext` explicite sur toute ressource écrivable.
- Les champs système (`owner`, `createdBy`, curseurs) sont remplis côté serveur.
- Formater les dates de formulaire en heure locale : `toISOString()` passe en UTC
  et peut décaler le jour.

## Sécurité

- Chaque ressource est cloisonnée par propriétaire : `security` sur les items,
  extension Doctrine sur les collections. Un provider personnalisé doit faire ce
  contrôle lui-même.
- Ne jamais versionner de secret. Les fichiers versionnés `api/.env`,
  `api/.env.test` et `app/.env` ne doivent contenir que des valeurs vides ou de
  développement, les vraies valeurs vont dans `.env.local` ou l'environnement.
- Ne jamais exposer de mot de passe ni de donnée sensible dans une réponse API.
- Le token JWT reste en cookie `httpOnly`, jamais en `localStorage`.

## Outillage IA

Le projet utilise la marketplace de plugins Claude Code
[ai-dev-flow](https://github.com/anthovallet/ai-dev-flow), déclarée dans
`.claude/settings.json` (profils `symfony` et `js`).

- `guard-shell`, `guard-files`, `secrets-scan` : bloquent les commandes
  destructrices, l'accès aux fichiers de secrets et les commits contenant un secret.
- `git-flow` : impose les conventions Git ci-dessous.
- `review` : boucle de relecture par agents, obligatoire avant une PR non brouillon.
- `token-saver` : limite les lectures et sorties volumineuses.
- `lang-php`, `lang-symfony`, `lang-js` : lint et formatage après chaque édition,
  relecteurs spécialisés.
- `frontend-design` : aide à la conception des interfaces. Il vient du catalogue
  d'Anthropic, et non d'`ai-dev-flow`.

Les hooks s'exécutent avec Node sur la machine hôte. Les outils PHP et JS passent
par les conteneurs Docker, configurés dans `api/.claude/ai-dev-flow.json` et
`app/.claude/ai-dev-flow.json`.

### Installation des plugins

`.claude/settings.json` active les plugins mais ne les télécharge pas : un plugin
exécute du code sur la machine, son installation demande donc un accord local.

1. Installer sur la machine hôte Node 16 ou plus (dans `/usr/bin`, pas via `nvm`),
   le CLI GitHub `gh` authentifié, et rendre `docker` accessible depuis le terminal.
2. Ouvrir le projet dans Claude Code et accepter la confiance du dossier : la
   marketplace est clonée automatiquement.
3. Copier le bloc `enabledPlugins` de `.claude/settings.json` dans
   `.claude/settings.local.json`, qui n'est pas versionné.
4. Recharger la session, puis vérifier dans `/plugins` que les 10 plugins sont actifs. Si
   `frontend-design` manque, l'installer depuis `/plugins`.

## Git

Les règles sont imposées par le plugin `git-flow`.

- `master` est la branche principale, `dev` la branche d'intégration. Aucun
  commit ni push direct sur `dev`, `main` ou `master`.
- Branches : `<type>/<login-github>/<slug>`, par exemple
  `feature/anthovallet/export-pdf`. Types : `feature`, `fix`, `hotfix`,
  `upgrade`, `clean`, `update`, `doc`.
- Commits et titres de PR en français, avec un gitmoji Unicode :
  `✨ (rappels) Ajoute le digest e-mail`, 72 caractères maximum.
- Créer une PR uniquement avec `/git-flow:pr`, après validation de `/review:review`.
  Les PR partent de `dev` et y reviennent.

## Feuille de route

### Livré

- [x] Socle Docker, API REST et client React
- [x] Authentification JWT en cookie et filtrage des données par propriétaire
- [x] Animaux : liste, création, fiche
- [x] Carnet médical : création, édition, suppression (#2), retards
- [x] Soins récurrents : création et génération des échéances (#3)
- [x] Rappels planifiés (#4) et digest e-mail (#5)
- [x] Référentiel de protections, statut par animal et saisie de visite (#6)
- [x] Réponses de `animal_types` et `breeds` réduites (#6)
- [x] Tests de `MedicalPlanRunner`, `ReminderScheduler` et `ReminderSender` (#7, #8)
- [x] Contexte Claude Code et marketplace `ai-dev-flow` (#9)
- [x] Déconnexion (#10)
- [x] Contrôles d'écriture entre comptes sur l'API (#11)
- [x] En-tête, page d'accueil, inscription et thème clair/sombre (#12)
- [x] ESLint sans erreur (#13)
- [x] CI GitHub Actions : PHPUnit avec MySQL, ESLint et build à chaque PR

### En cours : fiabilisation

API

- [x] Validation serveur avec `#[Assert]`
- [x] Tests des providers, processors et extensions : lectures (#17), processors (#18), statuts de protection
- [x] Retirer `PUT` de l'API : il remplace l'objet entier et aucun client ne s'en sert
- [x] Trancher l'unité de `WeightRecord.weight` : grammes, en `int`
- [x] Mettre à jour les correctifs dans les contraintes actuelles (`composer update`)
  et vérifier `composer audit` : plus aucune alerte fin décembre 2026

Frontend

- [x] Mettre à jour les dépendances npm et passer à Node 24 : plus aucune alerte
  `npm audit` fin décembre 2026
- [ ] Page « Mon profil » (entrée masquée dans le menu en attendant)
- [x] Revoir tout le design, pour une identité moins générique
- [x] Compléter l'accueil : suivi du poids, notifications, gestion de la récurrence
- [x] Édition et suppression d'un animal
- [x] Édition et suppression d'un soin récurrent
- [x] Courbe de poids (SVG fait main), avec la réorganisation de la fiche animal :
  une card « Carnet » à onglets À faire / Historique, la courbe en dessous
- [x] Factoriser le formatage des dates dans `utils/dates.js`
- [x] Supprimer le code mort : `App.css`, `src/assets/`, `public/icons.svg`

Dépôt

- [x] Mettre à jour le README : les rappels y sont encore « prévus »
- [ ] Publier `dev` sur `master`, resté au commit initial

### Avant la première version

À traiter dans cet ordre, une fois la refonte du design (#28) fusionnée.

1. Date de renouvellement

- [ ] `MedicalEvent.renewAt`, facultatif : date du prochain soin, fixée à la
  validation. Elle prime sur la fréquence du plan, puis sur la durée par défaut de
  la protection ; absente, le calcul actuel s'applique
- [ ] Soin ponctuel : « Prochain dans… » prérempli avec la durée par défaut, et case
  « Créer l'échéance et me le rappeler », visible et cochée par défaut
- [ ] Soin récurrent : prérempli par la fréquence. Une date modifiée ne décale que la
  prochaine échéance, la fréquence du plan ne change pas
- [ ] Saisie de visite : une date de renouvellement par soin coché
- [x] Corriger le curseur : modifier un ancien soin fait ramène `lastExecutedAt` en
  arrière (`MedicalEventProcessor`)

2. Sécurité du compte, avec la page « Mon profil »

- [ ] Limiter les tentatives de connexion et les inscriptions
- [ ] Vérifier l'adresse e-mail avant d'y envoyer des rappels
- [ ] « Mot de passe oublié »
- [ ] Exiger le mot de passe actuel pour changer d'e-mail ou de mot de passe
- [ ] Suppression de son compte et de ses données par l'utilisateur (RGPD)

3. Logs et supervision, en préprod et en prod

- [ ] Monolog : logs JSON avec identifiant de requête, route, statut et durée ;
  journaliser la cause des échecs d'envoi de rappels
- [ ] Sentry : erreurs Symfony et React, appels HTTP et logs, sans e-mail, cookie ni
  contenu de requête
- [ ] Healthchecks.io : alerte si une commande planifiée ne tourne pas

4. Hébergement et préprod : voir « Mise en production »

5. Review de sécurité complète sur la préprod, juste avant la prod

- [ ] Code, dépendances, HTTPS, en-têtes HTTP, CORS, cookies et `/api/docs`

### Montée de version

- [ ] Symfony 8 : supprimer les dépréciations signalées en 7.4, puis passer les
  contraintes en `8.*`. 7.4 est une LTS (sécurité jusqu'en novembre 2029) : pas
  d'urgence. PHP 8.4, le minimum de Symfony 8, est déjà en place.
- [ ] API Platform 5, en suivant son guide de migration (groupes, processors,
  extensions)
- [ ] Remplacer `#[ApiFilter]` par `#[QueryParameter]`, et les classes `SearchFilter`,
  `OrderFilter`, etc. par `ExactFilter`, `SortFilter`, etc. : dépréciés depuis API
  Platform 4.4, supprimés en 6.0
- [ ] MySQL 8.4 : la 8.0 est dépréciée par Doctrine DBAL et ne sera plus prise en
  charge en DBAL 5. À faire avant la mise en production.

### Mise en production

- [ ] Images Docker de production
- [ ] Choix de l'hébergement, préprod et déploiement continu
- [ ] HTTPS, secrets et cookies sécurisés
- [ ] Fermer `/api/docs` au public
- [ ] Planification des commandes, avec protection contre le chevauchement
- [ ] Fournisseur SMTP de production
- [ ] Sauvegardes MySQL

### Fonctionnalités à venir

- [ ] Notifications push, puis d'autres canaux de rappel (WhatsApp ?)
- [ ] Export PDF du carnet de santé
- [ ] Partage temporaire d'une fiche animal
- [ ] QR code pour l'onboarding en cabinet
- [ ] PWA ou application Capacitor
