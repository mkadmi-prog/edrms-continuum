<?php

namespace App\Services\Assistant;

use App\Contracts\ClassificationAssistant;

/**
 * Classification assistant that runs inside the application: no key, no
 * subscription, no connection to another server, no text leaving the site.
 *
 * Classic machine learning, not a language model:
 *  1. each heading is described by its title, the titles above it and a
 *     vocabulary of everyday words (database/data/oman/assistant_vocabulary.json);
 *  2. the text is compared with these descriptions (BM25 weighting); a word
 *     missing from the scheme is matched with its closest spelling, which also
 *     absorbs the letters lost when the scheme was extracted from PDF;
 *  3. decisions validated by archivists are used as examples (nearest
 *     neighbours): the assistant improves with use.
 *
 * The same text, scheme, vocabulary and examples always give the same result.
 */
class LocalAssistant implements ClassificationAssistant
{
    private const K1 = 1.2;

    private const B = 0.6;

    private const FUZZY = 0.62;

    private const W_TITLE = 1.0;

    private const W_VOCABULARY = 1.0;

    private const W_ANCESTOR = 0.35;

    private const W_EXAMPLES = 1.2;

    private const NEIGHBOURS = 5;

    /** @var array<string,string> */
    private array $vocabulary;

    public function __construct(?array $vocabulary = null)
    {
        $path = database_path('data/oman/assistant_vocabulary.json');
        $this->vocabulary = $vocabulary ?? (is_file($path) ? json_decode(file_get_contents($path), true) : []);
    }

    public function name(): string
    {
        return 'local-lexical';
    }

    public function version(): string
    {
        return '1.0';
    }

    public function parameters(): array
    {
        return [
            'k1' => self::K1, 'b' => self::B, 'fuzzy' => self::FUZZY,
            'weights' => ['title' => self::W_TITLE, 'vocabulary' => self::W_VOCABULARY, 'ancestor' => self::W_ANCESTOR, 'examples' => self::W_EXAMPLES],
            'neighbours' => self::NEIGHBOURS,
            'vocabulary_sha256' => hash('sha256', json_encode($this->vocabulary, JSON_UNESCAPED_UNICODE)),
        ];
    }

    public function suggest(string $title, string $text, array $headings, array $examples = [], int $limit = 3): array
    {
        $query = $this->weigh($title, $text);
        if (! $query || ! $headings) {
            return [];
        }

        // 1. Description of each heading: stem => weight.
        $docs = [];
        $df = [];
        $total = 0.0;
        foreach ($headings as $i => $h) {
            $bag = [];
            foreach ($h['titles'] as $t) {
                foreach (ArabicText::tokens($t) as [$stem]) {
                    $bag[$stem] = max($bag[$stem] ?? 0, self::W_TITLE);
                }
            }
            foreach (ArabicText::tokens($this->vocabulary[$h['code']] ?? '') as [$stem]) {
                $bag[$stem] = max($bag[$stem] ?? 0, self::W_VOCABULARY);
            }
            $weight = self::W_ANCESTOR;
            foreach ($h['ancestors'] as $t) { // nearest first
                foreach (ArabicText::tokens($t) as [$stem]) {
                    $bag[$stem] = max($bag[$stem] ?? 0, $weight);
                }
                $weight *= 0.6;
            }
            $docs[$i] = $bag;
            $total += array_sum($bag);
            foreach ($bag as $stem => $w) {
                $df[$stem] = ($df[$stem] ?? 0) + 1;
            }
        }
        $n = count($docs);
        $average = $total / $n ?: 1;
        $idf = array_map(fn ($d) => log(1 + ($n - $d + 0.5) / ($d + 0.5)), $df);

        // 2. Each word of the text, matched exactly or by its closest spelling.
        $matched = $this->match($query, $idf);
        $scores = [];
        $terms = [];
        foreach ($docs as $i => $bag) {
            $length = self::K1 * (1 - self::B + self::B * array_sum($bag) / $average);
            $hits = [];
            foreach ($matched as [$stem, $weight, $word]) {
                if (isset($bag[$stem])) {
                    $s = $weight * $idf[$stem] * $bag[$stem] * (self::K1 + 1) / ($bag[$stem] + $length);
                    $hits[$word] = max($hits[$word] ?? 0, $s);
                }
            }
            if ($hits) {
                arsort($hits);
                $scores[$i] = array_sum($hits);
                $terms[$i] = array_slice(array_keys($hits), 0, 6);
            }
        }
        $top = $scores ? max($scores) : 0;
        if ($top > 0) {
            $scores = array_map(fn ($s) => $s / $top, $scores);
        }

        // 3. Similar texts already classified by archivists.
        [$learned, $counts] = $this->neighbours($query, $examples);
        foreach ($headings as $i => $h) {
            if (isset($learned[$h['code']])) {
                $scores[$i] = ($scores[$i] ?? 0) + self::W_EXAMPLES * $learned[$h['code']];
                $terms[$i] ??= [];
            }
        }
        if (! $scores) {
            return [];
        }

        // Equal scores keep the order of the scheme, so that the result is stable.
        uksort($scores, fn ($a, $b) => ($scores[$b] <=> $scores[$a]) ?: ($a <=> $b));
        $best = array_slice($scores, 0, max($limit, 2), true);
        $values = array_values($best);
        $gap = isset($values[1]) ? ($values[0] - $values[1]) / $values[0] : 1.0;
        $out = [];
        foreach (array_slice($best, 0, $limit, true) as $i => $score) {
            $first = ! $out;
            $support = count($terms[$i]) + 2 * ($counts[$headings[$i]['code']] ?? 0);
            $out[] = [
                'id' => $headings[$i]['id'], 'code' => $headings[$i]['code'], 'score' => round($score, 4),
                'confidence' => match (true) {
                    $support < 2 => 'low',
                    $first && $gap >= 0.2 => 'high',
                    $first || $score >= 0.85 * $values[0] => 'medium',
                    default => 'low',
                },
                'terms' => $terms[$i], 'examples' => $counts[$headings[$i]['code']] ?? 0,
            ];
        }

        return $out;
    }

