<?php

namespace Database\Seeders;

use App\Models\ClassificationLevel;
use App\Models\ClassificationNode;
use App\Models\DispositionBatch;
use App\Models\LegalHold;
use App\Models\MailItem;
use App\Models\RetentionRule;
use App\Services\Retention\DispositionService;
use App\Services\Retention\NraaImporter;
use App\Services\Retention\RetentionCalculator;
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

    /** Number of days between the start of the story and today. */
    private int $span = 300;

    private AuditTrail $audit;

    private DocumentCapture $capture;

    /** @var array<string,User> */
    private array $users = [];

    public function run(AuditTrail $audit, DocumentCapture $capture): void
    {
        $this->audit = $audit;
        $this->capture = $capture;
        $this->start = now()->subMonths(10)->startOfMonth()->setTime(8, 30);
        $this->span = (int) floor($this->start->diffInDays(now()));

        $this->as(null, 0, fn () => $this->audit->record('system.demo_seeded', null, ['organisation' => 'Continuum Regional Water Authority'], 'Demonstration'));

        $units = $this->units();
        $this->users($units);
        $nodes = $this->classification($units);
        $types = $this->documentTypes();
        $this->foldersAndDocuments($units, $nodes, $types);
        $this->lifecycle($units, $nodes, $types);
        $this->mailAndWorkflows($units, $types);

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
            ['director', 'Hilal Al-Maskari', 'Director General', 'DG', ['unit_head'], 3],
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
        $units['DG']->forceFill(['head_user_id' => $this->users['director@demo.edrms']->id])->save();
    }

    /**
     * The common scheme of the NRAA (1000-4000) is loaded, then the authority
     * adds its own function, from 5000: water supply operations.
     */
    private function classification(array $units): array
    {
        $this->as('records.manager@demo.edrms', 0.9, function () {
            if (config('edrms.nraa_scheme')) {
                app(NraaImporter::class)->import(true);
            } else {
                ClassificationLevel::applyProfile('nraa');
            }
        });

        // [code, en, fr, ar, unit, confidentiality, rule [active, semi, disposition], children]
        $scheme = [
            ['5000', 'Water supply operations', 'Exploitation du service de l\'eau', 'عمليات إمداد المياه', 'OPS', 0, null, [
                ['5100', 'Network maintenance', 'Maintenance du réseau', 'صيانة الشبكة', 'NET', 0, null, [
                    ['5110', 'Planned maintenance', 'Maintenance planifiée', 'الصيانة المجدولة', 'NET', 0, [2, 5, RetentionRule::DESTROY], []],
                    ['5120', 'Incident repairs', 'Réparations d\'incidents', 'إصلاح الأعطال', 'NET', 0, [1, 5, RetentionRule::REVIEW], []],
                ]],
                ['5200', 'Water quality monitoring', 'Contrôle de la qualité de l\'eau', 'مراقبة جودة المياه', 'QUA', 0, null, [
                    ['5210', 'Laboratory analyses', 'Analyses de laboratoire', 'التحاليل المخبرية', 'QUA', 0, [2, 10, RetentionRule::PERMANENT], []],
                ]],
                ['5300', 'Meter installation programme', 'Programme d\'installation des compteurs', 'برنامج تركيب العدادات', 'MTR', 0, null, [
                    ['5310', 'Meter installation works', 'Travaux d\'installation', 'أعمال تركيب العدادات', 'MTR', 0, [1, 5, RetentionRule::DESTROY], []],
                ]],
            ]],
        ];

        $nodes = ClassificationNode::query()->get()->keyBy('code')->all();
        $order = 0;
        $walk = function (array $items, ?ClassificationNode $parent) use (&$walk, &$nodes, &$order, $units) {
            foreach ($items as [$code, $en, $fr, $ar, $unit, $conf, $rule, $children]) {
                $node = $this->as('records.manager@demo.edrms', 1 + $order * 0.02, function () use ($code, $en, $fr, $ar, $unit, $conf, $parent, $units, $rule) {
                    $node = ClassificationNode::query()->create([
                        'parent_id' => $parent?->id, 'code' => $code, 'depth' => $parent ? $parent->depth + 1 : 1,
                        'origin' => ClassificationNode::SPECIFIC,
                        'title_en' => $en, 'title_fr' => $fr, 'title_ar' => $ar,
                        'org_unit_id' => $units[$unit]->id, 'confidentiality' => $conf,
                    ]);
                    $this->audit->record('classification.created', $node, ['code' => $code, 'depth' => $node->depth]);
                    if ($rule) {
                        $node->retentionRule()->create([
                            'rule_number' => '5.'.$code[1].'.'.$code[2], 'origin' => ClassificationNode::SPECIFIC,
                            'org_unit_id' => $units[$unit]->id, 'primary_copy' => true,
                            'active_years' => $rule[0], 'semi_active_years' => $rule[1], 'final_disposition' => $rule[2],
                            'source' => 'Retention schedule of the authority (fictitious), approved by the NRAA',
                        ]);
                        $this->audit->record('retention.rule_created', $node, ['active_years' => $rule[0], 'semi_active_years' => $rule[1], 'final_disposition' => $rule[2]]);
                    }

                    return $node;
                });
                $order++;
                $nodes[$code] = $node;
                $walk($children, $node);
            }
        };
        $walk($scheme, null);

        // English titles for the common headings used in the demonstration (the national scheme is in Arabic).
        $english = [
            '1211' => 'Board of directors meeting files', '1212' => 'Follow-up of board resolutions', '3/1116' => 'Chairing the board of directors',
            '1831' => 'Procedures for creating and registering records', '2/2131' => 'Vacancy announcements', '3/2131' => 'Written tests and interviews',
            '2511' => 'Preparing the training policy', '1481' => 'Tender announcements', '3613' => 'Purchase orders', '1751' => 'Maintenance contracts',
            '2141' => 'Personnel file of a permanent employee', '1752' => 'Maintenance of IT equipment', '1/2413' => 'Sick leave of up to 7 days',
            '3617' => 'Monthly bank reconciliations', '4431' => 'Vehicle documents', '4432' => 'Vehicle insurance',
        ];
        $this->as('records.manager@demo.edrms', 1.5, function () use ($english, $nodes) {
            foreach ($english as $code => $title) {
                if (isset($nodes[$code])) {
                    $nodes[$code]->forceFill(['title_en' => $title])->save();
                }
            }
            $this->audit->record('classification.translated', null, ['headings' => array_keys($english)], 'English titles');
        });

        // The meter programme ended: its heading is closed, never deleted.
        $this->as('records.manager@demo.edrms', 125, function () use ($nodes) {
            $ids = $nodes['5300']->branchIds();
            ClassificationNode::query()->whereIn('id', $ids)->update(['closed_at' => now(), 'closed_reason' => 'Programme completed; unit dissolved.']);
            $this->audit->record('classification.closed', $nodes['5300'], ['reason' => 'Programme completed; unit dissolved.', 'headings' => count($ids)]);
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
            ['board', '1211', 'DG', 'Board of directors meetings, current year', 1, 'registry', 5, null],
            ['policy', '1831', 'REC', 'Records management procedures manual', 1, 'records.manager', 6, null],
            ['vacancy', '2/2131', 'HR', 'Recruitment of a records officer: vacancy', 2, 'agent.hr', 30, null],
            ['interviews', '3/2131', 'HR', 'Recruitment of a records officer: tests and interviews', 2, 'head.hr', 60, null],
            ['training', '2511', 'HR', 'Training policy, current year', 1, 'agent.hr', 12, null],
            ['tender', '1481', 'FIN', 'Tender for leak detection equipment', 1, 'agent.fin', 40, null],
            ['invoices', '3613', 'FIN', 'Purchase orders and invoices, first semester', 1, 'agent.fin', 15, 190],
            ['contract', '1751', 'LEG', 'Maintenance contract with AquaServ LLC', 1, 'records.manager', 70, null],
            ['personnel', '2141', 'HR', 'Personnel file: Youssef Mansour (fictitious)', 2, 'head.hr', 3, null],
            ['planned', '5110', 'NET', 'Planned maintenance of the northern network', 0, 'agent.net', 20, null],
            ['incident', '5120', 'NET', 'Burst main repair, Al Khuwair district', 0, 'agent.net', 95, 110],
            ['meters', '5310', 'MTR', 'Meter installation, phase 1', 0, 'agent.net', 8, 118],
        ];
        $f = [];
        foreach ($folders as [$key, $heading, $unit, $title, $conf, $opener, $day, $closed]) {
            $f[$key] = $this->as($opener.'@demo.edrms', $day, function () use ($heading, $unit, $title, $conf, $nodes, $units) {
                $folder = Folder::query()->create([
                    'reference' => \App\Http\Controllers\FolderController::nextReference($nodes[$heading]), 'title' => $title,
                    'classification_node_id' => $nodes[$heading]->id, 'org_unit_id' => $units[$unit]->id,
                    'confidentiality' => $conf, 'opened_by' => Auth::id(), 'opened_on' => now()->toDateString(),
                ]);
                app(RetentionCalculator::class)->refresh($folder);
                $this->audit->record('folder.opened', $folder, ['heading' => $heading]);

                return $folder;
            });
        }

        // [folder, type, title, creator, day, format, metadata, declarer|null, confidentiality]
        $documents = [
            ['policy', 'POL', 'Records management policy, version 1.0', 'records.manager', 7, 'pdf', ['approved_by' => 'Director General', 'effective_date' => '+0'], 'records.manager', 1],
            ['policy', 'POL', 'Procedure for declaring records', 'records.manager', 9, 'pdf', ['approved_by' => 'Director General', 'effective_date' => '+0'], 'records.manager', 1],
            ['policy', 'REP', 'Records survey of the Finance unit', 'records.manager', 26, 'pdf', ['period' => 'Last two years'], null, 1],
            ['personnel', 'LET', 'Appointment decision', 'agent.hr', 4, 'pdf', ['sender' => 'Director General', 'recipient' => 'Y. Mansour', 'reference' => 'DG/APP/2026/031'], 'head.hr', 2],
            ['personnel', 'REP', 'Annual performance appraisal', 'head.hr', 180, 'pdf', ['period' => 'Last year'], 'head.hr', 2],
            ['board', 'MIN', 'Minutes of the board meeting of January', 'registry', 18, 'pdf', ['meeting_date' => '-2', 'chair' => 'Chairman of the board', 'attendees' => '7 directors, the Director General, the Board secretary'], 'records.manager', 1],
            ['board', 'MIN', 'Minutes of the board meeting of April', 'registry', 100, 'pdf', ['meeting_date' => '-3', 'chair' => 'Chairman of the board'], 'records.manager', 1],
            ['board', 'MIN', 'Draft minutes of the board meeting of July', 'registry', 190, 'rtf', ['meeting_date' => '-4'], null, 1],
            ['vacancy', 'REP', 'Job description: records officer', 'agent.hr', 31, 'pdf', ['period' => '2026'], 'head.hr', 1],
            ['vacancy', 'APP', 'Application of candidate A. Al-Saadi', 'agent.hr', 45, 'pdf', ['candidate' => 'A. Al-Saadi', 'position' => 'Records officer'], 'agent.hr', 2],
            ['vacancy', 'APP', 'Application of candidate M. Ben Salem', 'agent.hr', 47, 'pdf', ['candidate' => 'M. Ben Salem', 'position' => 'Records officer'], 'agent.hr', 2],
            ['interviews', 'REP', 'Interview panel report', 'head.hr', 64, 'pdf', ['period' => 'Interview week'], 'head.hr', 2],
            ['training', 'REP', 'Annual training plan', 'agent.hr', 14, 'csv', ['period' => 'Current year'], 'head.hr', 1],
            ['training', 'LET', 'Invitation to the ISO 15489 workshop', 'agent.hr', 150, 'txt', ['sender' => 'HR', 'recipient' => 'All unit heads'], null, 1],
            ['training', 'REP', 'Scanned attendance sheet, ISO 15489 workshop', 'agent.hr', 152, 'jpg', ['period' => 'Workshop day'], null, 1],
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
                    'title' => $title, 'folder_id' => $folder->id, 'classification_node_id' => $folder->classification_node_id, 'document_type_id' => $types[$type]->id,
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
                    app(RetentionCalculator::class)->refresh($f[$key]);
                    $this->audit->record('folder.closed', $f[$key], ['disposition_due_on' => $f[$key]->disposition_due_on?->toDateString()]);
                });
            }
        }

        $this->as('auditor@demo.edrms', 200, function () {
            $result = $this->audit->verify();
            $this->audit->record('audit.verified', null, $result, 'Audit trail');
        });
    }

    /**
     * Older paper folders, captured into the system when it went live, so
     * that the disposition can be practised: some are due for destruction,
     * one for review, one for transfer; one is under legal hold; one waits
     * for its starting event; one destruction has already been carried out.
     */
    private function lifecycle(array $units, array $nodes, array $types): void
    {
        $calculator = app(RetentionCalculator::class);
        // [key, heading, unit, title, confidentiality, opened, closed, event]
        $legacy = [
            ['it2017', '1752', 'ADM', 'Maintenance of IT equipment, 2017', 1, '2017-01-05', '2017-12-28', null],
            ['it2018', '1752', 'ADM', 'Maintenance of IT equipment, 2018', 1, '2018-01-04', '2018-12-27', null],
            ['it2021', '1752', 'ADM', 'Maintenance of IT equipment, 2021', 1, '2021-01-03', '2021-12-30', null],
            ['it2022', '1752', 'ADM', 'Maintenance of IT equipment, 2022', 1, '2022-01-04', '2022-12-29', null],
            ['it2023', '1752', 'ADM', 'Maintenance of IT equipment, 2023', 1, '2023-01-03', '2023-12-28', null],
            ['sick2019', '1/2413', 'HR', 'Short sick leave certificates, 2019', 2, '2019-01-02', '2019-12-30', null],
            ['resolutions', '1212', 'DG', 'Follow-up of board resolutions, 2010-2012', 1, '2010-02-01', '2012-12-20', null],
            ['chair2016', '3/1116', 'DG', 'Chairing of the board of directors, 2016', 1, '2016-01-10', '2016-12-29', null],
            ['bank2017', '3617', 'FIN', 'Monthly bank reconciliations, 2017', 1, '2017-01-31', '2017-12-31', null],
            ['tanker', '4431', 'ADM', 'Vehicle file: water tanker truck 4521 AB', 0, '2009-03-15', '2019-06-30', '2019-06-30'],
            ['tankerins', '4432', 'ADM', 'Insurance of the water tanker truck 4521 AB', 0, '2009-03-15', '2019-06-30', null],
        ];
        $f = [];
        foreach ($legacy as [$key, $code, $unit, $title, $conf, $opened, $closed, $event]) {
            $f[$key] = $this->as('records.manager@demo.edrms', 3 + count($f) * 0.05, function () use ($code, $unit, $title, $conf, $opened, $closed, $event, $nodes, $units, $calculator, $types) {
                $year = substr($opened, 0, 4);
                $n = Folder::query()->where('classification_node_id', $nodes[$code]->id)->whereYear('opened_on', $year)->count() + 1;
                $folder = Folder::query()->create([
                    'reference' => $code.'/'.$n.'/'.$year, 'title' => $title,
                    'description' => 'Paper folder digitised and captured when the system went live.',
                    'classification_node_id' => $nodes[$code]->id, 'org_unit_id' => $units[$unit]->id,
                    'confidentiality' => $conf, 'opened_by' => Auth::id(), 'opened_on' => $opened, 'trigger_event_on' => $event,
                ]);
                $document = Document::query()->create([
                    'uuid' => (string) Str::uuid(), 'identifier' => DocumentCapture::nextIdentifier(),
                    'title' => 'Digitised content: '.$title, 'folder_id' => $folder->id, 'classification_node_id' => $folder->classification_node_id, 'document_type_id' => $types['REP']->id,
                    'org_unit_id' => $folder->org_unit_id, 'created_by' => Auth::id(), 'author' => 'Former registry',
                    'document_date' => $closed, 'language' => 'en', 'confidentiality' => $conf,
                    'metadata' => ['period' => substr($opened, 0, 4).'-'.substr($closed, 0, 4)],
                    'description' => 'Fictitious document generated for the demonstration.',
                ]);
                [$path, $name] = $this->makeFile($document, 'pdf', 300 + $folder->id);
                $this->capture->addVersion($document, $path, 'Digitisation', $name);
                @unlink($path);
                $document->forceFill(['status' => Document::RECORD, 'declared_at' => now(), 'declared_by' => Auth::id()])->save();
                $folder->forceFill(['closed_on' => $closed, 'closed_by' => Auth::id()])->save();
                $calculator->refresh($folder);
                $this->audit->record('folder.migrated', $folder, ['opened_on' => $opened, 'closed_on' => $closed, 'disposition_due_on' => $folder->disposition_due_on?->toDateString()]);

                return $folder;
            });
        }

        // The 2021 folder already went to the intermediate repository; 2022 and 2023 wait for transfer.
        $this->as('records.manager@demo.edrms', 120, function () use ($f) {
            $ref = \App\Http\Controllers\FolderController::nextTransferReference();
            $f['it2021']->forceFill([
                'semi_active_on' => now()->toDateString(), 'semi_active_location' => 'Intermediate repository, room 2, shelf B',
                'semi_active_reference' => $ref, 'semi_active_by' => Auth::id(),
            ])->save();
            $this->audit->record('folder.transferred_semi_active', $f['it2021'], ['slip' => $ref, 'location' => 'Intermediate repository, room 2, shelf B']);
        });

        // An external audit of 2017: the bank reconciliations must be kept until it ends.
        $this->as('records.manager@demo.edrms', 140, function () use ($f) {
            $hold = LegalHold::query()->create([
                'reference' => LegalHold::nextReference(), 'title' => 'External audit of the 2017 accounts',
                'reason' => 'Request of the (fictitious) State audit office, letter SAO/2026/118: keep every 2017 financial record until the audit report is final.',
                'placed_by' => Auth::id(), 'placed_at' => now(),
            ]);
            $hold->folders()->attach($f['bank2017']->id);
            $this->audit->record('hold.placed', $hold, ['folders' => [$f['bank2017']->reference]], $hold->reference);
        });

        // A destruction already carried out: prepared, approved with the NRAA reference, executed.
        $service = app(DispositionService::class);
        $batch = $this->as('records.manager@demo.edrms', 150, function () use ($f, $service) {
            $batch = DispositionBatch::query()->create([
                'reference' => DispositionBatch::nextReference(DispositionBatch::DESTRUCTION), 'type' => DispositionBatch::DESTRUCTION,
                'justification' => 'Annual review: IT maintenance records whose retention expired.', 'created_by' => Auth::id(),
            ]);
            $this->audit->record('disposition.created', $batch, ['type' => $batch->type], $batch->reference);
            $service->addFolders($batch, [$f['it2017']->id]);
            $service->submit($batch, Auth::user());

            return $batch;
        });
        $this->as('archivist@demo.edrms', 158, fn () => $service->approve($batch, Auth::user(), 'NRAA approval 2026/014 (fictitious)'));
        $this->as('records.manager@demo.edrms', 160, fn () => $service->execute($batch->fresh(), Auth::user()));

        // A second list, submitted and waiting for the archivist: an exercise for the class.
        $this->as('records.manager@demo.edrms', 205, function () use ($f, $service) {
            $batch = DispositionBatch::query()->create([
                'reference' => DispositionBatch::nextReference(DispositionBatch::DESTRUCTION), 'type' => DispositionBatch::DESTRUCTION,
                'justification' => 'Records of 2018-2019 whose retention expired.', 'created_by' => Auth::id(),
            ]);
            $this->audit->record('disposition.created', $batch, ['type' => $batch->type], $batch->reference);
            $service->addFolders($batch, [$f['it2018']->id, $f['sick2019']->id]);
            $service->submit($batch, Auth::user());
        });

        $this->as(null, 206, fn () => $this->audit->record('retention.refreshed', null, ['folders' => $calculator->refreshAll()], 'Retention schedule'));
    }

    /**
     * Phase 3: the mail register and the approval circuits, so that a class
     * finds letters to route and file, a reply to dispatch, and tasks waiting
     * for the head of HR and for the Director General.
     */
    private function mailAndWorkflows(array $units, array $types): void
    {
        $last = $this->span;
        $folder = fn (string $code) => Folder::query()->whereHas('classification', fn ($q) => $q->where('code', $code))->whereNull('closed_on')->first();
        $mailService = app(\App\Services\Mail\MailService::class);
        $workflows = app(\App\Services\Workflow\WorkflowService::class);

        // Approval circuits.
        $templates = $this->as('records.manager@demo.edrms', 2.5, function () {
            $rows = [
                ['LETTER', 'Outgoing letter', 'Lettre sortante', 'رسالة صادرة', [
                    ['Review by the head of unit', 'Visa du chef d\'unité', 'مراجعة رئيس الوحدة', 'unit_head', 'review', 2],
                    ['Signature of the Director General', 'Signature du directeur général', 'توقيع المدير العام', 'unit_head:DG', 'sign', 3],
                ], true, true],
                ['APPROVAL', 'Internal approval', 'Approbation interne', 'اعتماد داخلي', [
                    ['Approval by the head of unit', 'Approbation du chef d\'unité', 'اعتماد رئيس الوحدة', 'unit_head', 'approve', 3],
                ], true, false],
                ['POLICY', 'Policy or procedure', 'Politique ou procédure', 'سياسة أو إجراء', [
                    ['Review by the archivist', 'Vérification par l\'archiviste', 'مراجعة أخصائي الأرشيف', 'role:archivist', 'review', 5],
                    ['Approval of the Director General', 'Approbation du directeur général', 'اعتماد المدير العام', 'unit_head:DG', 'approve', 5],
                ], true, false],
            ];
            $out = [];
            foreach ($rows as [$code, $en, $fr, $ar, $steps, $declare, $outgoing]) {
                $out[$code] = \App\Models\WorkflowTemplate::query()->create([
                    'code' => $code, 'name_en' => $en, 'name_fr' => $fr, 'name_ar' => $ar,
                    'steps' => array_map(fn ($s) => ['name_en' => $s[0], 'name_fr' => $s[1], 'name_ar' => $s[2], 'assignee' => $s[3], 'action' => $s[4], 'days' => $s[5]], $steps),
                    'declare_on_completion' => $declare, 'outgoing_on_completion' => $outgoing, 'is_active' => true,
                ]);
                $this->audit->record('workflow.template_created', $out[$code], ['steps' => count($steps)], $code);
            }

            return $out;
        });

        // Incoming mail, registered by the mail office.
        $incoming = [
            // key, day, correspondent, ref, subject, unit, assignee, priority, confidentiality, folder code, outcome
            ['labour', 25, 'Ministry of Labour, Recruitment Directorate (fictitious)', 'ML/REC/2026/118', 'Approval of the records officer post', 'HR', 'agent.hr', 'normal', 1, '2/2131', 'answer'],
            ['aquaserv', 70, 'AquaServ LLC (fictitious)', 'AQS/CT/2026/07', 'Signed maintenance contract, two copies', 'LEG', null, 'normal', 1, '1751', 'close'],
            ['residents', 120, 'Al Khuwair residents\' committee (fictitious)', null, 'Complaint about repeated water interruptions', 'NET', 'agent.net', 'urgent', 0, '5110', 'answer'],
            ['medical', 150, 'Royal Clinic (fictitious)', 'RC/2026/552', 'Medical certificate of an employee', 'HR', 'head.hr', 'normal', 2, '2141', 'close'],
            ['audit', 200, 'State audit office (fictitious)', 'SAO/2026/118', 'Request for the 2017 bank reconciliations', 'FIN', 'agent.fin', 'very_urgent', 1, null, 'open'],
            ['survey', $last - 20, 'National Records and Archives Authority', 'NRAA/SUR/2026/31', 'Annual records survey questionnaire', 'REC', 'records.manager', 'normal', 1, '1831', 'open'],
            ['conference', $last - 2, 'Gulf Water Association (fictitious)', 'GWA/2026/09', 'Invitation to the regional water conference', null, null, 'normal', 0, null, 'new'],
        ];
        $mail = [];
        foreach ($incoming as [$key, $day, $who, $ref, $subject, $unit, $assignee, $priority, $conf, $code, $outcome]) {
            $mail[$key] = $this->as('registry@demo.edrms', $day, function () use ($who, $ref, $subject, $unit, $assignee, $priority, $conf, $units, $mailService) {
                $pdf = $this->letterFile($subject, $who);
                $item = $mailService->registerIncoming([
                    'channel' => $ref ? 'post' : 'hand', 'correspondent' => $who, 'correspondent_reference' => $ref,
                    'letter_date' => now()->subDays(3)->toDateString(), 'subject' => $subject, 'priority' => $priority,
                    'confidentiality' => $conf, 'org_unit_id' => $unit ? $units[$unit]->id : null,
                    'assigned_to' => $assignee ? $this->users[$assignee.'@demo.edrms']->id : null, 'instruction' => 'action',
                ], $pdf, Auth::user());

                return $item;
            });
            if ($code && ($f = $folder($code))) {
                $handler = $assignee ?? 'records.manager';
                $this->as($handler.'@demo.edrms', $day + 1, fn () => $mailService->file($mail[$key], $f, Auth::user()));
            }
            if ($outcome === 'close') {
                $this->as(($assignee ?? 'records.manager').'@demo.edrms', $day + 2, fn () => $mailService->close($mail[$key], 'Filed; no reply needed.'));
            }
        }

        // Replies prepared by the units and dispatched by the mail office.
        foreach ([['labour', 'HR', 'agent.hr', 'Reply: publication of the vacancy', 8], ['residents', 'NET', 'agent.net', 'Reply: schedule of the network works', 4]] as [$key, $unit, $author, $subject, $after]) {
            $day = $incoming[array_search($key, array_column($incoming, 0))][1] + $after;
            $out = $this->as($author.'@demo.edrms', $day, fn () => $mailService->prepareOutgoing([
                'channel' => 'post', 'correspondent' => $mail[$key]->correspondent, 'letter_date' => now()->toDateString(),
                'subject' => $subject, 'priority' => 'normal', 'confidentiality' => $mail[$key]->confidentiality,
                'org_unit_id' => $units[$unit]->id, 'reply_to_id' => $mail[$key]->id,
                'folder_id' => $mail[$key]->folder_id, 'classification_node_id' => $mail[$key]->classification_node_id,
            ], $this->letterFile($subject, $mail[$key]->correspondent), Auth::user()));
            $this->as('registry@demo.edrms', $day + 0.3, fn () => $mailService->dispatch($out, Auth::user()));
        }

        // Circuits: one completed (letter signed, declared and dispatched), one waiting for the head of HR,
        // one waiting for the Director General's signature, one returned by the archivist.
        $draft = function (string $code, string $type, string $title, string $author, float $day, array $meta) use ($folder, $types) {
            return $this->as($author.'@demo.edrms', $day, function () use ($folder, $code, $type, $title, $meta, $types) {
                $f = $folder($code);
                $document = Document::query()->create([
                    'uuid' => (string) Str::uuid(), 'identifier' => DocumentCapture::nextIdentifier(), 'title' => $title,
                    'folder_id' => $f->id, 'document_type_id' => $types[$type]->id, 'org_unit_id' => $f->org_unit_id,
                    'created_by' => Auth::id(), 'author' => Auth::user()->name, 'document_date' => now()->toDateString(),
                    'language' => 'en', 'confidentiality' => $f->confidentiality, 'metadata' => $meta,
                    'description' => 'Fictitious document generated for the demonstration.',
                ]);
                $this->audit->record('document.captured', $document, ['folder' => $f->reference]);
                [$path, $name] = $this->makeFile($document, 'pdf', 500 + $document->id);
                $this->capture->addVersion($document, $path, __('Initial capture'), $name);
                @unlink($path);

                return $document;
            });
        };

        $offer = $draft('3/2131', 'LET', 'Letter of offer to the selected candidate', 'agent.hr', 236, ['sender' => 'Director General', 'recipient' => 'Ms A. Al-Saadi (fictitious)', 'reference' => 'HR/REC/2026/044']);
        $i1 = $this->as('agent.hr@demo.edrms', 236.2, fn () => $workflows->start($templates['LETTER'], $offer, Auth::user()));
        $this->as('head.hr@demo.edrms', 237, fn () => $workflows->decide($i1->tasks()->first(), Auth::user(), 'approved', 'Checked against the panel report.'));
        $this->as('director@demo.edrms', 238, fn () => $workflows->decide($i1->tasks()->where('status', 'pending')->first(), Auth::user(), 'approved', null));
        $this->as('registry@demo.edrms', 238.4, fn () => $mailService->dispatch(MailItem::query()->where('document_id', $offer->id)->firstOrFail(), Auth::user()));

        $plan = $draft('2511', 'REP', 'Training plan 2027, draft', 'agent.hr', $last - 6, ['period' => '2027']);
        $this->as('agent.hr@demo.edrms', $last - 5.9, fn () => $workflows->start($templates['APPROVAL'], $plan, Auth::user()));

        $staffing = $draft('2/2131', 'LET', 'Annual staffing report to the Ministry of Labour', 'agent.hr', $last - 4, ['sender' => 'Director General', 'recipient' => 'Ministry of Labour (fictitious)', 'reference' => 'HR/ML/2026/051']);
        $i3 = $this->as('agent.hr@demo.edrms', $last - 3.9, fn () => $workflows->start($templates['LETTER'], $staffing, Auth::user()));
        $this->as('head.hr@demo.edrms', $last - 3, fn () => $workflows->decide($i3->tasks()->first(), Auth::user(), 'approved', null));

        $manual = $draft('1831', 'POL', 'Records management procedures manual, draft 2', 'records.manager', $last - 12, ['approved_by' => 'Director General', 'effective_date' => now()->toDateString()]);
        $i4 = $this->as('records.manager@demo.edrms', $last - 11.9, fn () => $workflows->start($templates['POLICY'], $manual, Auth::user()));
        $this->as('archivist@demo.edrms', $last - 10, fn () => $workflows->decide($i4->tasks()->first(), Auth::user(), 'rejected', 'Add the section on the retention schedule and on transfers to the NRAA.'));
    }

    /** A small fictitious letter, as a temporary uploaded PDF. */
    private function letterFile(string $subject, string $from): \Illuminate\Http\UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'let').'.pdf';
        file_put_contents($tmp, SimplePdf::make($subject, [
            'Fictitious letter generated for the demonstration',
            'From: '.$from,
            'Subject: '.$subject,
            'Date: '.now()->format('Y-m-d'),
        ]));

        return new \Illuminate\Http\UploadedFile($tmp, Str::slug($subject).'.pdf', 'application/pdf', null, true);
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
            case 'jpg':
                $img = imagecreatetruecolor(900, 1200);
                imagefill($img, 0, 0, imagecolorallocate($img, 250, 249, 244));
                $ink = imagecolorallocate($img, 30, 40, 70);
                $grey = imagecolorallocate($img, 150, 150, 160);
                imagestring($img, 5, 60, 60, 'ATTENDANCE SHEET (scanned) - fictitious', $ink);
                foreach ($lines as $k => $l) {
                    imagestring($img, 4, 60, 110 + $k * 26, $l, $ink);
                }
                for ($r = 0; $r < 18; $r++) {
                    $y = 420 + $r * 40;
                    imageline($img, 60, $y, 840, $y, $grey);
                    imagestring($img, 4, 70, $y + 12, ($r + 1).'.  Participant '.chr(65 + $r).'.  ................  signature ..........', $ink);
                }
                imagejpeg($img, $path, 85);
                imagedestroy($img);

                return [$path, $slug.'.jpg'];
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
