# Usina Docs Roadmap

Language versions: [Portugues do Brasil](docs/pt-BR/roadmap.md) | [English](docs/en/roadmap.md)

This roadmap communicates direction rather than fixed delivery dates. Priorities may change as the AdvPL Guide pilot, controlled-document use cases and community feedback reveal new requirements.

## Next development cycle

Delivered in the previous cycle: visual revision history with comparison and restoration for pages, models and artifacts; outdated-translation detection for pages and artifacts; and the initial content package export and import.

1. block-level translation states, building on the page- and artifact-level outdated-translation detection;
2. validation of the content package format with a representative AdvPL Guide content set;
3. editorial fields and models required for function references, classes, entry points and articles;
4. an inventory of URLs, redirects, SEO metadata and media from `advpl.usinabr.com.br`;
5. an isolated staging installation for the first migration rehearsal;
6. database upgrade, backup and restoration tests before the first Alpha.

### Features inherited from the AdvPL Guide (Wave 1 approved)

The [AdvPL Guide feature plan](docs/en/advpl-guide-feature-plan.md) compares the core with `advpl.usinabr.com.br` and proposes 22 items in four waves. On 2026-11-28, Wave 1 was approved to run before the first Alpha, detailing items 3 and 4 of this cycle:

- [x] P1 ([#81](https://github.com/leandromichelsenbr/usinadocs/issues/81)) public page status (published, under review, coming soon);
- [x] P2 ([#82](https://github.com/leandromichelsenbr/usinadocs/issues/82)) public creation and review dates;
- [x] P3 ([#83](https://github.com/leandromichelsenbr/usinadocs/issues/83)) per-page evidence record;
- [x] P4 ([#84](https://github.com/leandromichelsenbr/usinadocs/issues/84)) localized code-example artifact;
- [x] P5 ([#85](https://github.com/leandromichelsenbr/usinadocs/issues/85)) representative technical models;
- [x] P6 ([#86](https://github.com/leandromichelsenbr/usinadocs/issues/86)) complete SEO (JSON-LD and `x-default`);
- [ ] P7 ([#87](https://github.com/leandromichelsenbr/usinadocs/issues/87)) AdvPL Guide importer and URL inventory.

Also decided: public search will use SQLite FTS5, and the request queue, external support and demand-driven priority stay as an extension outside the core. Waves 2 to 4 remain proposals.

## Phase 0 - Project foundation

- [x] establish the public repository;
- [x] adopt MPL-2.0;
- [x] publish initial governance documents;
- [x] document product vision and target architecture;
- [x] define the initial technical stack and supported environment (ADR-001);
- [ ] add automated checks for secrets, licenses and documentation;
- [ ] publish contribution and release workflows.

## Phase 1 - Lightweight core and pages

- [x] lightweight PHP bootstrap, routing and database migrations;
- [x] initial administrator access, sites and languages;
- [x] structured pages, blocks, drafts, publication and immutable revisions;
- [x] versioned editorial model editor;
- [x] versioned reusable artifact editor;
- [x] revision-pinned artifact references and impact map;
- [x] versioned page and artifact translations in Portuguese, English and Spanish;
- [x] visual revision history, comparison and restoration;
- [x] initial import/export format;
- [x] media library and image, table, citation, diagram and quiz artifacts;
- [x] Google and Microsoft login with Reader, Editor and Administrator groups;
- [x] CSRF protection for every state-changing request;
- [x] automated core tests in CI on PHP 8.2 and 8.3;
- [ ] complete editorial roles and permissions beyond the initial Reader, Editor and Administrator groups;
- [ ] complete representative models for function/command, controlled procedure and lesson content.

## Phase 2 - Block-level translation

Already in the core: outdated-translation detection at page and artifact level, a translation review screen, localized routes and reader language preferences.

- translation states per block and language;
- source-change tracking;
- outdated-translation detection;
- translation review and coverage reports;
- localized routes and language preferences.

## Phase 3 - Media and references

Already in the core: image uploads with source and license notes, on-demand image loading and structured citation artifacts.

- secure uploads and file revisions;
- authorship, origin, license and accessibility metadata;
- thumbnails and on-demand media loading;
- structured citations and references.

## Phase 4 - Controlled documents

- document codes, owners, reviewers, approvers and areas;
- version validity, review cycles and expiration alerts;
- approval workflow and audit trail;
- formal acknowledgement for documents that require awareness;
- links between controlled documents and required training.

## Phase 5 - Training Module / Native learning

Training is a first-class Usina Docs domain module, not merely a set of special pages. Detailed architecture and migration guidance are documented in [Portuguese](docs/pt-BR/modulo-treinamentos.md) and [English](docs/en/training-module.md).

- free courses, learning programs, tracks, levels, modules and lessons;
- reuse of documentation blocks in lessons;
- enrollments and learning resume;
- progress, points, achievements and aggregated indicators;
- versioned exercises and assessments;
- error-guided review;
- progressive competency-oriented programs;
- completion certificates with verifiable identifiers in a later phase;
- integration with controlled documents and mandatory training;
- incremental migration of the existing AdvPL Guide training pilot.

## Phase 6 - AdvPL Guide pilot

- import representative pages and lessons;
- import and validate a representative free course from the Training Module;
- run a separate staging installation;
- compare accessibility, SEO, performance and translations;
- validate enrollments, progress and redirects without breaking existing URLs;
- release gradually with immediate rollback capability.

## Phase 7 - General knowledge pilots

- prepare demonstration content outside programming;
- validate procedures and work instructions;
- validate educational content for science and technical subjects;
- test document acknowledgement, training evidence and reporting.

## Alpha milestone

Alpha releases will validate architecture and may contain incompatible changes. The first public Alpha must provide a documented end-to-end installation and a complete page creation, translation, publication and learning flow.

## Beta milestone

Beta begins when an independent tester can install Usina Docs on a clean server, create an administrator, publish multilingual content, create a lesson, upgrade the installation and restore a backup by following only the public documentation.

## Stable 1.0 milestone

Version 1.0 requires tested upgrades, backup and restoration, security review, accessibility validation, versioned APIs and export formats, complete administrator and developer documentation, and successful external installations.
