<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

class FuzzyMatchingService
{
    /**
     * Compute hybrid string similarity score between 0.0 and 1.0.
     */
    public function similarity(string $a, string $b): float
    {
        $a = trim($a);
        $b = trim($b);

        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 1.0;
        }

        $jaro  = $this->jaroWinkler($a, $b);
        $lev   = $this->levenshteinSimilarity($a, $b);
        $token = $this->tokenSimilarity($a, $b);

        return max($jaro, ($jaro * 0.45) + ($lev * 0.30) + ($token * 0.25));
    }

    public function levenshteinSimilarity(string $a, string $b): float
    {
        $maxLen = max(mb_strlen($a, 'UTF-8'), mb_strlen($b, 'UTF-8'));
        if ($maxLen === 0) {
            return 1.0;
        }

        // Fast ASCII Levenshtein when single-byte, fallback to similar_text for multibyte
        if (strlen($a) === mb_strlen($a, 'UTF-8') && strlen($b) === mb_strlen($b, 'UTF-8')) {
            $dist = levenshtein(substr($a, 0, 255), substr($b, 0, 255));

            return max(0.0, 1.0 - ($dist / max(1, $maxLen)));
        }

        similar_text($a, $b, $pct);

        return $pct / 100.0;
    }

    public function tokenSimilarity(string $a, string $b): float
    {
        $tokensA = array_values(array_unique(array_filter(preg_split('/\s+/u', $a) ?: [])));
        $tokensB = array_values(array_unique(array_filter(preg_split('/\s+/u', $b) ?: [])));

        if ($tokensA === [] || $tokensB === []) {
            return 0.0;
        }

        $intersect = count(array_intersect($tokensA, $tokensB));
        $union     = count(array_unique(array_merge($tokensA, $tokensB)));

        return $union > 0 ? ($intersect / $union) : 0.0;
    }

    public function jaroWinkler(string $s1, string $s2): float
    {
        $len1 = mb_strlen($s1, 'UTF-8');
        $len2 = mb_strlen($s2, 'UTF-8');
        if ($len1 === 0 && $len2 === 0) {
            return 1.0;
        }
        if ($len1 === 0 || $len2 === 0) {
            return 0.0;
        }

        $chars1 = preg_split('//u', $s1, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $chars2 = preg_split('//u', $s2, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $matchDist = max(0, (int) floor(max($len1, $len2) / 2) - 1);
        $s1Matches = array_fill(0, $len1, false);
        $s2Matches = array_fill(0, $len2, false);

        $matches = 0;
        for ($i = 0; $i < $len1; $i++) {
            $start = max(0, $i - $matchDist);
            $end   = min($i + $matchDist + 1, $len2);
            for ($j = $start; $j < $end; $j++) {
                if ($s2Matches[$j] || $chars1[$i] !== $chars2[$j]) {
                    continue;
                }
                $s1Matches[$i] = true;
                $s2Matches[$j] = true;
                $matches++;
                break;
            }
        }

        if ($matches === 0) {
            return 0.0;
        }

        $t = 0;
        $k = 0;
        for ($i = 0; $i < $len1; $i++) {
            if (! $s1Matches[$i]) {
                continue;
            }
            while (! $s2Matches[$k]) {
                $k++;
            }
            if ($chars1[$i] !== $chars2[$k]) {
                $t++;
            }
            $k++;
        }

        $jaro = (($matches / $len1) + ($matches / $len2) + (($matches - ($t / 2)) / $matches)) / 3.0;

        $prefix = 0;
        for ($i = 0; $i < min(4, $len1, $len2); $i++) {
            if ($chars1[$i] === $chars2[$i]) {
                $prefix++;
            } else {
                break;
            }
        }

        return $jaro + ($prefix * 0.1 * (1.0 - $jaro));
    }
}
