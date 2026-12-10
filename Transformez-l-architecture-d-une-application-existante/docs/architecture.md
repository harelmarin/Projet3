# Documentation d'architecture – Renote

Cette documentation décrit les choix d'architecture de la refonte de Renote ainsi que les spécifications de l'API REST.

> État : refonte terminée. Le back-end est en MVC + SOLID et expose une API REST protégée par JWT ; le front est une application React (Redux Toolkit + RTK Query) qui ne passe que par cette API. L'interface Livewire d'origine a été supprimée.

---

## 1. Introduction

Renote est une application de prise de notes : un utilisateur connecté crée des notes, les classe avec des tags, les consulte et les supprime.

L'application d'origine était un **monolithe Laravel server-driven** : le serveur PHP générait tout le HTML (Blade + Livewire) et il n'existait aucune API. L'objectif est de pouvoir servir aussi des clients mobiles, ce qui impose de passer à une architecture **client-driven**, où chaque client construit son interface et ne demande au serveur que des données :

- un back-end **MVC** qui respecte les principes **SOLID** (routes, contrôleurs, services, modèles) ;
- une **API REST** en JSON, au format `{ status, message, data }` ;
- un front **React** séparé, avec un **state management**.

**Ce qui a été réalisé :**

- l'analyse de l'existant (section 2) et le plan de la cible (sections 3 et 4) ;
- un back-end en couches : routes → contrôleurs → services (derrière des interfaces) → modèles, avec une validation et un formatage JSON séparés ;
- une API REST de 13 endpoints protégée par jeton JWT (notes, tags, connexion, mais aussi inscription, profil, mot de passe et suppression du compte), avec un format de réponse unique `{ status, message, data }`, documentée par une page Swagger et couverte par 62 tests automatisés ;
- un front **React** qui reprend les pages d'origine retenues (et ajoute la modification d'une note), organisé en `ui/`, `store/` et `services/`, avec un store Redux unique où RTK Query gère les appels à l'API et le cache (sections 3.a et 3.c) ; 28 tests automatisés ;
- une authentification web par cookie `HttpOnly` (le jeton JWT n'est jamais lisible par JavaScript), le mobile gardant l'en-tête Bearer ;
- la suppression de l'interface Livewire, de ses vues et de ses paquets.

### 1.1 Besoins utilisateurs

Deux acteurs : le **visiteur** (non connecté), qui peut créer un compte ou se connecter, et l'**utilisateur connecté**, qui gère ses notes, les tags et son compte. Le périmètre de la refonte est un **choix** : l'API reprend les notes, les tags et les pages de compte utiles au quotidien (inscription, profil, mot de passe, suppression du compte).

Quatre pages d'origine n'ont pas d'endpoint, volontairement :

| Page d'origine | Pourquoi pas d'endpoint |
|---|---|
| Vérification de l'e-mail (`/verify-email`) | Désactivée dans l'application fournie : `User` n'implémente pas `MustVerifyEmail` (la ligne est commentée), le middleware `verified` ne bloque donc personne |
| Confirmation du mot de passe (`/confirm-password`) | Inactive dans l'application fournie : aucune route n'utilise le middleware `password.confirm`, la page n'est donc jamais déclenchée. L'API redemande de toute façon le mot de passe dans `PUT /user/password` et `DELETE /user` |
| Apparence (`/settings/appearance`) | Le thème clair ou sombre est un réglage du navigateur, sans appel au serveur : il est refait dans le front React (`AppearancePage`, préférence gardée dans le navigateur) |
| Mot de passe oublié et réinitialisation (`/forgot-password`, `/reset-password`) | Choix de périmètre : la fonctionnalité dépend de l'envoi d'un e-mail, et l'application d'origine n'en envoyait aucun (`MAIL_MAILER=log` : le lien était seulement écrit dans le journal du serveur). La refonte se concentre sur les notes, les tags et le compte de l'utilisateur connecté. Évolution possible : brancher un vrai serveur d'e-mails, puis ajouter deux endpoints |

#### Diagramme des cas d'usage

```mermaid
flowchart LR
    V(["Visiteur"])
    U(["Utilisateur connecté"])

    subgraph SYS["Renote (API REST)"]
        UC10(["Créer un compte"])
        UC1(["Se connecter"])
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

| ID | Besoin | Endpoint | Origine |
|---|---|---|---|
| US1 | Visiteur : me connecter avec mon e-mail et mon mot de passe | `POST /api/v1/login` | Existant |
| US2 | Utilisateur connecté : me déconnecter | `POST /api/v1/logout` | Existant |
| US3 | Utilisateur connecté : consulter mes notes, de la plus récente à la plus ancienne, avec leur tag | `GET /api/v1/notes` | Existant |
| US4 | Utilisateur connecté : créer une note en choisissant un tag | `POST /api/v1/notes` | Existant |
| US5 | Utilisateur connecté : modifier le texte ou le tag d'une de mes notes | `PUT /api/v1/notes/{id}` | **Nouveau** |
| US6 | Utilisateur connecté : supprimer une de mes notes | `DELETE /api/v1/notes/{id}` | Existant |
| US7 | Utilisateur connecté : consulter la liste des tags | `GET /api/v1/tags` | Existant |
| US8 | Utilisateur connecté : créer un tag | `POST /api/v1/tags` | Existant |
| US9 | Utilisateur connecté : consulter mon profil (nom, e-mail) | `GET /api/v1/user` | **Nouveau** |
| US10 | Visiteur : créer un compte | `POST /api/v1/register` | Existant |
| US11 | Utilisateur connecté : modifier mon nom et mon e-mail | `PUT /api/v1/user` | Existant |
| US12 | Utilisateur connecté : changer mon mot de passe | `PUT /api/v1/user/password` | Existant |
| US13 | Utilisateur connecté : supprimer mon compte | `DELETE /api/v1/user` | Existant |

Les stories US1 et US10 sont publiques ; toutes les autres exigent d'être connecté : sans jeton valide, l'API répond 401.

---

## 2. Architecture de base

La section suit l'ordre de la méthode TOGAF : les besoins (cas d'usage, section 1.1) déterminent les **composants applicatifs** et leurs données (2.1 à 2.3), puis vient l'analyse : problèmes et avantages (2.4 et 2.5). La section 2.6 analyse de la même façon le front-end existant.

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

**Lecture :** le navigateur charge une page HTML, mise en forme par les gabarits Blade et les composants Flux UI. Ensuite, chaque clic (ajout ou suppression) envoie un `POST /livewire/update` qui contient l'état du composant et l'action demandée. Le composant PHP exécute la logique, interroge la base via Eloquent puis renvoie le HTML mis à jour. Aucune donnée métier ne circule en JSON exploitable par un autre client. Le seul JavaScript est celui fourni par Livewire (`livewire.js`, qui inclut Alpine.js pour quelques effets d'affichage) : `resources/js/app.js` est vide. Le détail du front est analysé en section 2.6.

### 2.2 Cartographie des fichiers

| Fichier / dossier | Rôle réel |
|---|---|
| `routes/web.php` | Routes de pages : `/`, `/dashboard`, `/settings/*`, `/notes`, `/tags`. `/notes` et `/tags` affichent la même vue que `/dashboard`. Le fichier importait `App\Http\Controllers\NoteController`, une classe inexistante (import retiré lors de la refonte du back-end) |
| `routes/auth.php` | Routes d'authentification (login, register, mot de passe oublié, vérification d'e-mail, logout) |
| `bootstrap/app.php` | Déclare les routes web, console et `/up`. Aucune route API n'est déclarée |
| `public/index.php` | Point d'entrée de toutes les requêtes HTTP : charge l'autoloader de Composer, démarre Laravel avec `bootstrap/app.php` et lui transmet la requête |
| `bootstrap/providers.php` | Liste des *service providers* chargés au démarrage : `AppServiceProvider` et `VoltServiceProvider` |
| `app/Livewire/Notes.php` | Composant qui **concentre tout le CRUD des notes** : chargement des tags, requêtes Eloquent, filtre par utilisateur, validation, création, suppression, message flash, choix de la vue |
| `app/Livewire/TagForm.php` | Composant qui **crée les tags** : validation, insertion en base, émission de l'événement `tagCreated`, message flash |
| `resources/views/livewire/notes.blade.php` | Formulaire de note, liste des notes, bouton Supprimer |
| `resources/views/livewire/tag-form.blade.php` | Formulaire de création de tag |
| `resources/views/dashboard.blade.php` | Page qui assemble les deux composants `<livewire:notes />` et `<livewire:tag-form />` |
| `resources/views/welcome.blade.php` | Page d'accueil publique (`/`) : présentation de Renote, puis liens vers la connexion et l'inscription, ou vers le tableau de bord pour un utilisateur connecté (`@auth`) |
| `resources/views/livewire/auth/*.blade.php` | Composants **Volt** : la logique PHP (validation, `Auth::attempt`, limitation des tentatives, redirection) et le HTML sont **dans le même fichier** |
| `resources/views/livewire/settings/*.blade.php` | Composants Volt du profil, du mot de passe, de l'apparence et de la suppression du compte (même mélange logique + affichage) |
| `app/Livewire/Actions/Logout.php` | Action de déconnexion : invalide la session et régénère le jeton CSRF |
| `app/Http/Controllers/Auth/VerifyEmailController.php` | Seul vrai contrôleur : valide le lien de vérification de l'e-mail |
| `app/Models/User.php`, `Note.php`, `Tag.php` | Modèles Eloquent. Relations : `Note belongsTo User` et `Note belongsTo Tag`, `Tag hasMany Note` |
| `database/migrations/*` | Tables `users`, `sessions`, `password_reset_tokens`, `cache`, `jobs`, `notes`, `tags` |
| `database/factories/*`, `database/seeders/DatabaseSeeder.php` | Données de test. Le seeder plantait faute des `use` de `Tag` et `Note` (corrigé lors de la refonte du back-end) |
| `app/Providers/VoltServiceProvider.php` | Indique à Volt les dossiers où se trouvent ses composants |
| `app/Providers/AppServiceProvider.php` | Provider de l'application, vide (`register()` et `boot()` sans contenu). Il reçoit les liaisons interface → service lors de la refonte du back-end |
| `resources/views/components/layouts/*` | Gabarits Blade (sidebar, header, pages d'authentification) |
| `resources/views/components/settings/layout.blade.php` | Gabarit des pages de réglages : menu Profile / Password / Appearance à gauche, formulaire de la page à droite |
| `resources/views/partials/head.blade.php` | Inclusion indirecte présente dans chaque page : balises meta, polices, chargement des assets Vite (`@vite`) et du thème Flux |
| `resources/views/partials/settings-heading.blade.php` | En-tête « Settings » inclus en haut des pages Profil, Mot de passe et Apparence |
| `resources/views/components/*.blade.php` | Petits composants d'affichage réutilisables (logo, message « Saved. », statut de session, en-tête d'authentification) |
| `resources/views/flux/*` | Surcharges locales de composants Flux UI (icônes, groupe de navigation) |
| `app/Http/Controllers/Controller.php` | Classe de base des contrôleurs, vide |
| `config/*.php` | Configuration du framework (base, session, auth, mail…), alimentée par `.env` |
| `routes/console.php` | Commande Artisan d'exemple (`inspire`), sans lien avec le métier |
| `tests/*` | Tests Pest fournis avec le starter kit : connexion, inscription, mot de passe oublié, vérification d'e-mail, confirmation du mot de passe, tableau de bord, profil et mot de passe (`Feature/Auth/*`, `Feature/Settings/*`, `DashboardTest`), deux `ExampleTest`, configuration (`Pest.php`, `TestCase.php`). Aucun test sur les notes ni sur les tags (problème n°4, section 2.7) |

#### Où se trouve la logique métier dans le code d'origine

Une **règle métier** est propre à Renote et reste vraie quel que soit l'écran : « une note a un texte et un tag qui existe », « je ne vois que mes notes », « un nom de tag est unique ». Dans le code d'origine, ces règles sont écrites **dans les composants d'interface**, au milieu de l'affichage :

| Fichier (code d'origine) | Bloc | Règle métier | Mêlée à | Après la refonte |
|---|---|---|---|---|
| `app/Livewire/Notes.php` | `$rules` (lignes 17-20) | Une note a un texte et un tag qui existe | — | `NoteRequest` |
| `app/Livewire/Notes.php` | `loadNotes()` (lignes 29-32) | Je ne vois que mes notes, avec leur tag, de la plus récente à la plus ancienne | État de l'écran (`$this->notes`) | `NoteService::listForUser()` |
| `app/Livewire/Notes.php` | `save()` (lignes 39-55) | Une note créée appartient à l'utilisateur connecté (`Auth::id()`) | Remise à zéro du formulaire, rechargement de la liste, message flash | `NoteService::create()` |
| `app/Livewire/Notes.php` | `delete()` (lignes 57-61) | Je ne supprime que mes notes (filtre sur `user_id`), sans erreur sinon | Rechargement de la liste | `NoteService::delete()`, 404 si la note n'est pas la mienne |
| `app/Livewire/TagForm.php` | `$rules` et `save()` (lignes 12-27) | Un tag a un nom unique de 50 caractères au plus | Événement `tagCreated`, message flash | `StoreTagRequest` et `TagService::create()` |
| `livewire/auth/login.blade.php` (Volt) | `login()`, `ensureIsNotRateLimited()` | Connexion par e-mail et mot de passe, 5 essais au plus | Session, redirection | `AuthService::login()` et `throttle:5,1` |
| `livewire/auth/register.blade.php` (Volt) | `register()` | Règles du compte, mot de passe haché, connexion directe | Redirection | `RegisterRequest` et `AuthService::register()` |
| `livewire/auth/forgot-password`, `reset-password` (Volt) | `sendPasswordResetLink()`, `resetPassword()` | Lien de réinitialisation, nouveau mot de passe haché | Messages de session, redirection | Non repris : choix de périmètre (section 1.1) |
| `livewire/settings/profile.blade.php` (Volt) | `updateProfileInformation()` | E-mail unique ; s'il change, il redevient non vérifié | Événement `profile-updated` | `UpdateProfileRequest` et `ProfileService::update()` |
| `livewire/settings/password`, `delete-user-form` (Volt) | `updatePassword()`, `deleteUser()` | Mot de passe actuel exigé pour en changer ou pour supprimer le compte | Déconnexion, redirection | `ProfileService::updatePassword()`, `delete()` |

Les autres fichiers PHP (routes, démarrage, gabarits, modèles, configuration, tests) ne contiennent pas de règle métier. C'est ce mélange qui donne le problème n°1 (section 2.4).

### 2.3 Modèle de données

La base est SQLite et ses tables métier n'ont pas changé pendant la refonte (seul un index unique a été ajouté sur `tags.name`). L'authentification par JWT ne demande aucune table : le jeton contient lui-même l'identité de l'utilisateur. Le schéma ci-dessous est lu dans les migrations et ne montre que les tables métier (hors `sessions`, `password_reset_tokens`, `cache` et `jobs`, qui sont des tables techniques de Laravel).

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

### 2.4 Problèmes détectés

| # | Problème | Où | Principe concerné | Statut à la fin de la refonte |
|---|---|---|---|---|
| 1 | **Logique métier mêlée à l'affichage** : un même composant valide, interroge la base, enregistre, gère les messages et choisit la vue | `Notes.php`, `TagForm.php`, composants Volt | S de SOLID (responsabilité unique) | ✅ Résolu : la logique est dans `NoteService` et `TagService` ; React ne fait qu'afficher |
| 2 | **Aucune API** : les données ne sortent qu'en HTML, impossible de les servir à une app mobile ou à un service externe | Toute l'application | Objectif de la refonte | ✅ Résolu : API REST sous `/api/v1`, seule porte d'entrée du front React |
| 3 | **Couplage fort** : appels statiques directs `Note::`, `Tag::`, `Auth::`, sans abstraction ni injection | `Notes.php`, `TagForm.php` | D de SOLID (inversion des dépendances) | ✅ Résolu : les contrôleurs reçoivent des interfaces de services, plus aucun appel statique dans le code métier |
| 4 | **Code difficile à tester** : aucun test sur les notes et les tags, la logique n'est accessible qu'à travers un composant d'interface | `tests/` | Testabilité | ✅ Résolu : 62 tests de l'API (Pest) et 28 tests du front React (Vitest) |
| 5 | **Duplication** : `Tag::all()` dans `mount()` et `\App\Models\Tag::all()` dans `refreshTags()`. Les routes `/notes` et `/tags` doublonnent `/dashboard` | `Notes.php`, `routes/web.php` | Duplication | ✅ Résolu : `Tag::all()` n'est plus dupliqué, les routes `/notes` et `/tags` ont disparu avec Livewire |
| 6 | **Pas de vrais contrôleurs MVC** : les composants Livewire jouent à la fois le rôle de contrôleur et de vue | `app/Livewire` | MVC | ✅ Résolu : vrais contrôleurs API ; l'affichage est fait par React |
| 7 | **Code mort ou cassé** : import de `NoteController` (inexistant), seeder qui plante, liens de la sidebar vers le dépôt du starter kit | `routes/web.php`, `DatabaseSeeder.php`, `sidebar.blade.php` | Maintenabilité | ✅ Résolu : import retiré, seeder corrigé, gabarits du starter kit supprimés |
| 8 | **Validation dispersée** : règles déclarées dans chaque composant (`$rules`, attributs `#[Validate]`), non réutilisables par une API | Composants Livewire et Volt | Duplication future | ✅ Résolu : chaque cas d'usage a son Form Request (`NoteRequest`, `RegisterRequest`…), seule source des règles ; React affiche les erreurs 422 renvoyées |
| 9 | **Suppression silencieuse** : supprimer une note qui n'appartient pas à l'utilisateur ne fait rien et ne renvoie aucune erreur | `Notes::delete()` | Codes d'erreur explicites | ✅ Résolu : le service lève une exception, l'API répond 404 |
| 10 | **Tags globaux** : les tags ne sont rattachés à aucun utilisateur et leur nom est unique pour toute l'application. L'unicité n'est vérifiée que par la validation, pas par un index en base | `TagForm.php`, migration `tags` | Intégrité des données | ✅ Résolu : index unique ajouté en base, les doublons sont impossibles. Les tags restent communs à tous les utilisateurs : c'est une règle de l'application d'origine, que la refonte conserve (mêmes fonctionnalités, nouvelle architecture) |
| 11 | **Ordre des migrations** : `notes` (clé étrangère vers `tags`) est créée avant `tags`. Ça passe sur SQLite, mais ça échouerait sur MySQL | `database/migrations` | Portabilité | ✅ Résolu : la migration des tags est datée avant celle des notes (`2025_07_16_195500_create_tags_table.php`). La clé étrangère vise une table qui existe déjà, quel que soit le moteur de base |
| 12 | **Suppression en cascade** : supprimer un tag supprimerait toutes les notes liées | Migration `notes` (`onDelete('cascade')`) | Intégrité des données | ✅ Sans effet : aucune fonctionnalité ne supprime un tag, ni dans l'application d'origine ni dans l'API, donc la cascade ne peut pas se déclencher. Si une suppression de tag est ajoutée, elle devra être refusée tant que des notes l'utilisent (`restrictOnDelete()`) |
| 13 | **Pas de pagination** : toutes les notes sont chargées d'un coup | `Notes::loadNotes()` | Performance | ✅ Choix assumé : chaque utilisateur ne charge que ses propres notes, en petit nombre pour une application de prise de notes. Si le volume augmente : `paginate()` dans `NoteService` et un paramètre `page` dans l'endpoint `getNotes` de RTK Query |
| 14 | **Même clé flash `message`** lue par les deux composants : risque d'afficher le message d'un composant dans l'autre | `Notes.php`, `TagForm.php` | Couplage implicite | ✅ Résolu : plus de session ni d'événement global ; chaque message est l'état de sa propre requête dans React |
| 15 | **Erreurs de validation invisibles** dans le formulaire de note : le serveur refuse, l'utilisateur ne voit rien | `notes.blade.php` | Retour utilisateur | ✅ Résolu : les erreurs 422 s'affichent sous les champs |

### 2.5 Avantages de l'architecture actuelle

| Avantage | Pourquoi |
|---|---|
| Développement rapide | Un seul langage et un seul projet. Livewire évite d'écrire du JavaScript et une API |
| Déploiement simple | Un seul serveur, une seule application |
| Sécurité de base solide | Session, CSRF, limitation des tentatives de connexion, régénération de session et vérification d'e-mail sont fournis par le starter kit |
| Validation côté serveur | Toutes les entrées sont validées en PHP avant l'écriture en base |
| ORM clair | Eloquent et les relations `belongsTo` / `hasMany` rendent l'accès aux données lisible |
| Rendu serveur | La page arrive déjà remplie (bon pour le référencement et pour les terminaux peu puissants) |

Cette architecture convient à une application uniquement web, pour une petite équipe PHP ou un prototype à livrer vite. Elle devient un frein dès qu'il faut **plusieurs clients** (web et mobile), une **API publique** ou des **tests isolés** de la logique métier : c'est le besoin de Renote.

### 2.6 Analyse du front-end existant

Le front-end actuel, c'est tout ce qui produit l'interface : vues Blade, composants Livewire et Volt, composants visuels Flux UI et quelques effets Alpine.js. Il **n'est pas séparé du back-end** : il est écrit dans le même projet, exécuté par le même serveur PHP, et il appelle directement le code serveur (les services depuis la refonte du back-end, et encore Eloquent et les façades dans les pages Volt).

#### Interface, état de l'interface ou logique métier ?

Pour ne pas confondre composant d'interface et logique métier, chaque élément du front existant est rangé dans l'une de ces trois catégories :

| Catégorie | Définition | Exemples dans Renote | Ce qu'elle devient |
|---|---|---|---|
| **Affichage** | Ce que l'utilisateur voit : HTML, formulaires, listes, mise en page | `notes.blade.php` (formulaire et liste), `tag-form.blade.php`, gabarits `components/layouts/*`, balises Flux (`<flux:input>`, `<flux:button>`) | Réécrit en composants React (JSX) |
| **État de l'interface** | Les données que l'écran garde en mémoire pendant qu'on l'utilise | Dans `Notes.php` : `$text` et `$tag_id` (saisie en cours), `$notes` et `$tags` (listes affichées) ; message flash `message` ; modale de suppression du compte ouverte ou fermée ; thème clair ou sombre | Géré dans le navigateur par React et le store Redux (section 3.c) |
| **Logique métier et sécurité** | Les règles qui ne dépendent pas de l'écran | Règles de validation (`NoteRequest`), « une note appartient à son auteur » (`NoteService`), connexion limitée à 5 essais, hachage du mot de passe | Reste dans le back-end, derrière l'API (déjà fait lors de la refonte du back-end) |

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
| `livewire/auth/login`, `register`, `forgot-password`, `reset-password` | `$errors`, `session('status')`, jeton dans l'URL | 2 pages de formulaire (connexion, inscription) ; mot de passe oublié et réinitialisation non repris (choix, section 1.1) | `POST /login`, `/register` |
| `livewire/settings/profile`, `password`, `delete-user-form`, `components/settings/layout`, `action-message` | Valeurs de l'utilisateur, `$errors`, message « Saved. » | Gabarit des réglages, 3 formulaires, modale de confirmation | `PUT /user`, `PUT /user/password`, `DELETE /user` |
| `livewire/settings/appearance.blade.php` | Thème choisi (Alpine) | Sélecteur de thème | Aucun : réglage du navigateur |
| `welcome.blade.php` | `@auth`, `Route::has('login')` | Page d'accueil : liens différents selon que l'on est connecté ou non | Aucun : présence du jeton |
| `partials/head.blade.php` | `$title`, `@vite`, `@fluxAppearance` | Rien à extraire : devient la vue Blade unique qui charge React | — |

Vues non reprises : `verify-email` et `confirm-password` (inactives, section 1.1) ; `components/layouts/app/header.blade.php`, `layouts/auth/card.blade.php`, `layouts/auth/split.blade.php` et `placeholder-pattern.blade.php`, qui ne sont utilisés nulle part (code mort du starter kit).

#### Chemin d'une action : « Ajouter une note » (avant la migration vers React)

Voici le parcours d'un ajout de note tel qu'il était juste avant la migration (Livewire déléguait déjà aux services), avec les données réellement échangées, relevées dans l'onglet Network du navigateur et en comptant les requêtes SQL.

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

Le même ajout avec le front React (section 3.d) : le navigateur envoie seulement `{ "text": "Appeler Paul", "tag_id": 2 }` à `POST /api/v1/notes` avec le jeton JWT (dans le cookie). L'API fait 4 requêtes (lecture de l'utilisateur du jeton, vérification du tag, `INSERT`, tag de la note) et répond la note créée en JSON (201 octets). React relit ensuite la liste des notes (`GET /notes`, grâce à l'invalidation du cache), sans recharger les tags ni la page.

#### Problèmes détectés (front-end)

| # | Problème | Où | Principe concerné | Statut |
|---|---|---|---|---|
| F1 | **Front et back mêlés** : l'interface est produite par le serveur PHP, dans le même projet. On ne peut pas faire évoluer ou déployer l'un sans l'autre, et une application mobile ne peut rien réutiliser de cette interface | `resources/views`, `app/Livewire` | Couplage fort, séparation des responsabilités | ✅ Front React séparé, relié au back par l'API |
| F2 | **L'état de l'écran vit sur le serveur** : chaque clic fait un aller-retour réseau, renvoie tout l'état, relit en base ce qui est déjà affiché (2 requêtes inutiles) et rapporte tout le HTML du composant | `Notes.php` (propriétés publiques `$notes`, `$tags`) | Performance, dépendance au réseau | ✅ État dans le store du navigateur ; seules les données utiles circulent |
| F3 | **Logique métier encore dans les pages Volt**, en double avec l'API : par exemple, l'inscription existe à la fois dans `register.blade.php` (règles, `Hash::make`, `User::create`) et dans `RegisterRequest` + `AuthService::register()` | Pages `livewire/auth/*` et `livewire/settings/*` | Duplication, S de SOLID | ✅ Pages Volt supprimées : la logique n'existe plus que dans les services |
| F4 | **Communication cachée entre composants** : `TagForm` prévient `Notes` par un événement global `tagCreated`, et les deux lisent la même clé flash `message` | `TagForm::save()`, `Notes::$listeners` | Couplage implicite (problème n°14) | ✅ Plus d'événement : `addTag` rend le cache des tags périmé et la liste se met à jour |
| F5 | **Erreurs de validation invisibles** dans le formulaire de note | `notes.blade.php` (aucun `@error`) | Retour utilisateur (problème n°15) | ✅ Erreurs 422 affichées sous les champs |
| F6 | **Deux mécanismes d'authentification** pendant la transition : session, cookie et CSRF pour l'interface ; jeton JWT pour l'API | `login.blade.php`, `Logout.php` / `AuthService` | Cohérence de la sécurité | ✅ Un seul mécanisme : le JWT (cookie `HttpOnly` pour le web) |
| F7 | **Interface liée à des outils propres à Livewire** (Flux UI, Volt, objet `$flux` d'Alpine) : rien n'est réutilisable hors de Laravel | Balises `<flux:*>`, `x-model="$flux.appearance"` | Couplage à un framework | ✅ Flux UI et Volt supprimés : JSX + Tailwind |
| F8 | **Duplication et code mort dans les gabarits** : menu utilisateur écrit deux fois (bureau et mobile), 4 fichiers jamais utilisés, liens « Repository » et « Documentation » vers le starter kit | `layouts/app/sidebar.blade.php`, `header.blade.php`, `layouts/auth/card` et `split`, `placeholder-pattern` | Duplication, maintenabilité (problème n°7) | ✅ Gabarits supprimés |
| F9 | **Navigation décidée par le serveur**, avec des doublons : `/notes` et `/tags` affichent la même page que `/dashboard` | `routes/web.php` | Problème n°5 | ✅ Routeur côté client, une URL par page |
| F10 | **Aucun test des composants Notes et TagForm** : seules les pages du starter kit ont des tests | `tests/Feature` | Testabilité | ✅ 28 tests Vitest (pages, gabarits, store) |

---

## 3. Architecture cible

### 3.a Composants d'architecture

#### Composants de l'architecture cible : front React et back-end refactorisé

```mermaid
flowchart LR
    subgraph CLIENTS["Clients"]
        subgraph WEB["Front web React : Redux Toolkit + RTK Query, pattern Flux"]
            VUE["Vue<br>ui/pages, ui/layouts, ui/components"]
            STORE["Store Redux unique (store/)<br>middleware RTK Query (services/api.js) :<br>appels, cache, erreurs"]
        end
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

    VUE -- "① action<br>(addNote…)" --> STORE
    STORE -- "④ selectors<br>(useGetNotesQuery…)" --> VUE
    STORE -- "② HTTP + JSON<br>JWT en cookie HttpOnly" --> RA
    MOB -- "HTTP + JSON<br>Authorization: Bearer JWT" --> RA
    TOOLS -- "HTTP + JSON" --> RA
    RA --> MW --> RQ --> CT
    CT -- "dépend de" --> IF
    SV -. "implémente" .-> IF
    SV --> MO
    MO -- "PDO (driver SQLite)" --> DB
    CT --> RS
    RS -- "③ JSON { status, message, data }" --> CLIENTS
```

**Lecture du front web :** il suit le pattern **Flux** de Redux, toujours dans le même sens. La vue ne modifie jamais les données : elle envoie une action (①, par exemple `addNote`) au store ; le middleware de RTK Query appelle l'API (②), range la réponse (③) dans le cache du store, et la vue relit l'état par les selectors, c'est-à-dire les hooks générés par RTK Query (④). Le détail du flux est en section 3.c.

**Lecture :** tous les clients (le front React, une application mobile, Bruno ou la page Swagger) appellent la même API en HTTP avec du JSON, en présentant un jeton JWT : dans un cookie `HttpOnly` pour le front web, dans l'en-tête `Authorization: Bearer` pour les autres clients. La requête traverse les routes, les middlewares (vérification du jeton, limite de tentatives) et la validation, puis le contrôleur appelle un service **à travers son interface**. Le service applique la règle métier et passe par les modèles Eloquent pour lire ou écrire en base. La réponse est mise en forme par les API Resources, toujours au format `{ status, message, data }` ; les erreurs ont le même format. Le front et le back sont **complètement séparés** : ils ne communiquent que par l'API.

**Le MVC dans Renote : le modèle et le contrôleur dans le back, la vue dans les écrans :**

| Lettre | Dans une application classique | Dans l'API Renote |
|---|---|---|
| **M** – Modèle | Données et règles métier | **Services** (règles métier) + **modèles Eloquent** (accès aux données) |
| **V** – Vue | Page HTML | **Les écrans**, construits par le front React (`resources/js/ui/`). Le back ne fabrique plus aucun écran : il leur envoie les données en JSON, mises en forme par les API Resources au format `{ status, message, data }` |
| **C** – Contrôleur | Reçoit la requête, appelle le modèle, choisit la vue | **Contrôleurs API** : un cas d'usage par méthode, sans SQL ni règle métier |

#### Rôle de chaque couche

| Couche | Dossier | Responsabilité unique | Ce qu'elle ne fait **pas** |
|---|---|---|---|
| Routes | `routes/api.php` (et `routes/web.php`, qui ne fait que servir l'application React) | Associer verbe + URL à une méthode de contrôleur (toutes sous `/api/v1`), appliquer les middlewares | Aucune logique |
| Middleware | `auth:api` (vérification du jeton JWT), `throttle` | Refuser les requêtes non authentifiées (401) ou trop nombreuses (429) | Aucun accès aux notes |
| Form Requests | `app/Http/Requests` | Valider les données entrantes (422 sinon) : seuls les champs validés vont jusqu'au service | Aucune écriture en base |
| Contrôleurs | `app/Http/Controllers/Api` | Recevoir la requête validée, appeler le service, renvoyer la réponse et le code HTTP | Ni SQL ni règle métier |
| Interfaces | `app/Services/Contracts` | Définir ce que savent faire les services (le contrat) | Aucune implémentation |
| Services | `app/Services` | Règles métier : une note appartient à son auteur, tri, création, modification, suppression ; compte (inscription, profil, mot de passe, suppression) | Aucune connaissance de HTTP ni du JSON |
| Modèles | `app/Models` | Tables, relations, champs modifiables | Aucune règle métier |
| API Resources | `app/Http/Resources` | Choisir les champs exposés en JSON (jamais le mot de passe ni le `user_id` des autres) | Aucune requête |
| Format de réponse | Trait `ApiResponse` (succès) + `ApiExceptionRenderer` (erreurs), branché dans `bootstrap/app.php` | Envelopper toutes les réponses, erreurs comprises, dans `{ status, message, data }` | Aucune logique métier |

#### Arborescence du back-end

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Api/
│   │   │   ├── AuthController.php        # register, login (jeton), logout, utilisateur courant
│   │   │   ├── ProfileController.php     # modifier le profil, changer le mot de passe, supprimer le compte
│   │   │   ├── NoteController.php        # index, store, update, destroy
│   │   │   └── TagController.php         # index, store
│   │   ├── Concerns/
│   │   │   ├── ApiResponse.php           # success() / error() → { status, message, data }
│   │   │   └── TokenCookie.php           # pose / efface le JWT dans le cookie HttpOnly (front web)
│   ├── Requests/
│   │   ├── LoginRequest.php              # email, password
│   │   ├── RegisterRequest.php           # name, email unique, password confirmé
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
│   │   ├── AuthServiceInterface.php      # register, login, logout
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
└── web.php                               # sert l'application React (route attrape-tout)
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
    }
    class AuthServiceInterface {
        <<interface>>
        +register(array) string
        +login(email, password) string
        +logout() void
    }
    class AuthService {
        +register(array) string
        +login(email, password) string
        +logout() void
    }
    NoteController --> NoteServiceInterface : dépend de
    NoteService ..|> NoteServiceInterface : implémente
    AuthController --> AuthServiceInterface : dépend de
    AuthService ..|> AuthServiceInterface : implémente
```

- **Avant :** `Notes.php` appelait directement `Note::create(...)` et lisait l'utilisateur avec `Auth::id()`. Il dépendait du détail (la classe concrète, la session).
- **Après :** le contrôleur reçoit un `NoteServiceInterface` par son constructeur. `AppServiceProvider` indique à Laravel quelle classe fournir. Un test remplace d'ailleurs `NoteService` par un faux service sans toucher au contrôleur.
- `TagController` et `TagService` suivent le même schéma (`all()`, `create(array)`), ainsi que `ProfileController` et `ProfileService` (`update`, `updatePassword`, `delete`). `ProfileController` dépend aussi de `AuthServiceInterface` : supprimer le compte invalide d'abord le jeton (`logout`), puis supprime l'utilisateur.

#### Authentification par jeton JWT

Tous les clients s'authentifient de la même façon : **stateless**, sans session côté serveur.

| Étape | Ce qui se passe | Où |
|---|---|---|
| Connexion | `POST /api/v1/login` : le guard JWT vérifie l'email et le mot de passe, puis renvoie un jeton signé, dans le JSON (pour le mobile et les outils) et dans un cookie `HttpOnly` (pour le front web) | `AuthService::login()`, guard `api` (`config/auth.php`) |
| Contenu du jeton | Trois parties (en-tête, contenu, signature). Le contenu indique l'utilisateur (`sub`) et la date d'expiration (`exp`, 60 minutes). La signature est calculée avec `JWT_SECRET` (`.env`), impossible à falsifier sans ce secret | `config/jwt.php` (`ttl` = 60) |
| Appels suivants | Le mobile et les outils envoient `Authorization: Bearer <jeton>` ; le navigateur renvoie tout seul le cookie. Dans les deux cas, `auth:api` vérifie la signature et l'expiration | `routes/api.php` |
| Expiration | Après 60 minutes : 401, l'utilisateur se reconnecte | Test « a token expires after 60 minutes » |
| Déconnexion | `POST /api/v1/logout` ajoute le jeton à une **liste noire** : il est refusé ensuite, même avant son expiration. Pour le front web, le cookie est aussi effacé | `AuthService::logout()` |

**Front web : le jeton dans un cookie `HttpOnly`.** À la connexion et à l'inscription, le serveur pose le JWT dans un cookie `HttpOnly` et `SameSite=Strict`, `Secure` en production, que le navigateur renvoie tout seul à chaque requête :

| Protection | Comment |
|---|---|
| Vol du jeton par une faille XSS | `HttpOnly` : JavaScript ne peut pas lire le cookie. La réponse de connexion contient aussi le jeton, pour le mobile, mais le front ne le garde pas : `login` et `register` ne rangent que l'utilisateur dans le store (`transformResponse`) |
| Interception | `Secure` en production (`SESSION_SECURE_COOKIE=true`) : le cookie ne circule qu'en HTTPS. Il reste désactivé en local, où l'application tourne en HTTP |
| Faille CSRF (requête envoyée depuis un autre site avec le cookie) | `SameSite=Strict` : le cookie n'est jamais joint à une requête venue d'un autre site ; le front est servi depuis la même adresse que l'API |
| Mot de passe trop facile à deviner | Le back exige 8 caractères, une lettre et un chiffre (`Password::defaults()` réglé dans `AppServiceProvider`), pour l'inscription et le changement de mot de passe. Le front applique la même règle avant l'envoi (Zod) et affiche la robustesse estimée par zxcvbn-ts, à titre de conseil |
| Jeton volé malgré tout | Durée de 60 minutes, liste noire au logout, mot de passe redemandé pour les actions sensibles |

Le mobile garde l'en-tête Bearer : c'est le même jeton et le même guard, seul le transport change. Le cookie est posé et effacé par le trait `TokenCookie` (utilisé par `login`, `register`, `logout` et la suppression du compte) ; le paquet JWT lit déjà un cookie nommé `token`, sans configuration. 5 tests le vérifient (`TokenCookieApiTest`).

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
            PA["Accueil, Connexion,<br>Inscription"]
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

#### Cinématique des écrans

```mermaid
flowchart LR
    HOME["Accueil<br>/"]

    subgraph PUB["Pages d'accès (AuthLayout)"]
        LOGIN["Connexion<br>/login"]
        REG["Inscription<br>/register"]
    end

    subgraph PRIV["Pages protégées (AppLayout)"]
        NOTES["Mes notes<br>/dashboard"]
        SET["Réglages<br>profil, mot de passe, apparence<br>/settings/..."]
    end

    HOME --> LOGIN
    HOME --> REG
    HOME -- "si connecté" --> NOTES
    LOGIN <--> REG
    LOGIN == "connexion réussie" ==> NOTES
    REG == "compte créé" ==> NOTES
    NOTES <--> SET
    PRIV == "déconnexion, suppression<br>du compte ou 401" ==> LOGIN
```

**Lecture :** une flèche fine est un clic de l'utilisateur ; une flèche épaisse est une redirection automatique, décidée par l'état du store et non par la page elle-même. Deux gabarits gardent les écrans : `AuthLayout` renvoie un utilisateur déjà connecté vers « Mes notes », `AppLayout` renvoie un visiteur vers « Connexion ». Les deux s'appuient sur la même donnée : le résultat de `GET /api/v1/user` dans le cache. Une adresse inconnue mène à « Mes notes », donc à « Connexion » pour un visiteur.

**Ce que chaque action déclenche, côté back et côté front :**

| Écran | Action | Back : endpoint et effet | Front : store et navigation |
|---|---|---|---|
| Toutes | Ouvrir une page | `GET /user` : 200 si le cookie est valide, sinon 401 | Cache `getUser` ; les gabarits redirigent selon le résultat |
| Connexion | Se connecter | `POST /login` : jeton créé, cookie `HttpOnly` posé | Zod vérifie d'abord les champs (aucun appel si l'e-mail est invalide). `login` invalide `User`, `getUser` est relancé et `AuthLayout` redirige vers « Mes notes ». Erreur 422 sous le champ, 429 en message général |
| Inscription | Créer un compte | `POST /register` (201) : compte créé, cookie posé | Pendant la saisie : robustesse du mot de passe (zxcvbn-ts). À l'envoi : Zod vérifie les champs avec les règles du back, puis comme la connexion, l'utilisateur arrive directement sur « Mes notes » |
| Mes notes | Afficher | `GET /notes`, `GET /tags` | Caches `getNotes` et `getTags` |
| Mes notes | Ajouter, modifier ou supprimer une note | `POST /notes`, `PUT /notes/{id}`, `DELETE /notes/{id}` | L'étiquette `Note` est invalidée, `getNotes` est relancé et la liste se met à jour. Erreur 422 sous les champs. Le mode édition (`editingId`) reste un état local de la page |
| Mes notes | Créer un tag | `POST /tags` | L'étiquette `Tag` est invalidée : le nouveau tag apparaît aussitôt dans la liste déroulante du formulaire de note |
| Profil | Modifier le nom ou l'e-mail | `PUT /user` | L'étiquette `User` est invalidée : le nom se met à jour dans le menu |
| Profil | Supprimer le compte | `DELETE /user` (mot de passe demandé) : compte et notes supprimés, cookie effacé | En cas de succès, tout le cache est vidé (`resetApiState`) et `AppLayout` redirige vers « Connexion ». Avec un mauvais mot de passe, l'erreur s'affiche et l'utilisateur reste connecté |
| Mot de passe | Changer de mot de passe | `PUT /user/password` | Aucun cache touché ; message « Saved. » et formulaire vidé |
| Apparence | Choisir le thème | Aucun appel | `localStorage` et classe `dark` de la page (`theme.js`), hors du store |
| Menu | Se déconnecter | `POST /logout` : jeton mis en liste noire, cookie effacé | Cache vidé, redirection vers « Connexion » |
| Toutes les pages protégées | Jeton expiré ou révoqué | L'API répond 401 | `baseQuery` vide le cache, redirection vers « Connexion » |

Seuls trois comportements ne concernent que le front : la navigation entre les écrans, le choix du thème et l'état local d'un écran (note en cours de modification, confirmation avant suppression du compte). Tout le reste passe par l'API, où se trouvent les règles métier.

#### Organisation du code front

Le code React est rangé en trois dossiers, qui reprennent les trois catégories de la section 2.6 : l'affichage (`ui/`), l'état (`store/`) et les échanges avec l'API (`services/`).

```text
resources/js/
├── app.jsx                  # point d'entrée : branche le store (<Provider>) et le routeur
├── router.jsx               # une route par page, sous deux gabarits (accès et application)
├── store/
│   └── store.js             # store unique (configureStore) : le cache de RTK Query
├── services/
│   ├── api.js               # RTK Query (createApi) : adresse de l'API, 13 endpoints, cache, 401
│   ├── apiErrors.js         # lecture des erreurs { status, message, data } de l'API
│   ├── authSchemas.js       # règles Zod des formulaires d'accès (mêmes règles et messages que Laravel)
│   ├── passwordStrength.js  # hook de robustesse du mot de passe (zxcvbn-ts, chargé à la demande)
│   └── theme.js             # thème clair / sombre : localStorage et classe `dark` de la page
└── ui/
    ├── layouts/             # AuthLayout (visiteurs), AppLayout (connectés), SettingsLayout
    ├── pages/               # HomePage, LoginPage, RegisterPage, NotesPage,
    │                        # ProfilePage, PasswordPage, AppearancePage
    └── components/          # NoteForm, NoteList, NoteItem, TagSelect, TagForm, DeleteAccountForm,
        │                    # TextField, ErrorMessage, StatusMessage, SubmitButton, PageHeader,
        │                    # FormField, PasswordField, PasswordStrength (pages d'accès)
        └── ui/              # composants shadcn/ui copiés dans le projet : card, input, label, button
```

Les tests (`*.test.js(x)`) sont placés à côté du fichier qu'ils testent ; `testUtils.jsx` fournit un faux serveur d'API et le rendu avec un store neuf.

**Rôle de chaque dossier et couche du front (View, ViewModel, Model) :** Redux suit le pattern Flux et non MVVM ; la colonne « Couche » montre quelle partie du code joue chacun de ces rôles.

| Couche | Dossier | Rôle | Ce qu'il ne fait pas | Exemple |
|---|---|---|---|---|
| **View** | `ui/components/` | Afficher à partir des *props* et remonter les actions de l'utilisateur | Ne lit pas le store, n'appelle pas l'API | `NoteList` affiche les notes reçues ; `NoteForm` appelle `onSubmit` avec `{ text, tag_id }` |
| **ViewModel** | `ui/pages/` et `ui/layouts/` | Relier l'écran au store : lire l'état avec les hooks de RTK Query, déclencher les requêtes, traduire les erreurs. Les gabarits protègent aussi les pages : `AppLayout` renvoie vers la connexion si `getUser` échoue, `AuthLayout` renvoie vers l'application si l'utilisateur est connecté | Pas de `fetch`, pas de règle métier | `NotesPage` : `useGetNotesQuery()` fournit `notes`, `useAddNoteMutation()` l'action d'ajout, `fieldErrors()` les messages 422 |
| **Model** | `store/` et `services/`, puis l'API Laravel | `store.js` crée le store unique, qui contient le cache de RTK Query (utilisateur, notes, tags) ; `api.js` décrit chaque endpoint, garde les réponses en cache et réagit au 401 (effets centralisés) ; `theme.js` gère la préférence d'affichage. Les règles métier restent côté back | Pas d'affichage, pas de jeton à manipuler (il est dans le cookie) | Le cache de `getNotes` ; l'endpoint `addNote` ; `NoteService::create()` côté back |

Les URL des pages reprennent celles de l'application d'origine (`/login`, `/register`, `/dashboard`, `/settings/profile`, `/settings/password`, `/settings/appearance`), ce qui garde valides les liens existants.

#### Stack technique cible par composant

Une fois tous les composants décrits, back et front, voici la technologie qui réalise chacun d'eux. Les raisons de ces choix sont détaillées en section 5.

| Composant (premier schéma de la section 3.a) | Technologie | Remarque |
|---|---|---|
| Clients | Front React 19 avec Redux Toolkit + RTK Query (state management) et React Router, testé avec Vitest ; pages d'accès avec shadcn/ui, React Hook Form, Zod et zxcvbn-ts ; app mobile ; Bruno et Swagger UI pour tester | Exigés ou recommandés par les spécifications ; bibliothèques de formulaires demandées par le mentor |
| Routes | Routeur de Laravel 12 (PHP 8.4), `routes/api.php`, préfixe `/api/v1` | Framework existant conservé |
| Middlewares | **JWT** avec `php-open-source-saver/jwt-auth` (guard `api`, middleware `auth:api`) et limiteur de Laravel (`throttle:5,1`) | Un seul mécanisme d'authentification pour tous les clients |
| Form Requests | Validation de Laravel (`FormRequest`) | Validation séparée du contrôleur |
| Contrôleurs API | Contrôleurs Laravel | Un cas d'usage par méthode |
| Interfaces et services | Classes PHP 8.4, conteneur d'injection de Laravel (`AppServiceProvider`) | Inversion de dépendance sans bibliothèque en plus |
| Modèles | Eloquent | ORM déjà en place |
| Mise en forme JSON | API Resources (`JsonResource`), trait `ApiResponse`, `ApiExceptionRenderer` | Format `{ status, message, data }` exigé par les spécifications |
| Base de données | SQLite par PDO ; migrations Laravel (dont l'index unique sur `tags.name`) | Base existante, suffisante pour le projet |
| Documentation de l'API | L5-Swagger (OpenAPI 3, Swagger UI sur `/api/documentation`) | Description à part des contrôleurs |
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
| shadcn/ui (composants copiés dans `ui/components/ui/`), avec Radix UI (`react-label` 2.1, `react-slot` 1.5), `class-variance-authority` 0.7, `clsx` 2.1, `tailwind-merge` 3.7, `lucide-react` 1.84 | — | Composants d'interface des pages d'accès (carte, champ, libellé, bouton) et icônes |
| React Hook Form, `@hookform/resolvers` | 7.92, 7.0 | État et validation des formulaires d'accès |
| Zod | 4.6 | Règles de validation des formulaires d'accès, avec les messages de Laravel |
| zxcvbn-ts (`core`, `language-common`, `language-en`) | 4.3, 4.2, 4.1 | Estimation de la robustesse d'un mot de passe |
| Vitest, Testing Library, happy-dom | 3.2, 16.3, 21.0 | Tests du front |

### 3.b Spécifications API REST

Toutes les URL commencent par `/api/v1` (API versionnée). Les routes marquées 🔒 exigent d'être authentifié (`Authorization: Bearer <jeton JWT>`). Le front web, lui, envoie le même jeton dans un cookie `HttpOnly` (section 3.a, « Authentification par jeton JWT »).

#### Liste des endpoints

| Méthode | URL | Rôle | Corps attendu | Succès | Erreurs possibles | Utilisé par le front (page · hook RTK Query) |
|---|---|---|---|---|---|---|
| POST | `/api/v1/register` | Créer un compte (connecté directement) | `name`, `email`, `password`, `password_confirmation` | 201 + jeton et utilisateur (+ cookie `HttpOnly`) | 422 | `RegisterPage` · `useRegisterMutation` |
| POST | `/api/v1/login` | Obtenir un jeton d'accès | `email`, `password` | 200 + jeton et utilisateur (+ cookie `HttpOnly`) | 422, 429 | `LoginPage` · `useLoginMutation` |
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
| 422 Unprocessable Content | Données invalides, mot de passe actuel incorrect |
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

Une seule classe, `ApiExceptionRenderer`, transforme les erreurs des URL `api/*` en réponses au format commun : données invalides → 422, non authentifié → 401, introuvable → 404, verbe non prévu → 405, trop de tentatives → 429, toute autre erreur → 500 avec un message générique « Server error. », sans détail technique (le détail est écrit dans le journal de Laravel). Les pages web gardent leurs erreurs HTML. Le contrôleur et le service ne fabriquent jamais de réponse d'erreur : ils lèvent une exception, et un seul fichier (`ApiExceptionRenderer.php`) la traduit en réponse au format commun. Les autres erreurs suivent le même chemin : validation (422), authentification (401), trop de tentatives (429), erreur inattendue (500). Chaque cas est vérifié par un test Pest (`AuthApiTest`, `NoteApiTest`).

#### Documentation et tests de l'API

| Outil | Rôle |
|---|---|
| Page Swagger (`/api/documentation`) | Décrit les 13 endpoints et permet de les appeler (« Try it out »). La description est écrite dans `app/OpenApi/`, à part des contrôleurs |
| Tests automatisés de l'API (`tests/Feature/Api`) | 62 tests : succès et erreurs 401, 404, 422, 429 de chaque endpoint, réponses 405 (verbe refusé) et 500 (erreur inattendue, sans détail technique) au format commun, règle du mot de passe (une lettre et un chiffre au moins), expiration du jeton après 60 minutes, contrainte d'unicité des tags en base, format commun, absence de données sensibles, isolation entre utilisateurs, jeton révoqué après la suppression du compte, remplacement du service par un faux pour vérifier que le contrôleur ne dépend que de l'interface, et pose, lecture et effacement du cookie `HttpOnly` |
| Tests automatisés du front (Vitest) | 28 tests : chaque page appelle le bon endpoint avec le bon corps, affiche les erreurs 422, se met à jour après une modification ; déconnexion et 401 qui vident le cache ; formulaires d'accès vérifiés avant l'envoi et robustesse du mot de passe affichée |
| Test des routes web (`tests/Feature/FrontRoutesTest.php`) | 8 tests : toute URL du front sert React, le lien de l'e-mail ouvre la page React, l'API n'est pas capturée par le front et répond 401 même sans en-tête `Accept: application/json` |
| Collection Bruno (`docs/bruno/`) | 21 requêtes (29 assertions) prêtes à rejouer à la main, dont le parcours complet d'un compte (inscription → profil → mot de passe → suppression). Dernière exécution complète : 06/12/2026, sur une installation neuve, avant le retrait des 2 requêtes du mot de passe oublié (23 requêtes, 33 assertions réussies) |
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

**Ce que le pattern apporte au state management :** un design pattern est une solution connue à un problème qui revient. Ici, le problème est de savoir **qui a le droit de modifier l'état, et quand**. Flux y répond par une seule règle : l'état ne change que dans le store, et seulement à la suite d'une action.

| Sans règle (code d'origine) | Avec Flux (Renote) |
|---|---|
| Deux composants se préviennent par un événement caché (`tagCreated`) et lisent la même clé flash (problèmes n° 14 et F4) | Créer un tag est une action ; le store recharge les tags et chaque écran qui les lit se met à jour |
| Plusieurs copies de la même donnée peuvent se contredire | Une seule source : le store. Chaque écran lit la même copie |
| Pour comprendre un changement, il faut chercher qui a modifié quoi | Chaque changement est une action nommée, visible dans les Redux DevTools : on rejoue l'état étape par étape |
| Logique et affichage mêlés, difficiles à tester | La vue ne fait qu'afficher et envoyer des actions ; les effets sont dans `services/api.js`. Les composants se testent seuls, avec des *props* |

#### Trois règles vérifiées dans le code

| Règle | Comment elle est respectée | Où le vérifier |
|---|---|---|
| Les selectors alimentent l'interface, aucun composant ne lit l'intérieur du store | Les pages et les gabarits lisent l'état par les hooks générés par RTK Query (`useGetNotesQuery`, `useGetUserQuery`…), qui sont des selectors prêts à l'emploi. Aucun `useSelector`, aucun accès à `state.api` dans les composants | `ui/pages/NotesPage.jsx` ; une recherche de `useSelector` et de `state.api` dans `resources/js/ui` ne trouve rien |
| Les effets (appels, cache, erreurs) sont isolés hors des composants d'affichage | Tous les appels HTTP, l'invalidation du cache, la gestion du 401 et le vidage du cache sont dans `services/api.js` ; la lecture des erreurs 422 est dans `services/apiErrors.js` | `services/api.js` (`baseQuery`, `onQueryStarted`, étiquettes de cache) |
| Les composants d'affichage sont purs | Les composants de `ui/components/` ne reçoivent que des *props* et remontent les actions par des fonctions (`onSubmit`, `onDelete`) : aucun appel à l'API, aucune modification de l'état global. Seul un état visuel local est permis (afficher le mot de passe, confirmer la suppression) | `ui/components/NoteForm.jsx`, `NoteList.jsx` ; aucun import de `services/api` dans `ui/components/` |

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
| Jeton JWT | Cookie `HttpOnly`, géré par le navigateur | Illisible par JavaScript. La réponse de `login` et `register` le contient pour le mobile, mais `transformResponse` n'en garde que l'utilisateur : le jeton n'entre jamais dans le store |
| Notes, tags | Cache de RTK Query (store) | Copie des données du serveur : elles ne sont pas recopiées dans un slice, pour éviter deux versions de la même donnée |
| Chargement et erreurs d'un appel | RTK Query (`isLoading`, `error`) | Fournis pour chaque requête |
| Saisie en cours | Le formulaire lui-même : non contrôlé, lu avec `FormData` à l'envoi ; sur les pages d'accès, React Hook Form garde les valeurs et les erreurs, toujours dans la page | Inutile de la copier dans le store : elle ne sert qu'à l'écran qui l'affiche |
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
| `login`, `register`, `logout`, `getUser`, `updateProfile`, `updatePassword`, `deleteAccount` | Endpoints de compte | `getUser` fournit `User` ; `login` et `register` la rendent périmée en cas de succès ; `logout` vide tout le cache |

#### Connexion et jeton

Le store ne contient jamais le jeton (il reste dans le cookie, voir « Où vit chaque donnée ») : il ne garde que le résultat de `getUser` (`GET /user`), qui dit si l'utilisateur est connecté.

- **Au démarrage ou après un rechargement de la page** : `getUser` est appelé ; 200, l'utilisateur est rangé dans le cache ; 401, la page de connexion s'affiche.
- **Après une connexion ou une inscription** : l'étiquette `User` devient périmée, `getUser` est relancé et `AuthLayout` ouvre l'application.
- **Après une déconnexion, une suppression du compte ou un 401** (jeton absent, expiré ou révoqué) : `services/api.js` vide tout le cache (`resetApiState`), aucune donnée de l'utilisateur ne reste en mémoire ; `getUser` échoue et `AppLayout` renvoie vers `/login`.

Le fonctionnement du jeton côté serveur est décrit en section 3.a (« Authentification par jeton JWT »), le choix du cookie et les solutions écartées en section 5.

### 3.d Liaison entre le front-end et le back-end

Le front React et le back Laravel ne partagent aucun code : ils communiquent uniquement par les 13 endpoints de l'API (section 3.b). Cette partie relie les deux parties de la documentation : le chemin d'une requête à travers les couches des deux côtés.

#### Une requête à travers toutes les couches

Exemple : « Ajouter une note ». La requête part d'un composant React, traverse le store, l'API Laravel et ses couches, atteint la base, puis la réponse JSON revient jusqu'à l'écran.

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

Le tableau reprend chaque étape avec sa couche (View, ViewModel, Model côté front) et son fichier :

| # | Côté | Couche | Fichier | Ce qui se passe |
|---|---|---|---|---|
| 1 | Front | View | `ui/components/NoteForm.jsx` | Lit le formulaire à l'envoi et appelle `onSubmit({ text, tag_id })`, reçu en *props* |
| 2 | Front | ViewModel | `ui/pages/NotesPage.jsx` | `onSubmit` est la fonction `addNote` fournie par `useAddNoteMutation()` |
| 3 | Front | Model | `services/api.js` (RTK Query) | Envoie `POST /api/v1/notes` avec le corps en JSON ; le navigateur joint le cookie `HttpOnly` qui contient le JWT |
| 4 | Back | Routes, middleware | `routes/api.php`, `auth:api` | Retrouve l'utilisateur à partir du jeton, sinon 401 |
| 5 | Back | Form Request | `app/Http/Requests/NoteRequest.php` | `text` obligatoire, `tag_id` doit exister dans la table `tags`, sinon 422 |
| 6 | Back | Contrôleur | `NoteController::store()` | Appelle `create()` de `NoteServiceInterface` avec l'utilisateur et les données validées |
| 7 | Back | Service, modèle | `NoteService`, `Note` | Crée la note pour cet utilisateur : `INSERT INTO notes` dans SQLite |
| 8 | Back | Resource, format | `NoteResource`, `ApiResponse` | Répond `201 { status, message, data: note }`, avec son tag et sans `user_id` |
| 9 | Front | Model | `services/api.js` | Garde `data`, puis rend l'étiquette de cache `Note` périmée : `GET /api/v1/notes` est relancé (étapes 4 à 8) |
| 10 | Front | ViewModel → View | `NotesPage` → `NoteList` | `useGetNotesQuery()` renvoie la nouvelle liste, `NoteList` l'affiche et `NoteForm` vide le formulaire |

---

## 4. Analyse de l'écart

### 4.1 Back-end

Ce plan a été appliqué lors de la refonte du back-end. Ordre réel : corrections préalables (seeder, import mort), format de réponse commun, authentification JWT, services et interfaces, contrôleurs des notes puis des tags, branchement de Livewire sur les services, tests, documentation. Les endpoints de compte ont été ajoutés ensuite, par choix, pour que React puisse remplacer les pages de compte : inscription, profil, mot de passe et suppression du compte. Le mot de passe oublié, ajouté au même moment, a été retiré à la fin du projet (choix de périmètre, section 1.1).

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
| Gestion du compte dans l'API | `POST /register`, `PUT /user`, `PUT /user/password`, `DELETE /user` ; `ProfileController`, `ProfileService` + interface, `AuthService` complété, 4 Form Requests | Choix : garder l'inscription et les réglages du compte, utiles au quotidien, qui auraient disparu avec les pages Livewire | ✅ Fait |
| Collection Bruno | `docs/bruno/` (21 requêtes, environnement `local`) | Tester chaque endpoint à la main | ✅ Fait, exécutée le 06/12 (23 requêtes, 33 assertions réussies) ; 2 requêtes retirées ensuite avec le mot de passe oublié |
| Documentation Swagger | `app/OpenApi/`, paquet L5-Swagger, page `/api/documentation` | Décrire l'API et l'appeler depuis le navigateur | ✅ Fait |
| Versionnement de l'API | `Route::prefix('v1')` dans `routes/api.php` | Faire évoluer l'API (une future `/v2`) sans casser les applications mobiles déjà installées | ✅ Fait |
| Index unique sur `tags.name` | Migration `add_unique_name_to_tags_table`, `TagFactory` (noms uniques) | Garantir l'absence de doublons en base, même en cas de requêtes simultanées | ✅ Fait |
| Ordre des migrations | `2025_07_16_195500_create_tags_table.php` (renommée pour passer avant `create_notes_table`) | La table `tags` existe avant que `notes` y fasse référence : la base se crée aussi sur MySQL ou PostgreSQL | ✅ Fait |
| Tests Feature de l'API | `tests/Feature/Api/*` | Succès et erreurs de chaque endpoint | ✅ Fait (dont un test avec un faux service) |

#### À modifier

| Composant | Modification | Statut |
|---|---|---|
| `app/Models/User.php` | Implémenter `JWTSubject` (identité contenue dans le jeton) et ajouter la relation `notes()` | ✅ Fait |
| `app/Livewire/Notes.php`, `TagForm.php` | Remplacer les appels directs à Eloquent par les services injectés et réutiliser les règles des Form Requests : l'interface actuelle continue de marcher, sans logique ni validation dupliquées | ✅ Fait (puis supprimés avec la migration vers React) |
| `routes/web.php` | Retirer l'import de `NoteController`, qui ne pointe sur aucune classe existante | ✅ Fait |
| `database/seeders/DatabaseSeeder.php` | Ajouter les `use` de `Tag` et `Note` pour que le seed fonctionne | ✅ Fait |
| `bootstrap/app.php` | Déclarer `routes/api.php` et le rendu JSON des erreurs | ✅ Fait |
| `app/Providers/AppServiceProvider.php` | `Password::defaults()` : 8 caractères, au moins une lettre et un chiffre, pour l'inscription et le changement de mot de passe (ajouté avec les formulaires d'accès du front) | ✅ Fait |

#### À supprimer

| Composant | Statut |
|---|---|
| Import inutilisé de `NoteController` dans `routes/web.php` | ✅ Fait |
| Composants Livewire, pages Volt, gabarits Blade et routes de pages | ✅ Fait avec la migration vers React : liste détaillée en section 4.2 |

### 4.2 Front-end

Écart entre le front de base (section 2.6 : interface produite par le serveur, mêlée au back-end) et le front React (section 3.a : il ne parle au back-end que par l'API). La migration s'est faite **par étapes** : le front React a d'abord été construit et vérifié sur une adresse temporaire (`/app`), page par page, pendant que l'interface Livewire restait en service ; une fois toutes les pages prêtes, React a pris les adresses d'origine et Livewire a été supprimé. Le back-end n'a presque pas changé : l'API couvrait déjà toutes les fonctionnalités retenues.

#### Plan d'implémentation

Le front a été construit en six étapes, chacune vérifiée par ses tests avant de passer à la suivante. Le store grandit avec les écrans : chaque étape ajoute à `services/api.js` les endpoints et les étiquettes dont ses pages ont besoin.

| Étape | Écrans et composants | State management : ce qui est ajouté au store | Impact sur le back-end | Vérification |
|---|---|---|---|---|
| 1. Socle et connexion | Vite avec le plugin React, coquille Blade sur `/app/*`, `app.jsx` et `<Provider>`, routeur, `AuthLayout`, `AppLayout`, `LoginPage` | Store unique (`store.js`) ; `api.js` avec `baseQuery` (adresse de l'API, en-tête JSON, 401 qui vide le cache) ; `getUser` (étiquette `User`), `login`, `logout` | Trait `TokenCookie` : le jeton est posé dans un cookie `HttpOnly` à la connexion et effacé à la déconnexion | Tests Pest du cookie ; tests Vitest de la connexion, de la déconnexion et du 401 ; dans le navigateur, cookie illisible par JavaScript |
| 2. Notes et tags | `NotesPage`, `NoteForm` (création et modification), `NoteList`, `NoteItem`, `TagSelect`, `TagForm` | `getNotes`, `addNote`, `updateNote`, `deleteNote` (étiquette `Note`) ; `getTags`, `addTag` (étiquette `Tag`) ; invalidation seulement en cas de succès | Aucun : l'API était prête | Tests Vitest : liste, ajout, erreurs 422, modification, suppression, nouveau tag disponible aussitôt |
| 3. Pages d'accès | `RegisterPage`, `HomePage` | `register` (invalide `User`) | Aucun | Tests Vitest : inscription, e-mail déjà pris |
| 4. Réglages | `SettingsLayout`, `ProfilePage`, `PasswordPage`, `DeleteAccountForm`, `AppearancePage` ; composants communs `SubmitButton`, `StatusMessage`, `PageHeader` | `updateProfile` (invalide `User`), `updatePassword`, `deleteAccount` (vide le cache en cas de succès) ; le thème reste hors du store (`theme.js`) | Cookie effacé à la suppression du compte | Tests Vitest : profil, mauvais mot de passe, suppression du compte, thème |
| 5. Bascule et nettoyage | Les pages React prennent les adresses d'origine (`/login`, `/dashboard`…) ; Livewire, Volt, Flux UI et les vues Blade sont supprimés | Rien de nouveau : le store est complet | `routes/web.php` sert la coquille pour toute adresse hors `/api`, `/docs` et `/up` | `FrontRoutesTest` ; parcours complet dans le navigateur sur les vraies adresses |
| 6. Formulaires d'accès (retours du mentor) | `AuthLayout` dans une carte shadcn/ui ; `FormField`, `PasswordField` (bouton pour afficher le mot de passe), `PasswordStrength` ; les 4 pages d'accès passent à React Hook Form | Rien de nouveau dans le store : l'état d'un formulaire (valeurs, erreurs de saisie) reste dans sa page. Les règles Zod (`services/authSchemas.js`) et la robustesse (`services/passwordStrength.js`) vivent hors des composants | `Password::defaults()` exige une lettre et un chiffre (`AppServiceProvider`) : front et back appliquent la même règle | Tests Pest de la règle ; tests Vitest de la validation avant l'envoi et de la robustesse ; parcours dans le navigateur, en mode clair et sombre |

**Pourquoi cet ordre :** la connexion d'abord, car toutes les autres pages en dépendent ; les notes ensuite, car c'est le cœur de l'application et l'écran qui utilise le plus le store ; les pages de compte et les réglages après ; la bascule en dernier, pour que l'application reste utilisable avec Livewire tant que React n'était pas complet. L'étape 6 a été ajoutée après la relecture du mentor.

#### À ajouter

| Composant React | Rôle | Remplace | Statut |
|---|---|---|---|
| `resources/js/app.jsx`, vue Blade unique `app.blade.php` | Point d'entrée et coquille HTML (`<div id="app">`) | `app.js` (vide), toutes les vues de page | ✅ Fait |
| `router.jsx` (React Router) | Une URL par page | `routes/web.php`, `routes/auth.php`, middlewares `auth` et `guest` | ✅ Fait |
| `AuthLayout`, `AppLayout`, `SettingsLayout` | Gabarits ; renvoient vers la connexion ou vers l'application selon l'utilisateur | `layouts/auth/simple`, `layouts/app/sidebar`, `settings/layout` | ✅ Fait |
| `HomePage`, `LoginPage`, `RegisterPage` | Pages d'accès | `welcome.blade.php`, pages Volt `livewire/auth/*` | ✅ Fait |
| `NotesPage`, `NoteForm`, `NoteList`, `NoteItem`, `TagSelect`, `TagForm` | Notes (création, liste, **modification**, suppression) et tags | `Notes.php`, `TagForm.php` et leurs vues, `dashboard.blade.php` | ✅ Fait |
| `ProfilePage`, `PasswordPage`, `DeleteAccountForm`, `AppearancePage` | Réglages du compte et thème | Pages Volt `livewire/settings/*` | ✅ Fait |
| `TextField`, `ErrorMessage`, `StatusMessage`, `SubmitButton`, `PageHeader` | Éléments réutilisés par tous les formulaires | Composants Flux, `@error`, `session('message')`, `action-message` | ✅ Fait |
| `services/api.js`, `services/apiErrors.js`, `store/store.js` | Appels à l'API, cache, lecture des erreurs, store unique | Appels directs aux services depuis Livewire, propriétés publiques, événement `tagCreated` | ✅ Fait |
| `services/theme.js` | Préférence clair / sombre | Objet `$flux.appearance` d'Alpine | ✅ Fait |
| Composants shadcn/ui (`ui/components/ui/` : `card`, `input`, `label`, `button`), `FormField`, `PasswordField`, `PasswordStrength` | Pages d'accès dans une carte, champs avec erreur, affichage du mot de passe, barre de robustesse | Composants Flux UI (`flux:input viewable`, carte de connexion) | ✅ Fait |
| `services/authSchemas.js` (Zod), `services/passwordStrength.js` (zxcvbn-ts) | Validation des formulaires d'accès avant l'envoi ; robustesse du mot de passe, chargée seulement sur l'inscription | Attributs `#[Validate]` des composants Volt (la règle reste aussi dans les Form Requests du back) | ✅ Fait |
| Trait `TokenCookie` + `TokenCookieApiTest`, `FrontRoutesTest`, tests Vitest | Jeton du front web dans un cookie `HttpOnly` ; tests | Session de l'interface Livewire | ✅ Fait |

#### À modifier

| Fichier | Modification | Statut |
|---|---|---|
| `routes/web.php` | Une route qui sert React pour toutes les URL, sauf `api/`, `docs` (Swagger) et `up` | ✅ Fait |
| `AuthController` (`login`, `register`, `logout`), `ProfileController` (`destroy`) | Pose et effacement du cookie `HttpOnly` ; le JSON garde `token` pour le mobile | ✅ Fait |
| `vite.config.js`, `package.json` | Plugin React, entrée `app.jsx`, configuration de Vitest ; React, Redux Toolkit, React Router et outils de test ajoutés ; `axios` retiré (jamais utilisé : RTK Query appelle l'API avec `fetch`) et `autoprefixer` retiré (Tailwind 4 ajoute lui-même les préfixes, sans PostCSS) | ✅ Fait |
| `resources/css/app.css` | Flux retiré, classe `.field` commune, Tailwind conservé | ✅ Fait |
| `resources/css/app.css` (2) | Couleurs du thème shadcn/ui (variables CSS, mode clair et sombre) ; couleur de bordure par défaut prise dans ce thème | ✅ Fait |
| `LoginPage`, `RegisterPage`, `AuthLayout` | React Hook Form et Zod à la place de `FormData` ; les erreurs 422 du back sont placées sous les champs (`setError`) ; carte shadcn/ui | ✅ Fait |
| `package.json` (2) | `react-hook-form`, `zod`, `@hookform/resolvers`, `@zxcvbn-ts/*`, composants shadcn/ui (`@radix-ui/react-label`, `@radix-ui/react-slot`, `class-variance-authority`, `clsx`, `tailwind-merge`, `lucide-react`) | ✅ Fait |
| `.env.example` | `VITE_API_URL=/api/v1` : adresse de l'API lue dans la configuration, pas écrite en dur | ✅ Fait |
| `app/Models/User.php`, `bootstrap/providers.php` | `initials()` et `VoltServiceProvider` retirés (ne servaient qu'à Livewire) | ✅ Fait |
| `bootstrap/app.php` | `redirectGuestsTo('/login')` : Laravel ne cherche plus la route nommée `login` de Livewire, supprimée ; une requête à l'API sans jeton répond 401 et non 500 | ✅ Fait |

#### À supprimer

| Fichiers | Remplacés par | Statut |
|---|---|---|
| `app/Livewire/*` (dont `Actions/Logout.php`), `resources/views/livewire/*` | Pages et composants React, `POST /api/v1/logout` | ✅ Fait |
| `resources/views/components/*`, `partials/*`, `flux/*`, `dashboard.blade.php`, `welcome.blade.php` | Gabarits et composants React | ✅ Fait |
| `routes/auth.php`, `VerifyEmailController`, pages `verify-email` et `confirm-password` | Rien : inactives dans l'application fournie (section 1.1) | ✅ Fait |
| Pages Volt `forgot-password` et `reset-password`, puis leurs endpoints dans l'API et leurs pages React | Rien : choix de périmètre (section 1.1) | ✅ Fait |
| Paquets `livewire/volt`, `livewire/flux` et `livewire/livewire` | — | ✅ Fait |
| Tests des pages Livewire (`tests/Feature/Auth/*`, `Settings/*`, `DashboardTest`) | Tests de l'API (Pest) et du front (Vitest) | ✅ Fait |

---

## 5. Justification de l'approche architecturale

**En quelques mots :**

- **SOLID et séparation des responsabilités** : le back-end reste sur Laravel, découpé en routes, contrôleurs, services derrière des interfaces et modèles ; chaque classe a un seul rôle et dépend d'abstractions. Côté front, l'affichage (`ui/`), l'état (`store/`) et les échanges avec l'API (`services/`) sont séparés.
- **State management** : Redux Toolkit et RTK Query (pattern Flux) gardent les données du serveur dans un store unique et centralisent les appels, le cache et les erreurs.
- **Modularité** : un contrôleur, un service et une interface par sujet (accès, profil, notes, tags) ; un composant React par élément d'interface. On ajoute une fonctionnalité sans toucher aux autres.
- **Sécurité** : les règles restent sur le serveur (validation, notes visibles par leur seul auteur, limite de connexion) ; le jeton JWT voyage dans un cookie `HttpOnly`, illisible par JavaScript.

Les tableaux ci-dessous détaillent chaque décision.

### 5.1 Back-end

| Décision | Justification |
|---|---|
| Rester sur Laravel | Le code existant, l'authentification et l'ORM sont déjà en place, et la spécification demande PHP ≥ 8.4 |
| Services derrière des interfaces | Les contrôleurs restent fins (S de SOLID) et dépendent d'abstractions (D) ; un test remplace un service par un faux sans toucher au contrôleur (L) |
| Pas de couche Repository | Eloquent joue déjà ce rôle ; une couche de plus pour trois tables serait de la sur-ingénierie |
| Form Requests et API Resources | La validation sort du contrôleur (422 sinon) ; les Resources choisissent les champs exposés, sans fuite de données sensibles |
| Format commun et gestionnaire d'exceptions | Toutes les réponses, erreurs comprises, suivent `{ status, message, data }` ; un seul fichier, `ApiExceptionRenderer`, transforme les exceptions en réponses |
| JWT de 60 minutes | Un seul mécanisme, sans session côté serveur, pour le web, le mobile et les services externes. Jeton signé, mis en liste noire au logout ; cookie `HttpOnly` pour le web, en-tête Bearer pour les autres. Écartés : Sanctum (deux modes à gérer), Passport (OAuth2, trop lourd) |
| 404 au lieu de 403 sur la note d'un autre utilisateur | On ne révèle pas qu'une note existe |
| Limite de 5 tentatives sur `POST /api/v1/login` | L'application d'origine limitait déjà la connexion à 5 essais ; sans limite, l'API rouvrirait la porte aux essais de mot de passe en série |
| API versionnée `/api/v1` | Une application mobile installée n'est pas mise à jour tout de suite : une `/v2` pourra coexister sans la casser |
| Endpoints de compte (inscription, profil, mot de passe, suppression) | Choix : ce sont les réglages qu'un utilisateur emploie vraiment ; ils passent par l'API pour que React remplace les pages Livewire |
| Mot de passe oublié non repris | Choix de périmètre : il faut un vrai envoi d'e-mails, que l'application d'origine n'avait pas (`MAIL_MAILER=log`). Évolution possible : un serveur d'e-mails et deux endpoints |
| Mot de passe redemandé pour le changer ou supprimer le compte | Un jeton volé ne suffit pas pour prendre le contrôle du compte ou le supprimer |

### 5.2 Principes SOLID appliqués

| Principe | Application dans Renote | Où le voir |
|---|---|---|
| **S** – Responsabilité unique : une classe n'a qu'une raison de changer | L'ancien `Notes.php` validait, interrogeait la base, gérait les messages et choisissait la vue (problème n°1). Ces rôles sont maintenant séparés : `NoteRequest` valide, `NoteController` traite la requête HTTP, `NoteService` applique la règle métier, `NoteResource` choisit les champs du JSON. Côté front, `ui/components/` affiche et `services/api.js` échange avec l'API | `app/Http/Requests/NoteRequest.php`, `app/Http/Controllers/Api/NoteController.php`, `app/Services/NoteService.php`, `app/Http/Resources/NoteResource.php` |
| **O** – Ouvert / fermé : on étend le code sans modifier l'existant | Les endpoints de compte ont été ajoutés dans de nouveaux fichiers (`ProfileController`, `ProfileService` et son interface), sans toucher aux notes ni aux tags. Changer l'implémentation d'un service ne demande qu'une ligne dans `AppServiceProvider`, sans modifier le contrôleur. Limite : `AuthServiceInterface` a dû être complétée pour l'inscription | `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/Api/ProfileController.php` |
| **L** – Substitution de Liskov : une implémentation peut en remplacer une autre sans rien casser | Toute implémentation de `NoteServiceInterface` respecte le même contrat : mêmes types, et la même exception (`ModelNotFoundException`) quand la note n'appartient pas à l'utilisateur. Un test remplace `NoteService` par un faux service : le contrôleur répond à l'identique (200, 201, 404) | `tests/Feature/Api/NoteServiceSubstitutionTest.php` |
| **I** – Ségrégation des interfaces : plusieurs petites interfaces plutôt qu'une seule très large | Quatre interfaces, une par sujet : notes (4 méthodes), tags (2), profil (3), accès au compte (3). Chaque contrôleur ne dépend que de ce qu'il utilise : `TagController` ne connaît que `TagServiceInterface` | `app/Services/Contracts/` |
| **D** – Inversion des dépendances : dépendre d'abstractions, pas de classes concrètes | Les contrôleurs reçoivent une interface de service par leur constructeur. `AuthService` reçoit le guard JWT et le répartiteur d'événements au lieu d'appeler les façades : plus aucun appel statique `Note::`, `Tag::` ou `Auth::` dans les contrôleurs et les services. Côté front, les pages dépendent des hooks de `services/api.js`, jamais de `fetch` ni de l'adresse de l'API | `app/Http/Controllers/Api/*`, `app/Services/AuthService.php`, `resources/js/services/api.js` |

### 5.3 Front-end

| Décision | Justification |
|---|---|
| Remplacer l'interface Livewire par React | Le front ne dépend plus que de l'API, comme l'application mobile : un seul back-end pour tous les clients (problème F1). L'état de l'écran vit dans le navigateur, et seules les données utiles circulent (problème F2) |
| React dans `resources/js` de l'application Laravel | Le Vite existant est réutilisé, et le front est servi depuis la même adresse que l'API : pas de CORS, cookie `SameSite=Strict` possible. Le front reste client-driven : il ne passe que par l'API. Écarté : un projet `frontend/` séparé, sans bénéfice pour ce besoin |
| Construction sur `/app`, puis bascule | Livewire (session) et React (cookie JWT) ne partagent pas la connexion : React a été construit page par page sur une adresse temporaire, pendant que l'application d'origine restait utilisable, puis il a repris les adresses d'origine |
| Toute la logique métier reste dans le back-end | Les règles sont derrière l'API : elles servent le web et le mobile, et le navigateur ne peut pas les contourner |
| Un composant React par élément d'interface identifié | Chaque vue Blade a eu un remplaçant nommé (section 4.2) : on savait à tout moment ce qui restait à migrer |
| Tailwind conservé | Le style n'est pas l'objet de la refonte : les classes existantes ont été reprises dans le JSX |
| shadcn/ui, React Hook Form et Zod pour les pages d'accès | Composants écrits en Tailwind et copiés dans le projet ; validation pendant la saisie, avec les règles et les messages du back. La validation du back reste la vraie protection |
| zxcvbn-ts | Robustesse du mot de passe affichée à titre de conseil, chargée seulement sur l'inscription |
| JWT dans un cookie `HttpOnly`, `SameSite=Strict` (et `Secure` en production) | JavaScript ne peut pas lire le jeton (protection contre le vol par XSS), et `SameSite` bloque le CSRF. Écartés : le jeton dans le store ou dans `sessionStorage`, et un refresh token |
| Vitest + Testing Library | Outils standard avec Vite ; les tests passent par l'écran comme un utilisateur et vérifient la requête envoyée à l'API |

### 5.4 State management

| Décision | Justification |
|---|---|
| **Redux Toolkit + RTK Query** | Solution standard et documentée, recommandée par l'énoncé. Un store unique pour toute l'application, et RTK Query fournit les appels à l'API, le cache et le rechargement après une modification : rien à écrire à la main. Alternatives écartées : **Zustand**, plus léger, mais sans gestion des appels ni du cache (il faudrait les coder ou ajouter une autre bibliothèque) ; **MobX** (pattern MVVM), dont l'état modifiable directement est plus difficile à suivre ; le **Context** de React seul, qui n'offre ni cache ni outils de suivi |
| **Pattern Flux** (flux à sens unique) | Pour Renote : un seul chemin pour modifier les données, ce qui remplace l'événement caché `tagCreated` (problème F4) ; un seul store, donc pas de copies qui se contredisent ; chaque action est visible dans les Redux DevTools, utile pour déboguer |
| Store unique, utilisateur, notes et tags dans le cache de RTK Query (pas d'`authSlice`) | Les données du serveur ne sont gardées qu'à un endroit et lues par les hooks de RTK Query : pas de duplication d'état entre composants et store |
| Composants d'affichage sans appel à l'API | Les appels et le cache sont centralisés dans `services/api.js` ; les composants de `ui/components/` ne reçoivent que des *props*, ce qui les rend simples à tester |
| Dossiers `ui/`, `store/`, `services/` | Organisation proposée par l'énoncé, qui reprend la séparation affichage / état / échanges avec l'API de la section 2.6 ; deux fonctionnalités principales (notes et compte) ne justifient pas un découpage par feature |
| React Router | Routeur standard de React : de vraies URL et des routes protégées |
