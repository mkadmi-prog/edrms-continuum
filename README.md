# EDRMS-Continuum

**نظام إدارة المستندات والوثائق الرقمية** — designed and developed by [Abderrazak Mkadmi](https://mkadmi.tn) (عبد الرزاق المقدمي).

**An open-source Electronic Documents and Records Management System built for teaching records management.**
*Système libre de gestion électronique des documents et des records, conçu pour l'enseignement.*
*نظام مفتوح المصدر لإدارة المستندات والوثائق الإلكترونية، مصمَّم للتعليم.*

EDRMS-Continuum applies ISO 15489-1:2016, MoReq2010 and the related standards (ISO 23081, ISO 16175, OAIS, NF Z42-013, ISO/IEC 27001) and **shows them**: in teaching mode, every function carries a § badge that explains which requirement it applies and why. When the system refuses an action (deleting a record, opening a folder under a closed heading), it says which rule forbids it.

The name refers to the records continuum model: document, record and archive are one flow, managed without a break from creation to final disposition.

> Status: **Phase 3** (version 0.6.0). See the [roadmap](#roadmap).

## What it does

| Module | Functions |
| --- | --- |
| M1 Organisation | Organisation chart of units (dissolved units are kept as producers), nominative list of users, roles, clearance levels, CSV import of a whole class |
| M2 Classification scheme | Any depth with named levels (NRAA profile: صنف رئيسي › صنف فرعي › قسم رئيسي › قسم فرعي › تفريع), the **common scheme of the NRAA (Oman)** with its codes (1000–4000), organisation-specific functions from 5000, trilingual titles, closing instead of deleting, CSV import and export |
| M3 Retention and disposition | **Common retention schedule of the NRAA** (1,231 rules), rules inherited down the scheme, active and semi-active periods from the closure or from an event, legal holds, destruction lists approved by another person with the authority's reference, destruction certificate, transfer package (OAIS) with SHA-256 manifest |
| M4 Capture and declaration | Folders, upload, unique identifiers, document types with their own metadata, SHA-256 fixity, preservation-format check, versions of drafts, **declaration as record** (content and metadata fixed) |
| M5 Mail register | Incoming and outgoing mail numbered per year (IN-2026-00001), scanned letter with SHA-256, routing to units and people with instructions, reply deadlines and overdue alerts, replies linked to the letter they answer, filing of the letter as a document of its folder, printable register (NRAA procedures guide; executive regulation of law 60/2007, art. 8-9) |
| M6 Approval circuits | Configurable circuits (review, approval, signature by the head of unit, the head of a given unit or a role), "My tasks" inbox, separation of duties, document locked during the circuit, automatic declaration as record and dispatch to the mail office at the end |
| M9 Security and evidence | Role, unit and clearance-based access, account lock-out, **append-only audit trail chained by SHA-256** with verification, fixity checks |
| M12 Administration | Settings, document types, teaching mode, demonstration mode, hosting usage |

Record protection is enforced in the data model itself: no screen, import or script can modify or delete a declared record. The test suite proves it (`php artisan test`).

## Classification assistant (new in 0.6)

The assistant reads a text in Arabic and suggests up to three codes of the classification scheme, with the words it recognised and the retention rule that applies. A person accepts, corrects or rejects, and gives a reason. The suggestion, the engine and its version, the text, the decision and its author are kept together and chained in the audit trail; everything can be exported to CSV. It runs inside the application: free, no key, no outside connection. It is classic machine learning, not a language model (see [docs/architecture.md](docs/architecture.md)).

PDF text is read in the browser with [PDF.js](https://mozilla.github.io/pdf.js/) (Apache 2.0, `public/js/pdfjs`).

## Demonstration

The seeder loads a fictitious organisation, the *Continuum Regional Water Authority*, with 10 units and 10 demo users (including the Director General, who signs letters). It uses the NRAA common scheme and retention schedule, plus its own function 5000 (water supply operations). It has 7 document types, 20 folders (8 of them older paper folders whose retention has expired), a legal hold, an executed destruction, a list waiting for approval, 10 registered letters (two of them overdue), approval circuits waiting for the head of HR and for the Director General, and a realistic audit trail spread over several months. All names and documents are invented.

Demo accounts (password `demo2026`): `records.manager@demo.edrms`, `director@demo.edrms`, `archivist@demo.edrms`, `head.hr@demo.edrms`, `agent.hr@demo.edrms`, `agent.fin@demo.edrms`, `agent.net@demo.edrms`, `registry@demo.edrms`, `auditor@demo.edrms`, `student@demo.edrms`.

## Requirements

- PHP 8.2 or later with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `ctype`
- MySQL 5.7+ / MariaDB 10.3+ (or SQLite for local tests)
- Works on shared hosting (Plesk, cPanel): no Java, no Docker, no Node build step

Installation on Plesk: see [docs/INSTALL.md](docs/INSTALL.md).

## Architecture

Laravel 12, Blade views, plain CSS (logical properties for right-to-left). Files are stored outside the public web folder; the database holds only metadata, rules and the audit trail. Search, OCR and storage sit behind interfaces whose driver is chosen in `.env`, so an OCR engine or a search server can be added later without changing modules or data. See [docs/architecture.md](docs/architecture.md).

## Roadmap

1. **Phase 1 – Foundation**: organisation, classification, capture and declaration, audit, administration ✔
2. **Phase 2 – Retention schedule, legal holds, disposition, open classification, NRAA scheme** ✔
3. **Phase 3 – Incoming and outgoing mail register, approval circuits, My tasks** ✔
4. Phase 4 – Search and reports, transfer to archives (OAIS SIP, SEDA, EAD3)
5. Phase 5 – Full teaching mode, practical-session guides (complete French and Arabic interfaces: done in 0.3.0 ✔)

The normative references are listed in [docs/compliance-matrix.md](docs/compliance-matrix.md).

## Author and licence

Designed by **Abderrazak Mkadmi** (Institut Supérieur de Documentation, University of Manouba, Tunisia; Sultan Qaboos University, Oman) as a teaching and demonstration tool.

Licensed under the **GNU Affero General Public License v3.0** (see `LICENSE`): anyone may use, study and modify it; any modified version offered online must publish its source code too.


## How to cite

Mkadmi, A. (2026). *EDRMS-Continuum: نظام إدارة المستندات والوثائق الرقمية* (Version 0.6.0) [Computer software]. https://github.com/mkadmi-prog/edrms-continuum

GitHub's "Cite this repository" button gives the same reference in APA and BibTeX (from `CITATION.cff`).
