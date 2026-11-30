# OpenClassrooms – Projet 3 : Transformez l'architecture d'une application existante

Ce dépôt contient Renote, une application de prise de notes, et ses livrables d'architecture. L'application d'origine était un monolithe Laravel + Livewire **server-driven**. Elle est devenue **client-driven** :

- un back-end **MVC** qui respecte les principes **SOLID**, et qui expose une **API REST** protégée par JWT, au format `{ status, message, data }` ;
- un front **React** (Redux Toolkit + RTK Query) qui ne passe que par cette API ;
- l'interface Livewire d'origine a été supprimée.

| Livrable | Emplacement |
|---|---|
| Code de l'application, installation et lancement | [`Transformez-l-architecture-d-une-application-existante/`](Transformez-l-architecture-d-une-application-existante/) (voir son [README](Transformez-l-architecture-d-une-application-existante/README.md)) |
| Documentation d'architecture (Markdown, schémas Mermaid) | [`docs/architecture.md`](Transformez-l-architecture-d-une-application-existante/docs/architecture.md) |
| Documentation d'architecture dans le modèle OpenClassrooms | [`docs/architecture.odt`](Transformez-l-architecture-d-une-application-existante/docs/architecture.odt) |
| Collection Bruno (tests manuels de l'API) | [`docs/bruno/`](Transformez-l-architecture-d-une-application-existante/docs/bruno/) |
| Documentation Swagger de l'API | Page `/api/documentation`, une fois l'application lancée |

---

## Rappel des principes de conception : SOLID & STUPID

Ce projet met en pratique la transition d'un code legacy sujet aux anti-patterns **STUPID** vers une architecture propre conforme aux principes **SOLID**.

### 🟢 Les 5 principes SOLID (bonnes pratiques à respecter)

| Lettre | Principe | Définition simple | Application dans ce projet |
|---|---|---|---|
| **S** | **Single Responsibility** *(Responsabilité unique)* | Une classe ne doit avoir qu'une seule raison de changer. | Découpage net : `NoteController` (gère la requête HTTP), `NoteRequest` (valide), `NoteService` (traite la logique), `NoteResource` (formate le JSON). L'ancien `Notes.php` faisait tout en même temps. |
| **O** | **Open / Closed** *(Ouvert / Fermé)* | Ouvert à l'extension, fermé à la modification. | On change d'implémentation sans toucher au contrôleur : une ligne dans `AppServiceProvider` (ou `bind()` dans un test) branche un autre `NoteService`. Les endpoints de compte ont été ajoutés en **nouveaux fichiers** (`ProfileController`, `ProfileService`) sans modifier les notes ni les tags. Limite : `AuthServiceInterface` a dû être agrandie pour l'inscription et le reset. |
| **L** | **Liskov Substitution** *(Substitution de Liskov)* | Une sous-classe ou implémentation doit pouvoir remplacer sa classe parente sans casser le système. | Toute implémentation de `NoteServiceInterface` doit respecter son contrat : mêmes types, et mêmes exceptions (`ModelNotFoundException` quand la note n'appartient pas à l'utilisateur). Démonstration : `tests/Feature/Api/NoteServiceSubstitutionTest.php` remplace `NoteService` par un `FakeNoteService` ; le contrôleur répond à l'identique (200, 201, 404). |
| **I** | **Interface Segregation** *(Ségrégation des interfaces)* | Préférer plusieurs interfaces petites et ciblées plutôt qu'une grosse interface "fourre-tout". | Quatre petites interfaces par sujet dans `app/Services/Contracts/` : notes (4 méthodes), tags (2), profil (3), accès (5). Chaque contrôleur ne dépend que de ce qu'il utilise : `TagController` ne voit que `TagServiceInterface`. |
| **D** | **Dependency Inversion** *(Inversion des dépendances)* | Dépendre d'abstractions (interfaces), jamais d'implémentations concrètes. | Les contrôleurs reçoivent leurs interfaces de services par le constructeur. Côté front, les pages dépendent des hooks de `services/api.js`, jamais de `fetch` ni de l'adresse de l'API. `AuthService` reçoit des interfaces du framework (guard JWT, *password broker*, répartiteur d'événements) au lieu des façades. Plus aucun appel statique `Note::`, `Tag::`, `Auth::` ou `Password::` dans les services et contrôleurs. |

---

### 🔴 Les anti-patterns STUPID (mauvaises pratiques à éliminer)

| Lettre | Anti-pattern | Problème généré | Cas rencontré dans l'existant |
|---|---|---|---|
| **S** | **Singleton** | Dépendance globale cachée, état partagé, rend les tests unitaires très difficiles. | Appels statiques directs à outrance (`Auth::id()`, `Note::latest()`, `Tag::all()`) sans injection de dépendances. |
| **T** | **Tight Coupling** *(Couplage fort)* | Les briques sont trop soudées : modifier un composant casse des éléments imprévus ailleurs. | `Notes.php` interroge directement la base de données, manipule la vue et écoute des événements d'autres composants. |
| **U** | **Untestability** *(Intestabilité)* | Code impossible à tester isolément sans démarrer toute l'infrastructure (base, session, vue). | Aucun test unitaire possible sur la logique des notes car celle-ci était enfermée dans un composant Livewire. |
| **P** | **Premature Optimization** *(Optimisation prématurée)* | Complexifier le code inutilement pour un gain hypothétique avant d'avoir mesuré un réel besoin. | *Règle :* garder le code simple, lisible et expressif (KISS) avant de chercher à sur-optimiser. |
| **I** | **Indescriptive Naming** *(Nommage imprécis)* | Noms de variables, fonctions ou classes vagues, abréviations cryptiques. | Utiliser des noms métier explicites (ex: `findUserNotes()` plutôt que `getData()` ou `$n`). |
| **D** | **Duplication** *(Code dupliqué)* | Violation du principe DRY (*Don't Repeat Yourself*), bug corrigé à un endroit mais oublié ailleurs. | Règles de validation écrites en double dans plusieurs composants, chargement de tags répété à l'identique. |
