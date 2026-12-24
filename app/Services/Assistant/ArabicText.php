<?php

namespace App\Services\Assistant;

/**
 * Preparation of Arabic (and Latin) text for comparison: spelling variants,
 * stop words and light stemming. No dictionary and no external service.
 */
class ArabicText
{
    private const STOP = 'في من الى على عن مع هذا هذه ذلك تلك التي الذي الذين اللذين ما لا لم لن ان انه انها كان كانت يكون تكون قد او ثم كل بعض غير بين بعد قبل عند حتى اذا كما حيث لدى منذ خلال حول ضد نحو دون سوى وفق وفقا حسب اي ايضا هو هي هم نحن انا به بها له لها لهم لكم اليكم اليه اليها عليه عليها فيه فيها منه منها عنه عنها منكم لنا مني تم يتم تمت سيتم نرجو يرجى ارجو راجيا الرجاء التكرم نرفق مرفق مرفقه المرفق المرفقه طيه رقم تاريخ يوم الموضوع السيد السيده الفاضل الفاضله المحترم المحترمه تحيه طيبه وبعد السلام عليكم ورحمه الله وبركاته وتفضلوا بقبول فائق الاحترام والتقدير شكرا المذكور المذكوره الاتيه الاتي التاليه التالي نظرا بسبب بشان بخصوص بناء كذا احد جدا ملف وثائق سنه العام القادم المقبل الجهه المعنيه جهه معنيه '
        .'the and for from with this that was were are has have been will not any all its his her our your their which who whom into per des les une dans pour par sur avec sans aux est sont ete ces cet cette ses son leur leurs nous vous qui que dont mais plus';

    /** @var array<string,true>|null */
    private static ?array $stop = null;

    public static function normalise(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{0640}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $s) ?? '';
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي', 'ک' => 'ك', 'ی' => 'ي']);

        return trim(preg_replace('/[^\p{L}]+/u', ' ', $s) ?? '');
    }

    /** Removes the article, attached prepositions and the commonest endings. */
    public static function stem(string $w): string
    {
        $len = mb_strlen($w);
        foreach (['وال', 'بال', 'كال', 'فال', 'ولل', 'ال', 'لل'] as $p) {
            if (str_starts_with($w, $p) && $len - mb_strlen($p) >= 3) {
                $w = mb_substr($w, mb_strlen($p));
                $len = mb_strlen($w);
                break;
            }
        }
        foreach (['اتها', 'اته', 'اتي', 'يات', 'تها', 'هما', 'ات', 'ون', 'ين', 'ان', 'ها', 'هم', 'نا', 'يه', 'ته', 'تي', 'ه', 'ي', 'ا'] as $s) {
            if (str_ends_with($w, $s) && $len - mb_strlen($s) >= 3) {
                $w = mb_substr($w, 0, $len - mb_strlen($s));
                break;
            }
        }

        return $w;
    }

    /**
     * Stems of a text, in order, with the original word as value.
     *
     * @return array<int, array{0:string, 1:string}>
     */
    public static function tokens(string $s): array
    {
        self::$stop ??= array_fill_keys(explode(' ', self::STOP), true);
        $out = [];
        foreach (explode(' ', self::normalise($s)) as $w) {
            if (mb_strlen($w) < 3 || isset(self::$stop[$w])) {
                continue;
            }
            $stem = self::stem($w);
            if (mb_strlen($stem) >= 2 && ! isset(self::$stop[$stem])) {
                $out[] = [$stem, $w];
            }
        }

        return $out;
    }

    /** @return array<string,true> character trigrams of a stem, edges marked */
    public static function trigrams(string $stem): array
    {
        $c = mb_str_split('^'.$stem.'$');
        $out = [];
        for ($i = 0, $n = count($c) - 2; $i < $n; $i++) {
            $out[$c[$i].$c[$i + 1].$c[$i + 2]] = true;
        }

        return $out;
    }
}
