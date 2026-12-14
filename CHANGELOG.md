# Changelog

## pre-alpha-social.3

- Bloqueia de forma persistente a fila histórica do Usina News no painel e no agendador.

## pre-alpha-social.2

- Indica recusa de autorização remota no LinkedIn e documenta a versão de API vigente.

## pre-alpha-social.1

- Usina News: divulgação assíncrona apenas em páginas empresariais, opção de não divulgar, histórico com tentativas e OAuth do LinkedIn bloqueado até aprovação.

All notable changes to Usina Docs will be documented in this file.

The project intends to use semantic versioning as it evolves toward its first stable release.

## Unreleased

### Security

- Application-wide CSRF protection: every POST must carry the session token, sent by all administrative, login, logout and comment forms; the token rotates at sign-in.
- Password-mode session cookies are now `HttpOnly` and `SameSite=Lax` with strict session mode.

### Removed

- Laravel 12 prototype from the main tree; it remains available at the `v0.1.0-laravel-prototype` tag (ADR-001).
- Laravel-specific GitHub workflows (issues, pull requests, changelog) and StyleCI configuration.

### Added

- Opt-in Markdown for text and notice blocks (`"format": "markdown"`): paragraphs, bulleted and numbered lists, inline code, bold, italic and HTTPS links, rendered from escaped text with a fixed set of tags; plain bodies render exactly as before.
- Content packages carry an article's editorial section (`article_section`); preview rejects a section that is missing or blocked at the destination, and older packages keep the destination's section.
- `docs/CONTENT-PACKAGE.md` documents the format the core actually accepts: stored (uncompressed) ZIP, identifier style, inventory rules, page fields and article block shapes.
- AdvPL Guide importer, kept outside the core in `tools/advpl-guide-importer/`: reads the guide's PHP bundles like its router, maps functions, commands, classes, entry points, guides and foundations to the technical models, and writes 0.1 content packages plus a URL inventory, 301 redirects, a media list and a report of every discarded field; a verify command rehearses the import on a temporary core and checks every new address and internal link (on the current guide: 1,921 pages, 5,737 editions, no broken address) (#87).
- Search metadata on every published page when a public origin is known: a canonical URL for all content types, reciprocal `hreflang` alternates with `x-default` pointing to the original Portuguese edition (the sitemap is unchanged), and JSON-LD (`Article` or `TechArticle` plus `BreadcrumbList`) built only from visible data — title, summary, visible dates, visible authors, site name and the preview cover; an editorial review, not a technical republish, sets `dateModified` on non-article pages (#86).
- Representative technical models: a new "function or command" type, plus class and entry-point models rebuilt from the AdvPL Guide fields, with structured blocks for syntax and return, parameters (required shown as text), collapsible class methods with stable anchors, notes/practices/pitfalls lists and related pages; empty blocks are hidden from readers, a blank required artifact no longer unlocks publication, older databases get the widened content-type constraint automatically, and existing installations keep their published model history (#85).
- Code examples with server-side highlighting that does not rely on color alone, a language label, an accessible copy button, an optional expected result and a result image loaded on demand; each language edition keeps its own localized code, and the result image travels in content packages (#84).
- Per-page evidence record (sources, checks kept apart as reading, build, execution or other, and pending work), private by default, with an optional per-content-type requirement that keeps incomplete pages created after it under review (older pages are not affected); it travels in content packages (#83).
- Public creation and editorial review dates on every content type: creation comes from the first published revision, and the review date changes only when an editor records a review on the release screen; both travel in content packages (#82).
- Public page status (`published`, `review`, `soon`) shared by all editions, with a localized reader notice, an editor control on the release screen and content-package transfer (#81).
- Automatic deploy of `main` to news.usinabr.com.br after the core tests pass, through an SSH key restricted to a server-side deploy script with database backup and rollback (`deploy/usina-news/`).

- Optional news homepage (`USINADOCS_NEWS_HOME=1`) with latest articles and editorial sections, configurable site name and time zone, brought from the Usina News installation.
- Theme-aware colors for quiz feedback.

- Versioned editorial model editor with required artifact definitions.
- Versioned reusable artifact editor with revision-pinned page references.
- Artifact usage and update-impact reports across pages and languages.
- Versioned reusable artifact translations in Portuguese, English and Spanish.
- Model-driven page editing and required-artifact validation before publication.
- Bilingual README and strategic documentation in Portuguese and English.
- Initial browser-based editorial panel for pages, drafts, blocks and publication.
- Local administrator authentication, role protection and secure first-administrator command.
- Editorial core for sites, languages, pages, ordered blocks and immutable published revisions.
- Public page rendering from published revisions and seeded demonstration content.
- Initial Laravel 12 application foundation with local SQLite installation guidance.
- Public demonstration page rendered from structured content blocks.
- Automated test workflow for pull requests and the `main` branch, now running the `core/` suite on PHP 8.2 and 8.3.
- Initial open source project governance and documentation.
- Pre-alpha product vision and target architecture.
- Public roadmap, support guidance and community code of conduct.

### Changed

- Spanish reader copy for the code-example controls, which had been placed in the Portuguese list.
- Recorded the Wave 1 decisions of the AdvPL Guide feature plan (Wave 1 before Alpha, SQLite FTS5 search, participation as an extension) and linked issues #81–#87 from the roadmaps.
- Added a proposed feature plan derived from the AdvPL Guide (Portuguese plan with an English summary) and linked it from the roadmaps as a proposal under review.
- README and roadmaps now describe the features already in the core and drop delivered items from the next development cycle.
- Repositioned Usina Docs as a knowledge and learning platform.
- Expanded the long-term product scope to include controlled documents, procedures, work instructions and non-programming knowledge areas.
- Added initial planning for general use cases and content models.
- Clarified official logo usage and the distinction between software and trademark rights.
- Clarified the private vulnerability reporting process for the pre-alpha phase.
