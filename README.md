# EDRMS-Continuum

**An open-source Electronic Documents and Records Management System built for teaching records management.**
*Système libre de gestion électronique des documents et des records, conçu pour l'enseignement.*
*نظام مفتوح المصدر لإدارة المستندات والوثائق الإلكترونية، مصمَّم للتعليم.*

EDRMS-Continuum applies ISO 15489-1:2016, MoReq2010 and the related standards (ISO 23081, ISO 16175, OAIS, NF Z42-013, ISO/IEC 27001) and **shows them**: in teaching mode, every function carries a § badge that explains which requirement it applies and why. When the system refuses an action (deleting a record, opening a folder under a closed heading), it says which rule forbids it.

The name refers to the records continuum model: document, record and archive are one flow, managed without a break from creation to final disposition.

> Status: **Phase 1** (version 0.1.0). See the [roadmap](#roadmap).

## What Phase 1 does

| Module | Functions |
| --- | --- |
| M1 Organisation | Organisation chart of units (dissolved units are kept as producers), nominative list of users, roles, clearance levels, CSV import of a whole class |
| M2 Classification scheme | Function › activity › transaction hierarchy, trilingual titles, scope notes, closing instead of deleting, CSV export |
| M4 Capture and declaration | Folders, upload, unique identifiers, document types with their own metadata, SHA-256 fixity, preservation-format check, versions of drafts, **declaration as record** (content and metadata fixed) |
| M9 Security and evidence | Role, unit and clearance-based access, account lock-out, **append-only audit trail chained by SHA-256** with verification, fixity checks |
| M12 Administration | Settings, document types, teaching mode, demonstration mode, hosting usage |

Record protection is enforced in the data model itself: no screen, import or script can modify or delete a declared record. The test suite proves it (`php artisan test`).

## Demonstration

The seeder loads a fictitious organisation, the *Continuum Regional Water Authority*, with 10 units, 9 demo users, a 29-heading classification scheme, 7 document types, 11 folders, 24 documents and a realistic audit trail spread over several months. All names and documents are invented.

Demo accounts (password `demo2026`): `records.manager@demo.edrms`, `archivist@demo.edrms`, `head.hr@demo.edrms`, `agent.hr@demo.edrms`, `agent.fin@demo.edrms`, `agent.net@demo.edrms`, `registry@demo.edrms`, `auditor@demo.edrms`, `student@demo.edrms`.

## Requirements

- PHP 8.2 or later with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `ctype`
- MySQL 5.7+ / MariaDB 10.3+ (or SQLite for local tests)
- Works on shared hosting (Plesk, cPanel): no Java, no Docker, no Node build step

Installation on Plesk: see [docs/INSTALL.md](docs/INSTALL.md).

## Architecture

Laravel 12, Blade views, plain CSS (logical properties for right-to-left). Files are stored outside the public web folder; the database holds only metadata, rules and the audit trail. Search, OCR and storage sit behind interfaces whose driver is chosen in `.env`, so an OCR engine or a search server can be added later without changing modules or data. See [docs/architecture.md](docs/architecture.md).

## Roadmap

1. **Phase 1 – Foundation**: organisation, classification, capture and declaration, audit, administration ✔
2. Phase 2 – Retention schedule, legal holds, disposition, document management, integrity
3. Phase 3 – Incoming/outgoing mail register, collaborative workflows
4. Phase 4 – Search and reports, transfer to archives (OAIS SIP, SEDA, EAD3)
5. Phase 5 – Full teaching mode, French and Arabic interfaces, practical-session guides

The normative references are listed in [docs/compliance-matrix.md](docs/compliance-matrix.md).

## Author and licence

Designed by **Abderrazak Mkadmi** (Institut Supérieur de Documentation, University of Manouba, Tunisia; Sultan Qaboos University, Oman) as a teaching and demonstration tool.

Licensed under the **GNU Affero General Public License v3.0** (see `LICENSE`): anyone may use, study and modify it; any modified version offered online must publish its source code too.
