<?php

/*
|--------------------------------------------------------------------------
| Pedagogical mode: normative references
|--------------------------------------------------------------------------
|
| Each key is shown as a badge next to the function it governs. The text
| explains which requirement the system applies and why.
| Clause numbers refer to the editions named; instructors should check them
| against their own copy of the standard before teaching (see docs/compliance-matrix.md).
|
*/

return [

    'org_units' => [
        'ref' => 'MoReq2010 · User and group service',
        'en' => 'Records keep the identity of the unit that created them. A dissolved unit is not deleted: it remains the producer of its records (ISO 23081-1, agent entity).',
        'fr' => "Les records gardent l'identité du service qui les a produits. Un service dissous n'est pas supprimé : il reste le producteur de ses records (ISO 23081-1, entité agent).",
    ],

    'users' => [
        'ref' => 'MoReq2010 · Model role service',
        'en' => 'Each person acts through roles. Permissions belong to roles, not to individuals, so that responsibilities are explicit and auditable.',
        'fr' => 'Chaque personne agit à travers des rôles. Les droits appartiennent aux rôles et non aux individus : les responsabilités sont explicites et vérifiables.',
    ],

    'clearance' => [
        'ref' => 'ISO/IEC 27001:2022 · A.5.15 Access control',
        'en' => 'A user sees a document only if its confidentiality level does not exceed his or her clearance. Hidden documents do not even appear in lists.',
        'fr' => "Un utilisateur ne voit un document que si son niveau de confidentialité ne dépasse pas son habilitation. Les documents cachés n'apparaissent même pas dans les listes.",
    ],

    'classification' => [
        'ref' => 'ISO 15489-1:2016 · 8.3 & 9.4 · MoReq2010 Classification service',
        'en' => 'The classification scheme is built from business functions, then activities, then transactions. Every record is linked to the activity that produced it, which gives it context and later drives its retention.',
        'fr' => "Le plan de classification part des fonctions, puis des activités, puis des transactions. Chaque record est lié à l'activité qui l'a produit : cela lui donne son contexte et détermine plus tard sa conservation.",
    ],

    'classification_close' => [
        'ref' => 'ISO 15489-1:2016 · 8.3',
        'en' => 'A heading of the scheme is closed, never deleted, because records already classified under it must keep their original context.',
        'fr' => "Une rubrique du plan est fermée, jamais supprimée, car les records déjà classés dessous doivent garder leur contexte d'origine.",
    ],

    'folders' => [
        'ref' => 'MoReq2010 · Aggregations',
        'en' => 'A folder (file) groups the records of one matter. It is opened, then closed; a closed folder accepts no new record. Its closing date will start the retention period (Phase 2).',
        'fr' => "Un dossier regroupe les records d'une même affaire. Il est ouvert puis clos ; un dossier clos n'accepte plus de record. Sa date de clôture fera courir le délai de conservation (phase 2).",
    ],

    'capture' => [
        'ref' => 'ISO 15489-1:2016 · 9.3 Capturing records',
        'en' => 'Capture gives the document a unique identifier, links it to its context (folder, classification, unit) and records its metadata and a SHA-256 fixity value.',
        'fr' => 'La capture donne au document un identifiant unique, le relie à son contexte (dossier, classification, service) et enregistre ses métadonnées et une empreinte SHA-256.',
    ],

    'metadata' => [
        'ref' => 'ISO 23081-1:2017',
        'en' => 'Metadata describe the record, the agent who acted, the activity and the relations between them. Each document type defines the metadata that are mandatory.',
        'fr' => "Les métadonnées décrivent le record, l'agent qui a agi, l'activité et leurs relations. Chaque type documentaire définit ses métadonnées obligatoires.",
    ],

    'declare' => [
        'ref' => 'ISO 15489-1:2016 · 5.2.2 · MoReq2010 Record service',
        'en' => 'Declaring a document as a record fixes it: content and core metadata can no longer be changed and the record cannot be deleted outside an authorised disposition. This protects authenticity, reliability, integrity and usability.',
        'fr' => "Déclarer un document comme record le fige : son contenu et ses métadonnées essentielles ne peuvent plus changer, et il ne peut être supprimé qu'au terme d'un sort final autorisé. Cela protège l'authenticité, la fiabilité, l'intégrité et l'exploitabilité.",
    ],

    'record_locked' => [
        'ref' => 'ISO 15489-1:2016 · 5.2.2',
        'en' => 'This action is refused because the item is a declared record. A record may only be destroyed through an approved disposition (Phase 2), never deleted by a user.',
        'fr' => "Cette action est refusée car l'élément est un record déclaré. Un record ne peut être détruit que par un sort final approuvé (phase 2), jamais supprimé par un utilisateur.",
    ],

    'fixity' => [
        'ref' => 'PREMIS 3.0 · ISO 14721 (OAIS)',
        'en' => 'The SHA-256 fingerprint is computed at capture. Recomputing it later proves that the file has not changed by a single bit.',
        'fr' => "L'empreinte SHA-256 est calculée à la capture. La recalculer plus tard prouve que le fichier n'a pas changé d'un seul bit.",
    ],

    'formats' => [
        'ref' => 'ISO 19005 (PDF/A) · ISO 13008',
        'en' => 'Some formats are better suited to long-term preservation. Other formats are accepted but flagged, so that a conversion can be planned.',
        'fr' => 'Certains formats conviennent mieux à la conservation à long terme. Les autres sont acceptés mais signalés, pour planifier une conversion.',
    ],

    'audit' => [
        'ref' => 'NF Z42-013:2020 · ISO 14641:2018 · ISO/IEC 27001 A.8.15',
        'en' => 'Every event is written once and chained to the previous one by a SHA-256 hash. Changing or deleting any past event breaks the chain, and the verification shows where.',
        'fr' => 'Chaque événement est écrit une seule fois et chaîné au précédent par une empreinte SHA-256. Modifier ou supprimer un événement passé casse la chaîne, et la vérification montre où.',
    ],

    'doctypes' => [
        'ref' => 'ISO 23081-1:2017 · MoReq2010 Metadata model service',
        'en' => 'Document types (contract, invoice, minutes...) carry their own metadata model, so that each kind of record is described consistently.',
        'fr' => 'Les types documentaires (contrat, facture, procès-verbal…) portent leur propre modèle de métadonnées, pour que chaque catégorie de record soit décrite de façon homogène.',
    ],
    'retention' => [
        'ref' => 'ISO 15489-1:2016 §8.3, §9.9 · MoReq2010 §9 Disposal schedules · Oman Law 60/2007 · NRAA common schedule (2012)',
        'en' => 'Each heading carries a retention rule: an active period, a semi-active period, then a final disposition (permanent ح.د, review إن, destruction إت). The clock starts at the closure of the folder or at a recorded event; dates are recalculated whenever the rule changes.',
        'fr' => 'Chaque rubrique porte une règle de conservation : une durée courante, une durée intermédiaire, puis un sort final (conservation définitive ح.د, tri إن, destruction إت). Le délai part de la clôture du dossier ou d\'un événement enregistré ; les dates sont recalculées dès que la règle change.',
    ],

    'holds' => [
        'ref' => 'ISO 15489-1:2016 §9.9 · MoReq2010 §9.1.4 Holds · ISO 16175-1',
        'en' => 'A legal hold suspends the disposition of the folders it covers (litigation, audit, inquiry). It overrides the retention schedule until it is released, and both actions are traced.',
        'fr' => 'Un gel (legal hold) suspend le sort final des dossiers qu\'il couvre (litige, audit, enquête). Il prime sur le calendrier de conservation jusqu\'à sa levée ; les deux actions sont tracées.',
    ],

    'disposition' => [
        'ref' => 'ISO 15489-1:2016 §9.9 · MoReq2010 §9.3 Disposal · Oman Law 60/2007 (approval of the NRAA)',
        'en' => 'Destruction is never automatic: a list is prepared, approved by another person with the reference of the archives authority, then executed. The files are removed; the metadata and a certificate with its SHA-256 fingerprint remain as evidence.',
        'fr' => 'La destruction n\'est jamais automatique : une liste est préparée, approuvée par une autre personne avec la référence de l\'autorité des archives, puis exécutée. Les fichiers sont supprimés ; les métadonnées et un procès-verbal avec son empreinte SHA-256 restent comme preuve.',
    ],

    'transfer' => [
        'ref' => 'ISO 14721:2012 (OAIS) · ISO 15489-1 §9.9 · Oman Law 60/2007 (transfer to the NRAA)',
        'en' => 'Records of permanent value are transferred as a submission package: the files, their metadata and a manifest of SHA-256 fingerprints, so that the archives can check that nothing was altered on the way.',
        'fr' => 'Les records à valeur permanente sont versés sous forme de paquet (SIP) : les fichiers, leurs métadonnées et un manifeste d\'empreintes SHA-256, pour que le service d\'archives vérifie que rien n\'a été altéré.',
    ],
];
