# OpenClassrooms – Projet 3 : Transformez l'architecture d'une application existante

Ce dépôt contient le projet Renote et l'ensemble de ses livrables d'architecture et de refonte vers une API REST.

- 📁 **Code de l'application & documentation :** [`Transformez-l-architecture-d-une-application-existante/`](Transformez-l-architecture-d-une-application-existante/)
- 📄 **Documentation d'architecture complète :** [`Transformez-l-architecture-d-une-application-existante/docs/architecture.md`](Transformez-l-architecture-d-une-application-existante/docs/architecture.md)

---

## Rappel des principes de conception : SOLID & STUPID

Ce projet met en pratique la transition d'un code legacy sujet aux anti-patterns **STUPID** vers une architecture propre conforme aux principes **SOLID**.

### 🟢 Les 5 principes SOLID (bonnes pratiques à respecter)

| Lettre | Principe | Définition simple | Application dans ce projet |
|---|---|---|---|
| **S** | **Single Responsibility** *(Responsabilité unique)* | Une classe ne doit avoir qu'une seule raison de changer. | Découpage net : `NoteController` (requête HTTP), `NoteRequest` (validation), `NoteService` (métier), `NoteResource` (JSON). L'ancien composant `Notes.php` faisait tout à la fois. |
| **O** | **Open / Closed** *(Ouvert / Fermé)* | Ouvert à l'extension, fermé à la modification. | Les services sont derrière des interfaces : l'API a été ajoutée à côté de Livewire sans modifier `NoteService`. Pas d'autre cas concret aujourd'hui. |
| **L** | **Liskov Substitution** *(Substitution de Liskov)* | Une sous-classe ou implémentation doit pouvoir remplacer sa classe parente sans casser le système. | Toute implémentation de `NoteServiceInterface` doit respecter le même contrat (types, exceptions). Un test remplace `NoteService` par un `FakeNoteService` (`tests/Feature/Api/NoteServiceSubstitutionTest.php`) : le contrôleur répond à l'identique. |
| **I** | **Interface Segregation** *(Ségrégation des interfaces)* | Préférer plusieurs interfaces petites et ciblées plutôt qu'une grosse interface "fourre-tout". | Définir des contrats précis (`NoteServiceInterface`, `TagServiceInterface`) sans forcer une classe à implémenter des méthodes inutiles. |
| **D** | **Dependency Inversion** *(Inversion des dépendances)* | Dépendre d'abstractions (interfaces), jamais d'implémentations concrètes. | `NoteController` reçoit `NoteServiceInterface` par son constructeur (les composants Livewire, dans `boot()`), sans appel statique `Note::`. |

---

### 🔴 Les anti-patterns STUPID (mauvaises pratiques à éliminer)

| Lettre | Anti-pattern | Problème généré | Cas rencontré dans l'existant |
|---|---|---|---|
| **S** | **Singleton** | Dépendance globale cachée, état partagé, tests unitaires très difficiles. | Appels statiques directs omniprésents (`Auth::id()`, `Note::latest()`, `Tag::all()`) sans injection. |
| **T** | **Tight Coupling** *(Couplage fort)* | Les composants sont trop soudés : modifier l'un casse des éléments imprévus ailleurs. | `Notes.php` interroge la base, gère la vue et écoute les événements d'autres composants. |
| **U** | **Untestability** *(Intestabilité)* | Code impossible à tester isolément sans charger toute l'infrastructure (base, session, vue). | Aucun test unitaire possible sur les notes car la logique était enfermée dans Livewire. |
| **P** | **Premature Optimization** *(Optimisation prématurée)* | Complexification inutile pour des gains hypothétiques avant d'avoir mesuré un besoin réel. | *Règle :* garder le code simple, lisible et expressif (KISS) avant d'optimiser. |
| **I** | **Indescriptive Naming** *(Nommage imprécis)* | Variables ou fonctions aux noms vagues ou cryptiques. | Utiliser des noms métier explicites (ex: `findUserNotes()` plutôt que `getData()` ou `$n`). |
| **D** | **Duplication** *(Code dupliqué)* | Violation du principe DRY (*Don't Repeat Yourself*), corrections partielles. | Règles de validation en double, requêtes `Tag::all()` répétées dans plusieurs méthodes. |
