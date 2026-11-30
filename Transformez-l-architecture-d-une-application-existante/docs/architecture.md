# Documentation d'architecture – Renote

Cette documentation décrit les choix d'architecture de la refonte de Renote ainsi que les spécifications de l'API REST.

> État : refonte terminée. Le back-end est en MVC + SOLID et expose une API REST protégée par JWT ; le front est une application React (Redux Toolkit + RTK Query) qui ne passe que par cette API. L'interface Livewire d'origine a été supprimée.

---

## 1. Introduction

Renote est une application de prise de notes : un utilisateur connecté crée des notes, les classe avec des tags, les consulte et les supprime.

L'application d'origine était un **monolithe Laravel server-driven** : le serveur PHP générait tout le HTML (Blade + Livewire) et il n'existait aucune API. L'objectif est de pouvoir servir aussi des clients mobiles, ce qui impose :

- un back-end **MVC** qui respecte les principes **SOLID** (routes, contrôleurs, services, modèles) ;
- une **API REST** en JSON, au format `{ status, message, data }` ;
- un front **React** séparé, avec un **state management**.

**Ce qui a été réalisé :**

- l'analyse de l'existant (section 2) et le plan de la cible (sections 3 et 4) ;
- un back-end en couches : routes → contrôleurs → services (derrière des interfaces) → modèles, avec une validation et un formatage JSON séparés ;
- une API REST de 15 endpoints protégée par jeton JWT, qui couvre toutes les fonctionnalités de l'application (notes, tags, connexion, mais aussi inscription, mot de passe oublié, profil et suppression du compte), avec un format de réponse unique `{ status, message, data }`, documentée par une page Swagger et couverte par 64 tests automatisés ;
- un front **React** qui couvre toutes les pages d'origine (et ajoute la modification d'une note), organisé en `ui/`, `store/` et `services/`, avec un store Redux unique où RTK Query gère les appels à l'API et le cache (sections 3.a et 3.c) ; 29 tests automatisés ;
- une authentification web par cookie `HttpOnly` (le jeton JWT n'est jamais lisible par JavaScript), le mobile gardant l'en-tête Bearer ;
- la suppression de l'interface Livewire, de ses vues et de ses paquets.

### 1.1 Besoins utilisateurs

Deux acteurs : le **visiteur** (non connecté), qui peut créer un compte, se connecter ou réinitialiser son mot de passe, et l'**utilisateur connecté**, qui gère ses notes, les tags et son compte. Les spécifications demandent que **toutes les fonctionnalités** de l'application d'origine restent présentes : l'API reprend donc aussi les pages de compte du kit de démarrage (inscription, mot de passe oublié, profil, mot de passe, suppression du compte).

Trois pages d'origine n'ont pas d'endpoint, volontairement :

| Page d'origine | Pourquoi pas d'endpoint |
|---|---|
| Vérification de l'e-mail (`/verify-email`) | Désactivée dans l'application fournie : `User` n'implémente pas `MustVerifyEmail` (la ligne est commentée), le middleware `verified` ne bloque donc personne |
| Confirmation du mot de passe (`/confirm-password`) | Inactive dans l'application fournie : aucune route n'utilise le middleware `password.confirm`, la page n'est donc jamais déclenchée. L'API redemande de toute façon le mot de passe dans `PUT /user/password` et `DELETE /user` |
| Apparence (`/settings/appearance`) | Le thème clair ou sombre est un réglage du navigateur, sans appel au serveur : il est refait dans le front React (`AppearancePage`, préférence gardée dans le navigateur) |

#### Diagramme des cas d'usage

```mermaid
flowchart LR
    V(["Visiteur"])
    U(["Utilisateur connecté"])

    subgraph SYS["Renote (API REST)"]
        UC10(["Créer un compte"])
        UC1(["Se connecter"])
        UC11(["Réinitialiser mon mot de passe"])
        UC2(["Se déconnecter"])
        UC3(["Consulter mes notes"])
        UC4(["Créer une note"])
        UC5(["Modifier une note"])
        UC6(["Supprimer une note"])
        UC7(["Consulter les tags"])
        UC8(["Créer un tag"])
        UC9(["Consulter mon profil"])
        UC12(["Modifier mon profil"])
        UC13(["Changer mon mot de passe"])
        UC14(["Supprimer mon compte"])
    end

    V --> UC10
    V --> UC1
    V --> UC11
    U --> UC2
    U --> UC3
    U --> UC4
    U --> UC5
    U --> UC6
    U --> UC7
    U --> UC8
    U --> UC9
    U --> UC12
    U --> UC13
    U --> UC14
    UC4 -. "«include»" .-> UC7
    UC5 -. "«include»" .-> UC7
```

**Lecture :** créer ou modifier une note suppose de choisir un tag existant, d'où la dépendance « include » vers la consultation des tags. Le visiteur devient utilisateur connecté une fois `Se connecter` ou `Créer un compte` réussi.

#### User stories

| ID | En tant que… | je veux… | afin de… | Critères d'acceptation | Endpoint | Existant ou nouveau |
|---|---|---|---|---|---|---|
| US1 | visiteur | me connecter avec mon e-mail et mon mot de passe | accéder à mes notes depuis le web ou un mobile | Identifiants valides : jeton JWT. Identifiants faux : 422. Plus de 5 essais : 429 | `POST /api/v1/login` | Existant (Livewire), exposé en API |
| US2 | utilisateur connecté | me déconnecter | fermer ma session en sécurité | Le jeton courant est révoqué, il ne fonctionne plus ensuite (401) | `POST /api/v1/logout` | Existant, exposé en API |
| US3 | utilisateur connecté | consulter mes notes, de la plus récente à la plus ancienne, avec leur tag | retrouver ce que j'ai écrit | Seules mes notes sont renvoyées, jamais celles d'un autre utilisateur | `GET /api/v1/notes` | Existant, exposé en API |
| US4 | utilisateur connecté | créer une note en choisissant un tag | classer mes idées dès leur saisie | `text` requis, `tag_id` requis et existant, sinon 422. Réponse 201 avec la note créée | `POST /api/v1/notes` | Existant, exposé en API |
| US5 | utilisateur connecté | modifier le texte ou le tag d'une de mes notes | corriger ou reclasser sans la recréer | Mêmes règles que US4. Note d'un autre utilisateur ou inexistante : 404 | `PUT /api/v1/notes/{id}` | **Nouveau** (absent de l'interface Livewire) |
| US6 | utilisateur connecté | supprimer une de mes notes | garder une liste propre | Réponse 200 avec `data: null`. Note d'un autre utilisateur ou inexistante : 404 | `DELETE /api/v1/notes/{id}` | Existant, exposé en API |
| US7 | utilisateur connecté | consulter la liste des tags | choisir un tag pour ma note | La liste complète des tags est renvoyée | `GET /api/v1/tags` | Existant, exposé en API |
| US8 | utilisateur connecté | créer un tag | classer mes notes selon mes propres catégories | `name` requis, 50 caractères maximum, unique, sinon 422. Réponse 201 | `POST /api/v1/tags` | Existant, exposé en API |
| US9 | utilisateur connecté | consulter mon profil (nom, e-mail) | savoir avec quel compte je suis connecté et vérifier que mon jeton est valide | Réponse 200 avec `id`, `name`, `email`, jamais le mot de passe. Sans jeton valide : 401 | `GET /api/v1/user` | **Nouveau** (n'existe pas en Livewire) |
| US10 | visiteur | créer un compte | commencer à prendre des notes | `name` requis, `email` unique, mot de passe de 8 caractères minimum et confirmé, sinon 422. Réponse 201 avec un jeton : je suis connecté directement | `POST /api/v1/register` | Existant (page Volt), exposé en API |
| US11 | visiteur | recevoir un lien de réinitialisation, puis choisir un nouveau mot de passe | retrouver l'accès à mon compte si j'ai oublié mon mot de passe | Demande : réponse 200 identique que le compte existe ou non. Réinitialisation : jeton valide → 200, jeton faux, expiré (60 min) ou déjà utilisé → 422 | `POST /api/v1/forgot-password`, `POST /api/v1/reset-password` | Existant (pages Volt), exposé en API |
| US12 | utilisateur connecté | modifier mon nom et mon e-mail | garder mon compte à jour | `email` unique (sauf le mien), sinon 422. Si l'e-mail change, il redevient non vérifié | `PUT /api/v1/user` | Existant (page Volt), exposé en API |
| US13 | utilisateur connecté | changer mon mot de passe | sécuriser mon compte | Mot de passe actuel exigé (faux : 422), nouveau mot de passe confirmé | `PUT /api/v1/user/password` | Existant (page Volt), exposé en API |
| US14 | utilisateur connecté | supprimer mon compte | ne plus laisser de données dans l'application | Mot de passe exigé (faux : 422). Le compte et ses notes sont supprimés, le jeton ne fonctionne plus (401) | `DELETE /api/v1/user` | Existant (page Volt), exposé en API |

Les stories US1, US10 et US11 sont publiques ; toutes les autres exigent d'être connecté : sans jeton valide, l'API répond 401.

---

## 2. Architecture de base

La section suit l'ordre de la méthode TOGAF : les besoins (cas d'usage, section 1.1) déterminent les **composants applicatifs** et leurs données (2.1 à 2.5), puis la **technologie** qui réalise chaque composant (2.6). L'analyse (problèmes, avantages) vient ensuite (2.7 à 2.9).

### 2.1 Diagramme de composants

```mermaid
flowchart LR
    subgraph NAV["Navigateur"]
        UI["Pages HTML reçues du serveur<br>+ livewire.js (Alpine.js inclus)"]
    end

    subgraph APP["Monolithe Laravel"]
        R["Routes<br>web.php / auth.php"]
        MW["Middlewares<br>auth, guest, verified"]
        L["Gabarits Blade + Flux UI<br>layouts app et auth"]
        D["Vue dashboard.blade.php"]
        subgraph LW["Composants Livewire (logique + affichage)"]
            N["Notes.php<br>+ notes.blade.php"]
            T["TagForm.php<br>+ tag-form.blade.php"]
            V["Composants Volt<br>auth et settings"]
        end
        C["VerifyEmailController<br>Logout"]
        M["Modèles Eloquent<br>User, Note, Tag"]
    end

    DB[("SQLite")]

    UI -- "GET page → HTML" --> R
    UI -- "POST /livewire/update<br>état + action → HTML" --> LW
    R --> MW
    MW --> D
    MW --> V
    MW --> C
    D -. "s'affiche dans" .-> L
    V -. "s'affiche dans" .-> L
    D --> N
    D --> T
    T -. "événement tagCreated" .-> N
    N --> M
    T --> M
    V --> M
    C --> M
    M -- "PDO" --> DB
```

**Lecture :** le navigateur charge une page HTML, mise en forme par les gabarits Blade et les composants Flux UI. Ensuite, chaque clic (ajout ou suppression) envoie un `POST /livewire/update` qui contient l'état du composant et l'action demandée. Le composant PHP exécute la logique, interroge la base via Eloquent puis renvoie le HTML mis à jour. Aucune donnée métier ne circule en JSON exploitable par un autre client. Le seul JavaScript est celui fourni par Livewire (`livewire.js`, qui inclut Alpine.js pour quelques effets d'affichage) : `resources/js/app.js` est vide. Le détail du front est analysé en section 2.10.

### 2.2 Cartographie des fichiers

| Fichier / dossier | Rôle réel |
|---|---|
| `routes/web.php` | Routes de pages : `/`, `/dashboard`, `/settings/*`, `/notes`, `/tags`. `/notes` et `/tags` affichent la même vue que `/dashboard`. Le fichier importait `App\Http\Controllers\NoteController`, une classe inexistante (import retiré lors de la refonte du back-end) |
| `routes/auth.php` | Routes d'authentification (login, register, mot de passe oublié, vérification d'e-mail, logout) |
| `bootstrap/app.php` | Déclare les routes web, console et `/up`. Aucune route API n'est déclarée |
| `app/Livewire/Notes.php` | Composant qui **concentre tout le CRUD des notes** : chargement des tags, requêtes Eloquent, filtre par utilisateur, validation, création, suppression, message flash, choix de la vue |
| `app/Livewire/TagForm.php` | Composant qui **crée les tags** : validation, insertion en base, émission de l'événement `tagCreated`, message flash |
| `resources/views/livewire/notes.blade.php` | Formulaire de note, liste des notes, bouton Supprimer |
| `resources/views/livewire/tag-form.blade.php` | Formulaire de création de tag |
| `resources/views/dashboard.blade.php` | Page qui assemble les deux composants `<livewire:notes />` et `<livewire:tag-form />` |
| `resources/views/livewire/auth/*.blade.php` | Composants **Volt** : la logique PHP (validation, `Auth::attempt`, limitation des tentatives, redirection) et le HTML sont **dans le même fichier** |
| `resources/views/livewire/settings/*.blade.php` | Composants Volt du profil, du mot de passe, de l'apparence et de la suppression du compte (même mélange logique + affichage) |
| `app/Livewire/Actions/Logout.php` | Action de déconnexion : invalide la session et régénère le jeton CSRF |
| `app/Http/Controllers/Auth/VerifyEmailController.php` | Seul vrai contrôleur : valide le lien de vérification de l'e-mail |
| `app/Models/User.php`, `Note.php`, `Tag.php` | Modèles Eloquent. Relations : `Note belongsTo User` et `Note belongsTo Tag`, `Tag hasMany Note` |
| `database/migrations/*` | Tables `users`, `sessions`, `password_reset_tokens`, `cache`, `jobs`, `notes`, `tags` |
| `database/factories/*`, `database/seeders/DatabaseSeeder.php` | Données de test. Le seeder plantait faute des `use` de `Tag` et `Note` (corrigé lors de la refonte du back-end) |
| `app/Providers/VoltServiceProvider.php` | Indique à Volt les dossiers où se trouvent ses composants |
| `resources/views/components/layouts/*` | Gabarits Blade (sidebar, header, pages d'authentification) |
| `resources/views/partials/head.blade.php` | Inclusion indirecte présente dans chaque page : balises meta, polices, chargement des assets Vite (`@vite`) et du thème Flux |
| `resources/views/components/*.blade.php` | Petits composants d'affichage réutilisables (logo, message « Saved. », statut de session, en-tête d'authentification) |
| `resources/views/flux/*` | Surcharges locales de composants Flux UI (icônes, groupe de navigation) |
| `app/Http/Controllers/Controller.php` | Classe de base des contrôleurs, vide |
| `config/*.php` | Configuration du framework (base, session, auth, mail…), alimentée par `.env` |
| `routes/console.php` | Commande Artisan d'exemple (`inspire`), sans lien avec le métier |

### 2.3 Modèle de données

La base est SQLite et ses tables métier n'ont pas changé pendant la refonte (seul un index unique a été ajouté sur `tags.name`). L'authentification par JWT ne demande aucune table : le jeton contient lui-même l'identité de l'utilisateur. La réinitialisation du mot de passe utilise la table `password_reset_tokens`, qui existait déjà pour la page d'origine. Le schéma ci-dessous est lu dans les migrations et ne montre que les tables métier (hors `sessions`, `password_reset_tokens`, `cache` et `jobs`, qui sont des tables techniques de Laravel).

```mermaid
erDiagram
    users ||--o{ notes : "possède"
    tags ||--o{ notes : "classe"

    users {
        bigint id PK
        string name
        string email UK
        timestamp email_verified_at "nullable"
        string password
        string remember_token "nullable"
        timestamp created_at
        timestamp updated_at
    }

    tags {
        bigint id PK
        text name
        timestamp created_at
        timestamp updated_at
    }

    notes {
        bigint id PK
        bigint user_id FK
        bigint tag_id FK
        text text
        timestamp created_at
        timestamp updated_at
    }
```

| Relation | Cardinalité | Règle | Eloquent |
|---|---|---|---|
| `users` → `notes` | 1 à N | Une note appartient à un seul utilisateur, supprimer l'utilisateur supprime ses notes (`onDelete('cascade')`) | `Note::user()` (`belongsTo`) |
| `tags` → `notes` | 1 à N | Une note a exactement un tag, supprimer un tag supprime toutes les notes qui l'utilisent (`onDelete('cascade')`) | `Note::tag()` et `Tag::notes()` |

Points à connaître :

- **Les tags sont globaux** : `tags` n'a pas de `user_id`, tous les utilisateurs partagent la même liste. C'est pour cela que `GET /api/v1/tags` ne filtre pas, alors que `GET /api/v1/notes` filtre sur l'utilisateur connecté.
- **À l'origine, l'unicité du nom de tag n'était garantie que par la validation**, pas par un index en base, et `tags.name` était de type `text` alors que la validation limite à 50 caractères. Corrigé après la refonte du back-end par la migration `add_unique_name_to_tags_table` : colonne `string(50)` et index unique `tags_name_unique`.
- Aucun endpoint ne supprime un tag, ce qui évite la suppression en cascade des notes d'autres utilisateurs.

### 2.4 Parcours d'une action : « Ajouter une note »

```mermaid
sequenceDiagram
    actor U as Utilisateur
    participant B as Navigateur (livewire.js)
    participant N as Notes.php
    participant M as Note (Eloquent)
    participant DB as SQLite
    U->>B: saisit le texte, choisit un tag, clique « Add Note »
    B->>N: POST /livewire/update (text, tag_id)
    N->>N: validate() : text requis, tag_id existant
    N->>M: Note::create(user_id, tag_id, text)
    M->>DB: INSERT INTO notes
    N->>M: Note::with('tag')->where(user_id)->latest()->get()
    M->>DB: SELECT
    N-->>B: HTML du composant re-rendu + message « Note added. »
```

### 2.5 Validations côté serveur

Toutes les validations existent bien côté serveur, mais chacune est écrite **dans le composant d'interface** concerné :

| Fonctionnalité | Règles | Fichier |
|---|---|---|
| Créer une note | `text` : requis, chaîne · `tag_id` : requis, doit exister dans `tags` | `app/Livewire/Notes.php` (`$rules`) |
| Supprimer une note | Pas de validation : filtre `where('user_id', Auth::id())`, sans erreur renvoyée si la note n'appartient pas à l'utilisateur | `app/Livewire/Notes.php` |
| Créer un tag | `name` : requis, chaîne, 50 caractères max, unique dans `tags` | `app/Livewire/TagForm.php` (`$rules`) |
| Connexion | `email` requis et au bon format, `password` requis, 5 tentatives maximum | `livewire/auth/login.blade.php` (`#[Validate]` + `RateLimiter`) |
| Inscription | `name` requis (255 max), `email` unique, `password` confirmé et conforme à `Password::defaults()` | `livewire/auth/register.blade.php` |
| Mot de passe oublié, réinitialisation, confirmation | E-mail valide, jeton requis, mot de passe confirmé | `livewire/auth/*.blade.php` |
| Profil, mot de passe, suppression du compte | `email` unique (sauf le sien), `current_password` vérifié | `livewire/settings/*.blade.php` |

À noter : la vue `notes.blade.php` n'affiche **aucun message d'erreur** (`@error` absent). Si on valide une note vide, le serveur la refuse, mais l'utilisateur ne voit rien.

### 2.6 Stack technique par composant

Une fois les composants identifiés (2.1), voici la technologie qui réalise chacun d'eux :

| Composant (diagramme 2.1) | Technologie | Remarque |
|---|---|---|
| Navigateur : pages HTML + `livewire.js` | HTML produit par le serveur, `livewire.js`, Tailwind CSS 4, Flux UI ; build par Vite | `resources/js/app.js` est vide : aucune logique JavaScript métier |
| Routes `web.php` / `auth.php` | Routeur de Laravel 12 (PHP 8.4) | Pas de route API |
| Middlewares `auth`, `guest`, `verified` | Laravel (starter kit Livewire) : session + cookie | `throttle:6,1` sur la vérification d'e-mail (`routes/auth.php`) |
| Vue `dashboard.blade.php` | Blade | Assemble les composants Notes et TagForm |
| Composants Notes, TagForm | Livewire 3 (classe PHP + vue Blade) | Logique et affichage mêlés |
| Composants d'authentification et de paramètres | Volt (Livewire en un seul fichier) | Le login limite à 5 tentatives (`RateLimiter`) |
| `VerifyEmailController`, `Logout` | Contrôleur et action Laravel | |
| Modèles User, Note, Tag | Eloquent (ORM de Laravel) | |
| Base de données | SQLite (`database/database.sqlite`), accès par PDO | |
| Tests | Pest | 27 tests à l'état initial, tous sur l'authentification et les paramètres ; aucun sur les notes et les tags |

#### Zoom sur la stack d'interface : Blade, Livewire 3 et Volt

L'interface d'origine est entièrement produite par le serveur PHP, avec trois outils de Laravel :

| Technologie | Rôle | Organisation | Utilisation dans Renote |
|---|---|---|---|
| **Blade** | Produit les pages HTML côté serveur | Fichiers `.blade.php` | Pages et gabarits (`dashboard.blade.php`, `components/layouts/*`) |
| **Livewire 3** | Rend une partie de page interactive sans écrire de JavaScript : chaque clic est envoyé au serveur (`POST /livewire/update`), qui renvoie le HTML mis à jour | 2 fichiers : classe PHP + vue | Notes (`Notes.php`) et création de tag (`TagForm.php`) |
| **Volt** | Variante de Livewire où le PHP et le HTML sont dans le même fichier | 1 fichier `.blade.php` | Authentification (`auth/*`) et paramètres du compte (`settings/*`) |

**Ce que cela implique pour la refonte :**

- la logique (validation, accès à la base) est écrite **dans les composants d'interface** : elle n'est pas réutilisable par un autre client ;
- aucune donnée ne sort en JSON : une application React ou mobile ne peut rien appeler.

### 2.7 Problèmes détectés

| # | Problème | Où | Principe concerné | Statut à la fin de la refonte |
|---|---|---|---|---|
| 1 | **Logique métier mêlée à l'affichage** : un même composant valide, interroge la base, enregistre, gère les messages et choisit la vue | `Notes.php`, `TagForm.php`, composants Volt | S de SOLID (responsabilité unique) | ✅ Résolu : la logique est dans `NoteService` et `TagService` ; React ne fait qu'afficher |
| 2 | **Aucune API** : les données ne sortent qu'en HTML, impossible de les servir à une app mobile ou à un service externe | Toute l'application | Objectif de la refonte | ✅ Résolu : API REST sous `/api/v1`, seule porte d'entrée du front React |
| 3 | **Couplage fort** : appels statiques directs `Note::`, `Tag::`, `Auth::`, sans abstraction ni injection | `Notes.php`, `TagForm.php` | D de SOLID (inversion des dépendances), T de STUPID | ✅ Résolu : les contrôleurs reçoivent des interfaces de services, plus aucun appel statique dans le code métier |
| 4 | **Code difficile à tester** : aucun test sur les notes et les tags, la logique n'est accessible qu'à travers un composant d'interface | `tests/` | U de STUPID | ✅ Résolu : 64 tests de l'API (Pest) et 29 tests du front React (Vitest) |
| 5 | **Duplication** : `Tag::all()` dans `mount()` et `\App\Models\Tag::all()` dans `refreshTags()`. Les routes `/notes` et `/tags` doublonnent `/dashboard` | `Notes.php`, `routes/web.php` | D de STUPID | ✅ Résolu : `Tag::all()` n'est plus dupliqué, les routes `/notes` et `/tags` ont disparu avec Livewire |
| 6 | **Pas de vrais contrôleurs MVC** : les composants Livewire jouent à la fois le rôle de contrôleur et de vue | `app/Livewire` | MVC | ✅ Résolu : vrais contrôleurs API ; l'affichage est fait par React |
| 7 | **Code mort ou cassé** : import de `NoteController` (inexistant), seeder qui plante, liens de la sidebar vers le dépôt du starter kit | `routes/web.php`, `DatabaseSeeder.php`, `sidebar.blade.php` | Maintenabilité | ✅ Résolu : import retiré, seeder corrigé, gabarits du starter kit supprimés |
| 8 | **Validation dispersée** : règles déclarées dans chaque composant (`$rules`, attributs `#[Validate]`), non réutilisables par une API | Composants Livewire et Volt | Duplication future | ✅ Résolu : chaque cas d'usage a son Form Request (`NoteRequest`, `RegisterRequest`…), seule source des règles ; React affiche les erreurs 422 renvoyées |
| 9 | **Suppression silencieuse** : supprimer une note qui n'appartient pas à l'utilisateur ne fait rien et ne renvoie aucune erreur | `Notes::delete()` | Codes d'erreur explicites | ✅ Résolu : le service lève une exception, l'API répond 404 |
| 10 | **Tags globaux** : les tags ne sont rattachés à aucun utilisateur et leur nom est unique pour toute l'application. L'unicité n'est vérifiée que par la validation, pas par un index en base | `TagForm.php`, migration `tags` | Intégrité des données | 🟡 Partiel : index unique ajouté en base (doublons impossibles) ; les tags restent partagés entre utilisateurs (hors périmètre) |
| 11 | **Ordre des migrations** : `notes` (clé étrangère vers `tags`) est créée avant `tags`. Ça passe sur SQLite, mais ça échouerait sur MySQL | `database/migrations` | Portabilité | ⬜ Non traité (hors périmètre) |
| 12 | **Suppression en cascade** : supprimer un tag supprimerait toutes les notes liées | Migration `notes` (`onDelete('cascade')`) | Règle métier à confirmer | ⬜ Non traité (règle métier à confirmer) |
| 13 | **Pas de pagination** : toutes les notes sont chargées d'un coup | `Notes::loadNotes()` | Performance future | ⬜ Non traité (hors périmètre) |
| 14 | **Même clé flash `message`** lue par les deux composants : risque d'afficher le message d'un composant dans l'autre | `Notes.php`, `TagForm.php` | Couplage implicite | ✅ Résolu : plus de session ni d'événement global ; chaque message est l'état de sa propre requête dans React |
| 15 | **Erreurs de validation invisibles** dans le formulaire de note : le serveur refuse, l'utilisateur ne voit rien | `notes.blade.php` | Retour utilisateur | ✅ Résolu : les erreurs 422 s'affichent sous les champs |

### 2.8 Avantages de l'architecture actuelle

| Avantage | Pourquoi |
|---|---|
| Développement rapide | Un seul langage et un seul projet. Livewire évite d'écrire du JavaScript et une API |
| Déploiement simple | Un seul serveur, une seule application |
| Sécurité de base solide | Session, CSRF, limitation des tentatives de connexion, régénération de session et vérification d'e-mail sont fournis par le starter kit |
| Validation côté serveur | Toutes les entrées sont validées en PHP avant l'écriture en base |
| ORM clair | Eloquent et les relations `belongsTo` / `hasMany` rendent l'accès aux données lisible |
| Rendu serveur | La page arrive déjà remplie (bon pour le référencement et pour les terminaux peu puissants) |

### 2.9 Dans quelles situations cette architecture est-elle avantageuse ?

- Une **application uniquement web**, sans mobile ni partenaire externe.
- Une **petite équipe** ou un développeur seul, à l'aise en PHP.
- Un **prototype ou un MVP** à livrer vite.
- Peu d'interactions complexes côté client.

Elle devient un frein dès qu'il faut **plusieurs clients** (web + mobile), une **API publique**, ou des **tests isolés** de la logique métier. C'est exactement le besoin de Renote.

### 2.10 Analyse du front-end existant

Le front-end actuel, c'est tout ce qui produit l'interface : vues Blade, composants Livewire et Volt, composants visuels Flux UI et quelques effets Alpine.js. Il **n'est pas séparé du back-end** : il est écrit dans le même projet, exécuté par le même serveur PHP, et il appelle directement le code serveur (les services depuis la refonte du back-end, et encore Eloquent et les façades dans les pages Volt).

#### Interface, état de l'interface ou logique métier ?

Pour ne pas confondre composant d'interface et logique métier, chaque élément du front existant est rangé dans l'une de ces trois catégories :

| Catégorie | Définition | Exemples dans Renote | Ce qu'elle devient |
|---|---|---|---|
| **Affichage** | Ce que l'utilisateur voit : HTML, formulaires, listes, mise en page | `notes.blade.php` (formulaire et liste), `tag-form.blade.php`, gabarits `components/layouts/*`, balises Flux (`<flux:input>`, `<flux:button>`) | Réécrit en composants React (JSX) |
| **État de l'interface** | Les données que l'écran garde en mémoire pendant qu'on l'utilise | Dans `Notes.php` : `$text` et `$tag_id` (saisie en cours), `$notes` et `$tags` (listes affichées) ; message flash `message` ; modale de suppression du compte ouverte ou fermée ; thème clair ou sombre | Géré dans le navigateur par React et le store Redux (section 3.c) |
| **Logique métier et sécurité** | Les règles qui ne dépendent pas de l'écran | Règles de validation (`NoteRequest`), « une note appartient à son auteur » (`NoteService`), connexion limitée à 5 essais, hachage du mot de passe, réinitialisation | Reste dans le back-end, derrière l'API (déjà fait lors de la refonte du back-end) |

Répartition fichier par fichier :

| Fichier | Type | Affichage | État de l'interface | Logique métier encore présente |
|---|---|---|---|---|
| `app/Livewire/Notes.php` + `livewire/notes.blade.php` | Livewire (classe + vue) | Formulaire, liste déroulante des tags, liste des notes, bouton Delete | `text`, `tag_id`, `notes`, `tags`, message flash ; écoute l'événement `tagCreated` | Aucune depuis la refonte du back-end : délègue à `NoteService` et `TagService`. Reste `Auth::user()` pour savoir qui est connecté |
| `app/Livewire/TagForm.php` + `livewire/tag-form.blade.php` | Livewire | Formulaire, erreur `@error('name')` | `name`, message flash ; émet `tagCreated` | Aucune : délègue à `TagService` |
| `livewire/auth/login.blade.php` | Volt (un seul fichier) | Formulaire, liens « mot de passe oublié » et « inscription » | `email`, `password`, `remember` | `Auth::attempt`, `RateLimiter` (5 essais), `Session::regenerate`, redirection |
| `livewire/auth/register.blade.php` | Volt | Formulaire | 4 champs | Règles de validation, `Hash::make`, `User::create`, événement `Registered`, `Auth::login` |
| `livewire/auth/forgot-password.blade.php`, `reset-password.blade.php` | Volt | Formulaires | Champs, jeton de l'URL (`#[Locked]`) | `Password::sendResetLink`, `Password::reset` |
| `livewire/settings/profile.blade.php`, `password.blade.php`, `delete-user-form.blade.php` | Volt | Formulaires, modale de confirmation | Champs ; événements `profile-updated`, `password-updated` | Règles de validation, `$user->save()`, `Hash::make`, `current_password`, suppression du compte |
| `livewire/settings/appearance.blade.php` | Volt (partie PHP vide) | 3 boutons Clair / Sombre / Système | Thème choisi, gardé par Alpine dans le navigateur (`x-model="$flux.appearance"`) | Aucune |
| `components/layouts/app/sidebar.blade.php` | Gabarit Blade | Menu latéral, menu utilisateur | Lit `auth()->user()` (nom, e-mail, initiales) et la page courante | Formulaire `POST /logout` avec `@csrf` |
| `app/Livewire/Actions/Logout.php` | Action Laravel | — | — | Déconnexion de la session, nouveau jeton CSRF |

**Bilan :** les composants propres à Renote (notes et tags) ne contiennent plus que de l'affichage et de l'état d'interface. Les pages de compte du starter kit mélangent encore les trois catégories, mais l'API possède déjà sa propre version de cette logique (`AuthService`, `ProfileService`) : le front React n'aura que l'affichage et l'état à reprendre.

#### Vues PHP qui génèrent du HTML dynamique, et éléments à extraire côté client

Une vue génère du **HTML dynamique** quand son contenu dépend de données lues par le serveur au moment de la requête : utilisateur connecté, contenu de la base, session, erreurs de validation. Ce sont ces vues que React doit remplacer : il recevra les mêmes données en JSON par l'API et construira le HTML dans le navigateur.

| Vue | Ce qui est dynamique | Éléments à extraire vers React | Endpoint qui fournit les données |
|---|---|---|---|
| `livewire/notes.blade.php` | `@foreach ($notes)`, `@foreach ($tags)`, `session('message')` | Formulaire de note, liste des notes, une note avec son bouton Supprimer (et Modifier, nouveau), liste déroulante des tags, message de succès | `GET` et `POST /notes`, `PUT` et `DELETE /notes/{id}`, `GET /tags` |
| `livewire/tag-form.blade.php` | `@error('name')`, `session('message')` | Formulaire de tag et son message d'erreur | `POST /tags` |
| `dashboard.blade.php` | Assemble `<livewire:notes />` et `<livewire:tag-form />` | Page « Mes notes » qui assemble les deux | — |
| `components/layouts/app/sidebar.blade.php` | `auth()->user()->name`, `email`, `initials()`, `request()->routeIs()` | Gabarit de l'application : menu latéral, menu utilisateur, bouton Déconnexion | `GET /user`, `POST /logout` |
| `components/layouts/auth/simple.blade.php`, `auth-header`, `auth-session-status` | `$title`, `session('status')` | Gabarit des pages d'accès, titre, message de statut | — |
| `livewire/auth/login`, `register`, `forgot-password`, `reset-password` | `$errors`, `session('status')`, jeton dans l'URL | 4 pages de formulaire | `POST /login`, `/register`, `/forgot-password`, `/reset-password` |
| `livewire/settings/profile`, `password`, `delete-user-form`, `components/settings/layout`, `action-message` | Valeurs de l'utilisateur, `$errors`, message « Saved. » | Gabarit des réglages, 3 formulaires, modale de confirmation | `PUT /user`, `PUT /user/password`, `DELETE /user` |
| `livewire/settings/appearance.blade.php` | Thème choisi (Alpine) | Sélecteur de thème | Aucun : réglage du navigateur |
| `welcome.blade.php` | `@auth`, `Route::has('login')` | Page d'accueil : liens différents selon que l'on est connecté ou non | Aucun : présence du jeton |
| `partials/head.blade.php` | `$title`, `@vite`, `@fluxAppearance` | Rien à extraire : devient la vue Blade unique qui charge React | — |

Vues non reprises : `verify-email` et `confirm-password` (inactives, section 1.1) ; `components/layouts/app/header.blade.php`, `layouts/auth/card.blade.php`, `layouts/auth/split.blade.php` et `placeholder-pattern.blade.php`, qui ne sont utilisés nulle part (code mort du starter kit).

#### Chemin d'une action : « Ajouter une note » (avant la migration vers React)

La section 2.4 montre ce parcours dans le code d'origine. Le voici tel qu'il était juste avant la migration (Livewire déléguait déjà aux services), avec les données réellement échangées, relevées dans l'onglet Network du navigateur et en comptant les requêtes SQL.

```mermaid
sequenceDiagram
    actor U as Utilisateur
    participant B as Navigateur (livewire.js)
    participant L as Livewire (serveur)
    participant N as Notes.php
    participant S as NoteService
    participant DB as SQLite
    U->>B: saisit le texte, choisit un tag, clique « Add Note »
    B->>L: POST /livewire/update : jeton CSRF, état du composant, champs modifiés, action save
    L->>L: vérifie le checksum de l'état
    L->>DB: relit les notes et les tags déjà affichés (2 SELECT)
    L->>N: applique text et tag_id, appelle save()
    N->>N: validate() avec les règles de NoteRequest (SELECT : le tag existe ?)
    N->>S: create(Auth::user(), données)
    S->>DB: INSERT INTO notes, puis SELECT du tag
    N->>S: listForUser(utilisateur)
    S->>DB: SELECT des notes et de leurs tags
    N->>N: render() : notes.blade.php
    L-->>B: nouvel état + HTML complet du composant
    B->>B: remplace le composant dans la page
```

| Trajet | Format | Contenu réel |
|---|---|---|
| Navigateur → serveur | JSON dans `POST /livewire/update`, avec le cookie de session | `_token` (jeton CSRF) ; `snapshot` : tout l'état du composant (`text`, `tag_id`, identifiants des notes affichées et des 20 tags, et un `checksum` qui empêche de le falsifier) ; `updates` : `{ "text": "Appeler Paul", "tag_id": "2" }` ; `calls` : `[{ "method": "save" }]` |
| Serveur → base | SQL (Eloquent, PDO) | **7 requêtes** sur les notes et les tags : 2 pour relire ce qui est déjà affiché, 1 pour vérifier que le tag existe, l'`INSERT`, 1 pour le tag de la note créée, 2 pour relire la liste |
| Serveur → navigateur | JSON | Le nouvel état (saisie vidée, une note de plus) et **tout le HTML du composant** (plus de 2 Ko) : message « Note added. », formulaire, les 20 `<option>` de tags, liste des notes |

Le même ajout avec le front React (section 3.c) : le navigateur envoie seulement `{ "text": "Appeler Paul", "tag_id": 2 }` à `POST /api/v1/notes` avec le jeton JWT (dans le cookie). L'API fait 4 requêtes (lecture de l'utilisateur du jeton, vérification du tag, `INSERT`, tag de la note) et répond la note créée en JSON (201 octets). React relit ensuite la liste des notes (`GET /notes`, grâce à l'invalidation du cache), sans recharger les tags ni la page.

#### Problèmes détectés (front-end)

| # | Problème | Où | Principe concerné | Statut |
|---|---|---|---|---|
| F1 | **Front et back mêlés** : l'interface est produite par le serveur PHP, dans le même projet. On ne peut pas faire évoluer ou déployer l'un sans l'autre, et une application mobile ne peut rien réutiliser de cette interface | `resources/views`, `app/Livewire` | Couplage fort (T de STUPID), séparation des responsabilités | ✅ Front React séparé, relié au back par l'API |
| F2 | **L'état de l'écran vit sur le serveur** : chaque clic fait un aller-retour réseau, renvoie tout l'état, relit en base ce qui est déjà affiché (2 requêtes inutiles) et rapporte tout le HTML du composant | `Notes.php` (propriétés publiques `$notes`, `$tags`) | Performance, dépendance au réseau | ✅ État dans le store du navigateur ; seules les données utiles circulent |
| F3 | **Logique métier encore dans les pages Volt**, en double avec l'API : par exemple, l'inscription existe à la fois dans `register.blade.php` (règles, `Hash::make`, `User::create`) et dans `RegisterRequest` + `AuthService::register()` | Pages `livewire/auth/*` et `livewire/settings/*` | Duplication (D de STUPID), S de SOLID | ✅ Pages Volt supprimées : la logique n'existe plus que dans les services |
| F4 | **Communication cachée entre composants** : `TagForm` prévient `Notes` par un événement global `tagCreated`, et les deux lisent la même clé flash `message` | `TagForm::save()`, `Notes::$listeners` | Couplage implicite (problème n°14) | ✅ Plus d'événement : `addTag` rend le cache des tags périmé et la liste se met à jour |
| F5 | **Erreurs de validation invisibles** dans le formulaire de note | `notes.blade.php` (aucun `@error`) | Retour utilisateur (problème n°15) | ✅ Erreurs 422 affichées sous les champs |
| F6 | **Deux mécanismes d'authentification** pendant la transition : session, cookie et CSRF pour l'interface ; jeton JWT pour l'API | `login.blade.php`, `Logout.php` / `AuthService` | Cohérence de la sécurité | ✅ Un seul mécanisme : le JWT (cookie `HttpOnly` pour le web) |
| F7 | **Interface liée à des outils propres à Livewire** (Flux UI, Volt, objet `$flux` d'Alpine) : rien n'est réutilisable hors de Laravel | Balises `<flux:*>`, `x-model="$flux.appearance"` | Couplage à un framework | ✅ Flux UI et Volt supprimés : JSX + Tailwind |
| F8 | **Duplication et code mort dans les gabarits** : menu utilisateur écrit deux fois (bureau et mobile), 4 fichiers jamais utilisés, liens « Repository » et « Documentation » vers le starter kit | `layouts/app/sidebar.blade.php`, `header.blade.php`, `layouts/auth/card` et `split`, `placeholder-pattern` | Duplication (D de STUPID), maintenabilité (problème n°7) | ✅ Gabarits supprimés |
| F9 | **Navigation décidée par le serveur**, avec des doublons : `/notes` et `/tags` affichent la même page que `/dashboard` | `routes/web.php` | Problème n°5 | ✅ Routeur côté client, une URL par page |
| F10 | **Aucun test des composants Notes et TagForm** : seules les pages du starter kit ont des tests | `tests/Feature` | U de STUPID | ✅ 29 tests Vitest (pages, gabarits, store) |

#### Avantages et situations où cette architecture front est un bon choix

| Avantage | Pourquoi |
|---|---|
| Aucun JavaScript à écrire, aucune API à maintenir | Tout est en PHP, dans un seul projet |
| Une seule source de vérité | L'état est relu en base à chaque action : l'écran ne peut pas afficher des données périmées |
| Sécurité fournie | Session dans un cookie `HttpOnly` (illisible par JavaScript), protection CSRF (`@csrf`, `_token`), `checksum` qui empêche de modifier l'état envoyé |
| Premier affichage complet | La page arrive déjà remplie : rapide à afficher et lisible par les moteurs de recherche |
| Navigation fluide sans framework front | `wire:navigate` (20 liens) change de page sans recharger tout le document |
| Composants prêts à l'emploi | Flux UI fournit formulaires, modales et menus en quelques balises |

Cette architecture est avantageuse pour :

- une application **uniquement web**, sans application mobile ni API publique ;
- une **équipe PHP** sans développeur front dédié ;
- une interface faite surtout de **formulaires et de listes** (back-office, CRUD), avec peu d'interactions riches ;
- des utilisateurs avec une **bonne connexion** (chaque clic attend la réponse du serveur) ;
- un **prototype** à livrer vite.

Pour Renote, elle devient un frein : l'application mobile doit utiliser la même API que le web, donc le front web doit lui aussi ne dépendre que de l'API.

---

## 3. Architecture cible

### 3.a Composants d'architecture

#### Composants de l'architecture cible : front React et back-end refactorisé

```mermaid
flowchart LR
    subgraph CLIENTS["Clients"]
        WEB["Front web React<br>+ state management"]
        MOB["App mobile"]
        TOOLS["Bruno, Swagger UI"]
    end

    subgraph BACK["Back-end Laravel"]
        subgraph API["API REST (MVC)"]
            RA["Routes<br>routes/api.php (/api/v1)"]
            MW["Middlewares<br>auth:api (JWT), throttle"]
            RQ["Form Requests<br>validation"]
            CT["Contrôleurs API<br>Auth, Profile, Note, Tag"]
            RS["API Resources<br>+ format commun"]
        end
        IF["Interfaces de services<br>Auth, Profile, Note, Tag"]
        SV["Services<br>AuthService, ProfileService,<br>NoteService, TagService"]
        MO["Modèles Eloquent<br>User, Note, Tag"]
    end

    DB[("SQLite")]

    WEB -- "HTTP + JSON<br>JWT en cookie HttpOnly" --> RA
    MOB -- "HTTP + JSON<br>Authorization: Bearer JWT" --> RA
    TOOLS -- "HTTP + JSON" --> RA
    RA --> MW --> RQ --> CT
    CT -- "dépend de" --> IF
    SV -. "implémente" .-> IF
    SV --> MO
    MO -- "PDO (driver SQLite)" --> DB
    CT --> RS
    RS -- "JSON { status, message, data }" --> CLIENTS
```

**Lecture :** tous les clients (le front React, une application mobile, Bruno ou la page Swagger) appellent la même API en HTTP avec du JSON, en présentant un jeton JWT : dans un cookie `HttpOnly` pour le front web, dans l'en-tête `Authorization: Bearer` pour les autres clients. La requête traverse les routes, les middlewares (vérification du jeton, limite de tentatives) et la validation, puis le contrôleur appelle un service **à travers son interface**. Le service applique la règle métier et passe par les modèles Eloquent pour lire ou écrire en base. La réponse est mise en forme par les API Resources, toujours au format `{ status, message, data }` ; les erreurs ont le même format. Le front et le back sont **complètement séparés** : ils ne communiquent que par l'API.

**Le MVC appliqué à une API :**

| Lettre | Dans une application classique | Dans l'API Renote |
|---|---|---|
| **M** – Modèle | Données et règles métier | **Services** (règles métier) + **modèles Eloquent** (accès aux données) |
| **V** – Vue | Page HTML | **Réponse JSON** produite par les API Resources, au format `{ status, message, data }` |
| **C** – Contrôleur | Reçoit la requête, appelle le modèle, choisit la vue | **Contrôleurs API** : un cas d'usage par méthode, sans SQL ni règle métier |

#### Rôle de chaque couche

| Couche | Dossier | Responsabilité unique | Ce qu'elle ne fait **pas** |
|---|---|---|---|
| Routes | `routes/api.php` (et `routes/web.php`, qui ne fait que servir l'application React) | Associer verbe + URL à une méthode de contrôleur (toutes sous `/api/v1`), appliquer les middlewares | Aucune logique |
| Middleware | `auth:api` (vérification du jeton JWT), `throttle` | Refuser les requêtes non authentifiées (401) ou trop nombreuses (429) | Aucun accès aux notes |
| Form Requests | `app/Http/Requests` | Valider les données entrantes (422 sinon) | Aucune écriture en base |
| Contrôleurs | `app/Http/Controllers/Api` | Recevoir la requête validée, appeler le service, renvoyer la réponse et le code HTTP | Ni SQL ni règle métier |
| Interfaces | `app/Services/Contracts` | Définir ce que savent faire les services (le contrat) | Aucune implémentation |
| Services | `app/Services` | Règles métier : une note appartient à son auteur, tri, création, modification, suppression ; compte (inscription, réinitialisation du mot de passe, profil, suppression) | Aucune connaissance de HTTP ni du JSON |
| Modèles | `app/Models` | Tables, relations, champs modifiables | Aucune règle métier |
| API Resources | `app/Http/Resources` | Choisir les champs exposés en JSON (jamais le mot de passe ni le `user_id` des autres) | Aucune requête |
| Format de réponse | Trait `ApiResponse` (succès) + `ApiExceptionRenderer` (erreurs), branché dans `bootstrap/app.php` | Envelopper toutes les réponses, erreurs comprises, dans `{ status, message, data }` | Aucune logique métier |

#### Arborescence du back-end

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Api/
│   │   │   ├── AuthController.php        # register, login (jeton), logout, utilisateur courant, mot de passe oublié, réinitialisation
│   │   │   ├── ProfileController.php     # modifier le profil, changer le mot de passe, supprimer le compte
│   │   │   ├── NoteController.php        # index, store, update, destroy
│   │   │   └── TagController.php         # index, store
│   │   ├── Concerns/
│   │   │   ├── ApiResponse.php           # success() / error() → { status, message, data }
│   │   │   └── TokenCookie.php           # pose / efface le JWT dans le cookie HttpOnly (front web)
│   ├── Requests/
│   │   ├── LoginRequest.php              # email, password
│   │   ├── RegisterRequest.php           # name, email unique, password confirmé
│   │   ├── ForgotPasswordRequest.php     # email
│   │   ├── ResetPasswordRequest.php      # token, email, password confirmé
│   │   ├── UpdateProfileRequest.php      # name, email unique (sauf le sien)
│   │   ├── UpdatePasswordRequest.php     # current_password vérifié, password confirmé
│   │   ├── DeleteAccountRequest.php      # password vérifié
│   │   ├── NoteRequest.php               # text, tag_id (création et modification)
│   │   └── StoreTagRequest.php           # name
│   └── Resources/
│       ├── NoteResource.php              # id, text, tag, dates
│       ├── TagResource.php               # id, name
│       └── UserResource.php              # id, name, email
├── OpenApi/                              # spécification Swagger en attributs PHP (page /api/documentation)
│   ├── ApiSpecification.php, Schemas.php
│   └── AuthEndpoints.php, ProfileEndpoints.php, NoteEndpoints.php, TagEndpoints.php
├── Exceptions/
│   └── ApiExceptionRenderer.php          # exception → { status, message, data } (routes api/*)
├── Services/
│   ├── Contracts/
│   │   ├── AuthServiceInterface.php      # register, login, logout, lien et réinitialisation du mot de passe
│   │   ├── ProfileServiceInterface.php   # update, updatePassword, delete
│   │   ├── NoteServiceInterface.php
│   │   └── TagServiceInterface.php
│   ├── AuthService.php
│   ├── ProfileService.php
│   ├── NoteService.php
│   └── TagService.php
├── Models/
│   ├── User.php                          # + JWTSubject (identité du jeton), + relation notes()
│   ├── Note.php
│   └── Tag.php
└── Providers/AppServiceProvider.php      # lie chaque interface à son service
routes/
├── api.php                               # routes REST, toutes sous le préfixe /api/v1
└── web.php                               # sert l'application React (route password.reset + attrape-tout)
```

#### Inversion de dépendance

```mermaid
classDiagram
    class NoteController {
        -NoteServiceInterface noteService
        +index(Request)
        +store(NoteRequest)
        +update(NoteRequest, int id)
        +destroy(Request, int id)
    }
    class NoteServiceInterface {
        <<interface>>
        +listForUser(User) Collection
        +create(User, array) Note
        +update(User, int noteId, array) Note
        +delete(User, int noteId) void
    }
    class NoteService {
        +listForUser(User) Collection
        +create(User, array) Note
        +update(User, int noteId, array) Note
        +delete(User, int noteId) void
    }
    class AuthController {
        -AuthServiceInterface authService
        +register(RegisterRequest)
        +login(LoginRequest)
        +logout()
        +user(Request)
        +forgotPassword(ForgotPasswordRequest)
        +resetPassword(ResetPasswordRequest)
    }
    class AuthServiceInterface {
        <<interface>>
        +register(array) string
        +login(email, password) string
        +logout() void
        +sendPasswordResetLink(email) void
        +resetPassword(array) void
    }
    class AuthService {
        +register(array) string
        +login(email, password) string
        +logout() void
        +sendPasswordResetLink(email) void
        +resetPassword(array) void
    }
    NoteController --> NoteServiceInterface : dépend de
    NoteService ..|> NoteServiceInterface : implémente
    AuthController --> AuthServiceInterface : dépend de
    AuthService ..|> AuthServiceInterface : implémente
```

- **Avant :** `Notes.php` appelait directement `Note::create(...)` et lisait l'utilisateur avec `Auth::id()`. Il dépendait du détail (la classe concrète, la session).
- **Après :** le contrôleur reçoit un `NoteServiceInterface` par son constructeur. `AppServiceProvider` indique à Laravel quelle classe fournir. Un test remplace d'ailleurs `NoteService` par un faux service sans toucher au contrôleur.
- `TagController` et `TagService` suivent le même schéma (`all()`, `create(array)`), ainsi que `ProfileController` et `ProfileService` (`update`, `updatePassword`, `delete`). `ProfileController` dépend aussi de `AuthServiceInterface` : supprimer le compte invalide d'abord le jeton (`logout`), puis supprime l'utilisateur.

#### Parcours d'une requête : « Créer une note » via l'API

Chaque participant est une couche du projet : la requête traverse les vérifications (jeton, puis données), puis le contrôleur confie le travail au service, qui passe par le modèle pour écrire en base. La façon dont le contrôleur reçoit le service (injection de dépendances) est expliquée plus haut, dans « Inversion de dépendance ».

```mermaid
sequenceDiagram
    actor C as Client (React, mobile, Bruno)
    participant R as Routes + auth:api
    participant V as NoteRequest
    participant CT as NoteController
    participant S as NoteService
    participant M as Note (Eloquent)
    C->>R: POST /api/v1/notes + jeton, { text, tag_id }
    R->>R: jeton valide ? (sinon 401)
    R->>V: validation (sinon 422)
    V->>CT: données validées
    CT->>S: create(utilisateur, données)
    S->>M: $user->notes()->create(...)
    M-->>S: note enregistrée
    S-->>CT: Note
    CT-->>C: 201 { status, message, data } (via NoteResource)
```

À comparer avec le même parcours dans l'architecture de base (section 2.4) : la validation (`NoteRequest`), la règle métier (`NoteService`) et la mise en forme de la réponse (`NoteResource`, `ApiResponse`) sont maintenant dans des fichiers distincts.

#### Parcours d'une erreur : modifier la note d'un autre utilisateur

```mermaid
sequenceDiagram
    actor C as Client
    participant CT as NoteController.php
    participant S as NoteService.php
    participant B as bootstrap/app.php
    participant E as ApiExceptionRenderer.php
    C->>CT: PUT /api/v1/notes/7 (note d'un autre utilisateur)
    CT->>S: update(utilisateur, 7, données)
    S->>S: $user->notes()->findOrFail(7) : introuvable dans MES notes
    S--xCT: ModelNotFoundException
    CT--xB: l'exception remonte jusqu'au gestionnaire d'erreurs
    B->>E: URL api/* : render(exception)
    E-->>C: 404 { status: "error", message: "Not Found", data: null }
```

Le contrôleur et le service ne fabriquent jamais de réponse d'erreur : ils lèvent une exception, et un seul fichier (`ApiExceptionRenderer.php`) la traduit en réponse au format commun. Les autres erreurs suivent le même chemin : validation (422), authentification (401), trop de tentatives (429), erreur inattendue (500).

#### Points clés du fonctionnement

- **Isolation des notes :** le service ne cherche que dans les notes de l'utilisateur connecté (`$user->notes()`). Une note d'un autre utilisateur est donc « introuvable » : réponse 404, sans révéler qu'elle existe.
- **Aucun appel statique dans les services et contrôleurs :** l'utilisateur est passé en paramètre ; `TagService` reçoit le modèle `Tag` par son constructeur. `AuthService` reçoit par son constructeur le guard JWT (`attempt`, `login`, `logout`), le gestionnaire de réinitialisation des mots de passe de Laravel (*password broker*) et le répartiteur d'événements, sans appel statique.
- **Connexion :** `AuthService` vérifie l'email et le mot de passe avec le guard JWT, qui renvoie un jeton signé valable 60 minutes ; un mauvais mot de passe répond 422. `POST /api/v1/login` est limité à 5 tentatives par minute et par adresse IP (429).
- **Données exposées :** les API Resources listent explicitement les champs ; ni mot de passe ni `user_id` ne sortent. Les services ne reçoivent que les champs validés.

#### Stack technique cible par composant

Même démarche que pour l'architecture de base : après les composants, la technologie qui réalise chacun d'eux.

| Composant (schéma ci-dessus) | Technologie | Pourquoi ce choix |
|---|---|---|
| Clients | Front React 19 avec Redux Toolkit + RTK Query (state management) et React Router, testé avec Vitest ; app mobile ; Bruno et Swagger UI pour tester | Exigés ou recommandés par les spécifications |
| Routes | Routeur de Laravel 12 (PHP 8.4), `routes/api.php`, préfixe `/api/v1` | Framework existant conservé ; version dans l'URL pour le mobile |
| Middlewares | **JWT** avec `php-open-source-saver/jwt-auth` (guard `api`, middleware `auth:api`) et limiteur de Laravel (`throttle:5,1`) | Un seul mécanisme (le JWT) pour tous les clients ; le jeton voyage dans un cookie `HttpOnly` pour le front web et dans l'en-tête Bearer pour les autres ; bloquer les essais de mot de passe en série |
| Form Requests | Validation de Laravel (`FormRequest`) | Validation séparée du contrôleur |
| Contrôleurs API | Contrôleurs Laravel | Un cas d'usage par méthode |
| Interfaces et services | Classes PHP 8.4, conteneur d'injection de Laravel (`AppServiceProvider`) | Inversion de dépendance sans bibliothèque en plus |
| Modèles | Eloquent | ORM déjà en place (pas de couche Repository) |
| Mise en forme JSON | API Resources (`JsonResource`), trait `ApiResponse`, `ApiExceptionRenderer` | Format `{ status, message, data }` exigé par les spécifications |
| Base de données | SQLite par PDO ; migrations Laravel (dont l'index unique sur `tags.name`) | Base existante, suffisante pour le projet |
| Documentation de l'API | L5-Swagger (OpenAPI 3, Swagger UI sur `/api/documentation`) | Outil reconnu, description à part des contrôleurs |
| Tests | Pest (tests automatisés), collection Bruno (tests manuels) | Pest déjà présent ; Bruno équivalent à Postman |

#### Versions des logiciels utilisés

Versions installées, figées par `composer.lock` et `package-lock.json` :

| Logiciel | Version | Rôle |
|---|---|---|
| PHP | 8.4 | Langage du back-end (8.4 minimum exigé par les spécifications) |
| Laravel | 12.20 | Framework du back-end |
| `php-open-source-saver/jwt-auth` | 2.10 | Création et vérification des jetons JWT |
| L5-Swagger | 11.3 (OpenAPI 3) | Page Swagger de l'API |
| Pest | 3.8 | Tests du back-end |
| SQLite | 3.54 | Base de données |
| Node.js | 24 | Exécution des outils du front (build, tests) |
| React et React DOM | 19.3 | Interface |
| Redux Toolkit (RTK Query inclus) | 2.15 | Store, appels à l'API, cache |
| React Redux | 9.3 | Lien entre les composants React et le store |
| React Router | 7.18 | Routeur côté client |
| Vite, `laravel-vite-plugin`, `@vitejs/plugin-react` | 6.2, 1.2, 4.7 | Build du front |
| Tailwind CSS | 4.0 | Styles |
| Vitest, Testing Library, happy-dom | 3.2, 16.3, 21.0 | Tests du front |

#### Authentification par jeton JWT

Tous les clients s'authentifient de la même façon : **stateless**, sans session côté serveur.

| Étape | Ce qui se passe | Où |
|---|---|---|
| Connexion | `POST /api/v1/login` : le guard JWT vérifie l'email et le mot de passe, puis renvoie un jeton signé, dans le JSON (pour le mobile et les outils) et dans un cookie `HttpOnly` (pour le front web) | `AuthService::login()`, guard `api` (`config/auth.php`) |
| Contenu du jeton | Trois parties (en-tête, contenu, signature). Le contenu indique l'utilisateur (`sub`) et la date d'expiration (`exp`, 60 minutes). La signature est calculée avec `JWT_SECRET` (`.env`), impossible à falsifier sans ce secret | `config/jwt.php` (`ttl` = 60) |
| Appels suivants | Le mobile et les outils envoient `Authorization: Bearer <jeton>` ; le navigateur renvoie tout seul le cookie. Dans les deux cas, `auth:api` vérifie la signature et l'expiration | `routes/api.php` |
| Expiration | Après 60 minutes : 401, l'utilisateur se reconnecte | Test « a token expires after 60 minutes » |
| Déconnexion | `POST /api/v1/logout` ajoute le jeton à une **liste noire** : il est refusé ensuite, même avant son expiration. Pour le front web, le cookie est aussi effacé | `AuthService::logout()` |

**Front web : le jeton dans un cookie `HttpOnly`.** À la connexion et à l'inscription, le serveur pose le JWT dans un cookie `HttpOnly`, `Secure` et `SameSite=Strict`, que le navigateur renvoie tout seul à chaque requête :

| Protection | Comment |
|---|---|
| Vol du jeton par une faille XSS | `HttpOnly` : JavaScript ne peut pas lire le cookie, ni le store ni aucun script n'a accès au jeton |
| Interception | `Secure` : le cookie ne circule qu'en HTTPS |
| Faille CSRF (requête envoyée depuis un autre site avec le cookie) | `SameSite=Strict` : le cookie n'est jamais joint à une requête venue d'un autre site ; le front est servi depuis la même adresse que l'API |
| Jeton volé malgré tout | Durée de 60 minutes, liste noire au logout, mot de passe redemandé pour les actions sensibles |

Le mobile garde l'en-tête Bearer : c'est le même jeton et le même guard, seul le transport change. Le cookie est posé et effacé par le trait `TokenCookie` (utilisé par `login`, `register`, `logout` et la suppression du compte) ; le paquet JWT lit déjà un cookie nommé `token`, sans configuration. 5 tests le vérifient (`TokenCookieApiTest`).

#### Réinitialisation du mot de passe

L'API réutilise le mécanisme déjà fourni par Laravel et utilisé par la page d'origine : aucun serveur de mail ni bibliothèque n'est ajouté.

| Étape | Ce qui se passe | Où |
|---|---|---|
| Demande | `POST /api/v1/forgot-password` : Laravel crée un jeton à usage unique (valable 60 minutes, enregistré chiffré dans `password_reset_tokens`) et envoie l'e-mail avec le lien | `AuthService::sendPasswordResetLink()`, *password broker* |
| Envoi de l'e-mail | En développement, `MAIL_MAILER=log` : l'e-mail est écrit dans `storage/logs/laravel.log` au lieu d'être envoyé (réglage d'origine). En production, il suffit de changer `MAIL_MAILER` dans le `.env` | `.env`, `config/mail.php` |
| Réponse | Toujours la même (200), que le compte existe ou non : on ne révèle pas qui est inscrit | `AuthController::forgotPassword()` |
| Nouveau mot de passe | `POST /api/v1/reset-password` avec le jeton du lien : 200, ou 422 si le jeton est faux, expiré ou déjà utilisé | `AuthService::resetPassword()` |

**Le lien de l'e-mail ouvre la page React.** Laravel construit ce lien avec la route nommée `password.reset`. Cette route (`/reset-password/{token}`, dans `routes/web.php`) sert l'application React, qui lit le jeton et l'e-mail dans l'URL puis appelle `POST /api/v1/reset-password`. Garder le nom et l'adresse de la route d'origine évite toute configuration supplémentaire (`ResetPassword::createUrlUsing`).

#### Front-end

Le front est une application **React** placée dans `resources/js` de l'application Laravel. Laravel ne sert qu'une page HTML vide (la « coquille ») qui charge React. Ensuite, tout l'affichage est construit dans le navigateur, et les données passent **uniquement par l'API** en JSON, avec le jeton JWT transporté dans un cookie `HttpOnly` : les mêmes endpoints qu'une application mobile. Le front n'appelle jamais un service PHP directement.

```mermaid
flowchart LR
    subgraph LARAVEL["Application Laravel"]
        SHELL["Vue Blade unique<br>div#app + @vite"]
        API["API REST<br>/api/v1"]
    end

    subgraph REACT["Front React (resources/js), exécuté dans le navigateur"]
        APP["app.jsx<br>point d'entrée"]
        ROUTER["Routeur côté client<br>pages publiques ou protégées"]
        subgraph PUB["Pages publiques"]
            PA["Accueil, Connexion, Inscription,<br>Mot de passe oublié, Réinitialisation"]
        end
        subgraph PRIV["Pages protégées"]
            PN["Mes notes<br>formulaire de note, liste, note,<br>liste des tags, formulaire de tag"]
            PS["Réglages<br>profil, mot de passe,<br>apparence, suppression du compte"]
        end
        DATA["Store Redux unique<br>cache RTK Query<br>(appels à l'API)"]
    end

    SHELL -- "charge" --> APP --> ROUTER
    ROUTER --> PUB
    ROUTER --> PRIV
    PUB -- "actions" --> DATA
    PRIV -- "actions" --> DATA
    DATA -- "état à afficher" --> PUB
    DATA -- "état à afficher" --> PRIV
    DATA -- "HTTP + JSON<br>cookie HttpOnly (JWT)" --> API
```

**Lecture :** le navigateur reçoit une seule page de Laravel, qui charge `app.jsx`. Le routeur côté client choisit la page à afficher selon l'URL, sans rappeler le serveur. Les pages ne font que de l'affichage : quand l'utilisateur agit, elles déclenchent une action, et c'est le store (avec RTK Query) qui appelle l'API puis met à jour ce qui est affiché. Une page protégée renvoie vers la connexion si aucun utilisateur n'est connecté ; la vraie protection reste l'API, qui répond 401 sans jeton valide.

| Principe | Pourquoi |
|---|---|
| Un composant React par élément d'interface identifié en section 2.10 | Migration traçable : chaque vue Blade a eu son remplaçant (liste complète en section 4.2) |
| Affichage séparé de l'état et des appels à l'API | Les composants restent simples et testables ; l'état et les appels sont dans le store (section 3.c) |
| Aucune logique métier dans React | Les règles restent dans les services, derrière l'API : elles servent le web et le mobile, et le navigateur ne peut pas les contourner |
| Le back-end change peu | L'API couvre déjà toutes les fonctionnalités (section 1.1) ; seule la pose du jeton dans un cookie est ajoutée pour le front web |

#### Organisation du code front

Le code React est rangé en trois dossiers, qui reprennent les trois catégories de la section 2.10 : l'affichage (`ui/`), l'état (`store/`) et les échanges avec l'API (`services/`).

```text
resources/js/
├── app.jsx                  # point d'entrée : branche le store (<Provider>) et le routeur
├── router.jsx               # une route par page, sous deux gabarits (accès et application)
├── store/
│   └── store.js             # store unique (configureStore) : le cache de RTK Query
├── services/
│   ├── api.js               # RTK Query (createApi) : adresse de l'API, 15 endpoints, cache, 401
│   ├── apiErrors.js         # lecture des erreurs { status, message, data } de l'API
│   └── theme.js             # thème clair / sombre : localStorage et classe `dark` de la page
└── ui/
    ├── layouts/             # AuthLayout (visiteurs), AppLayout (connectés), SettingsLayout
    ├── pages/               # HomePage, LoginPage, RegisterPage, ForgotPasswordPage,
    │                        # ResetPasswordPage, NotesPage, ProfilePage, PasswordPage, AppearancePage
    └── components/          # NoteForm, NoteList, NoteItem, TagSelect, TagForm, DeleteAccountForm,
                             # TextField, ErrorMessage, StatusMessage, SubmitButton, PageHeader
```

Les tests (`*.test.js(x)`) sont placés à côté du fichier qu'ils testent ; `testUtils.jsx` fournit un faux serveur d'API et le rendu avec un store neuf.

| Dossier | Rôle | Ce qu'il ne fait pas |
|---|---|---|
| `ui/components/` | Afficher : reçoit ses données et ses fonctions par les *props* | Ne lit pas le store, n'appelle pas l'API |
| `ui/pages/` et `ui/layouts/` | Relier l'écran au store : lisent l'état avec les hooks de RTK Query, déclenchent les actions, passent les données aux composants. Les gabarits protègent aussi les pages : `AppLayout` renvoie vers la connexion si `getUser` échoue, `AuthLayout` renvoie vers l'application si l'utilisateur est connecté | Pas de `fetch`, pas de règle métier |
| `store/` | Créer le store unique, qui contient le cache de RTK Query (utilisateur connecté, notes, tags) | Pas d'appel HTTP direct |
| `services/` | `api.js` décrit chaque endpoint, garde les réponses en cache et réagit au 401 (effets centralisés) ; `theme.js` gère la préférence d'affichage | Pas d'affichage, pas de jeton à manipuler (il est dans le cookie) |

**Rôle de chaque couche du front (View, ViewModel, Model) :** Redux suit le pattern Flux et non MVVM ; ce tableau montre quelle partie du code joue chacun de ces rôles.

| Couche | Où | Rôle | Exemple |
|---|---|---|---|
| **View** | `ui/components/` | Afficher à partir des *props* et remonter les actions de l'utilisateur | `NoteList` affiche les notes reçues ; `NoteForm` appelle `onSubmit` avec `{ text, tag_id }` |
| **ViewModel** | `ui/pages/`, `ui/layouts/`, avec les hooks de RTK Query | Préparer les données pour la vue et exposer les actions : lire l'état, déclencher les requêtes, traduire les erreurs | `NotesPage` : `useGetNotesQuery()` fournit `notes`, `useAddNoteMutation()` fournit l'action d'ajout, `fieldErrors()` les messages 422 |
| **Model** | `store/` et `services/api.js`, puis l'API Laravel | Garder les données (cache), échanger avec l'API ; les règles métier restent côté back | Le cache de `getNotes` ; l'endpoint `addNote` ; `NoteService::create()` côté back |

Les URL des pages reprennent celles de l'application d'origine (`/login`, `/register`, `/forgot-password`, `/reset-password/:token`, `/dashboard`, `/settings/profile`, `/settings/password`, `/settings/appearance`), ce qui garde valides les liens existants, dont celui de l'e-mail de réinitialisation.

### 3.b Spécifications API REST

Toutes les URL commencent par `/api/v1` (API versionnée). Les routes marquées 🔒 exigent d'être authentifié (`Authorization: Bearer <jeton JWT>`). Le front web, lui, envoie le même jeton dans un cookie `HttpOnly` (section 3.a, « Authentification par jeton JWT »).

#### Liste des endpoints

| Méthode | URL | Rôle | Corps attendu | Succès | Erreurs possibles | Utilisé par le front (page · hook RTK Query) |
|---|---|---|---|---|---|---|
| POST | `/api/v1/register` | Créer un compte (connecté directement) | `name`, `email`, `password`, `password_confirmation` | 201 + jeton et utilisateur (+ cookie `HttpOnly`) | 422 | `RegisterPage` · `useRegisterMutation` |
| POST | `/api/v1/login` | Obtenir un jeton d'accès | `email`, `password` | 200 + jeton et utilisateur (+ cookie `HttpOnly`) | 422, 429 | `LoginPage` · `useLoginMutation` |
| POST | `/api/v1/forgot-password` | Recevoir un lien de réinitialisation par e-mail | `email` | 200 (même réponse si le compte n'existe pas) | 422 | `ForgotPasswordPage` · `useForgotPasswordMutation` |
| POST | `/api/v1/reset-password` | Choisir un nouveau mot de passe avec le jeton du lien | `token`, `email`, `password`, `password_confirmation` | 200 | 422 | `ResetPasswordPage` · `useResetPasswordMutation` |
| POST | `/api/v1/logout` 🔒 | Révoquer le jeton courant | — | 200 | 401 | `AppLayout` · `useLogoutMutation` |
| GET | `/api/v1/user` 🔒 | Utilisateur connecté | — | 200 | 401 | `AppLayout`, `AuthLayout`, `HomePage`, `ProfilePage` · `useGetUserQuery` |
| PUT | `/api/v1/user` 🔒 | Modifier mon nom et mon e-mail | `name`, `email` | 200 | 401, 422 | `ProfilePage` · `useUpdateProfileMutation` |
| PUT | `/api/v1/user/password` 🔒 | Changer mon mot de passe | `current_password`, `password`, `password_confirmation` | 200 | 401, 422 | `PasswordPage` · `useUpdatePasswordMutation` |
| DELETE | `/api/v1/user` 🔒 | Supprimer mon compte et mes notes | `password` | 200 | 401, 422 | `ProfilePage` (`DeleteAccountForm`) · `useDeleteAccountMutation` |
| GET | `/api/v1/notes` 🔒 | Mes notes avec leur tag, de la plus récente à la plus ancienne | — | 200 | 401 | `NotesPage` · `useGetNotesQuery` |
| POST | `/api/v1/notes` 🔒 | Créer une note | `text`, `tag_id` | 201 | 401, 422 | `NotesPage` (`NoteForm`) · `useAddNoteMutation` |
| PUT | `/api/v1/notes/{id}` 🔒 | Modifier une de mes notes | `text`, `tag_id` | 200 | 401, 404, 422 | `NotesPage` (`NoteItem`) · `useUpdateNoteMutation` |
| DELETE | `/api/v1/notes/{id}` 🔒 | Supprimer une de mes notes | — | 200 | 401, 404 | `NotesPage` (`NoteItem`) · `useDeleteNoteMutation` |
| GET | `/api/v1/tags` 🔒 | Liste des tags | — | 200 | 401 | `NotesPage` (`TagSelect`) · `useGetTagsQuery` |
| POST | `/api/v1/tags` 🔒 | Créer un tag | `name` | 201 | 401, 422 | `NotesPage` (`TagForm`) · `useAddTagMutation` |

#### Format de réponse commun

Succès :

```json
{
  "status": "success",
  "message": "Note created.",
  "data": {
    "id": 12,
    "text": "Acheter du pain",
    "tag": { "id": 3, "name": "Perso" },
    "created_at": "2026-10-20T09:15:00.000000Z",
    "updated_at": "2026-10-20T09:15:00.000000Z"
  }
}
```

Erreur de validation (422) :

```json
{
  "status": "error",
  "message": "The given data was invalid.",
  "data": {
    "errors": { "tag_id": ["The selected tag id is invalid."] }
  }
}
```

#### Codes HTTP utilisés

| Code | Quand |
|---|---|
| 200 OK | Lecture, modification, suppression ou connexion réussie |
| 201 Created | Création d'un compte, d'une note ou d'un tag |
| 401 Unauthorized | Jeton absent, invalide, expiré ou révoqué |
| 404 Not Found | Route inconnue, note inexistante **ou appartenant à un autre utilisateur** (on ne révèle pas son existence) |
| 405 Method Not Allowed | Verbe HTTP non prévu sur cette URL |
| 422 Unprocessable Content | Données invalides, mot de passe actuel incorrect, jeton de réinitialisation invalide |
| 429 Too Many Requests | Trop de tentatives de connexion |
| 500 Internal Server Error | Erreur inattendue (message générique, sans détail technique) |

**Choix pour `DELETE` :** la suppression répond `200` avec `data: null`, et non `204 No Content`. Un `204` n'a pas de corps, ce qui casserait le format commun `{ status, message, data }` exigé par les spécifications.

#### Exemple de requête et de réponse pour chaque endpoint

Les réponses ci-dessous ont été obtenues en appelant l'API (les dates et le jeton sont raccourcis). Toutes les requêtes envoient `Accept: application/json` ; les routes 🔒 envoient aussi `Authorization: Bearer <jeton>`.

**`POST /api/v1/login`** — corps : `{ "email": "test@example.com", "password": "password" }`

```json
200 { "status": "success", "message": "Logged in.", "data": { "token": "eyJ0eXAiOiJKV1Qi…", "user": { "id": 1, "name": "Test User", "email": "test@example.com" } } }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "email": ["These credentials do not match our records."] } } }
429 { "status": "error", "message": "Too Many Requests", "data": null }
```

**`POST /api/v1/register`** — corps : `{ "name": "Alice", "email": "alice@example.com", "password": "password123", "password_confirmation": "password123" }`

```json
201 { "status": "success", "message": "Registered.", "data": { "token": "eyJ0eXAiOiJKV1Qi…", "user": { "id": 2, "name": "Alice", "email": "alice@example.com" } } }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "email": ["The email has already been taken."] } } }
```

**`POST /api/v1/forgot-password`** — corps : `{ "email": "test@example.com" }`

```json
200 { "status": "success", "message": "A reset link will be sent if the account exists.", "data": null }
```

**`POST /api/v1/reset-password`** — corps : `{ "token": "f1ed4785…", "email": "test@example.com", "password": "new-password", "password_confirmation": "new-password" }`

```json
200 { "status": "success", "message": "Password reset.", "data": null }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "email": ["This password reset token is invalid."] } } }
```

**`POST /api/v1/logout`** 🔒 — sans corps

```json
200 { "status": "success", "message": "Logged out.", "data": null }
401 { "status": "error", "message": "Unauthenticated.", "data": null }
```

**`GET /api/v1/user`** 🔒

```json
200 { "status": "success", "message": "OK", "data": { "id": 1, "name": "Test User", "email": "test@example.com" } }
```

**`PUT /api/v1/user`** 🔒 — corps : `{ "name": "Marie", "email": "marie@example.com" }`

```json
200 { "status": "success", "message": "Profile updated.", "data": { "id": 1, "name": "Marie", "email": "marie@example.com" } }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "email": ["The email has already been taken."] } } }
```

**`PUT /api/v1/user/password`** 🔒 — corps : `{ "current_password": "password", "password": "new-password", "password_confirmation": "new-password" }`

```json
200 { "status": "success", "message": "Password updated.", "data": null }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "current_password": ["The password is incorrect."] } } }
```

**`DELETE /api/v1/user`** 🔒 — corps : `{ "password": "password" }`

```json
200 { "status": "success", "message": "Account deleted.", "data": null }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "password": ["The password is incorrect."] } } }
```

**`GET /api/v1/notes`** 🔒

```json
200 { "status": "success", "message": "Notes retrieved.", "data": [ { "id": 11, "text": "Acheter du pain", "tag": { "id": 1, "name": "Perso" }, "created_at": "…", "updated_at": "…" } ] }
```

**`POST /api/v1/notes`** 🔒 — corps : `{ "text": "Acheter du pain", "tag_id": 1 }`

```json
201 { "status": "success", "message": "Note created.", "data": { "id": 11, "text": "Acheter du pain", "tag": { "id": 1, "name": "Perso" }, "created_at": "…", "updated_at": "…" } }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "text": ["The text field is required."], "tag_id": ["The selected tag id is invalid."] } } }
```

**`PUT /api/v1/notes/{id}`** 🔒 — corps : `{ "text": "Acheter du pain complet", "tag_id": 1 }`

```json
200 { "status": "success", "message": "Note updated.", "data": { "id": 11, "text": "Acheter du pain complet", "tag": { "id": 1, "name": "Perso" }, "created_at": "…", "updated_at": "…" } }
404 { "status": "error", "message": "Not Found", "data": null }
```

**`DELETE /api/v1/notes/{id}`** 🔒

```json
200 { "status": "success", "message": "Note deleted.", "data": null }
404 { "status": "error", "message": "Not Found", "data": null }
```

**`GET /api/v1/tags`** 🔒

```json
200 { "status": "success", "message": "Tags retrieved.", "data": [ { "id": 1, "name": "Perso" }, { "id": 2, "name": "Travail" } ] }
```

**`POST /api/v1/tags`** 🔒 — corps : `{ "name": "Perso" }`

```json
201 { "status": "success", "message": "Tag created.", "data": { "id": 21, "name": "Perso" } }
422 { "status": "error", "message": "The given data was invalid.", "data": { "errors": { "name": ["The name has already been taken."] } } }
```

#### Gestion des erreurs

Une seule classe, `ApiExceptionRenderer`, transforme les erreurs des URL `api/*` en réponses au format commun : données invalides → 422, non authentifié → 401, introuvable → 404, verbe non prévu → 405, trop de tentatives → 429, toute autre erreur → 500 avec un message générique « Server error. », sans détail technique. Les pages web gardent leurs erreurs HTML.

#### Documentation et tests de l'API

| Outil | Rôle |
|---|---|
| Page Swagger (`/api/documentation`) | Décrit les 15 endpoints et permet de les appeler (« Try it out »). La description est écrite dans `app/OpenApi/`, à part des contrôleurs |
| Tests automatisés de l'API (`tests/Feature/Api`) | 64 tests : succès et erreurs 401, 404, 422, 429 de chaque endpoint, expiration du jeton après 60 minutes, contrainte d'unicité des tags en base, format commun, absence de données sensibles, isolation entre utilisateurs, envoi du lien de réinitialisation (e-mail simulé avec `Notification::fake()`), jeton révoqué après la suppression du compte, remplacement du service par un faux pour vérifier que le contrôleur ne dépend que de l'interface, et pose, lecture et effacement du cookie `HttpOnly` |
| Tests automatisés du front (Vitest) | 29 tests : chaque page appelle le bon endpoint avec le bon corps, affiche les erreurs 422, se met à jour après une modification ; déconnexion et 401 qui vident le cache |
| Test des routes web (`tests/Feature/FrontRoutesTest.php`) | 8 tests : toute URL du front sert React, le lien de l'e-mail ouvre la page React, l'API n'est pas capturée par le front et répond 401 même sans en-tête `Accept: application/json` |
| Collection Bruno (`docs/bruno/`) | 23 requêtes prêtes à rejouer à la main, dont le parcours complet d'un compte (inscription → profil → mot de passe → suppression). Dernière exécution complète : 16/11/2026 ; après l'ajout du cookie, les 15 endpoints ont été revérifiés avec `curl` en n'utilisant que le cookie (26/11/2026) |
| README, section « API REST » | Mode d'emploi, règles de validation, exemples `curl` |

### 3.c Data flow du state management

Le front utilise **Redux Toolkit** avec **RTK Query**, qui suivent le pattern **Flux** : les données circulent toujours dans le même sens, de l'interface vers le store puis du store vers l'interface.

À ne pas confondre : le *state management* est l'organisation de l'état d'une application front ; le *State pattern* est un design pattern objet (un objet qui change de comportement selon son état, avec une classe par état). Renote utilise le premier, pas le second.

#### Le pattern Flux dans Renote

| Élément de Flux | Dans Redux Toolkit | Exemple Renote |
|---|---|---|
| **Action** : décrit ce qui s'est passé | Objet `{ type, payload }` créé par un slice ou par RTK Query | Requêtes `login`, `logout`, `addNote` |
| **Dispatcher** : transmet l'action au store | `store.dispatch(action)` | Clic sur « Déconnexion » → requête `logout` |
| **Store** : garde l'état, seul endroit où il change | Store unique, modifié par des reducers | `{ api: { …cache : getUser, getNotes, getTags… } }` |
| **Vue** : affiche l'état et déclenche les actions | Composants React, qui lisent l'état avec des selectors | `NotesPage` lit les notes, `NoteList` les affiche |

#### Circulation de l'information

```mermaid
flowchart LR
    UI["UI (ui/)<br>pages et composants"]

    subgraph STORE["Store Redux unique (store/)"]
        MID["Middleware RTK Query<br>effets et cache (services/api.js)"]
        RED["Reducer api<br>généré par RTK Query"]
        STATE[("État<br>cache : utilisateur, notes, tags")]
    end

    API["API REST /api/v1"]

    UI -- "① action / event<br>requête RTK Query (login, addNote…)" --> MID
    MID -- "② effet : HTTP + JSON<br>cookie HttpOnly (JWT)" --> API
    API -- "③ { status, message, data }" --> MID
    MID -- "action « requête réussie »" --> RED
    RED --> STATE
    STATE -- "④ selectors<br>useGetUserQuery, useGetNotesQuery" --> UI
```

**Lecture :** un composant ne modifie jamais les données lui-même. Il envoie une action (①) : une requête RTK Query, comme `login` ou `addNote`. Le middleware de RTK Query appelle l'API, le navigateur joignant le cookie (②) ; la réponse (③) est transformée en action, que le reducer généré par RTK Query range dans le cache. Les composants lisent l'état par des selectors et se réaffichent quand il change (④).

#### Où vit chaque donnée

| Donnée | Où | Pourquoi |
|---|---|---|
| Utilisateur connecté | Cache de RTK Query (`getUser`) | Lu par les gabarits avec `useGetUserQuery()`. Pas de slice à part : l'utilisateur serait sinon gardé deux fois |
| Jeton JWT | Cookie `HttpOnly`, géré par le navigateur | Illisible par JavaScript : ni le store ni les composants n'y ont accès |
| Notes, tags | Cache de RTK Query (store) | Copie des données du serveur : elles ne sont pas recopiées dans un slice, pour éviter deux versions de la même donnée |
| Chargement et erreurs d'un appel | RTK Query (`isLoading`, `error`) | Fournis pour chaque requête |
| Saisie en cours | Le formulaire lui-même (non contrôlé, lu avec `FormData` à l'envoi) | Inutile de la copier dans un état : elle ne sert qu'au moment de l'envoi |
| Note en cours de modification, confirmation de suppression du compte | État local du composant (`useState`) | État purement visuel, propre à un écran |
| Message de succès (« Note added. », « Saved. ») | État de la requête (`isSuccess`) | Déjà fourni par RTK Query : pas de copie |
| Thème clair ou sombre | `localStorage`, via `services/theme.js` | Préférence du navigateur, sans appel à l'API |

Pour que la liste se recharge seule après une modification, chaque requête de lecture déclare l'**étiquette de cache** qu'elle fournit (`Note`, `Tag`), et chaque modification déclare celle qu'elle rend périmée. Ces étiquettes de cache de RTK Query n'ont rien à voir avec les tags de Renote.

| Endpoint (`services/api.js`) | Requête | Étiquette de cache |
|---|---|---|
| `getNotes` | `GET /notes` | fournit `Note` |
| `addNote`, `updateNote`, `deleteNote` | `POST /notes`, `PUT` et `DELETE /notes/{id}` | rend `Note` périmée |
| `getTags` | `GET /tags` | fournit `Tag` |
| `addTag` | `POST /tags` | rend `Tag` périmée |
| `login`, `register`, `logout`, `getUser`, `updateProfile`, `updatePassword`, `deleteAccount`, `forgotPassword`, `resetPassword` | Endpoints de compte | `getUser` fournit `User` ; `login` et `register` la rendent périmée en cas de succès ; `logout` vide tout le cache |

#### Parcours complet d'une requête : du clic à la base de données

Ce schéma relie le front et le back : la requête part d'un composant React, traverse le store, l'API Laravel et ses couches, atteint la base, puis la réponse JSON revient jusqu'à l'écran.

```mermaid
sequenceDiagram
    actor U as Utilisateur
    participant R as React (NoteForm, NotesPage)
    participant Q as RTK Query (services/api.js)
    participant M as auth:api + NoteRequest
    participant C as NoteController
    participant S as NoteService + Note
    participant DB as SQLite
    U->>R: saisit le texte, choisit un tag, valide
    R->>Q: addNote({ text, tag_id })
    Q->>M: POST /api/v1/notes, JSON + cookie HttpOnly (JWT)
    M->>M: jeton valide ? (sinon 401) puis données valides ? (sinon 422)
    M->>C: données validées
    C->>S: create(utilisateur, données)
    S->>DB: INSERT INTO notes
    DB-->>S: note enregistrée
    S-->>C: Note avec son tag
    C-->>Q: 201 { status, message, data: note } via NoteResource
    Q->>Q: étiquette Note périmée
    Q->>C: GET /api/v1/notes (relecture automatique, même chemin)
    C-->>Q: 200 { status, message, data: [notes] }
    Q-->>R: useGetNotesQuery() renvoie la nouvelle liste
    R-->>U: NoteList réaffiche les notes
```

Si l'API répond **422**, `NotesPage` lit les messages avec `fieldErrors()` et les passe à `NoteForm`, qui les affiche sous les champs (le problème F5 disparaît). Si elle répond **401** (jeton absent, expiré ou révoqué), `services/api.js` vide tout le cache (`resetApiState`) : `getUser` est relancé, échoue, et `AppLayout` renvoie vers `/login`.

#### Connexion et jeton

1. `LoginPage` appelle `login({ email, password })`. L'API pose le JWT dans un cookie `HttpOnly` et répond l'utilisateur (le champ `token` du JSON, gardé pour le mobile, n'est pas lu par React).
2. La connexion réussie rend l'étiquette `User` périmée : `getUser` est relancé, l'utilisateur arrive dans le cache et `AuthLayout` ouvre l'application.
3. Pour chaque requête suivante, le navigateur joint le cookie tout seul (même adresse que l'API) : `services/api.js` n'a aucun jeton à manipuler.
4. Au démarrage de l'application, ou après un rechargement de la page, `getUser` (`GET /user`) dit si le cookie est encore valide : 200, l'utilisateur est rangé dans le cache ; 401, la page de connexion s'affiche.
5. La déconnexion appelle `POST /logout` : le jeton est mis en liste noire et le cookie effacé, puis tout le cache est vidé (`resetApiState`) : aucune donnée de l'utilisateur ne reste en mémoire.

Garder le jeton dans le store ou dans `sessionStorage` a été écarté : un script injecté (faille XSS) pourrait le lire. Un refresh token n'est pas nécessaire ici : le front est sur la même adresse que l'API, et une reconnexion toutes les 60 minutes est acceptable.

---

## 4. Analyse de l'écart

### 4.1 Back-end

Ce plan a été appliqué lors de la refonte du back-end. Ordre réel : corrections préalables (seeder, import mort), format de réponse commun, authentification JWT, services et interfaces, contrôleurs des notes puis des tags, branchement de Livewire sur les services, tests, documentation. Une relecture des spécifications (« toutes les fonctionnalités doivent être présentes ») a ensuite ajouté les endpoints de compte : inscription, mot de passe oublié, profil, mot de passe et suppression du compte.

#### À ajouter

| Composant | Fichier(s) | Raison | Statut |
|---|---|---|---|
| Routes API | `routes/api.php`, déclaré dans `bootstrap/app.php` | L'API n'existe pas | ✅ Fait |
| Authentification JWT | Paquet `php-open-source-saver/jwt-auth`, guard `api` (`config/auth.php`), `config/jwt.php`, secret `JWT_SECRET` | L'API doit savoir qui l'appelle, pour tous les clients | ✅ Fait |
| Contrôleurs API | `Api/AuthController`, `Api/NoteController`, `Api/TagController` | Un cas d'usage par méthode, sans logique métier | ✅ Fait |
| Form Requests | `LoginRequest`, `NoteRequest`, `StoreTagRequest` | Validation réutilisable, sortie des composants Livewire | ✅ Fait |
| Interfaces de services | `Services/Contracts/AuthServiceInterface`, `NoteServiceInterface`, `TagServiceInterface` | Inversion de dépendance | ✅ Fait |
| Services | `Services/AuthService`, `Services/NoteService`, `Services/TagService` | Logique métier isolée, testable sans HTTP | ✅ Fait |
| Liaisons interface → service | `AppServiceProvider::register()` | Indiquer au conteneur quelle classe injecter | ✅ Fait |
| API Resources | `NoteResource`, `TagResource`, `UserResource` | Contrôler les champs exposés | ✅ Fait |
| Format commun | Trait `ApiResponse` + `ApiExceptionRenderer` branché dans `bootstrap/app.php` | `{ status, message, data }` partout, erreurs 401, 404 et 422 comprises | ✅ Fait |
| Fonctionnalité « modifier une note » | `PUT /api/v1/notes/{id}`, `NoteService::update()` | Couvrir le verbe PUT demandé par la consigne | ✅ Fait |
| Gestion du compte dans l'API | `POST /register`, `/forgot-password`, `/reset-password`, `PUT /user`, `PUT /user/password`, `DELETE /user` ; `ProfileController`, `ProfileService` + interface, `AuthService` complété, 6 Form Requests | Les spécifications exigent que **toutes les fonctionnalités** restent présentes : sans ces endpoints, l'inscription, le mot de passe oublié et les réglages du compte disparaîtraient avec les pages Livewire | ✅ Fait |
| Collection Bruno | `docs/bruno/` (23 requêtes, environnement `local`) | Tester chaque endpoint à la main | ✅ Fait, exécutée : 23 requêtes, 33 assertions réussies |
| Documentation Swagger | `app/OpenApi/`, paquet L5-Swagger, page `/api/documentation` | Décrire l'API et l'appeler depuis le navigateur | ✅ Fait |
| Versionnement de l'API | `Route::prefix('v1')` dans `routes/api.php` | Faire évoluer l'API (une future `/v2`) sans casser les applications mobiles déjà installées | ✅ Fait |
| Index unique sur `tags.name` | Migration `add_unique_name_to_tags_table`, `TagFactory` (noms uniques) | Garantir l'absence de doublons en base, même en cas de requêtes simultanées | ✅ Fait |
| Tests Feature de l'API | `tests/Feature/Api/*` | Succès et erreurs de chaque endpoint | ✅ Fait (dont un test avec un faux service) |

#### À modifier

| Composant | Modification | Statut |
|---|---|---|
| `app/Models/User.php` | Implémenter `JWTSubject` (identité contenue dans le jeton) et ajouter la relation `notes()` | ✅ Fait |
| `app/Livewire/Notes.php`, `TagForm.php` | Remplacer les appels directs à Eloquent par les services injectés et réutiliser les règles des Form Requests : l'interface actuelle continue de marcher, sans logique ni validation dupliquées | ✅ Fait (puis supprimés avec la migration vers React) |
| `routes/web.php` | Retirer l'import de `NoteController`, qui ne pointe sur aucune classe existante | ✅ Fait |
| `database/seeders/DatabaseSeeder.php` | Ajouter les `use` de `Tag` et `Note` pour que le seed fonctionne | ✅ Fait |
| `bootstrap/app.php` | Déclarer `routes/api.php` et le rendu JSON des erreurs | ✅ Fait |

#### À supprimer

| Composant | Quand |
|---|---|
| ~~Import inutilisé de `NoteController` dans `routes/web.php`~~ | Fait |
| Composants Livewire, pages Volt, gabarits Blade et routes de pages | ✅ Fait avec la migration vers React : liste détaillée en section 4.2 |

### 4.2 Front-end

Écart entre le front de base (section 2.10 : interface produite par le serveur, mêlée au back-end) et le front React (section 3.a : il ne parle au back-end que par l'API). La migration s'est faite **par étapes** : le front React a d'abord été construit et vérifié sur une adresse temporaire (`/app`), page par page, pendant que l'interface Livewire restait en service ; une fois toutes les pages prêtes, React a pris les adresses d'origine et Livewire a été supprimé. Le back-end n'a presque pas changé : l'API couvrait déjà toutes les fonctionnalités.

#### Ajouté

| Composant React | Rôle | Remplace | Statut |
|---|---|---|---|
| `resources/js/app.jsx`, vue Blade unique `app.blade.php` | Point d'entrée et coquille HTML (`<div id="app">`) | `app.js` (vide), toutes les vues de page | ✅ Fait |
| `router.jsx` (React Router) | Une URL par page ; lit le jeton de réinitialisation dans l'URL | `routes/web.php`, `routes/auth.php`, middlewares `auth` et `guest` | ✅ Fait |
| `AuthLayout`, `AppLayout`, `SettingsLayout` | Gabarits ; renvoient vers la connexion ou vers l'application selon l'utilisateur | `layouts/auth/simple`, `layouts/app/sidebar`, `settings/layout` | ✅ Fait |
| `HomePage`, `LoginPage`, `RegisterPage`, `ForgotPasswordPage`, `ResetPasswordPage` | Pages d'accès | `welcome.blade.php`, pages Volt `livewire/auth/*` | ✅ Fait |
| `NotesPage`, `NoteForm`, `NoteList`, `NoteItem`, `TagSelect`, `TagForm` | Notes (création, liste, **modification**, suppression) et tags | `Notes.php`, `TagForm.php` et leurs vues, `dashboard.blade.php` | ✅ Fait |
| `ProfilePage`, `PasswordPage`, `DeleteAccountForm`, `AppearancePage` | Réglages du compte et thème | Pages Volt `livewire/settings/*` | ✅ Fait |
| `TextField`, `ErrorMessage`, `StatusMessage`, `SubmitButton`, `PageHeader` | Éléments réutilisés par tous les formulaires | Composants Flux, `@error`, `session('message')`, `action-message` | ✅ Fait |
| `services/api.js`, `services/apiErrors.js`, `store/store.js` | Appels à l'API, cache, lecture des erreurs, store unique | Appels directs aux services depuis Livewire, propriétés publiques, événement `tagCreated` | ✅ Fait |
| `services/theme.js` | Préférence clair / sombre | Objet `$flux.appearance` d'Alpine | ✅ Fait |
| Trait `TokenCookie` + `TokenCookieApiTest`, `FrontRoutesTest`, 29 tests Vitest | Jeton du front web dans un cookie `HttpOnly` ; tests | Session de l'interface Livewire | ✅ Fait |

#### Modifié

| Fichier | Modification | Statut |
|---|---|---|
| `routes/web.php` | Route `reset-password/{token}` nommée `password.reset` (lien de l'e-mail), puis une route qui sert React pour toutes les autres URL, sauf `api/`, `docs` (Swagger) et `up` | ✅ Fait |
| `AuthController` (`login`, `register`, `logout`), `ProfileController` (`destroy`) | Pose et effacement du cookie `HttpOnly` ; le JSON garde `token` pour le mobile | ✅ Fait |
| `vite.config.js`, `package.json` | Plugin React, entrée `app.jsx`, configuration de Vitest ; React, Redux Toolkit, React Router et outils de test ajoutés ; `axios` retiré (jamais utilisé : RTK Query appelle l'API avec `fetch`) et `autoprefixer` retiré (Tailwind 4 ajoute lui-même les préfixes, sans PostCSS) | ✅ Fait |
| `resources/css/app.css` | Flux retiré, classe `.field` commune, Tailwind conservé | ✅ Fait |
| `.env.example` | `VITE_API_URL=/api/v1` : adresse de l'API lue dans la configuration, pas écrite en dur | ✅ Fait |
| `app/Models/User.php`, `bootstrap/providers.php` | `initials()` et `VoltServiceProvider` retirés (ne servaient qu'à Livewire) | ✅ Fait |
| `bootstrap/app.php` | `redirectGuestsTo('/login')` : Laravel ne cherche plus la route nommée `login` de Livewire, supprimée ; une requête à l'API sans jeton répond 401 et non 500 | ✅ Fait |

#### Supprimé

| Fichiers | Remplacés par | Statut |
|---|---|---|
| `app/Livewire/*` (dont `Actions/Logout.php`), `resources/views/livewire/*` | Pages et composants React, `POST /api/v1/logout` | ✅ Fait |
| `resources/views/components/*`, `partials/*`, `flux/*`, `dashboard.blade.php`, `welcome.blade.php` | Gabarits et composants React | ✅ Fait |
| `routes/auth.php`, `VerifyEmailController`, pages `verify-email` et `confirm-password` | Rien : inactives dans l'application fournie (section 1.1) | ✅ Fait |
| Paquets `livewire/volt`, `livewire/flux` et `livewire/livewire` | — | ✅ Fait |
| Tests des pages Livewire (`tests/Feature/Auth/*`, `Settings/*`, `DashboardTest`) | Tests de l'API (Pest) et du front (Vitest) | ✅ Fait |

---

## 5. Justification de l'approche architecturale

### Back-end

| Décision | Justification |
|---|---|
| Rester sur Laravel | Le code existant, l'authentification et l'ORM sont déjà en place. Changer de framework n'apporterait rien au besoin |
| MVC avec une couche Services | Les contrôleurs restent fins (S de SOLID), et la logique métier est réutilisable par tout client : l'interface Livewire l'a utilisée pendant la migration, l'API la sert aujourd'hui au front React et au mobile |
| Interfaces pour les services | Les contrôleurs dépendent d'abstractions (D de SOLID). L'API a pu être ajoutée sans modifier les services, et un test remplace le service par un faux sans toucher au contrôleur |
| Pas de couche Repository | Eloquent joue déjà ce rôle. Une couche de plus pour deux entités serait de la sur-ingénierie |
| Form Requests | Une validation par cas d'usage, séparée du contrôleur |
| API Resources | Le contrôleur ne décide pas des champs exposés : pas de fuite de données sensibles |
| Une authentification sur l'API (absente du projet d'origine) | Les notes appartiennent chacune à un utilisateur : pour conserver cette fonctionnalité, l'API doit savoir qui l'appelle. L'authentification d'origine (session du starter kit) ne fonctionne que pour des pages web : elle est inutilisable par une application mobile ou un service externe, que les spécifications veulent pouvoir servir |
| JWT (`php-open-source-saver/jwt-auth`), jeton de 60 minutes | **Un seul mécanisme pour tous les clients** (front React, mobile, services externes), sans session côté serveur : plus simple à expliquer et à faire évoluer. Le jeton voyage dans un cookie `HttpOnly` pour le front web et dans l'en-tête Bearer pour les autres. Jeton signé et à durée courte ; le logout le met en liste noire. Alternative écartée : Passport (OAuth2, trop lourd). Les spécifications n'imposent aucun mode d'authentification |
| Limite de 5 tentatives sur `POST /api/v1/login` (`throttle:5,1`) | **Non-régression** : l'application d'origine limitait déjà la connexion web à 5 tentatives (`RateLimiter` dans le composant Volt `login`). Sans limite, l'API rouvrirait la porte aux essais de mot de passe en série |
| 404 au lieu de 403 sur la note d'un autre utilisateur | On ne révèle pas qu'une note existe |
| Swagger avec L5-Swagger, attributs dans `app/OpenApi/` | Outil reconnu qui sert une page Swagger UI ; la documentation vit dans ses propres fichiers, les contrôleurs ne contiennent que le HTTP (S de SOLID) |
| API versionnée `/api/v1` (préfixe de routes seul) | Une application mobile installée n'est pas mise à jour tout de suite : la version dans l'URL permettra d'ajouter une `/v2` sans la casser. Les contrôleurs ne sont pas dupliqués dans un dossier `V1` tant qu'aucune v2 n'existe |
| Index unique en base sur le nom des tags | La validation seule ne protège pas de deux requêtes simultanées ; la base est la dernière garantie |
| Endpoints de compte (inscription, mot de passe oublié, profil, suppression) | Les spécifications n'imposent pas de garder les composants, mais exigent que toutes les fonctionnalités restent présentes : elles devaient donc passer par l'API pour que React puisse remplacer les pages Livewire. Mêmes règles de validation que les pages d'origine |
| Réinitialisation par le mécanisme de Laravel (*password broker*), e-mails écrits dans le log | Aucune infrastructure à ajouter : c'est ce que faisait déjà l'application d'origine. Passer à un vrai envoi ne demande qu'un réglage du `.env` |
| Même réponse à `forgot-password`, que le compte existe ou non | Ne pas révéler quelles adresses sont inscrites (même logique que le 404 sur la note d'un autre utilisateur) |
| `ProfileController` séparé de `AuthController` | Un contrôleur par sujet : l'accès (inscription, connexion, mot de passe oublié) d'un côté, le compte de l'utilisateur connecté de l'autre |
| Mot de passe redemandé pour le changer ou supprimer le compte | Joue le rôle de la page « confirmer le mot de passe » (inactive dans l'application fournie) : un jeton volé ne suffit pas pour prendre le contrôle du compte ou le supprimer |

### Principes SOLID appliqués

| Principe | Application dans Renote | Où le voir |
|---|---|---|
| **S** – Responsabilité unique : une classe n'a qu'une raison de changer | L'ancien `Notes.php` validait, interrogeait la base, gérait les messages et choisissait la vue (problème n°1). Ces rôles sont maintenant séparés : `NoteRequest` valide, `NoteController` traite la requête HTTP, `NoteService` applique la règle métier, `NoteResource` choisit les champs du JSON. Côté front, `ui/components/` affiche et `services/api.js` échange avec l'API | `app/Http/Requests/NoteRequest.php`, `app/Http/Controllers/Api/NoteController.php`, `app/Services/NoteService.php`, `app/Http/Resources/NoteResource.php` |
| **O** – Ouvert / fermé : on étend le code sans modifier l'existant | Les endpoints de compte ont été ajoutés dans de nouveaux fichiers (`ProfileController`, `ProfileService` et son interface), sans toucher aux notes ni aux tags. Changer l'implémentation d'un service ne demande qu'une ligne dans `AppServiceProvider`, sans modifier le contrôleur. Limite : `AuthServiceInterface` a dû être complétée pour l'inscription et la réinitialisation du mot de passe | `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/Api/ProfileController.php` |
| **L** – Substitution de Liskov : une implémentation peut en remplacer une autre sans rien casser | Toute implémentation de `NoteServiceInterface` respecte le même contrat : mêmes types, et la même exception (`ModelNotFoundException`) quand la note n'appartient pas à l'utilisateur. Un test remplace `NoteService` par un faux service : le contrôleur répond à l'identique (200, 201, 404) | `tests/Feature/Api/NoteServiceSubstitutionTest.php` |
| **I** – Ségrégation des interfaces : plusieurs petites interfaces plutôt qu'une seule très large | Quatre interfaces, une par sujet : notes (4 méthodes), tags (2), profil (3), accès au compte (5). Chaque contrôleur ne dépend que de ce qu'il utilise : `TagController` ne connaît que `TagServiceInterface` | `app/Services/Contracts/` |
| **D** – Inversion des dépendances : dépendre d'abstractions, pas de classes concrètes | Les contrôleurs reçoivent une interface de service par leur constructeur. `AuthService` reçoit le guard JWT, le *password broker* et le répartiteur d'événements au lieu d'appeler les façades : plus aucun appel statique `Note::`, `Tag::`, `Auth::` ou `Password::` dans les contrôleurs et les services. Côté front, les pages dépendent des hooks de `services/api.js`, jamais de `fetch` ni de l'adresse de l'API | `app/Http/Controllers/Api/*`, `app/Services/AuthService.php`, `resources/js/services/api.js` |

### Front-end

| Décision | Justification |
|---|---|
| Remplacer l'interface Livewire par React | Le front ne dépend plus que de l'API, comme l'application mobile : un seul back-end pour tous les clients (problème F1). L'état de l'écran vit dans le navigateur, et seules les données utiles circulent (problème F2) |
| React dans `resources/js` de l'application Laravel | Le Vite déjà configuré est réutilisé, et le front est servi depuis la même adresse que l'API (pas de CORS, cookie `SameSite=Strict` possible). Le front reste client-driven : Laravel ne sert qu'une page vide, toutes les données passent par l'API JSON. Alternative écartée : un projet séparé (`frontend/`), plus indépendant mais sans bénéfice pour ce besoin |
| Construction sur `/app`, puis bascule | Livewire (session) et React (cookie JWT) ne partagent pas la connexion : mélanger leurs pages aurait cassé la navigation. React a donc été construit et vérifié page par page sur une adresse temporaire, pendant que l'application d'origine restait utilisable, puis il a repris les adresses d'origine. Alternative écartée : des îlots React dans les vues Blade, qui demandaient un pont temporaire entre les deux connexions |
| Route `password.reset` conservée sur la page React | Le lien de l'e-mail de Laravel continue de fonctionner sans configuration supplémentaire |
| Toute la logique métier reste dans le back-end | Les règles (validation, appartenance des notes, limite de connexion) sont dans les services, derrière l'API : elles servent le web et le mobile, et le navigateur ne peut pas les contourner. Le front ne garde que l'affichage et l'état de l'interface |
| Un composant React par élément d'interface identifié | Chaque vue Blade a eu un remplaçant nommé (section 4.2) : on savait à tout moment ce qui restait à migrer et ce qui pouvait être supprimé |
| Pas de reprise des pages `verify-email` et `confirm-password` | Inactives dans l'application fournie (section 1.1) : aucune fonctionnalité réelle n'est perdue |
| Tailwind conservé | Le style n'est pas l'objet de la refonte : les classes existantes ont été reprises dans le JSX |
| Vitest + Testing Library | Outils standard avec Vite ; les tests passent par l'interface comme un utilisateur (champs, boutons) et vérifient la requête envoyée à l'API. happy-dom plutôt que jsdom, incompatible avec le `fetch` de Node 24 |
| JWT dans un cookie `HttpOnly`, `Secure`, `SameSite=Strict` pour le front web | JavaScript ne peut pas lire le jeton, donc une faille XSS ne permet pas de le voler, et `SameSite` bloque la faille CSRF ; le front est servi depuis la même adresse que l'API. Le mobile garde l'en-tête Bearer, avec le même jeton et le même guard. Alternatives écartées : jeton dans le store ou dans `sessionStorage` (lisible par un script injecté) ; refresh token en cookie (plus de code côté back, inutile sur une seule adresse avec une session de 60 minutes) |

### State management

| Décision | Justification |
|---|---|
| **Redux Toolkit + RTK Query** | Solution standard et documentée, recommandée par l'énoncé. Un store unique pour toute l'application, et RTK Query fournit les appels à l'API, le cache et le rechargement après une modification : rien à écrire à la main. Alternatives écartées : **Zustand**, plus léger, mais sans gestion des appels ni du cache (il faudrait les coder ou ajouter une autre bibliothèque) ; **MobX** (pattern MVVM), dont l'état modifiable directement est plus difficile à suivre ; le **Context** de React seul, qui n'offre ni cache ni outils de suivi |
| **Pattern Flux** (flux à sens unique) | Pour Renote : un seul chemin pour modifier les données, ce qui remplace l'événement caché `tagCreated` (problème F4) ; un seul store, donc pas de copies qui se contredisent ; chaque action est visible dans les Redux DevTools, utile pour déboguer |
| Store unique, utilisateur, notes et tags dans le cache de RTK Query (pas d'`authSlice`) | Les données du serveur ne sont gardées qu'à un endroit et lues par les hooks de RTK Query : pas de duplication d'état entre composants et store |
| Composants d'affichage sans appel à l'API | Les appels et le cache sont centralisés dans `services/api.js` ; les composants de `ui/components/` ne reçoivent que des *props*, ce qui les rend simples à tester |
| Dossiers `ui/`, `store/`, `services/` | Organisation proposée par l'énoncé, qui reprend la séparation affichage / état / échanges avec l'API de la section 2.10 ; deux fonctionnalités principales (notes et compte) ne justifient pas un découpage par feature |
| React Router | Routeur standard de React : de vraies URL, des routes protégées et la lecture du jeton de réinitialisation dans l'URL |
