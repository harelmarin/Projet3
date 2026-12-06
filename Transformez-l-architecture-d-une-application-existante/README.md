# Renote – Transformez l'architecture d'une application existante

Renote est une application de prise de notes. Un utilisateur connecté peut :

- créer une note et lui associer un tag ;
- consulter ses notes, les modifier et les supprimer ;
- créer des tags ;
- gérer son compte : profil, mot de passe, suppression.

Un visiteur peut créer un compte, se connecter, ou réinitialiser son mot de passe s'il l'a oublié.

Le projet a fait évoluer cette application monolithique **server-driven** (Laravel + Livewire) vers une architecture **client-driven** :

- un back-end **MVC** respectant les principes **SOLID** ;
- une **API REST** ;
- un front **React** avec state management.

> **Avancement :** refonte terminée. Le back-end est en MVC + SOLID et expose une [API REST](#api-rest) protégée par JWT ; le front est une application [React](#front-end-react) (Redux Toolkit + RTK Query) qui ne passe que par cette API ; l'interface Livewire d'origine a été supprimée.
> Analyse, plan, schémas et justification des choix : [docs/architecture.md](docs/architecture.md), exportée dans le modèle OpenClassrooms : [docs/architecture.odt](docs/architecture.odt).

---

## Sommaire

1. [Prérequis](#prérequis)
2. [Lancement rapide](#lancement-rapide)
3. [Architecture](#architecture)
   - [Front-end React](#front-end-react)
   - [Principes SOLID & STUPID](#principes-solid--stupid)
4. [Arborescence](#arborescence)
5. [Modèle de données](#modèle-de-données)
6. [Routes](#routes)
7. [API REST](#api-rest)
8. [Sécurité](#sécurité)
9. [Tests](#tests)
   - [Couverture de code](#couverture-de-code)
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

**3 bis. Générer le secret des jetons JWT** (écrit `JWT_SECRET` dans `.env` ; `--force` évite la question de confirmation, posée parce que la ligne `JWT_SECRET=` existe déjà, même vide)

```bash
php artisan jwt:secret --force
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

Ouvrir ensuite **http://localhost:8000**, puis créer un compte via **Register**. Pour un compte de démonstration (`test@example.com`, mot de passe `password`, avec 20 tags) : `php artisan migrate:fresh --seed` (efface la base).

---

## Architecture

### Architecture de base (avant la refonte)

```mermaid
flowchart LR
    UI["Navigateur<br>HTML + livewire.js"] -- "GET page" --> R["Routes web"]
    UI -- "POST /livewire/update" --> LW["Composants Livewire / Volt<br>logique + affichage"]
    R --> LW
    LW --> M["Modèles Eloquent<br>User, Note, Tag"]
    M -- "PDO" --> DB[("SQLite")]
```

Le serveur générait tout le HTML, la logique métier était écrite dans les composants d'interface (`Notes.php`, `TagForm.php`) et il n'existait **aucune API**. Un clic « Add Note » renvoyait tout l'état du composant et tout son HTML (7 requêtes SQL), et les composants communiquaient par un événement caché (`tagCreated`).

### Architecture cible (réalisée)

```mermaid
flowchart LR
    subgraph NAV["Navigateur"]
        REACT["Front React<br>ui/ · store/ · services/"]
    end
    MOB["App mobile, Bruno, Swagger"]
    subgraph BACK["Laravel"]
        API["API REST /api/v1<br>contrôleurs · Form Requests · Resources"]
        SV["Services<br>(derrière des interfaces)"]
        MO["Modèles Eloquent"]
    end
    DB[("SQLite")]
    REACT -- "HTTP + JSON<br>cookie HttpOnly (JWT)" --> API
    MOB -- "HTTP + JSON<br>Authorization: Bearer" --> API
    API --> SV --> MO -- "PDO" --> DB
```

Le front et le back ne communiquent **que** par l'API. Laravel sert une seule page HTML (`resources/views/app.blade.php`) qui charge React ; tout l'affichage est fait dans le navigateur.

### Front-end React

| Choix | Rôle |
|---|---|
| **React 19** | Composants d'interface ; `ui/components/` n'affiche qu'à partir des *props* |
| **Redux Toolkit** (pattern Flux) | Un store unique, qui contient le cache de RTK Query : utilisateur connecté, notes, tags (le jeton reste dans le cookie, illisible par JavaScript) |
| **RTK Query** | Appels à l'API, cache, rechargement après une modification, vidage du cache sur 401 et à la déconnexion (`resources/js/services/api.js`) |
| **React Router** | Une URL par page ; `AppLayout` renvoie les visiteurs vers la connexion |
| **shadcn/ui** | Composants d'interface écrits en Tailwind (carte, champ, libellé, bouton), copiés dans `ui/components/ui/` : pages d'accès |
| **React Hook Form + Zod** | Formulaires d'accès : valeurs, erreurs et envoi gérés par la bibliothèque ; règles Zod identiques à celles du back (`services/authSchemas.js`), vérifiées pendant la saisie |
| **zxcvbn-ts** | Robustesse du mot de passe à l'inscription et à la réinitialisation, chargée à la demande (`services/passwordStrength.js`) |
| Dossiers `ui/`, `store/`, `services/` | Affichage, état, échanges avec l'API |

```mermaid
flowchart LR
    UI["UI (ui/)"] -- "action" --> ST["Store Redux<br>cache RTK Query"]
    ST -- "HTTP + JSON, cookie HttpOnly" --> API["API /api/v1"]
    API -- "{ status, message, data }" --> ST
    ST -- "hooks (selectors)" --> UI
```

| Couche | Où | Exemple |
|---|---|---|
| View | `ui/components/` | `NoteList` affiche les notes reçues en *props* |
| ViewModel | `ui/pages/`, `ui/layouts/` (hooks de RTK Query) | `NotesPage` lit `useGetNotesQuery()` et déclenche `useAddNoteMutation()` |
| Model | `store/`, `services/api.js`, puis l'API | Cache de `getNotes`, endpoint `addNote`, `NoteService` côté back |

Détail (organisation des fichiers, flux de données, parcours d'une requête de bout en bout, justification) : [docs/architecture.md](docs/architecture.md), sections 3.a, 3.c, 4.2 et 5. La section 6 relie le front et le back : une requête suivie couche par couche des deux côtés, ce que chaque côté prend en charge et les tests qui prouvent chaque endpoint.

### Architecture back-end (MVC + services)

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
| Routes | `routes/api.php` (`routes/web.php` ne fait que servir React) | Verbe + URL → méthode de contrôleur |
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
| **D** | **Dependency Inversion** *(Inversion des dépendances)* | Dépendre d'abstractions (interfaces), jamais d'implémentations concrètes. | Les contrôleurs reçoivent leurs interfaces de services par le constructeur. Côté front, les pages dépendent des hooks de `services/api.js`, jamais de `fetch` ni de l'adresse de l'API. `AuthService` reçoit des interfaces du framework (guard JWT, *password broker*, répartiteur d'événements) au lieu des façades. Plus aucun appel statique `Note::`, `Tag::`, `Auth::` ou `Password::` dans les services et contrôleurs. |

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
│   │   │   └── Concerns/        # ApiResponse (format commun), TokenCookie (cookie HttpOnly du front web)
│   │   ├── Requests/            # LoginRequest, RegisterRequest, ForgotPasswordRequest, ResetPasswordRequest,
│   │   │                        # UpdateProfileRequest, UpdatePasswordRequest, DeleteAccountRequest, NoteRequest, StoreTagRequest
│   │   └── Resources/           # UserResource, NoteResource, TagResource
│   ├── Services/
│   │   ├── Contracts/           # interfaces : Auth, Profile, Note, Tag
│   │   └── AuthService.php, ProfileService.php, NoteService.php, TagService.php   # règles métier
│   ├── Models/                  # modèles Eloquent : User, Note, Tag
│   └── Providers/               # AppServiceProvider : liaison interface → service
├── bootstrap/app.php            # routes, rendu JSON des erreurs api/*
├── database/                    # migrations, factories, seeders
├── docs/
│   ├── architecture.md          # documentation d'architecture (source, Markdown + Mermaid)
│   ├── architecture.odt         # la même, dans le modèle OpenClassrooms (livrable)
│   └── bruno/                   # collection Bruno pour tester l'API à la main
├── resources/
│   ├── css/app.css              # Tailwind (+ classe .field commune aux champs)
│   ├── views/app.blade.php      # seule vue : la coquille qui charge React
│   └── js/
│       ├── app.jsx              # point d'entrée : store, routeur, thème
│       ├── router.jsx           # une route par page
│       ├── store/store.js       # store Redux unique
│       ├── services/            # api.js (RTK Query), apiErrors.js, authSchemas.js (Zod), passwordStrength.js, theme.js
│       └── ui/
│           ├── layouts/         # AuthLayout, AppLayout, SettingsLayout
│           ├── pages/           # Home, Login, Register, ForgotPassword, ResetPassword, Notes, Profile, Password, Appearance
│           └── components/      # NoteForm, NoteList, NoteItem, TagSelect, TagForm, DeleteAccountForm, TextField, FormField, PasswordField…
│               └── ui/          # composants shadcn/ui : card, input, label, button
├── routes/
│   ├── api.php                  # API REST (préfixe /api/v1)
│   └── web.php                  # sert React (route password.reset + attrape-tout)
├── tests/                       # tests Pest : Feature/Api (API), FrontRoutesTest (routes web)
├── vite.config.js               # Vite, plugin React, configuration de Vitest
├── composer.json                # dépendances PHP et scripts (dev, test)
└── package.json                 # dépendances front et scripts (dev, build, test)
```

Les tests du front (`*.test.js(x)`) sont placés à côté des fichiers qu'ils testent, dans `resources/js/`.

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
| Supprimer un utilisateur supprime ses notes | `onDelete('cascade')` (la même règle existe pour les tags, mais aucune fonctionnalité ne supprime un tag) |

---

## Routes

### Pages de l'application (React)

| URL | Accès | Page |
|---|---|---|
| `/` | public | Accueil |
| `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` | visiteur (un utilisateur connecté est renvoyé vers `/dashboard`) | Connexion, inscription, mot de passe oublié, réinitialisation |
| `/dashboard` | connecté (sinon renvoi vers `/login`) | Notes et tags |
| `/settings/profile`, `/settings/password`, `/settings/appearance` | connecté | Réglages du compte |
| toute autre URL | — | Renvoi vers `/dashboard` |

Côté Laravel, `routes/web.php` sert la même page (`app.blade.php`) pour toutes ces URL, sauf `/api/*`, `/docs` et `/up` ; c'est React Router qui affiche la bonne page. La route `/reset-password/{token}` est nommée `password.reset` : Laravel s'en sert pour construire le lien de l'e-mail. La vraie protection reste l'API : sans jeton valide, elle répond `401`.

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

Tous les clients (front React, application mobile, Bruno, curl, service externe) utilisent le même jeton :

- `POST /api/v1/login` renvoie un **jeton JWT** signé, valable **60 minutes** (`JWT_TTL` dans `.env`) ;
- chaque requête protégée l'envoie dans `Authorization: Bearer <jeton>` (mobile, Bruno, curl) ou dans un cookie (front web, voir ci-dessous) ;
- après 60 minutes, l'API répond `401` : il faut se reconnecter ;
- `POST /api/v1/logout` met le jeton en liste noire : il est refusé ensuite.

**Front web :** à la connexion et à l'inscription, le serveur pose aussi le jeton dans un cookie `HttpOnly`, `Secure` (si `SESSION_SECURE_COOKIE=true`) et `SameSite=Strict`, que le navigateur renvoie tout seul ; la déconnexion et la suppression du compte l'effacent. JavaScript ne peut pas le lire (protection contre le vol par une faille XSS) et `SameSite` bloque la faille CSRF. Le mobile, Bruno et curl gardent l'en-tête Bearer : même jeton, même guard, seul le transport change.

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
| `password` | obligatoire ; à l'inscription, à la réinitialisation et au changement : 8 caractères au moins, avec au moins une lettre et un chiffre, confirmé par `password_confirmation` |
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
| Collection Bruno | Ouvrir le dossier `docs/bruno/` dans Bruno, choisir l'environnement `local`, puis lancer les requêtes dans l'ordre (ou « Run » sur la collection). Le login garde le jeton en mémoire pour les requêtes suivantes, sans l'écrire dans un fichier. Les requêtes dépendent les unes des autres : `01-login` crée la variable `token`, `04-create-tag` crée `tagId`, `07-create-note` crée `noteId`, `15-register` crée `accountToken` (scripts `bru.setVar`). Le login pose aussi le cookie `token`, que Bruno renvoie ensuite tout seul : `13-request-without-token` le retire d'abord (`bru.cookies.delete`) pour tester vraiment une requête sans jeton. Lancées seules, les suivantes échouent : utiliser l'ordre ou « Run ». Pour ouvrir la collection, utiliser **Open Collection** sur le dossier `docs/bruno` (pas « Import », réservé aux fichiers Postman ou OpenAPI). En ligne de commande, depuis `docs/bruno/` : `npx @usebruno/cli@4.3.0 run --env local` (23 requêtes, 33 assertions, dont le parcours complet d'un compte : inscription, profil, mot de passe, suppression) |

---

## Sécurité

| Mesure | Fournie par |
|---|---|
| Authentification de l'API par jeton JWT (60 minutes, liste noire au logout) | `php-open-source-saver/jwt-auth`, guard `api`, middleware `auth:api` |
| Jeton du front web illisible par JavaScript | Cookie `HttpOnly`, `SameSite=Strict` (trait `TokenCookie`) : une faille XSS ne permet pas de le voler, et le cookie n'est jamais envoyé par un autre site (CSRF) |
| Limitation à 5 tentatives de connexion | Middleware `throttle:5,1` sur `POST /api/v1/login` |
| Mots de passe hachés (bcrypt) | Cast `hashed` du modèle `User` |
| Mots de passe assez robustes | `Password::defaults()` (8 caractères, une lettre et un chiffre) réglé dans `AppServiceProvider` ; le front vérifie la même règle avant l'envoi (Zod) et affiche la robustesse estimée (zxcvbn-ts) |
| Pages protégées côté front | `AppLayout` renvoie vers `/login` si `GET /api/v1/user` échoue ; la vraie protection reste `auth:api` |
| Pas de HTML injecté dans les pages | React échappe tout texte affiché |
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

Les tests des routes web affichent la page React, qui charge Vite : lancer d'abord le build front, sinon ils échouent (« Vite manifest not found »).

```bash
npm run build
```

```bash
php artisan test
```

```bash
npm test
```

| Suite | Nombre | Ce qu'elle vérifie |
|---|---|---|
| API (Pest, `tests/Feature/Api`) | 66 | Succès et erreurs (401, 404, 422, 429) de chaque endpoint, règle du mot de passe, format commun, isolation entre utilisateurs, expiration et liste noire du jeton, cookie `HttpOnly`, substitution du service par un faux |
| Routes web (Pest, `tests/Feature/FrontRoutesTest.php`) | 8 | Toute URL du front sert React, le lien de l'e-mail ouvre la page React, l'API n'est pas capturée et répond 401 même sans en-tête `Accept: application/json` |
| Exemples (Pest) | 2 | Tests fournis avec Laravel |
| Front (Vitest + Testing Library) | 31 | Chaque page appelle le bon endpoint avec le bon corps, affiche les erreurs 422, se met à jour après une modification ; connexion, déconnexion et 401 ; formulaires d'accès vérifiés avant l'envoi, robustesse du mot de passe |

Résultat : 76 tests Pest (274 assertions) et 31 tests Vitest réussis.

Pour chaque endpoint, les tests Pest, Vitest et la requête Bruno qui le vérifient sont listés dans [docs/architecture.md § 6.3](docs/architecture.md#63-chaque-endpoint-est-testé).

### Couverture de code

Mesurée le 06/12/2026 :

| Partie | Lignes couvertes | Ce qui n'est pas couvert |
|---|---|---|
| Back (Pest) | **99,5 %** (190 sur 191) | `Tag::notes()`, relation du modèle d'origine qu'aucune fonctionnalité n'utilise |
| Front (Vitest) | **98 %** (branches 89 %, fonctions 94 %) | `app.jsx`, le point d'entrée (les tests montent directement les routes avec un store neuf) ; la remise à zéro du formulaire après un changement de mot de passe réussi (`PasswordPage.jsx`, cas testé côté back) ; quelques branches d'affichage |

Le dossier `app/OpenApi` est exclu de la mesure (`phpunit.xml`) : ses classes ne contiennent que des attributs de documentation Swagger, jamais exécutés. Avec elles, le résultat tombait à 32 % sans refléter le code.

**Mesurer la couverture du back** : il faut une extension de couverture, qui n'est pas installée par défaut avec PHP via Homebrew (PCOV : `pecl install pcov`, puis `extension="pcov.so"` dans le `php.ini`).

```bash
php artisan test --coverage
```

**Mesurer la couverture du front** : installer l'outil sans l'ajouter au projet, puis lancer Vitest avec la couverture.

```bash
npm install --no-save @vitest/coverage-v8@3.2.7
```

```bash
npx vitest run --coverage.enabled --coverage.provider=v8 "--coverage.include=resources/js/**" "--coverage.exclude=resources/js/**/*.test.*" "--coverage.exclude=resources/js/testUtils.jsx" "--coverage.exclude=resources/js/setupTests.js"
```

---

## Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| `composer install` échoue avec « your php version (8.5…) does not satisfy that requirement » | PHP 8.5 est trop récent pour `composer.lock` | Installer PHP 8.4 (voir [Prérequis](#prérequis)) |
| Avertissement « The lock file is not up to date » | `composer.lock` fourni légèrement décalé de `composer.json` | Sans conséquence, l'installation se termine |
| Page blanche ou styles absents | Vite n'est pas lancé | Utiliser `composer run dev`, ou `npm run build` |
| Les appels à l'API partent vers `/undefined/...` | `VITE_API_URL` absent du `.env` | Ajouter `VITE_API_URL=/api/v1` (comme dans `.env.example`), puis relancer Vite |
| Après connexion, retour immédiat à la page de connexion | `SESSION_SECURE_COOKIE=true` sans HTTPS : le navigateur refuse le cookie `Secure`, l'API ne reçoit pas le jeton | En local, laisser `SESSION_SECURE_COOKIE` vide ; en production, servir le site en HTTPS |
| `Database file at path [...] does not exist` | Base SQLite non créée | `touch database/database.sqlite`, puis `php artisan migrate` |
| `401` avec un jeton qui marchait | Jeton expiré (60 minutes) ou invalidé par un logout | Se reconnecter avec `POST /api/v1/login` |
| `Secret is not set` ou erreur JWT | `JWT_SECRET` vide dans le `.env` | `php artisan jwt:secret --force` |
| `php artisan jwt:secret` répond « Phew... No changes were made to your secret key » | Question de confirmation laissée sur sa réponse par défaut (`no`) | `php artisan jwt:secret --force` |
| `php artisan migrate` échoue sur `tags_name_unique` | La base contient déjà deux tags du même nom (ancien seed) | `php artisan migrate:fresh --seed` (efface la base) |

---

## Choix techniques et limites

| Choix | Justification |
|---|---|
| Documentation en Markdown et diagrammes Mermaid | Versionnés avec le code, affichés directement par GitHub, faciles à tenir à jour à chaque étape |
| PHP 8.4 | Version minimale exigée par les spécifications techniques, compatible avec les dépendances verrouillées |
| Code existant non modifié aux étapes 1 et 2 de chaque exercice | Consigne : analyser et planifier avant de modifier |
| MVC + couche Services | Contrôleurs fins, logique métier réutilisable par tout client (front React, mobile) |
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
| Endpoints de compte (inscription, mot de passe oublié, profil, suppression) | Les spécifications exigent que toutes les fonctionnalités restent présentes : elles devaient passer par l'API pour que React remplace les pages Livewire |
| E-mails écrits dans le log (`MAIL_MAILER=log`) | Réglage d'origine, suffisant en développement ; un vrai envoi ne demande qu'un changement du `.env` |
| Pas d'endpoint pour la vérification d'e-mail, la confirmation du mot de passe et l'apparence | Vérification désactivée dans l'app fournie (`MustVerifyEmail` commenté) ; confirmation inactive (aucune route n'utilise le middleware `password.confirm`), et l'API redemande le mot de passe ; apparence gérée par le navigateur |
| Front React dans `resources/js` | Le Vite existant est réutilisé et le front est servi depuis la même adresse que l'API (pas de CORS, cookie `SameSite=Strict`). Il reste client-driven : il ne passe que par l'API |
| Construction sur `/app`, puis bascule | Livewire (session) et React (cookie) ne partageaient pas la connexion : React a été construit page par page sur une adresse temporaire, puis a repris les adresses d'origine, et Livewire a été supprimé |
| Redux Toolkit + RTK Query pour le state management | Solution standard recommandée par l'énoncé : un store unique, et les appels à l'API avec leur cache sans code à écrire. Zustand écarté (pas de gestion des appels ni du cache), MobX écarté (état modifiable directement, plus difficile à suivre) |
| Pas d'`authSlice` | L'utilisateur vient du cache de `GET /api/v1/user` : il n'est pas gardé deux fois |
| Composants d'affichage sans appel à l'API | Ils ne reçoivent que des *props* : simples à tester et à réutiliser |
| shadcn/ui, React Hook Form, Zod et zxcvbn-ts sur les pages d'accès | Bibliothèques React reconnues plutôt que du code maison : validation pendant la saisie avec les règles du back, robustesse du mot de passe, composants accessibles. La validation du back reste la vraie protection |

**Choix assumés et évolutions possibles :**
- les jetons JWT ne se rafraîchissent pas : après 60 minutes, il faut se reconnecter ; « Se souvenir de moi », présent sur l'ancienne page de connexion, n'a donc pas été repris ;
- les tags sont communs à tous les utilisateurs : c'est une règle de l'application d'origine, que la refonte conserve ;
- pas de pagination : chaque utilisateur ne charge que ses propres notes ; si le volume augmente, `paginate()` dans `NoteService` et un paramètre `page` côté front.
