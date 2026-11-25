# Renote – Transformez l'architecture d'une application existante

Renote est une application de prise de notes. Un utilisateur connecté peut :

- créer une note et lui associer un tag ;
- consulter ses notes, les modifier (via l'API) et les supprimer ;
- créer des tags ;
- gérer son compte : profil, mot de passe, suppression.

Un visiteur peut créer un compte, se connecter, ou réinitialiser son mot de passe s'il l'a oublié.

Le projet consiste à faire évoluer cette application monolithique **server-driven** (Laravel + Livewire) vers une architecture **client-driven** :

- un back-end **MVC** respectant les principes **SOLID** ;
- une **API REST** ;
- un front **React** avec state management.

> **Avancement :** exercice 1 terminé et exercice 2 commencé (étapes 1 et 2) : analyse de l'existant, plan de l'architecture, refactorisation du back-end en MVC + SOLID avec une API REST (voir [API REST](#api-rest)), documentation d'architecture du back-end, analyse du front existant (voir [Front-end existant](#front-end-existant)), puis conception du front React avec son state management (voir [Front-end cible](#front-end-cible)). L'interface Livewire d'origine fonctionne toujours et utilise les mêmes services que l'API. Le front React sera réalisé à l'étape 3 de l'exercice 2.
> L'analyse et le plan complets sont dans [docs/architecture.md](docs/architecture.md), exportés dans le modèle OpenClassrooms : [docs/architecture.odt](docs/architecture.odt).

---

## Sommaire

1. [Prérequis](#prérequis)
2. [Lancement rapide](#lancement-rapide)
3. [Architecture](#architecture)
   - [Front-end existant](#front-end-existant)
   - [Front-end cible](#front-end-cible)
   - [Principes SOLID & STUPID](#principes-solid--stupid)
4. [Arborescence](#arborescence)
5. [Modèle de données](#modèle-de-données)
6. [Routes](#routes)
7. [API REST](#api-rest)
8. [Sécurité](#sécurité)
9. [Tests](#tests)
10. [Dépannage](#dépannage)
11. [Choix techniques et limites](#choix-techniques-et-limites)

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

**3 bis. Générer le secret des jetons JWT** (écrit `JWT_SECRET` dans `.env`)

```bash
php artisan jwt:secret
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

### Front-end existant

L'interface est produite par le serveur PHP : vues Blade, composants Livewire (`app/Livewire/Notes.php`, `TagForm.php`), pages Volt du starter kit (`resources/views/livewire/auth/*`, `settings/*`), composants visuels Flux UI. Le seul JavaScript est celui de Livewire (Alpine.js inclus) : `resources/js/app.js` est vide.

| Ce qu'on observe | Conséquence |
|---|---|
| Un clic « Add Note » envoie à `POST /livewire/update` tout l'état du composant et reçoit tout son HTML (plus de 2 Ko), avec 7 requêtes SQL | Lourd et dépendant du réseau. Le même ajout par l'API : `{ text, tag_id }` envoyé, 4 requêtes SQL, 201 octets de JSON reçus |
| Les pages Volt de compte contiennent encore leur propre logique (`Auth::attempt`, `Hash::make`, `User::create`…) | Doublon avec `AuthService` et `ProfileService`, qui la portent déjà pour l'API |
| `TagForm` prévient `Notes` par un événement global (`tagCreated`) | Communication cachée entre composants |
| Gabarits du starter kit dupliqués ou jamais utilisés | Code mort à supprimer |

### Front-end cible

Le front React sera dans `resources/js`, chargé par une seule vue Blade et migré page par page. Il ne parle au back-end que par l'API (JSON + JWT), comme une application mobile ; toute la logique métier reste dans les services. Pour le front web, le jeton voyagera dans un cookie `HttpOnly` posé par le serveur (voir [Authentification par jeton JWT](#authentification-par-jeton-jwt)).

| Choix | Rôle |
|---|---|
| **Redux Toolkit** (pattern Flux) | Un store unique : utilisateur connecté dans `authSlice` (le jeton reste dans le cookie, illisible par JavaScript) |
| **RTK Query** | Appels à l'API, cache des notes et des tags, rechargement après une modification, déconnexion sur 401 |
| **React Router** | Une URL par page, routes protégées |
| Dossiers `ui/`, `store/`, `services/` | Affichage, état, échanges avec l'API |

```mermaid
flowchart LR
    UI["UI (ui/)"] -- "action" --> ST["Store Redux<br>authSlice + RTK Query"]
    ST -- "HTTP + JSON, cookie HttpOnly" --> API["API /api/v1"]
    API -- "{ status, message, data }" --> ST
    ST -- "selectors" --> UI
```

Détail (organisation des fichiers, flux de données, justification) : [docs/architecture.md](docs/architecture.md), sections 3.a, 3.c, 4.2 et 5.

### Architecture back-end (MVC + services, implémentée à l'étape 3 de l'exercice 1)

```mermaid
flowchart LR
    CL["Clients web / mobile"] -- "HTTP REST + JSON<br>jeton JWT" --> RA["Routes API"]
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
| **O** | **Open / Closed** *(Ouvert / Fermé)* | Ouvert à l'extension, fermé à la modification. | On change d'implémentation sans toucher au contrôleur : une ligne dans `AppServiceProvider` (ou `bind()` dans un test) branche un autre `NoteService`. Les endpoints de compte ont été ajoutés en **nouveaux fichiers** (`ProfileController`, `ProfileService`) sans modifier les notes ni les tags. Limite : `AuthServiceInterface` a dû être agrandie pour l'inscription et le reset. |
| **L** | **Liskov Substitution** *(Substitution de Liskov)* | Une sous-classe ou implémentation doit pouvoir remplacer sa classe parente sans casser le système. | Toute implémentation de `NoteServiceInterface` doit respecter son contrat : mêmes types, et mêmes exceptions (`ModelNotFoundException` quand la note n'appartient pas à l'utilisateur). Démonstration : `tests/Feature/Api/NoteServiceSubstitutionTest.php` remplace `NoteService` par un `FakeNoteService` ; le contrôleur répond à l'identique (200, 201, 404). |
| **I** | **Interface Segregation** *(Ségrégation des interfaces)* | Préférer plusieurs interfaces petites et ciblées plutôt qu'une grosse interface "fourre-tout". | Quatre petites interfaces par sujet dans `app/Services/Contracts/` : notes (4 méthodes), tags (2), profil (3), accès (5). Chaque contrôleur ne dépend que de ce qu'il utilise : `TagController` ne voit que `TagServiceInterface`. |
| **D** | **Dependency Inversion** *(Inversion des dépendances)* | Dépendre d'abstractions (interfaces), jamais d'implémentations concrètes. | Les contrôleurs reçoivent leurs interfaces de services par le constructeur ; les composants Livewire les reçoivent dans `boot()` (Livewire ne résout pas le constructeur). `AuthService` reçoit des interfaces du framework (guard JWT, *password broker*, répartiteur d'événements) au lieu des façades. Plus aucun appel statique `Note::`, `Tag::`, `Auth::` ou `Password::` dans les services et contrôleurs. |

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
│   ├── Exceptions/ApiExceptionRenderer.php   # erreurs api/* au format { status, message, data }
│   ├── OpenApi/                 # spécification Swagger (attributs), sans toucher aux contrôleurs
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/             # AuthController, ProfileController, NoteController, TagController
│   │   │   ├── Concerns/ApiResponse.php   # format de réponse commun
│   │   │   └── Auth/VerifyEmailController.php   # vérification de l'e-mail
│   │   ├── Requests/            # LoginRequest, RegisterRequest, ForgotPasswordRequest, ResetPasswordRequest,
│   │   │                        # UpdateProfileRequest, UpdatePasswordRequest, DeleteAccountRequest, NoteRequest, StoreTagRequest
│   │   └── Resources/           # UserResource, NoteResource, TagResource
│   ├── Services/
│   │   ├── Contracts/           # interfaces : Auth, Profile, Note, Tag
│   │   └── AuthService.php, ProfileService.php, NoteService.php, TagService.php   # règles métier
│   ├── Livewire/
│   │   ├── Notes.php            # interface des notes, délègue aux services
│   │   ├── TagForm.php          # interface des tags, délègue au service
│   │   └── Actions/Logout.php   # déconnexion
│   ├── Models/                  # modèles Eloquent : User, Note, Tag
│   └── Providers/               # AppServiceProvider : liaison interface → service
├── bootstrap/app.php            # routes, rendu JSON des erreurs api/*
├── database/
│   ├── migrations/              # structure des tables
│   ├── factories/               # générateurs de données de test
│   └── seeders/                 # jeu de données de démonstration
├── docs/
│   ├── architecture.md          # documentation d'architecture (source, Markdown + Mermaid)
│   ├── architecture.odt         # la même, dans le modèle OpenClassrooms (livrable)
│   └── bruno/                   # collection Bruno pour tester l'API à la main
├── resources/
│   ├── css/app.css              # Tailwind
│   ├── js/app.js                # point d'entrée Vite (vide)
│   └── views/
│       ├── dashboard.blade.php  # page qui assemble les composants notes et tags
│       ├── livewire/            # vues Livewire + composants Volt (auth, settings)
│       └── components/          # layouts et composants Blade
├── routes/
│   ├── web.php                  # pages de l'application
│   ├── api.php                  # API REST (préfixe /api/v1)
│   └── auth.php                 # pages d'authentification
├── tests/                       # tests Pest (authentification, paramètres, API dans Feature/Api)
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
        string name UK "50 caractères max"
        timestamps created_updated
    }
```

La table technique `password_reset_tokens` (déjà présente à l'origine) garde les jetons de réinitialisation du mot de passe. L'authentification JWT n'utilise aucune table.

| Règle | Où elle est appliquée |
|---|---|
| Une note appartient à un utilisateur et a exactement un tag | Migration `notes` (clés étrangères) |
| Un utilisateur ne voit, ne modifie et ne supprime que ses notes | `NoteService` ne cherche que dans `$user->notes()` (la note d'un autre répond 404) |
| Nom de tag obligatoire, 50 caractères maximum, unique | Validation dans `StoreTagRequest` + index unique `tags_name_unique` en base (migration `add_unique_name_to_tags_table`) |
| Les tags sont communs à tous les utilisateurs | Table `tags` sans `user_id` |
| Supprimer un utilisateur ou un tag supprime ses notes | `onDelete('cascade')` |

---

## Routes

### Pages web existantes

| Méthode | URL | Accès | Rôle |
|---|---|---|---|
| GET | `/` | public | Page d'accueil |
| GET | `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` | invité | Authentification (composants Volt) |
| GET | `/dashboard` | connecté (le middleware `verified` est présent mais inactif : `MustVerifyEmail` est commenté dans `User.php`) | Notes et tags |
| GET | `/notes`, `/tags` | connecté | Même vue que `/dashboard` |
| GET | `/settings/profile`, `/settings/password`, `/settings/appearance` | connecté | Paramètres du compte |
| GET | `/verify-email`, `/confirm-password` | connecté | Pages présentes mais **jamais déclenchées** dans l'app fournie (voir `docs/architecture.md` §1.1) |
| POST | `/logout` | connecté | Déconnexion |
| POST | `/livewire/update` | selon le composant | Actions Livewire (ajout et suppression de notes, ajout de tags) |

### Routes de l'API

Voir la section [API REST](#api-rest).

---

## API REST

Toutes les URL commencent par `/api/v1` : l'API est versionnée, pour pouvoir ajouter une `/v2` sans casser les applications mobiles déjà installées. Les routes marquées 🔒 exigent d'être authentifié. Le détail d'architecture est dans [docs/architecture.md § 3.b](docs/architecture.md#3b-spécifications-api-rest).

### Utiliser l'API

**1. Préparer des données de démonstration** (crée l'utilisateur `test@example.com`, mot de passe `password`). **Attention : efface la base.**

```bash
php artisan migrate:fresh --seed
```

**2. Lancer le serveur** sur http://localhost:8000

```bash
composer run dev
```

**3. Obtenir un jeton**

```bash
curl -s -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"test@example.com","password":"password"}' \
  http://localhost:8000/api/v1/login
```

**4. L'envoyer à chaque requête** dans l'en-tête `Authorization: Bearer <jeton>`.

```bash
curl -s -H "Accept: application/json" -H "Authorization: Bearer <jeton>" \
  http://localhost:8000/api/v1/notes
```

Toujours envoyer `Accept: application/json`.

### Authentification par jeton JWT

Tous les clients (front React, application mobile, Bruno, curl, service externe) s'authentifient de la même façon :

- `POST /api/v1/login` renvoie un **jeton JWT** signé, valable **60 minutes** (`JWT_TTL` dans `.env`) ;
- chaque requête protégée l'envoie dans `Authorization: Bearer <jeton>` ;
- après 60 minutes, l'API répond `401` : il faut se reconnecter ;
- `POST /api/v1/logout` met le jeton en liste noire : il est refusé ensuite.

**Prévu pour le front React (exercice 2, étape 3) :** le même jeton sera aussi posé par le serveur dans un cookie `HttpOnly`, `Secure`, `SameSite=Strict`, que le navigateur renverra tout seul. JavaScript ne pourra pas le lire (protection contre le vol par une faille XSS) et `SameSite` bloque la faille CSRF. Le mobile, Bruno et curl gardent l'en-tête Bearer : même jeton, même guard, seul le transport change.

`POST /api/v1/login` est limité à **5 tentatives par minute et par adresse IP** (réponse `429`).

### Format de réponse commun

Toutes les réponses, **erreurs comprises**, ont trois champs : `status` (`success` ou `error`), `message`, `data`.

```json
{
  "status": "success",
  "message": "Note created.",
  "data": {
    "id": 11,
    "text": "Acheter du pain",
    "tag": { "id": 1, "name": "Perso" },
    "created_at": "2026-11-02T15:50:43.000000Z",
    "updated_at": "2026-11-02T15:50:43.000000Z"
  }
}
```

Erreur de validation (`422`) : les messages par champ sont dans `data.errors`.

```json
{
  "status": "error",
  "message": "The given data was invalid.",
  "data": { "errors": { "text": ["The text field is required."] } }
}
```

Autres erreurs : `data` vaut `null`, par exemple `{ "status": "error", "message": "Unauthenticated.", "data": null }`.

### Endpoints

| Méthode | URL | Rôle | Corps JSON | Succès | Erreurs |
|---|---|---|---|---|---|
| POST | `/api/v1/register` | Créer un compte (connecté directement) | `name`, `email`, `password`, `password_confirmation` | 201 : `data.token` et `data.user` | 422 |
| POST | `/api/v1/login` | Obtenir un jeton | `email`, `password` | 200 : `data.token` et `data.user` | 422, 429 |
| POST | `/api/v1/forgot-password` | Recevoir un lien de réinitialisation par e-mail | `email` | 200, `data: null` (même réponse si le compte n'existe pas) | 422 |
| POST | `/api/v1/reset-password` | Nouveau mot de passe avec le jeton du lien | `token`, `email`, `password`, `password_confirmation` | 200, `data: null` | 422 |
| POST | `/api/v1/logout` 🔒 | Invalider le jeton courant (liste noire) | — | 200, `data: null` | 401 |
| GET | `/api/v1/user` 🔒 | Utilisateur connecté (`id`, `name`, `email`) | — | 200 | 401 |
| PUT | `/api/v1/user` 🔒 | Modifier mon nom et mon e-mail | `name`, `email` | 200 | 401, 422 |
| PUT | `/api/v1/user/password` 🔒 | Changer mon mot de passe | `current_password`, `password`, `password_confirmation` | 200, `data: null` | 401, 422 |
| DELETE | `/api/v1/user` 🔒 | Supprimer mon compte et mes notes (jeton invalidé) | `password` | 200, `data: null` | 401, 422 |
| GET | `/api/v1/notes` 🔒 | Mes notes avec leur tag, de la plus récente à la plus ancienne | — | 200 | 401 |
| POST | `/api/v1/notes` 🔒 | Créer une note | `text`, `tag_id` | 201 | 401, 422 |
| PUT | `/api/v1/notes/{id}` 🔒 | Modifier une de mes notes | `text`, `tag_id` | 200 | 401, 404, 422 |
| DELETE | `/api/v1/notes/{id}` 🔒 | Supprimer une de mes notes | — | 200, `data: null` | 401, 404 |
| GET | `/api/v1/tags` 🔒 | Liste des tags | — | 200 | 401 |
| POST | `/api/v1/tags` 🔒 | Créer un tag | `name` | 201 | 401, 422 |

**Règles de validation**

| Champ | Règle |
|---|---|
| `email` | obligatoire, e-mail valide ; à l'inscription et au changement de profil : 255 caractères au plus, en minuscules, unique |
| `password` | obligatoire ; à l'inscription, à la réinitialisation et au changement : 8 caractères au moins, confirmé par `password_confirmation` |
| `name` (utilisateur) | obligatoire, 255 caractères au plus |
| `current_password` | obligatoire, doit être le mot de passe actuel (aussi pour `password` à la suppression du compte) |
| `token` | obligatoire : jeton reçu dans le lien de l'e-mail, valable 60 minutes, utilisable une seule fois |
| `text` | obligatoire, texte |
| `tag_id` | obligatoire, entier, doit être l'identifiant d'un tag existant |
| `name` (tag) | obligatoire, 50 caractères au plus, unique |

### Codes HTTP

| Code | Quand |
|---|---|
| 200 OK | Lecture, modification, suppression ou connexion réussie |
| 201 Created | Création d'un compte, d'une note ou d'un tag |
| 401 Unauthorized | Jeton absent, invalide, expiré ou déconnecté |
| 404 Not Found | Route ou identifiant inconnu, ou **note d'un autre utilisateur** (son existence n'est pas révélée). Un identifiant non numérique répond aussi 404 |
| 405 Method Not Allowed | Verbe HTTP non prévu sur cette URL |
| 422 Unprocessable Content | Données invalides, mot de passe actuel incorrect, jeton de réinitialisation invalide ou expiré |
| 429 Too Many Requests | Plus de 5 tentatives de connexion par minute |
| 500 Internal Server Error | Erreur inattendue : message générique « Server error. », sans détail technique |

`DELETE` répond **200** avec `data: null` et non 204, car un 204 n'a pas de corps et casserait le format commun.

### Exemples

**Créer une note**

```bash
curl -s -H "Accept: application/json" -H "Authorization: Bearer <jeton>" \
  -H "Content-Type: application/json" \
  -d '{"text":"Acheter du pain","tag_id":1}' \
  http://localhost:8000/api/v1/notes
```

Réponse `201` : voir [Format de réponse commun](#format-de-réponse-commun).

**Modifier une note**

```bash
curl -s -X PUT -H "Accept: application/json" -H "Authorization: Bearer <jeton>" \
  -H "Content-Type: application/json" \
  -d '{"text":"Acheter du pain complet","tag_id":1}' \
  http://localhost:8000/api/v1/notes/11
```

**Supprimer une note**

```bash
curl -s -X DELETE -H "Accept: application/json" -H "Authorization: Bearer <jeton>" \
  http://localhost:8000/api/v1/notes/11
```

Réponse `200` : `{"status":"success","message":"Note deleted.","data":null}`. Si la note appartient à un autre utilisateur : `404` `{"status":"error","message":"Not Found","data":null}`.

**Créer un compte**

```bash
curl -s -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"name":"Alice","email":"alice@example.com","password":"password123","password_confirmation":"password123"}' \
  http://localhost:8000/api/v1/register
```

Réponse `201` avec `data.token` : le compte est connecté directement.

**Réinitialiser un mot de passe**

1. Demander le lien :

```bash
curl -s -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"test@example.com"}' \
  http://localhost:8000/api/v1/forgot-password
```

2. En développement (`MAIL_MAILER=log`), l'e-mail n'est pas envoyé : il est écrit dans `storage/logs/laravel.log`. Le jeton est la fin du lien `…/reset-password/<jeton>?email=…`.
3. Choisir le nouveau mot de passe :

```bash
curl -s -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"token":"<jeton>","email":"test@example.com","password":"new-password","password_confirmation":"new-password"}' \
  http://localhost:8000/api/v1/reset-password
```

### Données exposées

Les réponses ne contiennent **jamais** de mot de passe, de jeton enregistré ni de `user_id`. Un utilisateur ne voit et ne modifie que ses propres notes.

### Documentation Swagger

Avec le serveur lancé, ouvrir **http://localhost:8000/api/documentation** : la page liste les 15 routes, leurs corps attendus et leurs réponses.

1. Ouvrir `POST /api/v1/login`, cliquer sur **Try it out**, puis **Execute** (l'exemple contient l'utilisateur du seed).
2. Copier `data.token` de la réponse, cliquer sur **Authorize** et le coller.
3. Les routes 🔒 s'exécutent ensuite avec ce jeton.

La spécification est écrite en attributs PHP dans `app/OpenApi/` (les contrôleurs n'en contiennent aucun). Avec `L5_SWAGGER_GENERATE_ALWAYS=true` (valeur de `.env.example`), elle est régénérée à chaque ouverture de la page. Sinon :

```bash
php artisan l5-swagger:generate
```

Le fichier généré (`storage/api-docs/api-docs.json`) n'est pas versionné.

### Tester l'API

| Moyen | Comment |
|---|---|
| Swagger | http://localhost:8000/api/documentation, bouton **Try it out** |
| Tests automatisés | `php artisan test` : le dossier `tests/Feature/Api` couvre chaque endpoint (succès, 401, 404, 422, 429) |
| Collection Bruno | Ouvrir le dossier `docs/bruno/` dans Bruno, choisir l'environnement `local`, puis lancer les requêtes dans l'ordre (ou « Run » sur la collection). Le login garde le jeton en mémoire pour les requêtes suivantes, sans l'écrire dans un fichier. Les requêtes dépendent les unes des autres : `01-login` crée la variable `token`, `04-create-tag` crée `tagId`, `07-create-note` crée `noteId`, `15-register` crée `accountToken` (scripts `bru.setVar`). Lancées seules, les suivantes échouent : utiliser l'ordre ou « Run ». Pour ouvrir la collection, utiliser **Open Collection** sur le dossier `docs/bruno` (pas « Import », réservé aux fichiers Postman ou OpenAPI). En ligne de commande, depuis `docs/bruno/` : `npx @usebruno/cli@4.3.0 run --env local` (23 requêtes, 33 assertions, dont le parcours complet d'un compte : inscription, profil, mot de passe, suppression) |

---

## Sécurité

| Mesure | Fournie par |
|---|---|
| Authentification par session et cookie (interface web) | Starter kit Livewire de Laravel |
| Authentification de l'API par jeton JWT (60 minutes, liste noire au logout) | `php-open-source-saver/jwt-auth`, guard `api`, middleware `auth:api` |
| Protection CSRF sur les formulaires | Laravel |
| Limitation à 5 tentatives de connexion | Composant Volt `login` (`RateLimiter`) pour le web ; middleware `throttle:5,1` pour `POST /api/v1/login` |
| Mots de passe hachés (bcrypt) | Cast `hashed` du modèle `User` |
| Pages protégées par les middlewares `auth` et `verified` | `routes/web.php` |
| Routes de l'API protégées | `auth:api` dans `routes/api.php` |
| Isolation des notes par utilisateur | `NoteService` ne cherche que dans `$user->notes()` : la note d'un autre utilisateur répond 404 |
| Aucune donnée sensible exposée | `UserResource`, `NoteResource` et `TagResource` listent explicitement les champs (pas de mot de passe ni de `user_id`) |
| Pas de fuite d'erreur technique | `ApiExceptionRenderer` : message générique pour les erreurs 500 |
| Pas d'injection de `user_id` | Les services reçoivent `validated()` (champs validés seulement) |
| Pas de révélation des comptes inscrits | `POST /api/v1/forgot-password` répond toujours la même chose, que l'e-mail existe ou non |
| Mot de passe redemandé pour les actions sensibles | `PUT /api/v1/user/password` et `DELETE /api/v1/user` exigent le mot de passe actuel : un jeton volé ne suffit pas |
| Jeton de réinitialisation sûr | Généré par Laravel, enregistré chiffré, valable 60 minutes et utilisable une seule fois |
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

**Couverture :** 86 tests : pages d'authentification et de paramètres du compte d'origine (27) et API REST (59, dans `tests/Feature/Api`, dont 2 qui substituent le service par un faux). Avec `npm run build` : 86 réussis (292 assertions). Sans build, les 8 tests qui affichent une page échouent.

**Couverture de code :** pas encore mesurée. Il faut une extension de couverture (Xdebug ou PCOV), qui n'est pas installée par défaut avec PHP via Homebrew.

---

## Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| `composer install` échoue avec « your php version (8.5…) does not satisfy that requirement » | PHP 8.5 est trop récent pour `composer.lock` | Installer PHP 8.4 (voir [Prérequis](#prérequis)) |
| Avertissement « The lock file is not up to date » | `composer.lock` fourni légèrement décalé de `composer.json` | Sans conséquence, l'installation se termine |
| Page blanche ou styles absents | Vite n'est pas lancé | Utiliser `composer run dev`, ou `npm run build` |
| `Database file at path [...] does not exist` | Base SQLite non créée | `touch database/database.sqlite`, puis `php artisan migrate` |
| `401` avec un jeton qui marchait | Jeton expiré (60 minutes) ou invalidé par un logout | Se reconnecter avec `POST /api/v1/login` |
| `Secret is not set` ou erreur JWT | `JWT_SECRET` absent du `.env` | `php artisan jwt:secret` |
| `php artisan migrate` échoue sur `tags_name_unique` | La base contient déjà deux tags du même nom (ancien seed) | `php artisan migrate:fresh --seed` (efface la base) |

---

## Choix techniques et limites

| Choix | Justification |
|---|---|
| Documentation en Markdown et diagrammes Mermaid | Versionnés avec le code, affichés directement par GitHub, faciles à tenir à jour à chaque étape |
| PHP 8.4 | Version minimale exigée par les spécifications techniques, compatible avec les dépendances verrouillées |
| Code existant non modifié aux étapes 1 et 2 de chaque exercice | Consigne : analyser et planifier avant de refactoriser |
| MVC + couche Services | Contrôleurs fins, logique métier réutilisable par l'API et par Livewire pendant la transition |
| `ApiExceptionRenderer` séparé de `bootstrap/app.php` | Le fichier de configuration reste fin et le format d'erreur n'est défini qu'à un endroit (le trait `ApiResponse`) |
| `AuthService` derrière `AuthServiceInterface` | Le contrôleur d'authentification ne touche pas aux jetons : il dépend d'une interface (D de SOLID) |
| `TagService` reçoit le modèle `Tag` par son constructeur | Aucun appel statique `Tag::` dans la logique métier, sans ajouter de couche Repository |
| Interfaces de services liées dans `AppServiceProvider` | Inversion de dépendance (D de SOLID) : les contrôleurs dépendent d'abstractions |
| Pas de couche Repository | Eloquent joue déjà ce rôle ; une couche de plus serait de la sur-ingénierie |
| JWT pour l'authentification de l'API | Un seul mécanisme, sans session, pour tous les clients (web, mobile, services externes). Jeton signé de 60 minutes, mis en liste noire au logout |
| Jeton du front web dans un cookie `HttpOnly` (décidé à l'étape 2 de l'exercice 2) | Illisible par JavaScript, donc protégé du vol par XSS ; `SameSite=Strict` bloque la faille CSRF. Le jeton dans le store ou dans `sessionStorage` a été écarté (lisible par un script injecté), comme le refresh token (inutile avec un front sur la même adresse que l'API) |
| Swagger avec L5-Swagger, attributs dans `app/OpenApi/` | Page Swagger UI servie par l'application ; la documentation a ses propres fichiers, les contrôleurs restent fins |
| API versionnée en `/api/v1` | Ajouter une `/v2` plus tard sans casser les clients mobiles déjà installés |
| Index unique sur le nom des tags | La base refuse les doublons, même si deux requêtes arrivent en même temps |
| `DELETE` répond 200 avec `data: null` | Un `204` n'a pas de corps et casserait le format `{ status, message, data }` |
| Endpoints de compte (inscription, mot de passe oublié, profil, suppression) | Les spécifications exigent que toutes les fonctionnalités restent présentes : elles doivent passer par l'API avant que React remplace les pages Livewire |
| E-mails écrits dans le log (`MAIL_MAILER=log`) | Réglage d'origine, suffisant en développement ; un vrai envoi ne demande qu'un changement du `.env` |
| Pas d'endpoint pour la vérification d'e-mail, la confirmation du mot de passe et l'apparence | Vérification désactivée dans l'app fournie (`MustVerifyEmail` commenté) ; confirmation inactive (aucune route n'utilise le middleware `password.confirm`), et l'API redemande le mot de passe ; apparence gérée par le navigateur |
| Futur front React dans `resources/js` (décidé à l'étape 1 de l'exercice 2) | Migration page par page : React et Livewire cohabitent pendant la transition. Le Vite existant est réutilisé, et le front reste client-driven (il ne passe que par l'API) |
| Redux Toolkit + RTK Query pour le state management (exercice 2, étape 2) | Solution standard recommandée par l'énoncé : un store unique, et les appels à l'API avec leur cache sans code à écrire. Zustand écarté (pas de gestion des appels ni du cache), MobX écarté (état modifiable directement, plus difficile à suivre) |

**Limites actuelles :**
- le front reste Livewire : React arrive aux étapes suivantes ;
- le lien de l'e-mail de réinitialisation ouvre encore la page Livewire ; il pointera vers la page React à l'étape 3 de l'exercice 2 (route web `password.reset` qui renvoie la vue de React, ou `ResetPassword::createUrlUsing`) ;
- les jetons JWT ne se rafraîchissent pas : après 60 minutes, il faut se reconnecter ;
- tags partagés entre tous les utilisateurs ;
- pas de pagination : toutes les notes sont chargées d'un coup.