    /**
     * Words of the text with their weight: the title counts more than the
     * body, and repeating a word brings less and less.
     *
     * @return array<string, array{0:float, 1:string}>
     */
    private function weigh(string $title, string $text): array
    {
        $count = [];
        $word = [];
        foreach ([[$title, 3.0], [$text, 1.0]] as [$part, $weight]) {
            foreach (ArabicText::tokens($part) as [$stem, $original]) {
                $count[$stem] = ($count[$stem] ?? 0) + $weight;
                $word[$stem] ??= $original;
            }
        }
        $out = [];
        foreach ($count as $stem => $c) {
            $out[$stem] = [log(1 + $c), $word[$stem]];
        }

        return $out;
    }

    /** @return array<int, array{0:string, 1:float, 2:string}> */
    private function match(array $query, array $idf): array
    {
        $grams = null;
        $out = [];
        foreach ($query as $stem => [$weight, $word]) {
            $stem = (string) $stem;
            $exact = isset($idf[$stem]);
            if ($exact) {
                $out[] = [$stem, $weight, $word];
            }
            if (mb_strlen($stem) < 3) {
                continue;
            }
            $grams ??= array_combine(array_keys($idf), array_map(fn ($s) => ArabicText::trigrams((string) $s), array_keys($idf)));
            $mine = ArabicText::trigrams($stem);
            $near = [];
            foreach ($grams as $other => $theirs) {
                if ($other === $stem) {
                    continue;
                }
                $common = count(array_intersect_key($mine, $theirs));
                if ($common >= 2) {
                    $dice = 2 * $common / (count($mine) + count($theirs));
                    if ($dice >= self::FUZZY) {
                        $near[$other] = $dice;
                    }
                }
            }
            arsort($near);
            foreach (array_slice($near, 0, 3, true) as $other => $dice) {
                $out[] = [(string) $other, $weight * $dice * ($exact ? 0.5 : 0.8), $word];
            }
        }

        return $out;
    }

    /** @return array{0: array<string,float>, 1: array<string,int>} similarity and number of neighbours, by code */
    private function neighbours(array $query, array $examples): array
    {
        $bags = [];
        $df = [];
        foreach ($examples as $k => $e) {
            foreach ($this->weigh('', $e['text']) as $stem => [$w]) {
                $bags[$k][$stem] = $w;
                $df[$stem] = ($df[$stem] ?? 0) + 1;
            }
        }
        $n = count($bags);
        $idf = fn ($stem) => log(1 + ($n + 1) / (($df[$stem] ?? 0) + 0.5));
        $vector = fn (array $bag) => array_combine(array_keys($bag), array_map(fn ($s, $w) => $w * $idf($s), array_keys($bag), $bag));
        $norm = fn (array $v) => sqrt(array_sum(array_map(fn ($x) => $x * $x, $v))) ?: 1;
        $q = $vector(array_map(fn ($x) => $x[0], $query));
        $qn = $norm($q);
        $near = [];
        foreach ($bags as $k => $bag) {
            $v = $vector($bag);
            $dot = 0;
            foreach (array_intersect_key($v, $q) as $stem => $x) {
                $dot += $x * $q[$stem];
            }
            $cos = $dot / ($qn * $norm($v));
            if ($cos >= 0.15) {
                $near[$k] = $cos;
            }
        }
        arsort($near);
        $score = [];
        $count = [];
        foreach (array_slice($near, 0, self::NEIGHBOURS, true) as $k => $cos) {
            $code = $examples[$k]['code'];
            $score[$code] = min(1, ($score[$code] ?? 0) + $cos);
            $count[$code] = ($count[$code] ?? 0) + 1;
        }

        return [$score, $count];
    }
}
