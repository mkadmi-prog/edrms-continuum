<?php

namespace Database\Seeders;

use App\Models\ClassificationNode;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Folder;
use App\Models\OrgUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use App\Support\SimplePdf;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Fictitious demonstration organisation: "Continuum Regional Water Authority".
 * Every name, person and document is invented. Actions are replayed over the
 * past months so that the audit trail tells a realistic story.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'demo2026';

    private Carbon $start;

    private AuditTrail $audit;

    private DocumentCapture $capture;

    /** @var array<string,User> */
    private array $users = [];

    public function run(AuditTrail $audit, DocumentCapture $capture): void
    {
        $this->audit = $audit;
        $this->capture = $capture;
        $this->start = now()->subMonths(10)->startOfMonth()->setTime(8, 30);

        $this->as(null, 0, fn () => $this->audit->record('system.demo_seeded', null, ['organisation' => 'Continuum Regional Water Authority'], 'Demonstration'));

        $units = $this->units();
        $this->users($units);
        $nodes = $this->classification($units);
        $types = $this->documentTypes();
        $this->foldersAndDocuments($units, $nodes, $types);

        Carbon::setTestNow();
        Auth::logout();
    }

    /** Runs an action as a given user at start + $days (+ a few hours). */
    private function as(?string $email, float $days, Closure $action): mixed
    {
        Carbon::setTestNow($this->start->copy()->addMinutes((int) round($days * 24 * 60)));
        $email ? Auth::setUser($this->users[$email]) : Auth::logout();

        return $action();
    }

    private function units(): array
    {
        $rows = [
            ['DG', null, 'General Directorate', 'Direction générale', 'المديرية العامة'],
            ['LEG', 'DG', 'Legal Affairs', 'Affaires juridiques', 'الشؤون القانونية'],
            ['REC', 'DG', 'Records Office', 'Bureau des archives courantes', 'مكتب إدارة الوثائق'],
            ['ADM', null, 'Administration and Finance', 'Administration et finances', 'الإدارة والمالية'],
            ['FIN', 'ADM', 'Finance', 'Finances', 'المالية'],
            ['HR', 'ADM', 'Human Resources', 'Ressources humaines', 'الموارد البشرية'],
            ['OPS', null, 'Water Operations', 'Exploitation de l\'eau', 'عمليات المياه'],
            ['NET', 'OPS', 'Network Maintenance', 'Maintenance du réseau', 'صيانة الشبكة'],
            ['QUA', 'OPS', 'Water Quality Laboratory', 'Laboratoire de qualité de l\'eau', 'مختبر جودة المياه'],
            ['MTR', 'OPS', 'Meter Installation Programme', 'Programme d\'installation des compteurs', 'برنامج تركيب العدادات'],
        ];
        $units = [];
        foreach ($rows as [$code, $parent, $en, $fr, $ar]) {
            $units[$code] = OrgUnit::query()->create([
                'code' => $code, 'name_en' => $en, 'name_fr' => $fr, 'name_ar' => $ar,
                'parent_id' => $parent ? $units[$parent]->id : null,
            ]);
            $this->as(null, 0.01, fn () => $this->audit->record('org_unit.created', $units[$code], ['code' => $code]));
        }
        // A unit dissolved at the end of its programme: kept as producer of its records.
        $units['MTR']->forceFill(['dissolved_on' => $this->start->copy()->addDays(120)->toDateString(), 'description' => 'Temporary unit, dissolved when the programme ended.'])->save();

        return $units;
    }

    private function users(array $units): void
    {
        $rows = [
            ['records.manager', 'Salma Al-Rashdi', 'Records manager', 'REC', ['records_manager'], 3],
            ['archivist', 'Karim Belhaj', 'Archivist', 'REC', ['archivist'], 2],
            ['head.hr', 'Noura Al-Balushi', 'Head of Human Resources', 'HR', ['unit_head'], 2],
            ['agent.hr', 'Youssef Mansour', 'HR officer', 'HR', ['agent'], 2],
            ['agent.fin', 'Leila Haddad', 'Accountant', 'FIN', ['agent'], 1],
            ['agent.net', 'Omar Al-Habsi', 'Maintenance engineer', 'NET', ['agent'], 1],
            ['registry', 'Amal Trabelsi', 'Registry clerk', 'DG', ['registry_clerk'], 1],
            ['auditor', 'David Morel', 'Internal auditor', 'DG', ['auditor'], 3],
            ['student', 'Student (observer)', 'Student', null, ['observer'], 1],
        ];
        $roles = Role::query()->pluck('id', 'key');
        foreach ($rows as [$login, $name, $job, $unit, $roleKeys, $clearance]) {
            $email = $login.'@demo.edrms';
            $user = User::query()->create([
                'name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'job_title' => $job,
                'org_unit_id' => $unit ? $units[$unit]->id : null, 'clearance' => $clearance, 'is_active' => true, 'locale' => 'en',
            ]);
            $user->roles()->sync($roles->only($roleKeys)->values());
            $this->users[$email] = $user;
            $this->as(null, 0.02, fn () => $this->audit->record('user.created', $user, ['roles' => $roleKeys, 'clearance' => $clearance]));
        }
        $units['HR']->forceFill(['head_user_id' => $this->users['head.hr@demo.edrms']->id])->save();
        $units['REC']->forceFill(['head_user_id' => $this->users['records.manager@demo.edrms']->id])->save();
    }

    private function classification(array $units): array
    {
        // [code, en, fr, ar, unit, confidentiality, children]
        $scheme = [
            ['GOV', 'Governance and management', 'Gouvernance et direction', 'الحوكمة والإدارة', 'DG', 1, [
                ['GOV.01', 'Board and executive meetings', 'Réunions du conseil et de la direction', 'اجتماعات المجلس والإدارة التنفيذية', 'DG', 1, [
                    ['GOV.01.01', 'Board of directors meetings', 'Réunions du conseil d\'administration', 'اجتماعات مجلس الإدارة', 'DG', 1, []],
                    ['GOV.01.02', 'Executive committee meetings', 'Réunions du comité de direction', 'اجتماعات اللجنة التنفيذية', 'DG', 1, []],
                ]],
                ['GOV.02', 'Strategic planning', 'Planification stratégique', 'التخطيط الاستراتيجي', 'DG', 1, []],
            ]],
            ['HR', 'Human resources management', 'Gestion des ressources humaines', 'إدارة الموارد البشرية', 'HR', 1, [
                ['HR.01', 'Recruitment', 'Recrutement', 'التوظيف', 'HR', 1, [
                    ['HR.01.01', 'Job vacancies and applications', 'Offres d\'emploi et candidatures', 'الوظائف الشاغرة والطلبات', 'HR', 2, []],
                    ['HR.01.02', 'Selection interviews', 'Entretiens de sélection', 'مقابلات الاختيار', 'HR', 2, []],
                ]],
                ['HR.02', 'Personnel files', 'Dossiers du personnel', 'ملفات الموظفين', 'HR', 2, []],
                ['HR.03', 'Training', 'Formation', 'التدريب', 'HR', 1, []],
            ]],
            ['FIN', 'Financial management', 'Gestion financière', 'الإدارة المالية', 'FIN', 1, [
                ['FIN.01', 'Budget', 'Budget', 'الميزانية', 'FIN', 1, []],
                ['FIN.02', 'Procurement', 'Achats', 'المشتريات', 'FIN', 1, [
                    ['FIN.02.01', 'Tenders', 'Appels d\'offres', 'المناقصات', 'FIN', 1, []],
                    ['FIN.02.02', 'Purchase orders and invoices', 'Bons de commande et factures', 'أوامر الشراء والفواتير', 'FIN', 1, []],
                ]],
                ['FIN.03', 'Accounting', 'Comptabilité', 'المحاسبة', 'FIN', 1, []],
            ]],
            ['LEG', 'Legal affairs', 'Affaires juridiques', 'الشؤون القانونية', 'LEG', 1, [
                ['LEG.01', 'Contracts and agreements', 'Contrats et conventions', 'العقود والاتفاقيات', 'LEG', 1, []],
                ['LEG.02', 'Litigation', 'Contentieux', 'المنازعات', 'LEG', 2, []],
            ]],
            ['OPS', 'Water supply operations', 'Exploitation du service de l\'eau', 'عمليات إمداد المياه', 'OPS', 0, [
                ['OPS.01', 'Network maintenance', 'Maintenance du réseau', 'صيانة الشبكة', 'NET', 0, [
                    ['OPS.01.01', 'Planned maintenance', 'Maintenance planifiée', 'الصيانة المجدولة', 'NET', 0, []],
                    ['OPS.01.02', 'Incident repairs', 'Réparations d\'incidents', 'إصلاح الأعطال', 'NET', 0, []],
                ]],
                ['OPS.02', 'Water quality monitoring', 'Contrôle de la qualité de l\'eau', 'مراقبة جودة المياه', 'QUA', 0, []],
                ['OPS.03', 'Meter installation programme', 'Programme d\'installation des compteurs', 'برنامج تركيب العدادات', 'MTR', 0, []],
            ]],
            ['REC', 'Records and information management', 'Gestion de l\'information et des records', 'إدارة الوثائق والمعلومات', 'REC', 1, [
                ['REC.01', 'Records policy and procedures', 'Politique et procédures', 'السياسات والإجراءات', 'REC', 1, []],
                ['REC.02', 'Classification and retention tools', 'Outils de classification et de conservation', 'أدوات التصنيف ومدد الحفظ', 'REC', 1, []],
            ]],
        ];

        $nodes = [];
        $order = 0;
        $walk = function (array $items, ?ClassificationNode $parent) use (&$walk, &$nodes, &$order, $units) {
            foreach ($items as [$code, $en, $fr, $ar, $unit, $conf, $children]) {
                $node = $this->as('records.manager@demo.edrms', 1 + $order * 0.02, function () use ($code, $en, $fr, $ar, $unit, $conf, $parent, $units, &$order) {
                    $level = $parent ? $parent->childLevel() : 'function';
                    $node = ClassificationNode::query()->create([
                        'parent_id' => $parent?->id, 'code' => $code, 'level' => $level,
                        'title_en' => $en, 'title_fr' => $fr, 'title_ar' => $ar,
                        'org_unit_id' => $units[$unit]->id, 'confidentiality' => $conf, 'sort_order' => $order,
                    ]);
                    $this->audit->record('classification.created', $node, ['code' => $code, 'level' => $level]);

                    return $node;
                });
                $order++;
                $nodes[$code] = $node;
                $walk($children, $node);
            }
        };
        $walk($scheme, null);

        $nodes['HR.01.02']->forceFill(['scope_note' => 'Interview grids, panel reports and scoring sheets. Applications themselves go under HR.01.01.'])->save();
        $nodes['GOV.01.01']->forceFill(['description' => 'Agendas, minutes and resolutions of the board of directors.'])->save();

        // The meter programme ended: its heading is closed, never deleted.
        $this->as('records.manager@demo.edrms', 125, function () use ($nodes) {
            $nodes['OPS.03']->forceFill(['closed_at' => now(), 'closed_reason' => 'Programme completed; unit dissolved.'])->save();
            $this->audit->record('classification.closed', $nodes['OPS.03'], ['reason' => 'Programme completed; unit dissolved.']);
        });

        return $nodes;
    }

    private function documentTypes(): array
    {
        $rows = [
            ['MIN', 'Minutes', 'Procès-verbal', 'محضر اجتماع', [['meeting_date', 'Meeting date', 'date', true], ['chair', 'Chair', 'text', true], ['attendees', 'Attendees', 'textarea', false]]],
            ['CON', 'Contract', 'Contrat', 'عقد', [['counterparty', 'Counterparty', 'text', true], ['contract_value', 'Value (OMR)', 'number', false], ['start_date', 'Start date', 'date', true], ['end_date', 'End date', 'date', false]]],
            ['INV', 'Invoice', 'Facture', 'فاتورة', [['supplier', 'Supplier', 'text', true], ['invoice_number', 'Invoice number', 'text', true], ['amount', 'Amount (OMR)', 'number', true]]],
            ['LET', 'Letter', 'Lettre', 'رسالة', [['sender', 'Sender', 'text', true], ['recipient', 'Recipient', 'text', true], ['reference', 'Reference', 'text', false]]],
            ['REP', 'Report', 'Rapport', 'تقرير', [['period', 'Period covered', 'text', false]]],
            ['APP', 'Job application', 'Candidature', 'طلب توظيف', [['candidate', 'Candidate', 'text', true], ['position', 'Position', 'text', true]]],
            ['POL', 'Policy or procedure', 'Politique ou procédure', 'سياسة أو إجراء', [['approved_by', 'Approved by', 'text', true], ['effective_date', 'Effective date', 'date', true]]],
        ];
        $types = [];
        foreach ($rows as [$code, $en, $fr, $ar, $fields]) {
            $types[$code] = $this->as('records.manager@demo.edrms', 2, function () use ($code, $en, $fr, $ar, $fields) {
                $type = DocumentType::query()->create([
                    'code' => $code, 'name_en' => $en, 'name_fr' => $fr, 'name_ar' => $ar, 'is_active' => true,
                    'fields' => array_map(fn ($f) => ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'required' => $f[3]], $fields),
                ]);
                $this->audit->record('document_type.created', $type, ['code' => $code], $code);

                return $type;
            });
        }

        return $types;
    }

    private function foldersAndDocuments(array $units, array $nodes, array $types): void
    {
        // [key, heading, unit, title, confidentiality, opener, day opened, day closed|null]
        $folders = [
            ['board', 'GOV.01.01', 'DG', 'Board of directors meetings, current year', 1, 'registry', 5, null],
            ['policy', 'REC.01', 'REC', 'Records management policy', 1, 'records.manager', 6, null],
            ['vacancy', 'HR.01.01', 'HR', 'Recruitment of a records officer', 2, 'agent.hr', 30, null],
            ['interviews', 'HR.01.02', 'HR', 'Interviews for the records officer post', 2, 'head.hr', 60, null],
            ['training', 'HR.03', 'HR', 'Training plan, current year', 1, 'agent.hr', 12, null],
            ['tender', 'FIN.02.01', 'FIN', 'Tender for leak detection equipment', 1, 'agent.fin', 40, null],
            ['invoices', 'FIN.02.02', 'FIN', 'Supplier invoices, first semester', 1, 'agent.fin', 15, 190],
            ['contract', 'LEG.01', 'LEG', 'Maintenance contract with AquaServ LLC', 1, 'records.manager', 70, null],
            ['planned', 'OPS.01.01', 'NET', 'Planned maintenance of the northern network', 0, 'agent.net', 20, null],
            ['incident', 'OPS.01.02', 'NET', 'Burst main repair, Al Khuwair district', 0, 'agent.net', 95, 110],
            ['meters', 'OPS.03', 'MTR', 'Meter installation, phase 1', 0, 'agent.net', 8, 118],
        ];
        $f = [];
        foreach ($folders as [$key, $heading, $unit, $title, $conf, $opener, $day, $closed]) {
            $f[$key] = $this->as($opener.'@demo.edrms', $day, function () use ($heading, $unit, $title, $conf, $nodes, $units) {
                $prefix = $heading.'/'.now()->format('Y').'/';
                $n = Folder::query()->where('reference', 'like', $prefix.'%')->count() + 1;
                $folder = Folder::query()->create([
                    'reference' => $prefix.str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'title' => $title,
                    'classification_node_id' => $nodes[$heading]->id, 'org_unit_id' => $units[$unit]->id,
                    'confidentiality' => $conf, 'opened_by' => Auth::id(), 'opened_on' => now()->toDateString(),
                ]);
                $this->audit->record('folder.opened', $folder, ['heading' => $heading]);

                return $folder;
            });
        }

        // [folder, type, title, creator, day, format, metadata, declarer|null, confidentiality]
        $documents = [
            ['policy', 'POL', 'Records management policy, version 1.0', 'records.manager', 7, 'pdf', ['approved_by' => 'Director General', 'effective_date' => '+0'], 'records.manager', 1],
            ['policy', 'POL', 'Procedure for declaring records', 'records.manager', 9, 'pdf', ['approved_by' => 'Director General', 'effective_date' => '+0'], 'records.manager', 1],
            ['policy', 'REP', 'Records survey of the Finance unit', 'records.manager', 26, 'pdf', ['period' => 'Last two years'], null, 1],
            ['board', 'MIN', 'Minutes of the board meeting of January', 'registry', 18, 'pdf', ['meeting_date' => '-2', 'chair' => 'Chairman of the board', 'attendees' => '7 directors, the Director General, the Board secretary'], 'records.manager', 1],
            ['board', 'MIN', 'Minutes of the board meeting of April', 'registry', 100, 'pdf', ['meeting_date' => '-3', 'chair' => 'Chairman of the board'], 'records.manager', 1],
            ['board', 'MIN', 'Draft minutes of the board meeting of July', 'registry', 190, 'rtf', ['meeting_date' => '-4'], null, 1],
            ['vacancy', 'REP', 'Job description: records officer', 'agent.hr', 31, 'pdf', ['period' => '2026'], 'head.hr', 1],
            ['vacancy', 'APP', 'Application of candidate A. Al-Saadi', 'agent.hr', 45, 'pdf', ['candidate' => 'A. Al-Saadi', 'position' => 'Records officer'], 'agent.hr', 2],
            ['vacancy', 'APP', 'Application of candidate M. Ben Salem', 'agent.hr', 47, 'pdf', ['candidate' => 'M. Ben Salem', 'position' => 'Records officer'], 'agent.hr', 2],
            ['interviews', 'REP', 'Interview panel report', 'head.hr', 64, 'pdf', ['period' => 'Interview week'], 'head.hr', 2],
            ['training', 'REP', 'Annual training plan', 'agent.hr', 14, 'csv', ['period' => 'Current year'], 'head.hr', 1],
            ['training', 'LET', 'Invitation to the ISO 15489 workshop', 'agent.hr', 150, 'txt', ['sender' => 'HR', 'recipient' => 'All unit heads'], null, 1],
            ['tender', 'REP', 'Tender specifications: leak detection equipment', 'agent.fin', 41, 'pdf', ['period' => ''], 'agent.fin', 1],
            ['tender', 'LET', 'Clarification request from a bidder', 'agent.fin', 55, 'pdf', ['sender' => 'HydroTech Gulf', 'recipient' => 'Procurement committee', 'reference' => 'HTG/2026/14'], 'agent.fin', 1],
            ['tender', 'REP', 'Bid evaluation (working draft)', 'agent.fin', 80, 'rtf', [], null, 1],
            ['invoices', 'INV', 'Invoice 2026-0113, pipes and fittings', 'agent.fin', 16, 'pdf', ['supplier' => 'Gulf Pipes Trading', 'invoice_number' => '2026-0113', 'amount' => '4820.5'], 'agent.fin', 1],
            ['invoices', 'INV', 'Invoice 778, chlorine supply', 'agent.fin', 72, 'pdf', ['supplier' => 'PureChem Oman', 'invoice_number' => '778', 'amount' => '1260'], 'agent.fin', 1],
            ['invoices', 'INV', 'Invoice A-5521, vehicle rental', 'agent.fin', 160, 'pdf', ['supplier' => 'Desert Fleet', 'invoice_number' => 'A-5521', 'amount' => '900'], 'agent.fin', 1],
            ['contract', 'CON', 'Maintenance contract AquaServ LLC (signed)', 'records.manager', 71, 'pdf', ['counterparty' => 'AquaServ LLC', 'contract_value' => '96000', 'start_date' => '+10', 'end_date' => '+375'], 'records.manager', 1],
            ['planned', 'REP', 'Northern network inspection report, Q1', 'agent.net', 85, 'pdf', ['period' => 'Q1'], 'agent.net', 0],
            ['planned', 'REP', 'Northern network inspection report, Q2', 'agent.net', 175, 'pdf', ['period' => 'Q2'], null, 0],
            ['incident', 'REP', 'Incident report: burst main, Al Khuwair', 'agent.net', 96, 'pdf', ['period' => 'Incident day'], 'agent.net', 0],
            ['incident', 'LET', 'Notice to residents about water interruption', 'agent.net', 96.2, 'pdf', ['sender' => 'Water Operations', 'recipient' => 'Residents of Al Khuwair'], 'agent.net', 0],
            ['meters', 'REP', 'Meter installation progress report', 'agent.net', 60, 'pdf', ['period' => 'Phase 1'], 'agent.net', 0],
        ];

        foreach ($documents as $i => [$fk, $type, $title, $creator, $day, $format, $meta, $declarer, $conf]) {
            $folder = $f[$fk];
            $document = $this->as($creator.'@demo.edrms', $day, function () use ($folder, $types, $type, $title, $meta, $conf, $format, $i) {
                $date = now()->copy()->subDays(1);
                $meta = array_map(fn ($v) => is_string($v) && preg_match('/^[+-]\d+$/', $v) ? $date->copy()->addDays((int) $v)->toDateString() : $v, $meta);
                $meta = array_filter($meta, fn ($v) => $v !== '' && $v !== null);
                $document = Document::query()->create([
                    'uuid' => (string) Str::uuid(), 'identifier' => DocumentCapture::nextIdentifier(),
                    'title' => $title, 'folder_id' => $folder->id, 'document_type_id' => $types[$type]->id,
                    'org_unit_id' => $folder->org_unit_id, 'created_by' => Auth::id(), 'author' => Auth::user()->name,
                    'document_date' => $date->toDateString(), 'language' => 'en',
                    'keywords' => strtolower($types[$type]->name_en),
                    'confidentiality' => max($conf, $folder->confidentiality), 'metadata' => $meta,
                    'description' => 'Fictitious document generated for the demonstration.',
                ]);
                $this->audit->record('document.captured', $document, ['folder' => $folder->reference, 'type' => $type]);
                [$path, $name] = $this->makeFile($document, $format, $i);
                $this->capture->addVersion($document, $path, 'Initial capture', $name);
                @unlink($path);

                return $document;
            });

            if ($declarer) {
                $this->as($declarer.'@demo.edrms', $day + 2.1, function () use ($document) {
                    $document->refresh();
                    $version = $document->currentVersion;
                    $document->forceFill(['status' => Document::RECORD, 'declared_at' => now(), 'declared_by' => Auth::id()])->save();
                    $this->audit->record('document.declared_record', $document, ['version' => $version->version, 'sha256' => $version->sha256]);
                });
            }
        }

        // A second version of a draft, then a check of integrity by the auditor.
        $this->as('registry@demo.edrms', 195, function () use ($f) {
            $draft = $f['board']->documents()->where('status', Document::DRAFT)->first();
            [$path, $name] = $this->makeFile($draft, 'rtf', 99, 'Revised after comments of the Director General.');
            $this->capture->addVersion($draft, $path, 'Revised after comments', $name);
            @unlink($path);
        });

        foreach ($folders as [$key, , , , , , , $closed]) {
            if ($closed) {
                $this->as('records.manager@demo.edrms', $closed, function () use ($f, $key) {
                    $f[$key]->forceFill(['closed_on' => now()->toDateString(), 'closed_by' => Auth::id()])->save();
                    $this->audit->record('folder.closed', $f[$key]);
                });
            }
        }

        $this->as('auditor@demo.edrms', 200, function () {
            $result = $this->audit->verify();
            $this->audit->record('audit.verified', null, $result, 'Audit trail');
        });
    }

    /** @return array{0:string,1:string} temporary path and file name */
    private function makeFile(Document $document, string $format, int $seed, string $extra = ''): array
    {
        $lines = [
            'Continuum Regional Water Authority (fictitious organisation)',
            'Identifier: '.$document->identifier,
            'Date: '.$document->document_date?->toDateString(),
            '',
            'This document was generated for the EDRMS-Continuum demonstration.',
            'It contains no real information about any person or organisation.',
            '',
            'Subject: '.$document->title,
        ];
        if ($extra) {
            $lines[] = $extra;
        }
        $slug = Str::slug(Str::limit($document->title, 50, ''));
        $path = tempnam(sys_get_temp_dir(), 'edrms');

        switch ($format) {
            case 'pdf':
                file_put_contents($path, SimplePdf::make($document->title, $lines));

                return [$path, $slug.'.pdf'];
            case 'csv':
                file_put_contents($path, "course,unit,month,participants\nISO 15489 fundamentals,REC,March,12\nUsing the EDRMS,ALL,April,40\nDigital preservation basics,REC,June,8\nWorkplace safety,NET,September,22\n");

                return [$path, $slug.'.csv'];
            case 'rtf':
                $body = implode('\\par ', array_map(fn ($l) => str_replace(['\\', '{', '}'], ['\\\\', '\\{', '\\}'], $l), $lines));
                file_put_contents($path, '{\\rtf1\\ansi\\deff0{\\fonttbl{\\f0 Calibri;}}\\f0\\fs22 '.$body.'}');

                return [$path, $slug.'.rtf'];
            default:
                file_put_contents($path, implode("\n", $lines)."\n");

                return [$path, $slug.'.txt'];
        }
    }
}
