# Architecture

## Principles

1. **Rules live in the data model.** A declared record is protected by `App\Models\Document` and `DocumentVersion` themselves (`RecordLockedException`), and audit events by `AuditEvent`. Screens can only add explanations, never weaken a rule.
2. **Every action leaves evidence.** `App\Services\AuditTrail` appends one event per action and chains it to the previous one: `hash(n) = SHA-256(hash(n-1) | canonical content of n)`.
3. **Engines are pluggable.** Modules talk to interfaces in `app/Contracts`; the driver is chosen in `.env`.
4. **Small database, files on disk.** Files go to the `records` disk (`storage/app/records`), outside the public folder, and are served only after an access check.

## Pluggable engines

| Interface | Setting | Shared hosting (now) | Later |
| --- | --- | --- | --- |
| File storage (Laravel disk) | `EDRMS_STORAGE_DISK` | `records` (local disk) | S3 / MinIO disk |
| `App\Contracts\SearchEngine` | `EDRMS_SEARCH_DRIVER` | `database` | `meilisearch` |
| `App\Contracts\OcrEngine` | `EDRMS_OCR_DRIVER` | `none` | `tesseract`, online OCR service |
| Scheduled jobs | Plesk scheduled task | `schedule:run` every minute | queue worker (Redis) |

To add a driver: write a class implementing the interface, register it in `AppServiceProvider::SEARCH_DRIVERS` or `OCR_DRIVERS`, and change the `.env` value. Modules, data and the guide stay unchanged.

## Access control

- **Roles** (MoReq2010 model roles) are defined in `config/edrms.php`, with the abilities each role grants. Every ability becomes a Laravel gate.
- **Unit scope**: a user sees documents of his or her unit and sub-units; records managers, archivists, auditors and administrators see all units.
- **Clearance**: a document whose confidentiality exceeds the user's clearance is invisible, even in lists and search results (`scopeVisibleTo`).
- Policies: `app/Policies/DocumentPolicy.php`, `FolderPolicy.php`.

## Main tables

| Table | Content |
| --- | --- |
| `org_units` | Organisation chart (parent, head, dissolution date) |
| `users`, `roles`, `role_user` | Nominative list, roles, clearance, lock-out |
| `classification_nodes` | Function › activity › transaction; closed, never deleted |
| `folders` | Aggregations under an activity or transaction, opened and closed |
| `document_types` | Types and their metadata model (JSON field list) |
| `documents` | Documents and records (`status` = draft or record) |
| `document_versions` | Files: path, size, MIME type, SHA-256, fixity checks |
| `audit_events` | Append-only, hash-chained audit trail |
| `settings` | Organisation name, teaching mode, demonstration mode |

## Teaching mode

`config/norms.php` holds the normative explanations (English and French). The `<x-norm key="…"/>` component shows them as § badges when teaching mode is on. Adding an explanation to a new screen takes one line.
