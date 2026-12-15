<?php

namespace App\Services\Retention;

use App\Models\ClassificationLevel;
use App\Models\ClassificationNode;
use App\Models\RetentionRule;
use App\Services\AuditTrail;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the common classification scheme (نظام تصنيف الوثائق المشتركة) and the
 * common retention schedule (جداول مدد استبقاء الوثائق المشتركة) of the
 * National Records and Archives Authority of Oman (May 2012), extracted from
 * the published PDF into database/data/oman/*.json.
 *
 * Headings are created with origin "common": their code is protected; the
 * organisation adds its own functions from 5000. Running the import again
 * updates the common headings and rules, and never touches specific ones.
 */
class NraaImporter
{
    public const SOURCE = 'NRAA Oman, common records retention schedule (2012)';

    private const DISPOSITIONS = ['ح.د' => RetentionRule::PERMANENT, 'إن' => RetentionRule::REVIEW, 'إت' => RetentionRule::DESTROY];

    public function __construct(private AuditTrail $audit, private RetentionCalculator $calculator) {}

    public static function dataPath(string $file): string
    {
        return database_path('data/oman/'.$file);
    }

    /** @return array{headings: int, rules: int} */
    public function import(bool $withRetention = true): array
    {
        $scheme = $this->read('classification_scheme.json');
        $rules = $withRetention ? $this->read('retention_schedule.json') : [];

        $result = DB::transaction(function () use ($scheme, $rules) {
            if (ClassificationLevel::query()->count() === 0 || \App\Models\Setting::get('classification_profile') !== 'nraa') {
                ClassificationLevel::applyProfile('nraa');
            }

            $ids = ClassificationNode::query()->pluck('id', 'code')->all();
            $headings = 0;
            foreach ($scheme as $row) {
                $attributes = [
                    'parent_id' => $row['parent'] ? ($ids[$row['parent']] ?? null) : null,
                    'depth' => (int) $row['level'],
                    'origin' => ClassificationNode::COMMON,
                    'title_ar' => $row['title_ar'],
                    'confidentiality' => 1,
                    'sort_order' => ClassificationNode::sortKeyFor($row['code']),
                ];
                if ($row['parent'] && ! isset($ids[$row['parent']])) {
                    throw new RuntimeException("Parent {$row['parent']} of {$row['code']} not found.");
                }
                $existing = isset($ids[$row['code']]) ? ClassificationNode::query()->find($ids[$row['code']]) : null;
                if ($existing) {
                    // Corrections made in the system are kept: only empty titles are filled.
                    $existing->forceFill(collect($attributes)->except($existing->title_ar ? ['title_ar'] : [])->all())->save();
                } else {
                    $node = ClassificationNode::query()->create(['code' => $row['code']] + $attributes);
                    $ids[$row['code']] = $node->id;
                }
                $headings++;
            }

            $count = 0;
            foreach ($rules as $row) {
                if (! isset($ids[$row['code']])) {
                    continue;
                }
                $notes = $this->notes($row['notes'] ?? '');
                [$activeYears, $trigger, $activeEvent] = $this->period($row['current_years'], $row['current_note'], $notes, true);
                [$semiYears, , $semiEvent] = $this->period($row['intermediate_years'], $row['intermediate_note'], $notes, false);

                RetentionRule::query()->updateOrCreate(
                    ['classification_node_id' => $ids[$row['code']]],
                    [
                        'rule_number' => $row['rule'],
                        'origin' => ClassificationNode::COMMON,
                        'responsible_unit' => $row['unit'] ?: null,
                        'primary_copy' => (bool) $row['primary'],
                        'secondary_copy' => (bool) $row['secondary'],
                        'active_years' => $activeYears,
                        'active_trigger' => $trigger,
                        'active_event' => $activeEvent,
                        'semi_active_years' => $semiYears,
                        'semi_active_event' => $semiEvent,
                        'final_disposition' => self::DISPOSITIONS[$row['disposition']] ?? RetentionRule::REVIEW,
                        'notes' => $row['notes'] ?: null,
                        'legal_basis' => 'Law 60/2007 on records and archives',
                        'source' => self::SOURCE.', p. '.$row['page'],
                    ]
                );
                $count++;
            }

            return ['headings' => $headings, 'rules' => $count];
        });

        $this->calculator->refreshAll();
        $this->audit->record('retention.nraa_imported', null, $result, self::SOURCE);

        return $result;
    }

    private function read(string $file): array
    {
        $path = self::dataPath($file);
        if (! is_file($path)) {
            throw new RuntimeException("Missing data file $path");
        }

        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** "(1) سنة بعد إنجاز العمل / (2) طالما يكون صالحا" -> [1 => '...', 2 => '...'] */
    private function notes(string $text): array
    {
        $out = [];
        foreach (explode(' / ', $text) as $part) {
            if (preg_match('/^\((\d+)\)\s*(.+)$/u', trim($part), $m)) {
                $out[(int) $m[1]] = trim($m[2]);
            }
        }

        return $out;
    }

    /**
     * Turns a period of the schedule into years, trigger and event text.
     * "(1)" refers to a note such as "سنة بعد إنجاز العمل" (one year after the
     * work is completed): one year, starting at the closure of the folder.
     *
     * @return array{0: ?int, 1: string, 2: ?string}
     */
    private function period(?int $years, string $note, array $notes, bool $active): array
    {
        if ($note === '' || ! isset($notes[(int) $note])) {
            return [$years, 'closure', null];
        }
        $text = $notes[(int) $note];
        $parsed = $years;
        if (preg_match('/^سنتان/u', $text)) {
            $parsed = 2;
        } elseif (preg_match('/^سنة/u', $text)) {
            $parsed = 1;
        } elseif (preg_match('/^(\d+)\s*سنو?ات/u', $text, $m)) {
            $parsed = (int) $m[1];
        } elseif ($active) {
            $parsed = 0; // "as long as it is valid", "until 80 years after birth": the event date ends the active period
        }
        $closure = (bool) preg_match('/إنجاز العمل|امتلاء السجل/u', $text);

        return [$parsed, $closure ? 'closure' : 'event', $text];
    }
}
