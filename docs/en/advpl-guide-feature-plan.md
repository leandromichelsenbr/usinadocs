# Feature plan from the AdvPL Guide

> **Status: partially approved on 2026-11-28.** Wave 1 is approved to run before the first Alpha; waves 2 to 4 remain proposals. The full plan, with the feature comparison and acceptance criteria, is maintained in Portuguese: [Plano de recursos a partir do AdvPL Guia](../pt-BR/plano-recursos-advpl-guia.md).

Survey of 2026-11-28 comparing the Usina Docs `core/` (after PR #79) with the `advpl-usinabr-site` repository that serves `advpl.usinabr.com.br`.

## Main gaps

The AdvPL Guide already offers, and the core does not yet have: a public page status (`published`, `review`, `soon`) with a visible "under review" notice; visible creation and review dates; an evidence record (read, compiled, executed, pending); localized code-example artifacts with syntax highlighting and copy; 14 page models (the core has 5 content types); a public search over structured fields with stable anchors; automatic contextual links with previews; an intent-based index; JSON-LD and `x-default`; like/dislike ratings; daily view series; a participatory request queue with votes and external support; demand-driven priority; a unified editorial planner; panel-driven database backup; and a link checker.

## Proposed waves

1. **Editorial foundations for the pilot migration (before Alpha):** P1 public status, P2 public dates, P3 evidence record, P4 code-example artifact, P5 representative technical models, P6 complete SEO, P7 AdvPL Guide importer and URL inventory.
2. **Discovery and reader signals:** P8 public search, P9 contextual links, P10 collections and intent index, P11 ratings, P12 daily views.
3. **Editorial operations and participation:** P13 unified planner, P14 request queue, P15 configurable external support, P16 demand-driven priority, P17 panel backup and restore, P18 link and metadata checker.
4. **Advanced models and learning:** P19 practical solution guide, P20 flow/timeline artifact, P21 decision journey, P22 Training Module (Phase 5).

AdvPL-specific features (emulator, ads, paid downloads, TDN/Protheus editorial rules) stay outside the core.

## Decisions

Recorded on 2026-11-28: Wave 1 (P1–P7) runs in full before the first Alpha, starting with P1, with one GitHub issue per proposal; public search uses SQLite FTS5 in the core; the request queue, external support and demand-driven priority (P14–P16) are an extension outside the core; the AdvPL Guide importer (P7) is a temporary tool outside the core (`tools/advpl-guide-importer/`) that writes 0.1 packages and the URL inventory.

Still open: whether the public status set (P1) becomes configurable per site (the first implementation uses three fixed states), and whether the free course moves ahead of Phase 5.
