<?php

/*
|--------------------------------------------------------------------------
| EDRMS-Continuum configuration
|--------------------------------------------------------------------------
|
| Roles, abilities, confidentiality levels and technical drivers.
| Changing a driver here (or in .env) swaps the engine behind an interface
| without touching modules or data (see docs/architecture.md).
|
*/

return [

    'version' => '0.6.0',

    /*
    | Identity of the software: names and author, shown on the sign-in page,
    | at the foot of the menu, on the About page and on printed certificates.
    */
    'product' => [
        'name' => 'EDRMS-Continuum',
        'name_ar' => 'نظام إدارة المستندات والوثائق الرقمية',
        'name_fr' => 'Système de gestion des documents et des records numériques',
        'author' => 'Abderrazak Mkadmi',
        'author_ar' => 'عبد الرزاق المقدمي',
        'author_url' => 'https://mkadmi.tn',
        'repository' => 'https://github.com/mkadmi-prog/edrms-continuum',
        'license' => 'AGPL-3.0',
        'year' => 2026,
    ],

    /*
    | Demonstration: when true, the fictitious organisation is loaded by the
    | seeder and can be reset (php artisan edrms:demo-reset). Set to false
    | for an installation that must never be wiped.
    */
    'demo' => filter_var(env('EDRMS_DEMO', true), FILTER_VALIDATE_BOOL),

    /*
    | Load the common classification scheme and retention schedule of the
    | National Records and Archives Authority of Oman at installation.
    | false: generic profile (function / activity / transaction), empty scheme.
    */
    'nraa_scheme' => filter_var(env('EDRMS_NRAA_SCHEME', true), FILTER_VALIDATE_BOOL),

    /*
    | First administrator account, created or updated by the seeder.
    */
    'admin' => [
        'name' => env('EDRMS_ADMIN_NAME', 'Administrator'),
        'email' => env('EDRMS_ADMIN_EMAIL', 'admin@example.org'),
        'password' => env('EDRMS_ADMIN_PASSWORD', 'ChangeMe-2026!'),
    ],

    /*
    | Prefix of the unique identifier given to every captured document,
    | e.g. EDC-2026-000042 (ISO 15489-1, capture; MoReq2010, record service).
    */
    'identifier_prefix' => env('EDRMS_ID_PREFIX', 'EDC'),

    /*
    | Confidentiality levels (index = level). A user sees a document only if
    | the document level is <= the user's clearance (ISO/IEC 27001 access control).
    */
    'confidentiality' => [
        0 => 'Public',
        1 => 'Internal',
        2 => 'Confidential',
        3 => 'Secret',
    ],

    /*
    | Model roles (MoReq2010, model role service). A user may hold several roles.
    */
    'roles' => [
        'admin' => 'System administrator',
        'records_manager' => 'Records manager',
        'archivist' => 'Archivist',
        'unit_head' => 'Unit head',
        'agent' => 'Agent',
        'registry_clerk' => 'Registry clerk',
        'auditor' => 'Auditor',
        'observer' => 'Observer (student)',
    ],

    /*
    | Abilities granted to each role. The admin never receives the ability to
    | alter the audit trail: no such ability exists in the system.
    */
    'abilities' => [
        'org.manage' => ['admin'],
        'users.manage' => ['admin'],
        'settings.manage' => ['admin'],
        'classification.manage' => ['admin', 'records_manager'],
        'doctypes.manage' => ['admin', 'records_manager'],
        'folders.create' => ['admin', 'records_manager', 'unit_head', 'agent'],
        'folders.close' => ['admin', 'records_manager', 'unit_head'],
        'folders.semi_active' => ['admin', 'records_manager', 'archivist'],
        'documents.create' => ['admin', 'records_manager', 'unit_head', 'agent', 'registry_clerk'],
        'documents.declare' => ['records_manager', 'unit_head', 'agent'],
        'documents.view_all_units' => ['admin', 'records_manager', 'archivist', 'auditor'],
        'audit.view' => ['admin', 'records_manager', 'auditor'],
        'audit.verify' => ['admin', 'records_manager', 'auditor'],
        'retention.manage' => ['admin', 'records_manager'],
        // The assistant only suggests; its supervisors see every decision, export them and provide its examples.
        'assistant.use' => ['admin', 'records_manager', 'archivist', 'unit_head', 'agent', 'registry_clerk', 'observer'],
        'assistant.supervise' => ['admin', 'records_manager', 'archivist'],
        'mail.register' => ['admin', 'records_manager', 'registry_clerk'],
        'mail.view_all' => ['admin', 'records_manager', 'registry_clerk', 'auditor'],
        'workflow.manage' => ['admin', 'records_manager'],
        'holds.manage' => ['admin', 'records_manager', 'archivist'],
        'disposition.view' => ['admin', 'records_manager', 'archivist', 'auditor', 'observer'],
        'disposition.propose' => ['admin', 'records_manager'],
        'disposition.approve' => ['admin', 'archivist'],
        'disposition.execute' => ['admin', 'records_manager', 'archivist'],
    ],

    /*
    | Classification profiles: names of the levels of the scheme. Any depth is
    | allowed; levels beyond the list are called "Level n". 'nraa' follows the
    | common classification scheme of the National Records and Archives
    | Authority of Oman (2012): 1000, 1100, 1110, 1111, n/1111.
    | specific_start: first code of the organisation-specific functions.
    */
    'classification_profiles' => [
        'nraa' => [
            'label' => 'NRAA Oman (5 levels)',
            'specific_start' => 5000,
            'levels' => [
                1 => ['en' => 'Main class', 'fr' => 'Classe principale', 'ar' => 'صنف رئيسي', 'folders' => false],
                2 => ['en' => 'Sub-class', 'fr' => 'Sous-classe', 'ar' => 'صنف فرعي', 'folders' => false],
                3 => ['en' => 'Main division', 'fr' => 'Division principale', 'ar' => 'قسم رئيسي', 'folders' => true],
                4 => ['en' => 'Sub-division', 'fr' => 'Sous-division', 'ar' => 'قسم فرعي', 'folders' => true],
                5 => ['en' => 'Branch', 'fr' => 'Subdivision', 'ar' => 'تفريع', 'folders' => true],
            ],
            'reference_pattern' => '{code}/{serial}/{year}',
        ],
        'generic' => [
            'label' => 'Function / activity / transaction',
            'specific_start' => null,
            'levels' => [
                1 => ['en' => 'Function', 'fr' => 'Fonction', 'ar' => 'وظيفة', 'folders' => false],
                2 => ['en' => 'Activity', 'fr' => 'Activité', 'ar' => 'نشاط', 'folders' => true],
                3 => ['en' => 'Transaction', 'fr' => 'Opération', 'ar' => 'معاملة', 'folders' => true],
            ],
            'reference_pattern' => '{code}/{year}/{serial:3}',
        ],
    ],

    /*
    | Final disposition codes of the retention schedule (NRAA notation).
    */
    /*
    | Mail register (M5): numbering, channels, priorities with the default time
    | allowed for a reply, and routing instructions.
    */
    'mail' => [
        'channels' => ['post', 'email', 'hand', 'fax', 'portal', 'internal'],
        'priorities' => ['normal' => 14, 'urgent' => 5, 'very_urgent' => 2],
        'instructions' => ['action', 'reply', 'opinion', 'information'],
    ],

    'dispositions' => [
        'permanent' => ['en' => 'Permanent (transfer to the national archives)', 'fr' => 'Conservation définitive (versement)', 'ar' => 'حفظ دائم', 'abbr' => 'ح.د'],
        'review' => ['en' => 'Review / selection', 'fr' => 'Tri / sélection', 'ar' => 'انتقاء', 'abbr' => 'إن'],
        'destroy' => ['en' => 'Destruction', 'fr' => 'Destruction', 'ar' => 'إتلاف', 'abbr' => 'إت'],
    ],

    /*
    | Storage of files. 'records' is a Laravel filesystem disk kept outside the
    | public web folder. Point it to S3/MinIO later without changing any module.
    */
    'storage_disk' => env('EDRMS_STORAGE_DISK', 'records'),

    /*
    | Formats recommended for long-term preservation (ISO 19005 PDF/A, open formats).
    | Other formats are accepted but flagged at capture.
    */
    'preservation_formats' => ['pdf', 'txt', 'csv', 'xml', 'odt', 'ods', 'png', 'tif', 'tiff', 'jpg', 'jpeg'],

    'max_upload_kb' => (int) env('EDRMS_MAX_UPLOAD_KB', 20480),

    /*
    | Pluggable engines (see app/Contracts). Silver hosting: database search,
    | no OCR. A better plan: 'meilisearch', 'tesseract', etc.
    */
    'drivers' => [
        'search' => env('EDRMS_SEARCH_DRIVER', 'database'),
        'ocr' => env('EDRMS_OCR_DRIVER', 'none'),
        'assistant' => env('EDRMS_ASSISTANT_DRIVER', 'local'),
    ],

    'locales' => [
        'en' => ['name' => 'English', 'dir' => 'ltr'],
        'fr' => ['name' => 'Français', 'dir' => 'ltr'],
        'ar' => ['name' => 'العربية', 'dir' => 'rtl'],
    ],

    /*
    | Modules that can be switched on and off from the administration.
    | Phase 1 delivers organisation, classification, capture, audit, admin.
    */
    'modules' => [
        'organisation' => ['phase' => 1, 'label' => 'M1 Organisation'],
        'classification' => ['phase' => 1, 'label' => 'M2 Classification scheme'],
        'retention' => ['phase' => 2, 'label' => 'M3 Retention schedule and disposition'],
        'capture' => ['phase' => 1, 'label' => 'M4 Capture and declaration'],
        'mail' => ['phase' => 3, 'label' => 'M5 Incoming and outgoing mail'],
        'workflow' => ['phase' => 3, 'label' => 'M6 Workflow'],
        'documents' => ['phase' => 2, 'label' => 'M7 Document management'],
        'records' => ['phase' => 2, 'label' => 'M8 Records management'],
        'evidence' => ['phase' => 1, 'label' => 'M9 Security and evidence'],
        'search' => ['phase' => 4, 'label' => 'M10 Search and reports'],
        'transfer' => ['phase' => 4, 'label' => 'M11 Transfer and export'],
        'admin' => ['phase' => 1, 'label' => 'M12 Administration'],
        'assistant' => ['phase' => 1, 'label' => 'M13 Classification assistant'],
    ],
];
