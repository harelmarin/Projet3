# Renote – Transformez l'architecture d'une application existante

Renote est une application de prise de notes. Un utilisateur connecté peut :

- créer une note et lui associer un tag ;
- consulter ses notes ;
- supprimer ses notes ;
- créer des tags.

Le projet consiste à faire évoluer cette application monolithique **server-driven** (Laravel + Livewire) vers une architecture **client-driven** :

- un back-end **MVC** respectant les principes **SOLID** ;
- une **API REST** ;
- un front **React** avec state management.

> **Avancement :** étapes 1 et 2 terminées (analyse de l'existant, puis plan de l'architecture MVC et de l'API REST). Le code de l'application n'a pas encore été modifié.
> L'analyse et le plan complets sont dans [docs/architecture.md](docs/architecture.md).

---

## Sommaire

1. [Prérequis](#prérequis)
2. [Lancement rapide](#lancement-rapide)
3. [Architecture](#architecture)
   - [Principes SOLID & STUPID](#principes-solid--stupid)
4. [Arborescence](#arborescence)
5. [Modèle de données](#modèle-de-données)
6. [Routes](#routes)
7. [Sécurité](#sécurité)
8. [Tests](#tests)
9. [Dépannage](#dépannage)
10. [Choix techniques et limites](#choix-techniques-et-limites)

---

## Prérequis

| Outil | Version testée | Remarque |
|---|---|---|
| PHP | 8.4 | **PHP 8.5 ne fonctionne pas** : les versions verrouillées dans `composer.lock` exigent PHP ≤ 8.4 |
| Composer | 2.x | |
| Node.js | 22 ou plus (testé avec 24) | |
| npm | fourni avec Node.js | |

Installation sur macOS avec Homebrew (alternative : [Laravel Herd](https://herd.laravel.com)) :

```bash
brew install php@8.4 composer
```

```bash
brew link --force --overwrite php@8.4
```

---

## Lancement rapide

Toutes les commandes se lancent depuis le dossier `Transformez-l-architecture-d-une-application-existante/`.

**1. Installer les dépendances PHP**

```bash
composer install
```

**2. Créer le fichier d'environnement**

```bash
cp .env.example .env
```

**3. Générer la clé de l'application**

```bash
php artisan key:generate
```

**4. Créer la base SQLite**

```bash
touch database/database.sqlite
```

**5. Créer les tables**

```bash
php artisan migrate
```

**6. Installer les dépendances front**

```bash
npm install
```

**7. Lancer l'application** (serveur PHP, file de jobs et Vite en une seule commande)

```bash
composer run dev
```

Ouvrir ensuite **http://localhost:8000**, puis créer un compte via **Register**.

---

## Architecture

### Architecture actuelle (monolithe server-driven)

```mermaid
flowchart LR
    UI["Navigateur<br>HTML + livewire.js"] -- "GET page" --> R["Routes web"]
    UI -- "POST /livewire/update" --> LW["Composants Livewire / Volt<br>logique + affichage"]
    R --> LW
    LW --> M["Modèles Eloquent<br>User, Note, Tag"]
    M -- "PDO" --> DB[("SQLite")]
```

**Ce qui pose problème :**

- Le serveur génère tout le HTML.
- La logique métier est écrite dans les composants d'interface (`app/Livewire/Notes.php`, `app/Livewire/TagForm.php`).
- Il n'existe **aucune API**.

Le détail (cartographie des fichiers, problèmes, avantages, écart avec la cible) est dans [docs/architecture.md](docs/architecture.md).

### Architecture back-end visée (MVC, à implémenter à l'étape 3)

```mermaid
flowchart LR
    CL["Clients web / mobile"] -- "HTTP REST + JSON<br>cookie ou jeton Sanctum" --> RA["Routes API"]
    RA --> CT["Contrôleurs"]
    CT --> RQ["Form Requests"]
    CT -- "dépend de" --> IF["Interfaces de services"]
    SV["Services métier"] -. "implémente" .-> IF
    SV --> MO["Modèles Eloquent"]
    MO -- "PDO" --> DB[("SQLite")]
    CT --> RS["API Resources<br>{ status, message, data }"]
```

| Couche | Dossier | Rôle |
|---|---|---|
| Routes | `routes/api.php` | Verbe + URL → méthode de contrôleur |
| Contrôleurs | `app/Http/Controllers/Api` | Un cas d'usage par méthode, sans SQL ni règle métier |
| Validation | `app/Http/Requests` | Règles des données entrantes (422) |
| Services | `app/Services` (+ `Contracts/` pour les interfaces) | Logique métier |
| Modèles | `app/Models` | Accès aux données (Eloquent) |
| Représentation JSON | `app/Http/Resources` | Champs exposés par l'API |

### Principes SOLID & STUPID

Ce projet met en pratique la transition d'un code legacy sujet aux anti-patterns **STUPID** vers une architecture propre conforme aux principes **SOLID**.

#### 🟢 Les 5 principes SOLID (bonnes pratiques à respecter)

| Lettre | Principe | Définition simple | Application dans ce projet |
|---|---|---|---|
| **S** | **Single Responsibility** *(Responsabilité unique)* | Une classe ne doit avoir qu'une seule raison de changer. | Découpage net : `NoteController` (gère la requête HTTP), `NoteRequest` (valide), `NoteService` (traite la logique), `NoteResource` (formate le JSON). L'ancien `Notes.php` faisait tout en même temps. |
| **O** | **Open / Closed** *(Ouvert / Fermé)* | Ouvert à l'extension, fermé à la modification. | Possibilité d'ajouter un nouveau type de stockage, d'authentification ou de notification sans devoir modifier le code déjà testé et fonctionnel. |
| **L** | **Liskov Substitution** *(Substitution de Liskov)* | Une sous-classe ou implémentation doit pouvoir remplacer sa classe parente sans casser le système. | Si on remplace `NoteService` par un service de mock pour les tests (ex: `FakeNoteService`), le contrôleur fonctionne à l'identique car ils partagent le même contrat. |
| **I** | **Interface Segregation** *(Ségrégation des interfaces)* | Préférer plusieurs interfaces petites et ciblées plutôt qu'une grosse interface "fourre-tout". | Définir des contrats précis (`NoteServiceInterface`, `TagServiceInterface`) pour ne pas forcer une classe à implémenter des méthodes dont elle n'a pas l'utilité. |
| **D** | **Dependency Inversion** *(Inversion des dépendances)* | Dépendre d'abstractions (interfaces), jamais d'implémentations concrètes. | Injecter `NoteServiceInterface` dans le constructeur du contrôleur au lieu d'appeler statiquement `Note::` ou de faire un `new NoteService()`. |

---

#### 🔴 Les anti-patterns STUPID (mauvaises pratiques à éliminer)

| Lettre | Anti-pattern | Problème généré | Cas rencontré dans l'existant |
|---|---|---|---|
| **S** | **Singleton** | Dépendance globale cachée, état partagé, rend les tests unitaires très difficiles. | Appels statiques directs à outrance (`Auth::id()`, `Note::latest()`, `Tag::all()`) sans injection de dépendances. |
| **T** | **Tight Coupling** *(Couplage fort)* | Les briques sont trop soudées : modifier un composant casse des éléments imprévus ailleurs. | `Notes.php` interroge directement la base de données, manipule la vue et écoute des événements d'autres composants. |
| **U** | **Untestability** *(Intestabilité)* | Code impossible à tester isolément sans démarrer toute l'infrastructure (base, session, vue). | Aucun test unitaire possible sur la logique des notes car celle-ci était enfermée dans un composant Livewire. |
| **P** | **Premature Optimization** *(Optimisation prématurée)* | Complexifier le code inutilement pour un gain hypothétique avant d'avoir mesuré un réel besoin. | *Règle :* garder le code simple, lisible et expressif (KISS) avant de chercher à sur-optimiser. |
| **I** | **Indescriptive Naming** *(Nommage imprécis)* | Noms de variables, fonctions ou classes vagues, abréviations cryptiques. | Utiliser des noms métier explicites (ex: `findUserNotes()` plutôt que `getData()` ou `$n`). |
| **D** | **Duplication** *(Code dupliqué)* | Violation du principe DRY (*Don't Repeat Yourself*), bug corrigé à un endroit mais oublié ailleurs. | Règles de validation écrites en double dans plusieurs composants, chargement de tags répété à l'identique. |

---

## Arborescence

```text
Transformez-l-architecture-d-une-application-existante/
├── app/
│   ├── Http/Controllers/Auth/VerifyEmailController.php   # vérification de l'e-mail (seul vrai contrôleur)
│   ├── Livewire/
│   │   ├── Notes.php            # CRUD des notes : validation, requêtes, affichage
│   │   ├── TagForm.php          # création des tags
│   │   └── Actions/Logout.php   # déconnexion
│   ├── Models/                  # modèles Eloquent : User, Note, Tag
│   └── Providers/               # configuration de l'application et de Volt
├── bootstrap/app.php            # déclaration des fichiers de routes et des middlewares
├── database/
│   ├── migrations/              # structure des tables
│   ├── factories/               # générateurs de données de test
│   └── seeders/                 # jeu de données de démonstration
├── docs/architecture.md         # documentation d'architecture (livrable)
├── resources/
│   ├── css/app.css              # Tailwind
│   ├── js/app.js                # point d'entrée Vite (vide)
│   └── views/
│       ├── dashboard.blade.php  # page qui assemble les composants notes et tags
│       ├── livewire/            # vues Livewire + composants Volt (auth, settings)
│       └── components/          # layouts et composants Blade
├── routes/
│   ├── web.php                  # pages de l'application
│   └── auth.php                 # pages d'authentification
├── tests/                       # tests Pest (authentification, paramètres)
├── composer.json                # dépendances PHP et scripts (dev, test)
└── package.json                 # dépendances front (Vite, Tailwind)
```

---

## Modèle de données

```mermaid
erDiagram
    USERS ||--o{ NOTES : "écrit"
    TAGS ||--o{ NOTES : "classe"
    USERS {
        bigint id PK
        string name
        string email UK
        string password
        timestamp email_verified_at
    }
    NOTES {
        bigint id PK
        bigint user_id FK
        bigint tag_id FK
        text text
        timestamps created_updated
    }
    TAGS {
        bigint id PK
        text name
        timestamps created_updated
    }
```

| Règle | Où elle est appliquée |
|---|---|
| Une note appartient à un utilisateur et a exactement un tag | Migration `notes` (clés étrangères) |
| Un utilisateur ne voit et ne supprime que ses notes | Requêtes filtrées sur `user_id` dans `Notes.php` |
| Nom de tag obligatoire, 50 caractères maximum, unique | Validation dans `TagForm.php` (pas d'index unique en base) |
| Les tags sont communs à tous les utilisateurs | Table `tags` sans `user_id` |
| Supprimer un utilisateur ou un tag supprime ses notes | `onDelete('cascade')` |

---

## Routes

### Pages web existantes

| Méthode | URL | Accès | Rôle |
|---|---|---|---|
| GET | `/` | public | Page d'accueil |
| GET | `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` | invité | Authentification (composants Volt) |
| GET | `/dashboard` | connecté + e-mail vérifié | Notes et tags |
| GET | `/notes`, `/tags` | connecté | Même vue que `/dashboard` |
| GET | `/settings/profile`, `/settings/password`, `/settings/appearance` | connecté | Paramètres du compte |
| POST | `/logout` | connecté | Déconnexion |
| POST | `/livewire/update` | selon le composant | Actions Livewire (ajout et suppression de notes, ajout de tags) |

### API REST

**Planifiée, pas encore implémentée (étape 3).** Toutes les réponses suivront le format `{ status, message, data }`. 🔒 = authentification Sanctum requise.

| Méthode | URL | Rôle | Succès | Erreurs |
|---|---|---|---|---|
| POST | `/api/login` | Obtenir un jeton | 200 | 422, 429 |
| POST | `/api/logout` 🔒 | Révoquer le jeton | 200 | 401 |
| GET | `/api/user` 🔒 | Utilisateur connecté | 200 | 401 |
| GET | `/api/notes` 🔒 | Mes notes | 200 | 401 |
| POST | `/api/notes` 🔒 | Créer une note | 201 | 401, 422 |
| PUT | `/api/notes/{id}` 🔒 | Modifier une de mes notes | 200 | 401, 404, 422 |
| DELETE | `/api/notes/{id}` 🔒 | Supprimer une de mes notes | 200 | 401, 404 |
| GET | `/api/tags` 🔒 | Liste des tags | 200 | 401 |
| POST | `/api/tags` 🔒 | Créer un tag | 201 | 401, 422 |

Le détail (exemples JSON, signification des codes) est dans [docs/architecture.md § 3.b](docs/architecture.md#3b-spécifications-api-rest).

---

## Sécurité

| Mesure | Fournie par |
|---|---|
| Authentification par session et cookie | Starter kit Livewire de Laravel |
| Protection CSRF sur les formulaires | Laravel |
| Limitation à 5 tentatives de connexion | Composant Volt `login` (`RateLimiter`) |
| Mots de passe hachés (bcrypt) | Cast `hashed` du modèle `User` |
| Pages protégées par les middlewares `auth` et `verified` | `routes/web.php` |
| Isolation des notes par utilisateur | Filtre `where('user_id', Auth::id())` |
| Secrets hors du dépôt | `.env` ignoré par Git. `.env.example` ne contient aucune valeur sensible |

---

## Tests

Les pages chargent Vite : lancer d'abord le build front, sinon 8 tests échouent (« Vite manifest not found »).

```bash
npm run build
```

```bash
php artisan test
```

**Couverture :** 27 tests sur l'authentification et les paramètres du compte, **pas** sur les notes ni les tags. Sans `npm run build`, 8 échouent (19 réussis, 63 assertions) ; le résultat avec build reste à confirmer.

**Couverture :** pas encore mesurée. Il faut une extension de couverture (Xdebug ou PCOV), qui n'est pas installée par défaut avec PHP via Homebrew.

---

## Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| `composer install` échoue avec « your php version (8.5…) does not satisfy that requirement » | PHP 8.5 est trop récent pour `composer.lock` | Installer PHP 8.4 (voir [Prérequis](#prérequis)) |
| Avertissement « The lock file is not up to date » | `composer.lock` fourni légèrement décalé de `composer.json` | Sans conséquence, l'installation se termine |
| `php artisan db:seed` : `Class "Database\Seeders\Tag" not found` | Il manque des `use` dans `DatabaseSeeder.php` (bug du code fourni, corrigé plus tard) | Créer un compte via **Register** |
| Page blanche ou styles absents | Vite n'est pas lancé | Utiliser `composer run dev`, ou `npm run build` |
| `Database file at path [...] does not exist` | Base SQLite non créée | `touch database/database.sqlite`, puis `php artisan migrate` |

---

## Choix techniques et limites

| Choix | Justification |
|---|---|
| Documentation en Markdown et diagrammes Mermaid | Versionnés avec le code, affichés directement par GitHub, faciles à tenir à jour à chaque étape |
| PHP 8.4 | Version minimale exigée par les spécifications techniques, compatible avec les dépendances verrouillées |
| Code existant non modifié aux étapes 1 et 2 | Consigne : analyser et planifier avant de refactoriser |
| MVC + couche Services | Contrôleurs fins, logique métier réutilisable par l'API et par Livewire pendant la transition |
| Interfaces de services liées dans `AppServiceProvider` | Inversion de dépendance (D de SOLID) : les contrôleurs dépendent d'abstractions |
| Pas de couche Repository | Eloquent joue déjà ce rôle ; une couche de plus serait de la sur-ingénierie |
| Sanctum (cookie pour le front web, jeton pour les autres clients) | Paquet officiel de Laravel, il couvre le web et le mobile |
| `DELETE` répond 200 avec `data: null` | Un `204` n'a pas de corps et casserait le format `{ status, message, data }` |

**Limites actuelles :**
- pas d'API ;
- logique métier dans les composants d'interface ;
- pas de tests sur les notes et les tags ;
- seeder cassé ;
- tags partagés entre tous les utilisateurs.

Ces points sont traités dans les étapes suivantes.

**Pistes d'améliorations futures (Backlog hors périmètre immédiat) :**
- **Versionnement de l'API (`/api/v1`)** : non requis pour le premier client web, mais **indispensable** avant la publication de l'application mobile pour éviter de casser les anciennes versions en circulation (*breaking changes*).
- **Pagination des notes (`cursorPaginate`)** : non bloquant pour de petits volumes, mais **essentiel pour la scalabilité** et l'économie de bande passante mobile dès que les utilisateurs créent de nombreuses notes.
- **Isolation des tags par utilisateur** : ajout d'un `user_id` sur les tags pour garantir la confidentialité entre utilisateurs.
