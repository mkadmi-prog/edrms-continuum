<?php

namespace App\Services\Assistant;

use App\Contracts\ClassificationAssistant;
use App\Models\AssistantDecision;
use App\Models\ClassificationNode;
use App\Models\Document;
use App\Models\RetentionRule;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Between the engine, which only suggests, and the archivist, who decides.
 * Retention and disposition never come from the engine: they are read from
 * the retention schedule.
 */
class AssistantService
{
    private const MAX_EXAMPLES = 500;

    public function __construct(private ClassificationAssistant $engine, private AuditTrail $audit) {}

    public function suggest(User $user, string $title, string $text, string $mode, ?Document $document = null): AssistantDecision
    {
        [$headings, $rules, $hash] = $this->scheme();
        $examples = Setting::flag('assistant_learning') ? $this->examples() : [];
        $byId = array_column($headings, null, 'id');
        $suggestions = array_map(fn ($s) => [
            'code' => $s['code'], 'title' => $byId[$s['id']]['label'], 'above' => $byId[$s['id']]['above'],
            'score' => $s['score'], 'confidence' => $s['confidence'], 'terms' => $s['terms'], 'examples' => $s['examples'],
            'rule' => $rules[$s['id']] ?? null,
        ], $this->engine->suggest($title, $text, $headings, $examples));

        return DB::transaction(function () use ($user, $title, $text, $mode, $document, $hash, $examples, $suggestions) {
            $row = AssistantDecision::query()->create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id, 'user_name' => $user->name, 'user_roles' => implode(', ', $user->roleKeys()),
                'document_id' => $document?->id, 'mode' => $mode,
                'title' => $title, 'input_text' => $text, 'input_sha256' => hash('sha256', $title."\n".$text),
                'engine' => $this->engine->name(), 'engine_version' => $this->engine->version(),
                'parameters' => $this->engine->parameters(), 'scheme_sha256' => $hash, 'examples_used' => count($examples),
                'suggestions' => $suggestions, 'suggested_at' => now(),
            ]);
            $this->audit->record('assistant.suggested', $row, [
                'mode' => $mode, 'engine' => $row->engine.' '.$row->engine_version, 'examples' => $row->examples_used,
                'input_sha256' => $row->input_sha256, 'scheme_sha256' => $hash, 'document' => $document?->identifier,
                'codes' => array_column($suggestions, 'code'),
            ]);

            return $row;
        });
    }

    /** Records the human decision. $final is null when every suggestion is rejected without a replacement. */
    public function decide(AssistantDecision $row, User $user, ?ClassificationNode $final, ?string $rationale): void
    {
        DB::transaction(function () use ($row, $user, $final, $rationale) {
            $row = AssistantDecision::query()->lockForUpdate()->findOrFail($row->id);
            abort_if($row->isDecided(), 409, __('This decision has already been recorded.'));
            $rank = $final ? array_search($final->code, array_column($row->suggestions, 'code'), true) : false;
            $decision = match (true) {
                $row->mode === AssistantDecision::ALONE => AssistantDecision::OWN,
                $final === null => AssistantDecision::REJECTED,
                $rank !== false => AssistantDecision::ACCEPTED,
                default => AssistantDecision::CORRECTED,
            };
            $row->fill([
                'decision' => $decision, 'chosen_rank' => $rank === false ? null : $rank + 1,
                'final_code' => $final?->code, 'final_title' => $final?->title(), 'rationale' => $rationale,
                'is_example' => $final !== null && $user->hasAbility('assistant.supervise'),
                'decided_at' => now(), 'duration_seconds' => (int) abs($row->suggested_at->diffInSeconds(now())),
            ]);
            $event = $this->audit->record('assistant.decided', $row, [
                'decision' => $decision, 'final_code' => $final?->code, 'rank' => $row->chosen_rank, 'rationale' => $rationale,
                'duration_seconds' => $row->duration_seconds, 'input_sha256' => $row->input_sha256,
                'engine' => $row->engine.' '.$row->engine_version, 'codes' => array_column($row->suggestions, 'code'),
            ]);
            $row->audit_hash = $event->hash;
            $row->save();
        });
        $row->refresh();
    }

    /** @return array<int, array{code:string, text:string}> */
    private function examples(): array
    {
        return AssistantDecision::query()->where('is_example', true)->whereNotNull('final_code')
            ->orderByDesc('id')->limit(self::MAX_EXAMPLES)->get(['title', 'input_text', 'final_code'])
            ->map(fn ($e) => ['code' => $e->final_code, 'text' => $e->title.' '.$e->title.' '.$e->input_text])->all();
    }

    /**
     * Lowest open headings with their titles, the titles above them and the
     * retention rule that applies.
     *
     * @return array{0: array<int,array>, 1: array<int,array>, 2: string}
     */
    private function scheme(): array
    {
        $nodes = ClassificationNode::query()->whereNull('closed_at')->orderBy('sort_order')->orderBy('code')
            ->get(['id', 'parent_id', 'code', 'title_en', 'title_fr', 'title_ar']);
        $byId = $nodes->keyBy('id');
        $parents = $nodes->pluck('parent_id')->filter()->flip();
        $all = RetentionRule::query()->get()->keyBy('classification_node_id');
        $headings = $rules = [];
        foreach ($nodes as $n) {
            if (isset($parents[$n->id])) {
                continue;
            }
            $ancestors = [];
            $rule = $all->get($n->id);
            for ($p = $byId->get($n->parent_id), $guard = 0; $p && $guard < 20; $p = $byId->get($p->parent_id), $guard++) {
                $ancestors[] = implode(' ', array_filter([$p->title_ar, $p->title_fr, $p->title_en]));
                $rule ??= $all->get($p->id);
            }
            $parent = $byId->get($n->parent_id);
            $headings[] = [
                'id' => $n->id, 'code' => (string) $n->code, 'label' => $n->title(), 'above' => $parent ? $parent->label() : '',
                'titles' => array_values(array_filter([$n->title_ar, $n->title_fr, $n->title_en])), 'ancestors' => $ancestors,
            ];
            if ($rule) {
                $rules[$n->id] = [
                    'number' => $rule->rule_number, 'active' => $rule->active_years, 'semi_active' => $rule->semi_active_years,
                    'disposition' => $rule->final_disposition,
                ];
            }
        }

        return [$headings, $rules, hash('sha256', json_encode(array_map(fn ($h) => [$h['code'], $h['titles']], $headings), JSON_UNESCAPED_UNICODE))];
    }
}
