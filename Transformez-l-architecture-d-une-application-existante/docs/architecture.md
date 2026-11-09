# Documentation d'architecture – Renote

Cette documentation décrit les choix d'architecture de la refonte de Renote ainsi que les spécifications de l'API REST.

> État : étapes 1 à 3 terminées (analyse de l'existant, plan, puis back-end refactorisé en MVC + SOLID avec l'API REST, testée). Les sections marquées « à compléter » concernent le front-end et seront rédigées aux étapes suivantes.

---

## 1. Introduction

Renote est une application de prise de notes : un utilisateur connecté crée des notes, les classe avec des tags, les consulte et les supprime.

L'application actuelle est un **monolithe Laravel server-driven** : le serveur PHP génère tout le HTML (Blade + Livewire) et il n'existe aucune API. L'objectif est de pouvoir servir aussi des clients mobiles, ce qui impose :

- un back-end **MVC** qui respecte les principes **SOLID** (routes, contrôleurs, services, modèles) ;
- une **API REST** en JSON, au format `{ status, message, data }` ;
- un front **React** séparé, avec un **state management** (exercice suivant).

*À compléter à la fin de la refonte : résumé de ce qui a été effectivement réalisé.*

### 1.1 Besoins utilisateurs

Deux acteurs : le **visiteur** (non connecté), qui ne peut que se connecter, et l'**utilisateur connecté**, qui gère ses notes et les tags. Le périmètre est celui de l'API cible : l'inscription, la réinitialisation du mot de passe et les réglages du profil ne sont pas couverts par les endpoints REST.

#### Diagramme des cas d'usage

```mermaid
flowchart LR
    V(["Visiteur"])
    U(["Utilisateur connecté"])

    subgraph SYS["Renote (API REST)"]
        UC1(["Se connecter"])
        UC2(["Se déconnecter"])
        UC3(["Consulter mes notes"])
        UC4(["Créer une note"])
        UC5(["Modifier une note"])
        UC6(["Supprimer une note"])
        UC7(["Consulter les tags"])
        UC8(["Créer un tag"])
        UC9(["Consulter mon profil"])
    end

    V --> UC1
    U --> UC2
    U --> UC3
    U --> UC4
    U --> UC5
    U --> UC6
    U --> UC7
    U --> UC8
    U --> UC9
    UC4 -. "«include»" .-> UC7
    UC5 -. "«include»" .-> UC7
```

**Lecture :** créer ou modifier une note suppose de choisir un tag existant, d'où la dépendance « include » vers la consultation des tags. Le visiteur devient utilisateur connecté une fois `Se connecter` réussi.

#### User stories

