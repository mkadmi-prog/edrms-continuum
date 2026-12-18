# Compliance matrix

Each requirement is linked to its standard, the module that applies it, and the automated test that proves it where one exists. Clause numbers refer to the editions named; check them against your own copy of each standard before teaching.

| # | Requirement | Standard | Module | Phase | Status | Proof |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | A declared record can be neither modified nor deleted outside disposition | ISO 15489-1:2016 (5.2.2); MoReq2010 record service | M4, M8 | 1 | Done | `RecordLifecycleTest` |
| 2 | Every record is linked to a heading of the classification scheme (through its folder) | ISO 15489-1:2016 (8.3, 9.4); MoReq2010 classification service | M2 | 1 | Done | schema: `folders.classification_node_id` required |
| 3 | Every action is written to an append-only, hash-chained audit trail | NF Z42-013:2020; ISO 14641:2018; ISO/IEC 27001:2022 (A.8.15) | M9 | 1 | Done | `AuditTrailTest` |
| 4 | Metadata describe the record, the agent, the activity and their relations | ISO 23081-1:2017 | M4 | 1 | Done | document types with mandatory fields |
| 5 | Access follows roles, units and clearance levels | ISO/IEC 27001:2022 (A.5.15); MoReq2010 model roles | M1, M9 | 1 | Done | `AccessControlTest` |
| 6 | Headings are closed, never deleted; closing blocks new folders | ISO 15489-1:2016 (8.3) | M2 | 1 | Done | `AccessControlTest` |
| 7 | A closed folder accepts no new document | MoReq2010 aggregations | M4 | 1 | Done | `RecordLifecycleTest` |
| 8 | Mandatory metadata are required before declaration | ISO 23081-1:2017 | M4 | 1 | Done | `RecordLifecycleTest` |
| 9 | File integrity is verifiable by SHA-256 fixity | PREMIS 3.0; ISO 14721 (OAIS) | M9 | 1 | Done | `RecordLifecycleTest` |
| 10 | Formats unsuited to preservation are flagged at capture | ISO 19005 (PDF/A); ISO 13008 | M4 | 1 | Done | capture warning |
| 11 | Retention rules are inherited from the classification heading | MoReq2010 disposal scheduling; NRAA common schedule (2012) | M3 | 2 | Done | `RetentionDispositionTest` |
| 12 | Disposition requires approval by another person, the authority's reference, and leaves proof of destruction | ISO 15489-1:2016 (9.9); Oman Law 60/2007 | M8 | 2 | Done | `RetentionDispositionTest` |
| 13 | A legal hold blocks any disposition | MoReq2010 disposal holding | M8 | 2 | Done | `RetentionDispositionTest` |
| 14 | Search results never expose unauthorised records | MoReq2010 searching and reporting | M10 | 1 (basic) / 4 | Partial | `AccessControlTest` |
| 15 | Records export with their metadata in an OAIS package | MoReq2010 export; ISO 14721 | M11 | 2 (transfer) / 4 | Partial | `RetentionDispositionTest` (transfer package with SHA-256 manifest) |
| 16 | The classification scheme accepts any depth; the national common scheme keeps its codes; specific functions start at 5000 | ISO 15489-1:2016 (8.3); NRAA classification scheme (2012) | M2 | 2 | Done | `RetentionDispositionTest` |
| 17 | Every incoming and outgoing letter is registered once with a unique number and date, then filed in the folder of its matter | ISO 15489-1:2016 (9.3); Oman executive regulation of law 60/2007 (art. 8-9) | M5 | 3 | Done | `MailWorkflowTest` |
| 18 | Approval circuits trace every decision; the approved content cannot change during the circuit; no one approves his or her own submission | ISO 15489-1:2016 (8.4); ISO 16175-1:2020 | M6 | 3 | Done | `MailWorkflowTest` |
| 19 | A document is named from the nominative list of the classification scheme, which gives it its code and its retention rule | ISO 15489-1:2016 (8.4); NRAA classification scheme (2012) | M2/M4 | 5 | Done | `NominalConversionTransferTest` |
| 20 | A file can be migrated to a preservation format (PDF) as a new version, the original being kept, with its fingerprint and an audit event | ISO 15489-1:2016 (9.6); ISO 19005; ISO 13008 | M4 | 5 | Partial (images and Latin text; office files exported before capture) | `NominalConversionTransferTest` |
| 21 | Closed folders are transferred to intermediate (semi-active) storage with a transfer slip | ISO 15489-1:2016 (9.6-9.7); NRAA procedures guide (2010) | M3 | 5 | Done | `NominalConversionTransferTest` |
