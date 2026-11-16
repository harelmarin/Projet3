# Documentation d'architecture – Renote

Cette documentation décrit les choix d'architecture de la refonte de Renote ainsi que les spécifications de l'API REST.

> État : étapes 1 à 4 terminées pour le back-end (analyse, plan, back-end refactorisé en MVC + SOLID avec l'API REST, documentation). Les sections marquées « à compléter » concernent le front-end et seront rédigées aux étapes suivantes.

---

## 1. Introduction

Renote est une application de prise de notes : un utilisateur connecté crée des notes, les classe avec des tags, les consulte et les supprime.

L'application actuelle est un **monolithe Laravel server-driven** : le serveur PHP génère tout le HTML (Blade + Livewire) et il n'existe aucune API. L'objectif est de pouvoir servir aussi des clients mobiles, ce qui impose :

- un back-end **MVC** qui respecte les principes **SOLID** (routes, contrôleurs, services, modèles) ;
- une **API REST** en JSON, au format `{ status, message, data }` ;
- un front **React** séparé, avec un **state management** (exercice suivant).

**Ce qui a été réalisé côté back-end :**

- l'analyse de l'existant (section 2) et le plan de la cible (sections 3 et 4) ;
- un back-end en couches : routes → contrôleurs → services (derrière des interfaces) → modèles, avec une validation et un formatage JSON séparés ;
- une API REST de 15 endpoints protégée par jeton JWT, qui couvre toutes les fonctionnalités de l'application (notes, tags, connexion, mais aussi inscription, mot de passe oublié, profil et suppression du compte), avec un format de réponse unique `{ status, message, data }`, documentée par une page Swagger et couverte par 59 tests automatisés ;
- pendant la transition, l'interface Livewire d'origine fonctionne toujours en appelant les mêmes services ; elle sera remplacée par le front React (architecture cible, section 3).

*Côté front (React et state management) : à compléter aux étapes suivantes.*

### 1.1 Besoins utilisateurs

Deux acteurs : le **visiteur** (non connecté), qui peut créer un compte, se connecter ou réinitialiser son mot de passe, et l'**utilisateur connecté**, qui gère ses notes, les tags et son compte. Les spécifications demandent que **toutes les fonctionnalités** de l'application d'origine restent présentes : l'API reprend donc aussi les pages de compte du kit de démarrage (inscription, mot de passe oublié, profil, mot de passe, suppression du compte).

Trois pages d'origine n'ont pas d'endpoint, volontairement :

| Page d'origine | Pourquoi pas d'endpoint |
|---|---|
| Vérification de l'e-mail (`/verify-email`) | Désactivée dans l'application fournie : `User` n'implémente pas `MustVerifyEmail` (la ligne est commentée), le middleware `verified` ne bloque donc personne |
| Confirmation du mot de passe (`/confirm-password`) | Inactive dans l'application fournie : aucune route n'utilise le middleware `password.confirm`, la page n'est donc jamais déclenchée. L'API redemande de toute façon le mot de passe dans `PUT /user/password` et `DELETE /user` |
| Apparence (`/settings/appearance`) | Le thème clair ou sombre est un réglage du navigateur, sans appel au serveur : il sera refait dans le front React |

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
        UI["Pages HTML<br>+ livewire.js"]
    end

    subgraph APP["Monolithe Laravel"]
        R["Routes<br>web.php / auth.php"]
        MW["Middlewares<br>auth, guest, verified"]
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
    UI -- "POST /livewire/update" --> LW
    R --> MW
    MW --> D
    MW --> V
    MW --> C
    D --> N
    D --> T
    T -. "événement tagCreated" .-> N
    N --> M
    T --> M
    V --> M
    C --> M
    M -- "PDO" --> DB
```

**Lecture :** le navigateur charge une page HTML. Ensuite, chaque clic (ajout ou suppression) envoie un `POST /livewire/update`. Le composant PHP exécute la logique, interroge la base via Eloquent puis renvoie le HTML mis à jour. Aucune donnée métier ne circule en JSON exploitable par un autre client.

### 2.2 Cartographie des fichiers

| Fichier / dossier | Rôle réel |
|---|---|
| `routes/web.php` | Routes de pages : `/`, `/dashboard`, `/settings/*`, `/notes`, `/tags`. `/notes` et `/tags` affichent la même vue que `/dashboard`. Le fichier importait `App\Http\Controllers\NoteController`, une classe inexistante (import retiré à l'étape 3) |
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
| `database/factories/*`, `database/seeders/DatabaseSeeder.php` | Données de test. Le seeder plantait faute des `use` de `Tag` et `Note` (corrigé à l'étape 3) |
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
- **À l'origine, l'unicité du nom de tag n'était garantie que par la validation**, pas par un index en base, et `tags.name` était de type `text` alors que la validation limite à 50 caractères. Corrigé après l'étape 3 par la migration `add_unique_name_to_tags_table` : colonne `string(50)` et index unique `tags_name_unique`.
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

| # | Problème | Où | Principe concerné | Statut à la fin de l'étape 3 |
|---|---|---|---|---|
| 1 | **Logique métier mêlée à l'affichage** : un même composant valide, interroge la base, enregistre, gère les messages et choisit la vue | `Notes.php`, `TagForm.php`, composants Volt | S de SOLID (responsabilité unique) | ✅ Résolu (étape 3) : la logique est dans `NoteService` et `TagService`, Livewire délègue |
| 2 | **Aucune API** : les données ne sortent qu'en HTML, impossible de les servir à une app mobile ou à un service externe | Toute l'application | Objectif de la refonte | ✅ Résolu (étape 3) : API REST sous `/api` |
| 3 | **Couplage fort** : appels statiques directs `Note::`, `Tag::`, `Auth::`, sans abstraction ni injection | `Notes.php`, `TagForm.php` | D de SOLID (inversion des dépendances), T de STUPID | ✅ Résolu pour les services et contrôleurs (injection d'interfaces). Reste `Auth::user()` à la frontière de Livewire, jusqu'à son remplacement par React |
| 4 | **Code difficile à tester** : aucun test sur les notes et les tags, la logique n'est accessible qu'à travers un composant d'interface | `tests/` | U de STUPID | ✅ Résolu côté API (59 tests dans `tests/Feature/Api`). Pas de test permanent des composants Livewire |
| 5 | **Duplication** : `Tag::all()` dans `mount()` et `\App\Models\Tag::all()` dans `refreshTags()`. Les routes `/notes` et `/tags` doublonnent `/dashboard` | `Notes.php`, `routes/web.php` | D de STUPID | 🟡 Partiel : `Tag::all()` n'est plus dupliqué. Les routes `/notes` et `/tags` existent toujours (étape 7) |
| 6 | **Pas de vrais contrôleurs MVC** : les composants Livewire jouent à la fois le rôle de contrôleur et de vue | `app/Livewire` | MVC | 🟡 Partiel : l'API a de vrais contrôleurs. Les composants Livewire restent jusqu'à React (étape 7) |
| 7 | **Code mort ou cassé** : import de `NoteController` (inexistant), seeder qui plante, liens de la sidebar vers le dépôt du starter kit | `routes/web.php`, `DatabaseSeeder.php`, `sidebar.blade.php` | Maintenabilité | 🟡 Partiel : import `NoteController` retiré et seeder corrigé. Liens de la sidebar non traités |
| 8 | **Validation dispersée** : règles déclarées dans chaque composant (`$rules`, attributs `#[Validate]`), non réutilisables par une API | Composants Livewire et Volt | Duplication future | ✅ Résolu pour les notes et les tags : `NoteRequest` et `StoreTagRequest` portent les règles, que l'API et Livewire réutilisent (méthode `rules()` des composants). Pour le compte, l'API a ses propres Form Requests (`RegisterRequest`, `UpdateProfileRequest`…) ; les pages Volt du kit de démarrage gardent leur copie des règles jusqu'à leur remplacement par React |
| 9 | **Suppression silencieuse** : supprimer une note qui n'appartient pas à l'utilisateur ne fait rien et ne renvoie aucune erreur | `Notes::delete()` | Codes d'erreur explicites | ✅ Résolu : le service lève une exception (404 pour l'API et pour Livewire) |
| 10 | **Tags globaux** : les tags ne sont rattachés à aucun utilisateur et leur nom est unique pour toute l'application. L'unicité n'est vérifiée que par la validation, pas par un index en base | `TagForm.php`, migration `tags` | Intégrité des données | 🟡 Partiel : index unique ajouté en base (doublons impossibles) ; les tags restent partagés entre utilisateurs (hors périmètre) |
| 11 | **Ordre des migrations** : `notes` (clé étrangère vers `tags`) est créée avant `tags`. Ça passe sur SQLite, mais ça échouerait sur MySQL | `database/migrations` | Portabilité | ⬜ Non traité (hors périmètre) |
| 12 | **Suppression en cascade** : supprimer un tag supprimerait toutes les notes liées | Migration `notes` (`onDelete('cascade')`) | Règle métier à confirmer | ⬜ Non traité (règle métier à confirmer) |
| 13 | **Pas de pagination** : toutes les notes sont chargées d'un coup | `Notes::loadNotes()` | Performance future | ⬜ Non traité (hors périmètre, pagination) |
| 14 | **Même clé flash `message`** lue par les deux composants : risque d'afficher le message d'un composant dans l'autre | `Notes.php`, `TagForm.php` | Couplage implicite | ⬜ Non traité (Livewire inchangé jusqu'à l'étape 7) |
| 15 | **Erreurs de validation invisibles** dans le formulaire de note : le serveur refuse, l'utilisateur ne voit rien | `notes.blade.php` | Retour utilisateur | ⬜ Non traité (interface Livewire inchangée) |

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

    WEB -- "HTTP + JSON<br>Authorization: Bearer JWT" --> RA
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

**Lecture :** tous les clients (le front React, une application mobile, Bruno ou la page Swagger) appellent la même API en HTTP avec du JSON, en présentant un jeton JWT. La requête traverse les routes, les middlewares (vérification du jeton, limite de tentatives) et la validation, puis le contrôleur appelle un service **à travers son interface**. Le service applique la règle métier et passe par les modèles Eloquent pour lire ou écrire en base. La réponse est mise en forme par les API Resources, toujours au format `{ status, message, data }` ; les erreurs ont le même format. Le front et le back sont **complètement séparés** : ils ne communiquent que par l'API.

*Transition : tant que le front React n'est pas en place, l'interface Livewire d'origine reste en service et appelle directement les mêmes services ; elle sera supprimée une fois remplacée (voir section 4, « À supprimer »).*

**Le MVC appliqué à une API :**

| Lettre | Dans une application classique | Dans l'API Renote |
|---|---|---|
| **M** – Modèle | Données et règles métier | **Services** (règles métier) + **modèles Eloquent** (accès aux données) |
| **V** – Vue | Page HTML | **Réponse JSON** produite par les API Resources, au format `{ status, message, data }` |
| **C** – Contrôleur | Reçoit la requête, appelle le modèle, choisit la vue | **Contrôleurs API** : un cas d'usage par méthode, sans SQL ni règle métier |

#### Rôle de chaque couche

| Couche | Dossier | Responsabilité unique | Ce qu'elle ne fait **pas** |
|---|---|---|---|
| Routes | `routes/api.php` | Associer verbe + URL à une méthode de contrôleur (toutes sous `/api/v1`), appliquer les middlewares | Aucune logique |
| Middleware | `auth:api` (vérification du jeton JWT), `throttle` | Refuser les requêtes non authentifiées (401) ou trop nombreuses (429) | Aucun accès aux notes |
| Form Requests | `app/Http/Requests` | Valider les données entrantes (422 sinon) | Aucune écriture en base |
| Contrôleurs | `app/Http/Controllers/Api` | Recevoir la requête validée, appeler le service, renvoyer la réponse et le code HTTP | Ni SQL ni règle métier |
| Interfaces | `app/Services/Contracts` | Définir ce que savent faire les services (le contrat) | Aucune implémentation |
| Services | `app/Services` | Règles métier : une note appartient à son auteur, tri, création, modification, suppression ; compte (inscription, réinitialisation du mot de passe, profil, suppression) | Aucune connaissance de HTTP ni du JSON |
| Modèles | `app/Models` | Tables, relations, champs modifiables | Aucune règle métier |
| API Resources | `app/Http/Resources` | Choisir les champs exposés en JSON (jamais le mot de passe ni le `user_id` des autres) | Aucune requête |
| Format de réponse | Trait `ApiResponse` (succès) + `ApiExceptionRenderer` (erreurs), branché dans `bootstrap/app.php` | Envelopper toutes les réponses, erreurs comprises, dans `{ status, message, data }` | Aucune logique métier |

#### Arborescence actuelle (back-end)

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
│   │   │   └── ApiResponse.php           # success() / error() → { status, message, data }
│   │   └── Auth/VerifyEmailController.php  (existant)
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
├── web.php
└── auth.php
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
| Clients | Front React avec state management (choix à l'étape 6) ; app mobile ; Bruno et Swagger UI pour tester | Exigés ou recommandés par les spécifications |
| Routes | Routeur de Laravel 12 (PHP 8.4), `routes/api.php`, préfixe `/api/v1` | Framework existant conservé ; version dans l'URL pour le mobile |
| Middlewares | **JWT** avec `php-open-source-saver/jwt-auth` (guard `api`, middleware `auth:api`) et limiteur de Laravel (`throttle:5,1`) | Un seul mécanisme pour tous les clients (web, mobile, services externes) ; bloquer les essais de mot de passe en série |
| Form Requests | Validation de Laravel (`FormRequest`) | Validation séparée du contrôleur |
| Contrôleurs API | Contrôleurs Laravel | Un cas d'usage par méthode |
| Interfaces et services | Classes PHP 8.4, conteneur d'injection de Laravel (`AppServiceProvider`) | Inversion de dépendance sans bibliothèque en plus |
| Modèles | Eloquent | ORM déjà en place (pas de couche Repository) |
| Mise en forme JSON | API Resources (`JsonResource`), trait `ApiResponse`, `ApiExceptionRenderer` | Format `{ status, message, data }` exigé par les spécifications |
| Base de données | SQLite par PDO ; migrations Laravel (dont l'index unique sur `tags.name`) | Base existante, suffisante pour le projet |
| Documentation de l'API | L5-Swagger (OpenAPI 3, Swagger UI sur `/api/documentation`) | Outil reconnu, description à part des contrôleurs |
| Tests | Pest (tests automatisés), collection Bruno (tests manuels) | Pest déjà présent ; Bruno équivalent à Postman |

#### Authentification par jeton JWT

Tous les clients s'authentifient de la même façon : **stateless**, sans session côté serveur.

| Étape | Ce qui se passe | Où |
|---|---|---|
| Connexion | `POST /api/v1/login` : le guard JWT vérifie l'email et le mot de passe, puis renvoie un jeton signé | `AuthService::login()`, guard `api` (`config/auth.php`) |
| Contenu du jeton | Trois parties (en-tête, contenu, signature). Le contenu indique l'utilisateur (`sub`) et la date d'expiration (`exp`, 60 minutes). La signature est calculée avec `JWT_SECRET` (`.env`), impossible à falsifier sans ce secret | `config/jwt.php` (`ttl` = 60) |
| Appels suivants | Le client envoie `Authorization: Bearer <jeton>` ; `auth:api` vérifie la signature et l'expiration | `routes/api.php` |
| Expiration | Après 60 minutes : 401, l'utilisateur se reconnecte | Test « a token expires after 60 minutes » |
| Déconnexion | `POST /api/v1/logout` ajoute le jeton à une **liste noire** : il est refusé ensuite, même avant son expiration | `AuthService::logout()` |

**Point de vigilance pour le front React (étape 7) :** le jeton devra être gardé dans le navigateur. Le plus sûr est de le garder en mémoire (dans le store) plutôt que dans `localStorage`, plus exposé en cas de faille XSS ; sa courte durée (60 minutes) limite le risque en cas de vol.

#### Réinitialisation du mot de passe

L'API réutilise le mécanisme déjà fourni par Laravel et utilisé par la page d'origine : aucun serveur de mail ni bibliothèque n'est ajouté.

| Étape | Ce qui se passe | Où |
|---|---|---|
| Demande | `POST /api/v1/forgot-password` : Laravel crée un jeton à usage unique (valable 60 minutes, enregistré chiffré dans `password_reset_tokens`) et envoie l'e-mail avec le lien | `AuthService::sendPasswordResetLink()`, *password broker* |
| Envoi de l'e-mail | En développement, `MAIL_MAILER=log` : l'e-mail est écrit dans `storage/logs/laravel.log` au lieu d'être envoyé (réglage d'origine). En production, il suffit de changer `MAIL_MAILER` dans le `.env` | `.env`, `config/mail.php` |
| Réponse | Toujours la même (200), que le compte existe ou non : on ne révèle pas qui est inscrit | `AuthController::forgotPassword()` |
| Nouveau mot de passe | `POST /api/v1/reset-password` avec le jeton du lien : 200, ou 422 si le jeton est faux, expiré ou déjà utilisé | `AuthService::resetPassword()` |

**Point de vigilance pour le front React (étape 7) :** aujourd'hui, le lien de l'e-mail ouvre la page Livewire `/reset-password/{token}`. Avec React, il devra ouvrir la page React, qui lira le jeton dans l'URL puis appellera `POST /api/v1/reset-password`. Laravel le prévoit en une ligne dans `AppServiceProvider` (`ResetPassword::createUrlUsing`, avec l'adresse du front dans le `.env`) ; c'est même obligatoire quand la route Livewire `password.reset` sera supprimée.

#### Front-end

*À compléter (étapes 5 et 6).*

### 3.b Spécifications API REST

Toutes les URL commencent par `/api/v1` (API versionnée). Les routes marquées 🔒 exigent d'être authentifié (`Authorization: Bearer <jeton JWT>`).

#### Liste des endpoints

| Méthode | URL | Rôle | Corps attendu | Succès | Erreurs possibles |
|---|---|---|---|---|---|
| POST | `/api/v1/register` | Créer un compte (connecté directement) | `name`, `email`, `password`, `password_confirmation` | 201 + jeton et utilisateur | 422 |
| POST | `/api/v1/login` | Obtenir un jeton d'accès | `email`, `password` | 200 + jeton et utilisateur | 422, 429 |
| POST | `/api/v1/forgot-password` | Recevoir un lien de réinitialisation par e-mail | `email` | 200 (même réponse si le compte n'existe pas) | 422 |
| POST | `/api/v1/reset-password` | Choisir un nouveau mot de passe avec le jeton du lien | `token`, `email`, `password`, `password_confirmation` | 200 | 422 |
| POST | `/api/v1/logout` 🔒 | Révoquer le jeton courant | — | 200 | 401 |
| GET | `/api/v1/user` 🔒 | Utilisateur connecté | — | 200 | 401 |
| PUT | `/api/v1/user` 🔒 | Modifier mon nom et mon e-mail | `name`, `email` | 200 | 401, 422 |
| PUT | `/api/v1/user/password` 🔒 | Changer mon mot de passe | `current_password`, `password`, `password_confirmation` | 200 | 401, 422 |
| DELETE | `/api/v1/user` 🔒 | Supprimer mon compte et mes notes | `password` | 200 | 401, 422 |
| GET | `/api/v1/notes` 🔒 | Mes notes avec leur tag, de la plus récente à la plus ancienne | — | 200 | 401 |
| POST | `/api/v1/notes` 🔒 | Créer une note | `text`, `tag_id` | 201 | 401, 422 |
| PUT | `/api/v1/notes/{id}` 🔒 | Modifier une de mes notes | `text`, `tag_id` | 200 | 401, 404, 422 |
| DELETE | `/api/v1/notes/{id}` 🔒 | Supprimer une de mes notes | — | 200 | 401, 404 |
| GET | `/api/v1/tags` 🔒 | Liste des tags | — | 200 | 401 |
| POST | `/api/v1/tags` 🔒 | Créer un tag | `name` | 201 | 401, 422 |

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
| Tests automatisés (`tests/Feature/Api`) | 59 tests : succès et erreurs 401, 404, 422, 429 de chaque endpoint, expiration du jeton après 60 minutes, contrainte d'unicité des tags en base, format commun, absence de données sensibles, isolation entre utilisateurs, envoi du lien de réinitialisation (e-mail simulé avec `Notification::fake()`), jeton révoqué après la suppression du compte, et remplacement du service par un faux pour vérifier que le contrôleur ne dépend que de l'interface |
| Collection Bruno (`docs/bruno/`) | 23 requêtes prêtes à rejouer à la main, dont le parcours complet d'un compte (inscription → profil → mot de passe → suppression) |
| README, section « API REST » | Mode d'emploi, règles de validation, exemples `curl` |

### 3.c Data flow du state management

*À compléter (étape 6).*

---

## 4. Analyse de l'écart (back-end)

Ce plan a été appliqué à l'étape 3. Ordre réel : corrections préalables (seeder, import mort), format de réponse commun, authentification JWT, services et interfaces, contrôleurs des notes puis des tags, branchement de Livewire sur les services, tests, documentation. Une relecture des spécifications (« toutes les fonctionnalités doivent être présentes ») a ensuite ajouté les endpoints de compte : inscription, mot de passe oublié, profil, mot de passe et suppression du compte.

### À ajouter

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

### À modifier

| Composant | Modification | Statut |
|---|---|---|
| `app/Models/User.php` | Implémenter `JWTSubject` (identité contenue dans le jeton) et ajouter la relation `notes()` | ✅ Fait |
| `app/Livewire/Notes.php`, `TagForm.php` | Remplacer les appels directs à Eloquent par les services injectés et réutiliser les règles des Form Requests : l'interface actuelle continue de marcher, sans logique ni validation dupliquées | ✅ Fait |
| `routes/web.php` | Retirer l'import de `NoteController`, qui ne pointe sur aucune classe existante | ✅ Fait |
| `database/seeders/DatabaseSeeder.php` | Ajouter les `use` de `Tag` et `Note` pour que le seed fonctionne | ✅ Fait |
| `bootstrap/app.php` | Déclarer `routes/api.php` et le rendu JSON des erreurs | ✅ Fait |

### À supprimer

| Composant | Quand |
|---|---|
| ~~Import inutilisé de `NoteController` dans `routes/web.php`~~ | Fait (étape 3) |
| Composants Livewire `Notes`, `TagForm` et leurs vues | Étape 7, une fois remplacés par React |
| Pages Volt de connexion, d'inscription, de mot de passe et de paramètres (`livewire/auth/*`, `livewire/settings/*`) et leurs routes web | Étape 7, une fois remplacées par React (l'API couvre déjà leurs fonctionnalités) |
| Routes `/notes` et `/tags`, qui doublonnent `/dashboard` | Étape 7, quand le routage du front sera défini |

### Hors périmètre et pistes d'améliorations futures (Backlog)

Ces sujets ont été identifiés dès la phase de conception d'architecture. Bien qu'ils dépassent le périmètre strict de la consigne initiale (qui demande de conserver le comportement fonctionnel exact), ils constituent des **bonnes pratiques indispensables** à intégrer dans les prochaines évolutions de Renote :

| Sujet | Statut actuel (Hors périmètre) | Pourquoi c'est une amélioration clé à prévoir | Implémentation cible recommandée |
|---|---|---|---|
| **Pagination des notes** | Non implémenté : volume de données faible en développement, l'application historique chargeait toutes les notes sans découpage. | **Vital pour les performances et la scalabilité** : si un utilisateur accumule des centaines ou milliers de notes, charger la liste complète d'un seul coup sature la mémoire du serveur, consomme inutilement le forfait 4G/5G du mobile et fige le rendu du front. | Remplacer `->get()` par `->paginate(15)` ou `->cursorPaginate(15)` dans `NoteService`, et ajouter les métadonnées de pagination (`current_page`, `next_page_url`, `total`, fournies par le paginateur, pas par `NoteResource` qui formate une seule note) dans la réponse `{ status, message, data }`. Permettra un défilement infini (*infinite scroll*) côté React et mobile. |
| **Rattacher les tags à un utilisateur** | Non implémenté : les tags sont actuellement partagés entre tous les utilisateurs, la spécification demandant de conserver les fonctionnalités existantes. | Confidentialité et personnalisation : évite qu'un utilisateur ne pollue la liste de tags des autres ou n'expose ses thématiques de notes personnelles. | Ajouter une colonne `user_id` (clé étrangère) sur la table `tags` et filtrer les requêtes de tags par utilisateur connecté dans `TagService`. |
| **Ordre des migrations** | Non implémenté : modifier les anciennes migrations altérerait les bases existantes. | Portabilité : `notes` (clé étrangère vers `tags`) est créée avant `tags`, ce qui échouerait sur MySQL. | Réordonner les migrations avant tout passage à MySQL. |

*Écart front-end : à compléter (étape 5).*

---

## 5. Justification de l'approche architecturale

### Back-end

| Décision | Justification |
|---|---|
| Rester sur Laravel | Le code existant, l'authentification et l'ORM sont déjà en place. Changer de framework n'apporterait rien au besoin |
| MVC avec une couche Services | Les contrôleurs restent fins (S de SOLID), et la logique métier est réutilisable par tout client (API aujourd'hui, et l'interface Livewire pendant la transition) |
| Interfaces pour les services | Les contrôleurs dépendent d'abstractions (D de SOLID). L'API a pu être ajoutée sans modifier les services, et un test remplace le service par un faux sans toucher au contrôleur |
| Pas de couche Repository | Eloquent joue déjà ce rôle. Une couche de plus pour deux entités serait de la sur-ingénierie |
| Form Requests | Une validation par cas d'usage, séparée du contrôleur |
| API Resources | Le contrôleur ne décide pas des champs exposés : pas de fuite de données sensibles |
| Une authentification sur l'API (absente du projet d'origine) | Les notes appartiennent chacune à un utilisateur : pour conserver cette fonctionnalité, l'API doit savoir qui l'appelle. L'authentification d'origine (session du starter kit) ne fonctionne que pour des pages web : elle est inutilisable par une application mobile ou un service externe, que les spécifications veulent pouvoir servir |
| JWT (`php-open-source-saver/jwt-auth`), jeton de 60 minutes | **Un seul mécanisme pour tous les clients** (front React, mobile, services externes), sans session côté serveur : plus simple à expliquer et à faire évoluer. Jeton signé et à durée courte ; le logout le met en liste noire. Alternative écartée : Passport (OAuth2, trop lourd). Les spécifications n'imposent aucun mode d'authentification |
| Limite de 5 tentatives sur `POST /api/v1/login` (`throttle:5,1`) | **Non-régression** : l'application d'origine limitait déjà la connexion web à 5 tentatives (`RateLimiter` dans le composant Volt `login`). Sans limite, l'API rouvrirait la porte aux essais de mot de passe en série |
| 404 au lieu de 403 sur la note d'un autre utilisateur | On ne révèle pas qu'une note existe |
| Swagger avec L5-Swagger, attributs dans `app/OpenApi/` | Outil reconnu qui sert une page Swagger UI ; la documentation vit dans ses propres fichiers, les contrôleurs ne contiennent que le HTTP (S de SOLID) |
| API versionnée `/api/v1` (préfixe de routes seul) | Une application mobile installée n'est pas mise à jour tout de suite : la version dans l'URL permettra d'ajouter une `/v2` sans la casser. Les contrôleurs ne sont pas dupliqués dans un dossier `V1` tant qu'aucune v2 n'existe |
| Index unique en base sur le nom des tags | La validation seule ne protège pas de deux requêtes simultanées ; la base est la dernière garantie |
| Endpoints de compte (inscription, mot de passe oublié, profil, suppression) | Les spécifications n'imposent pas de garder les composants, mais exigent que toutes les fonctionnalités restent présentes : elles doivent donc passer par l'API avant que React remplace les pages Livewire. Mêmes règles de validation que les pages d'origine |
| Réinitialisation par le mécanisme de Laravel (*password broker*), e-mails écrits dans le log | Aucune infrastructure à ajouter : c'est ce que faisait déjà l'application d'origine. Passer à un vrai envoi ne demande qu'un réglage du `.env` |
| Même réponse à `forgot-password`, que le compte existe ou non | Ne pas révéler quelles adresses sont inscrites (même logique que le 404 sur la note d'un autre utilisateur) |
| `ProfileController` séparé de `AuthController` | Un contrôleur par sujet : l'accès (inscription, connexion, mot de passe oublié) d'un côté, le compte de l'utilisateur connecté de l'autre |
| Mot de passe redemandé pour le changer ou supprimer le compte | Joue le rôle de la page « confirmer le mot de passe » (inactive dans l'application fournie) : un jeton volé ne suffit pas pour prendre le contrôle du compte ou le supprimer |

*Front-end et state management : à compléter (étape 6).*