| ID | En tant que… | je veux… | afin de… | Critères d'acceptation | Endpoint | Existant ou nouveau |
|---|---|---|---|---|---|---|
| US1 | visiteur | me connecter avec mon e-mail et mon mot de passe | accéder à mes notes depuis le web ou un mobile | Identifiants valides : jeton ou session. Identifiants faux : 422. Plus de 5 essais : 429 | `POST /api/login` | Existant (Livewire), exposé en API |
| US2 | utilisateur connecté | me déconnecter | fermer ma session en sécurité | Le jeton courant est révoqué, il ne fonctionne plus ensuite (401) | `POST /api/logout` | Existant, exposé en API |
| US3 | utilisateur connecté | consulter mes notes, de la plus récente à la plus ancienne, avec leur tag | retrouver ce que j'ai écrit | Seules mes notes sont renvoyées, jamais celles d'un autre utilisateur | `GET /api/notes` | Existant, exposé en API |
| US4 | utilisateur connecté | créer une note en choisissant un tag | classer mes idées dès leur saisie | `text` requis, `tag_id` requis et existant, sinon 422. Réponse 201 avec la note créée | `POST /api/notes` | Existant, exposé en API |
| US5 | utilisateur connecté | modifier le texte ou le tag d'une de mes notes | corriger ou reclasser sans la recréer | Mêmes règles que US4. Note d'un autre utilisateur ou inexistante : 404 | `PUT /api/notes/{id}` | **Nouveau** (absent de l'interface Livewire) |
| US6 | utilisateur connecté | supprimer une de mes notes | garder une liste propre | Réponse 200 avec `data: null`. Note d'un autre utilisateur ou inexistante : 404 | `DELETE /api/notes/{id}` | Existant, exposé en API |
| US7 | utilisateur connecté | consulter la liste des tags | choisir un tag pour ma note | La liste complète des tags est renvoyée | `GET /api/tags` | Existant, exposé en API |
| US8 | utilisateur connecté | créer un tag | classer mes notes selon mes propres catégories | `name` requis, 50 caractères maximum, unique, sinon 422. Réponse 201 | `POST /api/tags` | Existant, exposé en API |
| US9 | utilisateur connecté | consulter mon profil (nom, e-mail) | savoir avec quel compte je suis connecté et vérifier que mon jeton est valide | Réponse 200 avec `id`, `name`, `email`, jamais le mot de passe. Sans session ni jeton : 401 | `GET /api/user` | **Nouveau** (n'existe pas en Livewire) |

Toutes les stories sauf US1 exigent d'être connecté : sans session ni jeton valide, l'API répond 401.

---

## 2. Architecture de base

### 2.1 Stack existante

| Couche | Technologie |
|---|---|
| Langage / framework | PHP, Laravel 12 |
| Interface | Blade, Livewire 3, Volt (composants mono-fichier), Flux UI, Tailwind CSS 4 |
| Build front | Vite (`resources/js/app.js` est vide : aucune logique JavaScript métier) |
| ORM | Eloquent |
| Base de données | SQLite (fichier `database/database.sqlite`) |
| Authentification | Starter kit Livewire : session + cookie, middlewares `auth`, `guest`, `verified` |
| Tests | Pest (27 tests sur l'authentification et les paramètres, aucun sur les notes et les tags à l'état initial ; 62 tests après l'étape 3, dont 35 sur l'API). Les pages qui chargent Vite exigent un `npm run build` préalable, sinon 8 tests échouent (manifeste introuvable) |

### 2.2 Focus sur la stack d'interface : Blade, Livewire 3 et Volt

L'interface de l'application existante repose sur l'assemblage de trois technologies complémentaires de l'écosystème Laravel :

```
┌─────────────────────────────────────────────────────────────┐
│ 1. Blade : Moteur de templating de base                     │
│    (syntaxe @if, layouts, composants <x-...>)               │
│                                                             │
│   ┌───────────────────────────────────────────────────────┐ │
│   │ 2. Livewire 3 : Couche de réactivité dynamique        │ │
│   │    (requêtes AJAX /livewire/update, DOM morphing)     │ │
│   │                                                       │ │
│   │   ┌─────────────────────────────────────────────────┐ │ │
│   │   │ 3. Volt : Format de composant mono-fichier      │ │ │
│   │   │    (PHP + template Blade réunis dans 1 fichier) │ │ │
│   │   └─────────────────────────────────────────────────┘ │ │
│   └───────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────┘
```

#### 1. Blade (Moteur de templating)
* **Qu'est-ce que c'est ?** Le moteur de rendu HTML natif de Laravel. Les fichiers portent l'extension `.blade.php`.
* **Fonctionnement :** Blade compile le balisage et les directives (`@if`, `@foreach`, `@auth`, `@error`) en code PHP pur mis en cache, ce qui offre d'excellentes performances d'affichage côté serveur.
* **Fonctionnalités clés :**
  * Héritage et agencement de pages : organisation par layouts et slots (ex. `<x-layouts.app>`, `{{ $slot }}`).
  * Composants réutilisables d'affichage (ex. `<x-button>`, `<x-input-error>`).
  * Échappement automatique des variables (`{{ $var }}`) pour protéger l'application contre les failles XSS.
* **Dans Renote :** Blade sert de squelette global pour les pages (`resources/views/dashboard.blade.php`), les structures d'authentification (`resources/views/components/layouts/*`) et les composants graphiques purs.

#### 2. Livewire 3 (Framework dynamique full-stack)
* **Qu'est-ce que c'est ?** Un framework pour Laravel permettant de créer des interfaces réactives et dynamiques côté client (clics, validations instantanées, mises à jour en direct) **sans écrire de JavaScript métier**.
* **Cycle de fonctionnement :**
  1. **Rendu initial (SSR) :** Le composant est généré côté serveur en HTML classique et envoyé au navigateur, accompagné de la bibliothèque `livewire.js`.
  2. **Interception des interactions :** Grâce à des attributs HTML spécifiques (`wire:model`, `wire:click`, `wire:submit`), `livewire.js` écoute les événements utilisateur.
  3. **Appel réseau asynchrone :** Lors d'une action, `livewire.js` déclenche un appel `POST /livewire/update` en arrière-plan vers le serveur Laravel avec l'état courant du composant.
  4. **Exécution PHP & Morphing :** Le serveur ré-instancie le composant PHP, exécute la méthode cible (ex. validation, ajout en base via Eloquent), ré-évalue la vue Blade et renvoie un diff HTML. Livewire met alors à jour uniquement les portions modifiées du DOM (morphing) sans recharger la page.
* **Dans Renote (approche classique en 2 fichiers) :** 
  * `Notes` : une classe PHP (`app/Livewire/Notes.php`) couplée à une vue Blade (`resources/views/livewire/notes.blade.php`).
  * `TagForm` : une classe PHP (`app/Livewire/TagForm.php`) couplée à une vue Blade (`resources/views/livewire/tag-form.blade.php`).

#### 3. Volt (Composants Livewire mono-fichier / Single-File Components)
* **Qu'est-ce que c'est ?** Une extension officielle de Livewire (créée par Taylor Otwell et Nuno Maduro) qui permet de définir des composants Livewire **dans un seul et unique fichier** `.blade.php`, à la manière des Single File Components (SFC) de Vue.js ou Svelte.
* **Fonctionnement dans le code :** Au lieu d'avoir une classe dans `app/Livewire/` et une vue dans `resources/views/livewire/`, Volt permet d'intégrer le bloc PHP en haut du fichier Blade, suivi immédiatement du HTML :
  * Renote utilise l'API orientée objet de Volt (`new class extends Component { ... }`), visible par exemple dans `resources/views/livewire/auth/login.blade.php` ou `register.blade.php`.
  * La logique d'authentification (`RateLimiter`, `Auth::attempt`, règles `#[Validate]`) et la vue HTML du formulaire cohabitent dans le même fichier.
* **Avantages :** 
  * Gain de rapidité pour le prototypage et les interfaces simples (pas de va-et-vient entre deux fichiers).
  * Composants d'authentification et de paramètres très compacts fournis clé en main par le starter kit.
* **Limites constatées dans le cadre de notre projet :**
  * **Violation du principe de responsabilité unique (SRP) :** La persistance, la validation, le contrôle de flux et le balisage d'affichage sont fusionnés dans un fichier de vue.
  * **Incompatibilité avec un client mobile :** La logique métier enfermée dans ces composants Volt est inaccessible pour une application React ou mobile sans la réécrire entièrement sous forme de contrôleurs et services API.

---

#### Synthèse comparative de la stack d'interface

| Technologie | Rôle principal | Organisation des fichiers | Exécution | Cas d'usage dans Renote |
|---|---|---|---|---|
| **Blade** | Moteur de rendu HTML | Fichiers `.blade.php` purs | Serveur PHP (compilation statique en cache) | Layouts, menus, conteneurs de pages (`dashboard.blade.php`) |
| **Livewire 3** | Réactivité sans JS | 2 fichiers : classe PHP (`app/Livewire/`) + vue (`resources/views/livewire/`) | Serveur + JavaScript navigateur (`livewire.js`, diffs DOM) | CRUD des notes (`Notes.php`) et ajout de tag (`TagForm.php`) |
| **Volt** | Composants réactifs mono-fichier | 1 seul fichier `.blade.php` (PHP embarqué + balisage) | Identique à Livewire 3 (exécuté par le moteur Volt) | Authentification (`auth/*.blade.php`) et paramètres de compte (`settings/*.blade.php`) |



### 2.3 Cartographie des fichiers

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

### 2.4 Validations côté serveur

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

### 2.5 Diagramme de composants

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

### 2.6 Modèle de données

La base est SQLite et ses tables métier ne changent pas pendant la refonte : seul Sanctum ajoutera la table `personal_access_tokens` pour les jetons. Le schéma ci-dessous est lu dans les migrations et ne montre que les tables métier (hors `sessions`, `password_reset_tokens`, `cache` et `jobs`, qui sont des tables techniques de Laravel).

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

- **Les tags sont globaux** : `tags` n'a pas de `user_id`, tous les utilisateurs partagent la même liste. C'est pour cela que `GET /api/tags` ne filtre pas, alors que `GET /api/notes` filtre sur l'utilisateur connecté.
- **L'unicité du nom de tag n'est garantie que par la validation** (règle `unique` de `TagForm.php`), pas par un index en base. Deux requêtes simultanées pourraient donc créer un doublon.
- **`tags.name` est de type `text`** alors que la validation limite à 50 caractères : la limite est applicative, pas portée par le schéma.
- Aucun endpoint ne supprime un tag, ce qui évite la suppression en cascade des notes d'autres utilisateurs.

### 2.7 Parcours d'une action : « Ajouter une note »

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

### 2.8 Problèmes détectés

| # | Problème | Où | Principe concerné | Statut à la fin de l'étape 3 |
|---|---|---|---|---|
| 1 | **Logique métier mêlée à l'affichage** : un même composant valide, interroge la base, enregistre, gère les messages et choisit la vue | `Notes.php`, `TagForm.php`, composants Volt | S de SOLID (responsabilité unique) | ✅ Résolu (étape 3) : la logique est dans `NoteService` et `TagService`, Livewire délègue |
| 2 | **Aucune API** : les données ne sortent qu'en HTML, impossible de les servir à une app mobile ou à un service externe | Toute l'application | Objectif de la refonte | ✅ Résolu (étape 3) : API REST sous `/api` |
| 3 | **Couplage fort** : appels statiques directs `Note::`, `Tag::`, `Auth::`, sans abstraction ni injection | `Notes.php`, `TagForm.php` | D de SOLID (inversion des dépendances), T de STUPID | ✅ Résolu pour les services et contrôleurs (injection d'interfaces). Reste `Auth::user()` à la frontière de Livewire et `User::where` dans `AuthService` |
| 4 | **Code difficile à tester** : aucun test sur les notes et les tags, la logique n'est accessible qu'à travers un composant d'interface | `tests/` | U de STUPID | ✅ Résolu côté API (35 tests dans `tests/Feature/Api`). Pas de test permanent des composants Livewire |
| 5 | **Duplication** : `Tag::all()` dans `mount()` et `\App\Models\Tag::all()` dans `refreshTags()`. Les routes `/notes` et `/tags` doublonnent `/dashboard` | `Notes.php`, `routes/web.php` | D de STUPID | 🟡 Partiel : `Tag::all()` n'est plus dupliqué. Les routes `/notes` et `/tags` existent toujours (étape 7) |
| 6 | **Pas de vrais contrôleurs MVC** : les composants Livewire jouent à la fois le rôle de contrôleur et de vue | `app/Livewire` | MVC | 🟡 Partiel : l'API a de vrais contrôleurs. Les composants Livewire restent jusqu'à React (étape 7) |
| 7 | **Code mort ou cassé** : import de `NoteController` (inexistant), seeder qui plante, liens de la sidebar vers le dépôt du starter kit | `routes/web.php`, `DatabaseSeeder.php`, `sidebar.blade.php` | Maintenabilité | 🟡 Partiel : import `NoteController` retiré et seeder corrigé. Liens de la sidebar non traités |
| 8 | **Validation dispersée** : règles déclarées dans chaque composant (`$rules`, attributs `#[Validate]`), non réutilisables par une API | Composants Livewire et Volt | Duplication future | 🟡 Partiel : `NoteRequest` et `StoreTagRequest` existent pour l'API. Les règles sont encore dupliquées dans Livewire (jusqu'à l'étape 7) |
| 9 | **Suppression silencieuse** : supprimer une note qui n'appartient pas à l'utilisateur ne fait rien et ne renvoie aucune erreur | `Notes::delete()` | Codes d'erreur explicites | ✅ Résolu : le service lève une exception (404 pour l'API et pour Livewire) |
| 10 | **Tags globaux** : les tags ne sont rattachés à aucun utilisateur et leur nom est unique pour toute l'application. L'unicité n'est vérifiée que par la validation, pas par un index en base | `TagForm.php`, migration `tags` | Intégrité des données | ⬜ Non traité (hors périmètre, voir « Pistes d'améliorations ») |
| 11 | **Ordre des migrations** : `notes` (clé étrangère vers `tags`) est créée avant `tags`. Ça passe sur SQLite, mais ça échouerait sur MySQL | `database/migrations` | Portabilité | ⬜ Non traité (hors périmètre) |
| 12 | **Suppression en cascade** : supprimer un tag supprimerait toutes les notes liées | Migration `notes` (`onDelete('cascade')`) | Règle métier à confirmer | ⬜ Non traité (règle métier à confirmer) |
| 13 | **Pas de pagination** : toutes les notes sont chargées d'un coup | `Notes::loadNotes()` | Performance future | ⬜ Non traité (hors périmètre, pagination) |
| 14 | **Même clé flash `message`** lue par les deux composants : risque d'afficher le message d'un composant dans l'autre | `Notes.php`, `TagForm.php` | Couplage implicite | ⬜ Non traité (Livewire inchangé jusqu'à l'étape 7) |
| 15 | **Erreurs de validation invisibles** dans le formulaire de note : le serveur refuse, l'utilisateur ne voit rien | `notes.blade.php` | Retour utilisateur | ⬜ Non traité (interface Livewire inchangée) |

### 2.9 Avantages de l'architecture actuelle

| Avantage | Pourquoi |
|---|---|
| Développement rapide | Un seul langage et un seul projet. Livewire évite d'écrire du JavaScript et une API |
| Déploiement simple | Un seul serveur, une seule application |
| Sécurité de base solide | Session, CSRF, limitation des tentatives de connexion, régénération de session et vérification d'e-mail sont fournis par le starter kit |
| Validation côté serveur | Toutes les entrées sont validées en PHP avant l'écriture en base |
| ORM clair | Eloquent et les relations `belongsTo` / `hasMany` rendent l'accès aux données lisible |
| Rendu serveur | La page arrive déjà remplie (bon pour le référencement et pour les terminaux peu puissants) |

### 2.10 Dans quelles situations cette architecture est-elle avantageuse ?

- Une **application uniquement web**, sans mobile ni partenaire externe.
- Une **petite équipe** ou un développeur seul, à l'aise en PHP.
- Un **prototype ou un MVP** à livrer vite.
- Peu d'interactions complexes côté client.

Elle devient un frein dès qu'il faut **plusieurs clients** (web + mobile), une **API publique**, ou des **tests isolés** de la logique métier. C'est exactement le besoin de Renote.

---

## 3. Architecture cible

### 3.a Composants d'architecture

#### Back-end : architecture MVC (étape 2)

```mermaid
flowchart LR
    subgraph CLIENTS["Clients"]
        WEB["Front web<br>Livewire puis React"]
        MOB["App mobile,<br>Bruno, service externe"]
    end

    subgraph BACK["Back-end Laravel (MVC)"]
        RA["Routes<br>routes/api.php"]
        AU["Middleware<br>auth:sanctum"]
        subgraph C["Contrôleurs (C)"]
            CT["AuthController<br>NoteController<br>TagController"]
            RQ["Form Requests<br>validation"]
        end
        subgraph MOD["Modèle (M)"]
            IF["Interfaces<br>NoteServiceInterface<br>TagServiceInterface"]
            SV["Services<br>NoteService, TagService"]
            MO["Modèles Eloquent<br>User, Note, Tag"]
        end
        subgraph VUE["Vue (V) = représentation JSON"]
            RS["API Resources<br>+ format { status, message, data }"]
        end
    end

    DB[("SQLite")]

    WEB -- "HTTPS + JSON<br>cookie de session (Sanctum)" --> RA
    MOB -- "HTTPS + JSON<br>jeton Bearer (Sanctum)" --> RA
    RA --> AU
    AU --> CT
    CT --> RQ
    CT -- "dépend de" --> IF
    SV -. "implémente" .-> IF
    SV --> MO
    MO -- "PDO (driver SQLite)" --> DB
    CT --> RS
    RS -- "JSON" --> CLIENTS
```

**Le MVC appliqué à une API :**

| Lettre | Dans une application classique | Dans l'API Renote |
|---|---|---|
| **M** – Modèle | Données et règles métier | **Services** (règles métier) + **modèles Eloquent** (accès aux données) |
| **V** – Vue | Page HTML | **Réponse JSON** produite par les API Resources, au format `{ status, message, data }` |
| **C** – Contrôleur | Reçoit la requête, appelle le modèle, choisit la vue | **Contrôleurs API** : un cas d'usage par méthode, sans SQL ni règle métier |

#### Rôle de chaque couche

| Couche | Dossier | Responsabilité unique | Ce qu'elle ne fait **pas** |
|---|---|---|---|
| Routes | `routes/api.php` | Associer verbe + URL à une méthode de contrôleur, appliquer les middlewares | Aucune logique |
| Middleware | `auth:sanctum`, `throttle` | Refuser les requêtes non authentifiées (401) ou trop nombreuses (429) | Aucun accès aux notes |
| Form Requests | `app/Http/Requests` | Valider les données entrantes (422 sinon) | Aucune écriture en base |
| Contrôleurs | `app/Http/Controllers/Api` | Recevoir la requête validée, appeler le service, renvoyer la réponse et le code HTTP | Ni SQL ni règle métier |
| Interfaces | `app/Services/Contracts` | Définir ce que savent faire les services (le contrat) | Aucune implémentation |
| Services | `app/Services` | Règles métier : une note appartient à son auteur, tri, création, modification, suppression | Aucune connaissance de HTTP ni du JSON |
| Modèles | `app/Models` | Tables, relations, champs modifiables | Aucune règle métier |
| API Resources | `app/Http/Resources` | Choisir les champs exposés en JSON (jamais le mot de passe ni le `user_id` des autres) | Aucune requête |
| Format de réponse | Trait `ApiResponse` (succès) + `ApiExceptionRenderer` (erreurs), branché dans `bootstrap/app.php` | Envelopper toutes les réponses, erreurs comprises, dans `{ status, message, data }` | Aucune logique métier |

#### Arborescence cible

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Api/
│   │   │   ├── AuthController.php        # login (jeton), logout, utilisateur courant
│   │   │   ├── NoteController.php        # index, store, update, destroy
│   │   │   └── TagController.php         # index, store
│   │   ├── Concerns/
│   │   │   └── ApiResponse.php           # success() / error() → { status, message, data }
│   │   └── Auth/VerifyEmailController.php  (existant)
│   ├── Requests/
│   │   ├── LoginRequest.php              # email, password
│   │   ├── NoteRequest.php               # text, tag_id (création et modification)
│   │   └── StoreTagRequest.php           # name
│   └── Resources/
│       ├── NoteResource.php              # id, text, tag, dates
│       ├── TagResource.php               # id, name
│       └── UserResource.php              # id, name, email
├── Exceptions/
│   └── ApiExceptionRenderer.php          # exception → { status, message, data } (routes api/*)
├── Services/
│   ├── Contracts/
│   │   ├── AuthServiceInterface.php      # login, logout
│   │   ├── NoteServiceInterface.php
│   │   └── TagServiceInterface.php
│   ├── AuthService.php
│   ├── NoteService.php
│   └── TagService.php
├── Models/
│   ├── User.php                          # + HasApiTokens, + relation notes()
│   ├── Note.php
│   └── Tag.php
├── Livewire/                             # conservé jusqu'à l'étape 7, délègue aux services
└── Providers/AppServiceProvider.php      # lie chaque interface à son service
routes/
├── api.php                               # nouvelles routes REST
├── web.php
└── auth.php
```

#### Inversion de dépendance

```mermaid
classDiagram
    class NoteController {
        -NoteServiceInterface notes
        +index()
        +store(NoteRequest)
        +update(NoteRequest, id)
        +destroy(id)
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
    class AuthServiceInterface {
        <<interface>>
        +login(email, password) NewAccessToken
        +logout(User) void
    }
    class AuthService {
        +login(email, password) NewAccessToken
        +logout(User) void
    }
    class Notes {
        Livewire, jusqu'à l'étape 7
    }
    NoteController --> NoteServiceInterface : dépend de
    AuthController --> AuthServiceInterface : dépend de
    AuthService ..|> AuthServiceInterface : implémente
    Notes --> NoteServiceInterface : dépend de
    NoteService ..|> NoteServiceInterface : implémente
    NoteService --> Note : utilise
```

- **Avant :** `Notes.php` appelle directement `Note::create(...)`. Il dépend du détail (la classe concrète).
- **Après :** le contrôleur reçoit un `NoteServiceInterface` dans son constructeur. Il dépend d'une abstraction. `AppServiceProvider` indique à Laravel quelle classe fournir. On peut donc changer d'implémentation, ou la remplacer par un double dans un test, sans toucher au contrôleur.

`TagController` et `TagService` suivent le même schéma (`all()`, `create(array)`).

**Implémentation (tâche 4) :**
- `NoteService` passe par la relation `$user->notes()` : le service reçoit l'utilisateur en paramètre, ne lit jamais `Auth::id()` et n'appelle aucun `Note::` statique. Une note d'un autre utilisateur n'est pas trouvée (`findOrFail` lève `ModelNotFoundException`), ce que `ApiExceptionRenderer` transforme en 404.
- `TagService` reçoit le modèle `Tag` par son constructeur (`$this->tag->newQuery()`) : aucun `Tag::` statique. Laravel l'injecte seul, sans binding.
- Les trois liaisons interface → service sont dans `AppServiceProvider::register()`.
- Limite assumée : `AuthService` garde un `User::where(...)` statique (voir tâche 3).

#### Authentification avec Sanctum

| Client | Mécanisme | Pourquoi |
|---|---|---|
| Front web servi par Laravel (Livewire puis React) | Cookie de session, déclaré « stateful » auprès de Sanctum | Même site que l'API : pas de jeton à stocker en JavaScript. La protection CSRF de Laravel s'applique |
| Bruno, app mobile, service externe | Jeton Bearer obtenu par `POST /api/login` | Ces clients ne partagent pas le cookie du site |

**Implémentation (tâche 3) :** `AuthController` ne fait que recevoir la requête (`LoginRequest`) et renvoyer la réponse. `AuthService` (derrière `AuthServiceInterface`) vérifie le mot de passe via le `Hasher` injecté, lève une `ValidationException` (422) si les identifiants sont faux, et crée le jeton Sanctum. `POST /api/login` est limité à 5 tentatives par minute et par IP (`throttle:5,1`, réponse 429). `/api/user` n'a pas de service : l'utilisateur est déjà fourni par `auth:sanctum`, une méthode de plus serait inutile. `logout` supprime le jeton Bearer ; si la requête porte une session (client web), la session est invalidée aussi.

**Implémentation (tâche 5) :** `NoteController` suit le même chemin pour chaque action : `NoteRequest` valide (`text` obligatoire, `tag_id` obligatoire et existant), le contrôleur appelle `NoteServiceInterface` avec `$request->user()`, puis `NoteResource` formate. Le `user_id` n'est jamais exposé. Une note d'un autre utilisateur ou inexistante répond 404 (le service lève `ModelNotFoundException`). Les routes `PUT` et `DELETE` utilisent `whereNumber('id')` : un identifiant non numérique répond 404 au lieu de provoquer une erreur 500. `TagResource` est créé ici car `NoteResource` l'utilise pour le tag ; la tâche 6 le réutilise.

**Implémentation (tâche 6) :** `TagController` est symétrique : `StoreTagRequest` valide (`name` obligatoire, 50 caractères au plus, unique, comme l'ancien `TagForm`), le contrôleur appelle `TagServiceInterface`, `TagResource` formate. `GET /api/tags` renvoie tous les tags (partagés entre utilisateurs, comportement conservé), `POST /api/tags` répond 201.

**Implémentation (tâche 7) :** `Notes` et `TagForm` ne contiennent plus d'appel à Eloquent. Livewire 3 crée ses composants sans passer par le conteneur : l'injection par constructeur est impossible, on utilise donc la méthode `boot()`, que Livewire résout avec le conteneur à chaque requête. Les services sont rangés dans des propriétés `protected` (jamais envoyées au navigateur). L'utilisateur est lu une fois (`Auth::user()`) à la frontière de l'interface puis passé au service. Une suppression sur une note qui n'est pas à l'utilisateur lève maintenant `ModelNotFoundException` (page 404) au lieu d'être ignorée en silence.

#### Front-end

*À compléter (étapes 5 et 6).*

### 3.b Spécifications API REST

Toutes les URL commencent par `/api`. Les routes marquées 🔒 exigent d'être authentifié (cookie de session ou `Authorization: Bearer <jeton>`).

#### Liste des endpoints

| Méthode | URL | Rôle | Corps attendu | Succès | Erreurs possibles |
|---|---|---|---|---|---|
| POST | `/api/login` | Obtenir un jeton d'accès | `email`, `password` | 200 + jeton et utilisateur | 422, 429 |
| POST | `/api/logout` 🔒 | Révoquer le jeton courant | — | 200 | 401 |
| GET | `/api/user` 🔒 | Utilisateur connecté | — | 200 | 401 |
| GET | `/api/notes` 🔒 | Mes notes avec leur tag, de la plus récente à la plus ancienne | — | 200 | 401 |
| POST | `/api/notes` 🔒 | Créer une note | `text`, `tag_id` | 201 | 401, 422 |
| PUT | `/api/notes/{id}` 🔒 | Modifier une de mes notes | `text`, `tag_id` | 200 | 401, 404, 422 |
| DELETE | `/api/notes/{id}` 🔒 | Supprimer une de mes notes | — | 200 | 401, 404 |
| GET | `/api/tags` 🔒 | Liste des tags | — | 200 | 401 |
| POST | `/api/tags` 🔒 | Créer un tag | `name` | 201 | 401, 422 |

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
| 201 Created | Création d'une note ou d'un tag |
| 401 Unauthorized | Ni session ni jeton valide |
| 404 Not Found | Note inexistante **ou appartenant à un autre utilisateur** (on ne révèle pas son existence) |
| 422 Unprocessable Content | Données invalides |
| 429 Too Many Requests | Trop de tentatives de connexion |
| 500 Internal Server Error | Erreur inattendue (message générique, sans détail technique) |

**Choix pour `DELETE` :** la suppression répond `200` avec `data: null`, et non `204 No Content`. Un `204` n'a pas de corps, ce qui casserait le format commun `{ status, message, data }` exigé par les spécifications.

**Implémentation (tâche 2) :** `ApiResponse::success()` et `error()` produisent le format ; `ApiExceptionRenderer` convertit chaque exception (`ValidationException` 422, `AuthenticationException` 401, `ModelNotFoundException` 404, `HttpExceptionInterface` selon son code dont 405 et 429, tout le reste 500 avec le message générique « Server error. »). Il ne s'applique qu'aux URL `api/*` : les pages web gardent leurs erreurs HTML.

**Tests (tâche 8) :** `tests/Feature/Api/AuthApiTest.php`, `NoteApiTest.php` et `TagApiTest.php` couvrent, pour chaque endpoint, le succès et les erreurs 401, 404, 422 et 429 (limite de connexion), le format `{ status, message, data }`, l'absence de `user_id` et de mot de passe dans les réponses, et l'isolation entre utilisateurs. `NoteServiceSubstitutionTest.php` remplace `NoteService` par un `FakeNoteService` (même interface, mêmes types, même `ModelNotFoundException`) : le contrôleur répond à l'identique et la base reste vide, ce qui prouve que le vrai service n'est pas appelé (L et D de SOLID). Un test de non-régression a été vérifié par mutation : en remplaçant `$user->notes()->findOrFail()` par `Note::findOrFail()` dans `NoteService`, les deux tests « note d'un autre utilisateur » échouent.

*Exemples de requêtes `curl` complets, règles de validation et mode d'emploi : section « API REST » du [README](../README.md#api-rest). La collection Bruno est dans `docs/bruno/`.*

### 3.c Data flow du state management

*À compléter (étape 6).*

---

## 4. Analyse de l'écart (back-end)

Ce plan est appliqué à l'étape 3, dans cet ordre : **routes et contrôleurs d'abord, puis services et modèles**, comme le recommande la consigne.

### À ajouter

| Composant | Fichier(s) | Raison | Statut |
|---|---|---|---|
| Sanctum + routes API | `php artisan install:api` : installe Sanctum, crée `routes/api.php` et la migration `personal_access_tokens`, et déclare les routes dans `bootstrap/app.php` | L'API n'existe pas. Elle doit être authentifiée | ✅ Fait (tâche 3) |
| Mode « stateful » pour le front web | `bootstrap/app.php` (`statefulApi()`) | Le front web appelle l'API avec son cookie de session | ✅ Fait (tâche 3) |
| Contrôleurs API | `Api/AuthController`, `Api/NoteController`, `Api/TagController` | Un cas d'usage par méthode, sans logique métier | ✅ Fait (tâches 3, 5 et 6) |
| Form Requests | `LoginRequest`, `NoteRequest`, `StoreTagRequest` | Validation réutilisable, sortie des composants Livewire | ✅ Fait (tâches 3, 5 et 6) |
| Interfaces de services | `Services/Contracts/AuthServiceInterface`, `NoteServiceInterface`, `TagServiceInterface` | Inversion de dépendance | ✅ Fait (tâches 3 et 4) |
| Services | `Services/AuthService`, `Services/NoteService`, `Services/TagService` | Logique métier isolée, testable sans HTTP | ✅ Fait (tâches 3 et 4) |
| Liaisons interface → service | `AppServiceProvider::register()` | Indiquer au conteneur quelle classe injecter | ✅ Fait (tâches 3 et 4) |
| API Resources | `NoteResource`, `TagResource`, `UserResource` | Contrôler les champs exposés | ✅ Fait (tâches 3 et 5) |
| Format commun | Trait `ApiResponse` + `ApiExceptionRenderer` branché dans `bootstrap/app.php` | `{ status, message, data }` partout, erreurs 401, 404 et 422 comprises | ✅ Fait (tâche 2) |
| Fonctionnalité « modifier une note » | `PUT /api/notes/{id}`, `NoteService::update()` | Couvrir le verbe PUT demandé par la consigne | ✅ Fait (tâche 5) |
| Collection Bruno | `docs/bruno/` (14 requêtes, environnement `local`) | Tester chaque endpoint à la main | ✅ Fait (tâche 8), pas encore exécutée dans Bruno |
| Tests Feature de l'API | `tests/Feature/Api/*` | Succès et erreurs de chaque endpoint | ✅ Fait (tâche 8 et complément : test du faux service) |

### À modifier

| Composant | Modification | Statut |
|---|---|---|
| `app/Models/User.php` | Ajouter le trait `HasApiTokens` (Sanctum) et la relation `notes()` | ✅ Fait (tâches 3 et 4) |
| `app/Livewire/Notes.php`, `TagForm.php` | Remplacer les appels directs à Eloquent par les services injectés : l'interface actuelle continue de marcher, sans logique dupliquée | ✅ Fait (tâche 7) |
| `routes/web.php` | Retirer l'import de `NoteController`, qui ne pointe sur aucune classe existante | ✅ Fait (tâche 1) |
| `database/seeders/DatabaseSeeder.php` | Ajouter les `use` de `Tag` et `Note` pour que le seed fonctionne | ✅ Fait (tâche 1) |
| `bootstrap/app.php` | Déclarer `routes/api.php`, le mode stateful et le rendu JSON des erreurs | ✅ Fait (tâches 2 et 3) |

### À supprimer

| Composant | Quand |
|---|---|
| ~~Import inutilisé de `NoteController` dans `routes/web.php`~~ | Fait (étape 3, tâche 1) |
| Composants Livewire `Notes`, `TagForm` et leurs vues | Étape 7, une fois remplacés par React |
| Routes `/notes` et `/tags`, qui doublonnent `/dashboard` | Étape 7, quand le routage du front sera défini |

### Hors périmètre et pistes d'améliorations futures (Backlog)

Ces sujets ont été identifiés dès la phase de conception d'architecture. Bien qu'ils dépassent le périmètre strict de la consigne initiale (qui demande de conserver le comportement fonctionnel exact), ils constituent des **bonnes pratiques indispensables** à intégrer dans les prochaines évolutions de Renote :

| Sujet | Statut actuel (Hors périmètre) | Pourquoi c'est une amélioration clé à prévoir | Implémentation cible recommandée |
|---|---|---|---|
| **Versionner l'API (`/api/v1`)** | Non implémenté : routes déclarées en `/api/*` directes selon la consigne, un seul client web en phase de refonte. | **Indispensable dès la publication de l'application mobile** : contrairement à un front web que l'on met à jour instantanément pour tout le monde, les utilisateurs mobiles ne mettent pas tous à jour leur application en même temps. Un préfixe `/v1` permet de faire évoluer le contrat d'API (ex. une `/v2`) sans casser les anciennes versions mobiles encore en circulation (*Breaking Changes*). | Préfixer les groupes de routes dans `routes/api.php` via `Route::prefix('v1')` et organiser les contrôleurs sous `App\Http\Controllers\Api\V1`. |
| **Pagination des notes** | Non implémenté : volume de données faible en développement, l'application historique chargeait toutes les notes sans découpage. | **Vital pour les performances et la scalabilité** : si un utilisateur accumule des centaines ou milliers de notes, charger la liste complète d'un seul coup sature la mémoire du serveur, consomme inutilement le forfait 4G/5G du mobile et fige le rendu du front. | Remplacer `->get()` par `->paginate(15)` ou `->cursorPaginate(15)` dans `NoteService`, et inclure les métadonnées de pagination (`current_page`, `next_page_url`, `total`) dans `NoteResource`. Permettra un défilement infini (*infinite scroll*) côté React et mobile. |
| **Rattacher les tags à un utilisateur** | Non implémenté : les tags sont actuellement partagés entre tous les utilisateurs, la spécification demandant de conserver les fonctionnalités existantes. | Confidentialité et personnalisation : évite qu'un utilisateur ne pollue la liste de tags des autres ou n'expose ses thématiques de notes personnelles. | Ajouter une colonne `user_id` (clé étrangère) sur la table `tags` et filtrer les requêtes de tags par utilisateur connecté dans `TagService`. |
| **Index unique sur `tags.name` et ordre des migrations** | Non implémenté : modifier les anciennes migrations altérerait les bases SQLite existantes sans apporter de valeur fonctionnelle immédiate. | Intégrité des données au niveau du SGBD : garantit l'absence stricte de doublons même en cas d'appels API concurrents. | Créer une nouvelle migration corrective ajoutant une contrainte d'unicité : `unique('name')` tant que les tags restent globaux, `unique(['user_id', 'name'])` une fois rattachés à un utilisateur (ligne précédente). |

*Écart front-end : à compléter (étape 5).*

---

## 5. Justification de l'approche architecturale

### Back-end

| Décision | Justification |
|---|---|
| Rester sur Laravel | Le code existant, l'authentification et l'ORM sont déjà en place. Changer de framework n'apporterait rien au besoin |
| MVC avec une couche Services | Les contrôleurs restent fins (S de SOLID), et la logique métier est réutilisée à la fois par l'API et par Livewire pendant la transition |
| Interfaces pour les services | Les contrôleurs dépendent d'abstractions (D de SOLID). On peut remplacer l'implémentation sans les modifier (O de SOLID) |
| Pas de couche Repository | Eloquent joue déjà ce rôle. Une couche de plus pour deux entités serait de la sur-ingénierie |
| Form Requests | Une validation par cas d'usage, séparée du contrôleur |
| API Resources | Le contrôleur ne décide pas des champs exposés : pas de fuite de données sensibles |
| Sanctum (cookie + jeton) | Paquet officiel. Il couvre à la fois le front web (session, CSRF) et les clients mobiles ou externes (jeton), ce qui correspond au besoin de la spec |
| 404 au lieu de 403 sur la note d'un autre utilisateur | On ne révèle pas qu'une note existe |

*Front-end et state management : à compléter (étape 6).*
