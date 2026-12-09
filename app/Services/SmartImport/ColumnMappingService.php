<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use Config\SmartImport;

class ColumnMappingService
{
    private SmartImport $config;
    private HeaderAliasService $aliasService;
    private FuzzyMatchingService $fuzzy;
    private AiMappingAdapterService $aiAdapter;

    public function __construct()
    {
        $this->config       = config(SmartImport::class);
        $this->aliasService = new HeaderAliasService();
        $this->fuzzy        = new FuzzyMatchingService();
        $this->aiAdapter    = new AiMappingAdapterService();
    }

    /**
     * Run the 11-strategy hybrid mapping algorithm on profiled columns.
     *
     * @param list<array<string, mixed>> $profiledColumns
     *
     * @return list<array<string, mixed>>
     */
    public function autoMapColumns(array $profiledColumns, array $masterSets = [], ?int $userId = null): array
    {
        $registry      = $this->config->getFieldRegistry();
        $aliasesByFld  = $this->aliasService->getAliasesByField($userId);
        $weights       = $this->config->mappingWeights;

        $scoredColumns = [];
        foreach ($profiledColumns as $col) {
            $rawHeader  = (string) $col['source_header'];
            $normHeader = $this->aliasService->normalizeHeader($rawHeader);
            $detType    = (string) ($col['detected_data_type'] ?? 'free_text');
            $samples    = (array) ($col['sample_values'] ?? []);

            $candidates = [];
            foreach ($registry as $fieldKey => $def) {
                $normLabel = $this->aliasService->normalizeHeader((string) $def['label']);

                // Strategy 1 & 2: Exact / Normalized Header Similarity (0 - 1)
                $headerSim = ($normHeader === $normLabel || $normHeader === $fieldKey)
                    ? 1.0
                    : $this->fuzzy->similarity($normHeader, $normLabel);

                // Strategy 3,4,5,6,7,11: Alias Dictionary + Learned Mapping History
                $aliasMatch   = $this->aliasService->matchFieldAliases($normHeader, $fieldKey, $aliasesByFld[$fieldKey] ?? []);
                $aliasSim     = $aliasMatch['score'];
                $historyScore = in_array($aliasMatch['source'], ['personal_learned', 'global_learned'], true) ? $aliasSim : 0.0;

                // If header matches a known alias, let alias confidence carry header semantic weight cleanly
                $effectiveHeaderSim = max($headerSim, $aliasSim * 0.90);

                // Strategy 8 & 9: Data Type Compatibility & Sample Value Analysis
                $typeCompat = $this->typeCompatibility($detType, (string) $def['data_type'], $samples);

                // Strategy 10: Master Value Match
                $masterMatch = $this->masterCompatibility($fieldKey, $samples, $masterSets);

                // Normalize weights when optional signals (master/history) are unavailable
                $activeWeights = [
                    'header'  => (float) $weights['header_similarity'],
                    'alias'   => (float) $weights['alias_similarity'],
                    'type'    => (float) $weights['data_type'],
                    'master'  => $def['master'] !== null ? (float) $weights['master_match'] : 0.0,
                    'history' => $historyScore > 0 ? (float) $weights['mapping_history'] : 0.0,
                ];
                $weightSum = array_sum($activeWeights) ?: 100.0;

                $rawScore = (
                    ($effectiveHeaderSim * $activeWeights['header']) +
                    ($aliasSim * $activeWeights['alias']) +
                    ($typeCompat * $activeWeights['type']) +
                    ($masterMatch * $activeWeights['master']) +
                    ($historyScore * $activeWeights['history'])
                ) / $weightSum * 100.0;

                // Contradiction penalty (e.g. header says Email but cells are phones; header says Contact but cells are phones)
                $penalty = $this->contradictionPenalty($fieldKey, $detType, $normHeader);
                $bonus   = (! empty($aliasMatch['is_exact']) && empty($aliasMatch['is_ambiguous']) && $penalty === 0.0) ? 10.0 : 0.0;
                $finalScore = (int) max(0, min(100, round($rawScore + $bonus - $penalty)));

                // Boost when sample values overwhelmingly confirm email/phone even with generic header ("Field 1")
                if ($fieldKey === 'email' && $detType === 'email' && ($col['type_consistency'] ?? 0) >= 80) {
                    $finalScore = max($finalScore, 88);
                } elseif ($fieldKey === 'phone_number' && $detType === 'phone' && ($col['type_consistency'] ?? 0) >= 80) {
                    $finalScore = max($finalScore, 88);
                } elseif ($fieldKey === 'state_id' && $masterMatch >= 0.7) {
                    $finalScore = max($finalScore, 86);
                }

                $reasons = [];
                if ($aliasMatch['matched_alias'] !== null && $aliasSim >= 0.85) {
                    $reasons[] = "recognized alias ('{$aliasMatch['matched_alias']}')";
                } elseif ($headerSim >= 0.85) {
                    $reasons[] = 'close header match';
                }
                if ($typeCompat >= 0.85 && $detType !== 'empty') {
                    $reasons[] = "consistent {$detType} values";
                }
                if ($masterMatch >= 0.6) {
                    $reasons[] = 'sampled values match master records';
                }
                if ($historyScore >= 0.8) {
                    $reasons[] = 'previously approved mapping';
                }
                if ($aliasMatch['is_ambiguous']) {
                    $reasons[] = 'ambiguous alias requires master validation';
                }
                if ($penalty > 0) {
                    $reasons[] = 'contradictory cell data type detected';
                }

                $candidates[] = [
                    'destination_field' => $fieldKey,
                    'label'             => $def['label'],
                    'score'             => $finalScore,
                    'reason'            => $reasons !== [] ? ucfirst(implode(' + ', $reasons)) . '.' : 'Low heuristic similarity.',
                ];
            }

            usort($candidates, static fn ($a, $b) => $b['score'] <=> $a['score']);
            $top = $candidates[0] ?? null;

            $scoredColumns[] = [
                'col'        => $col,
                'normHeader' => $normHeader,
                'candidates' => array_slice($candidates, 0, 4),
                'top'        => $top,
            ];
        }

        // Prevent duplicate destination field mapping: assign highest scoring column first
        usort($scoredColumns, static fn ($a, $b) => ($b['top']['score'] ?? 0) <=> ($a['top']['score'] ?? 0));
        $claimedDestinations = [];
        $mappedResults       = [];

        foreach ($scoredColumns as $entry) {
            $col        = $entry['col'];
            $top        = $entry['top'];
            $candidates = $entry['candidates'];

            $destField = null;
            $score     = 0;
            $status    = 'unmapped';
            $reason    = 'No confident CRM field match found.';

            if ($top !== null && $top['score'] >= $this->config->thresholdReview) {
                $candidateField = $top['destination_field'];
                // Pick next unclaimed candidate if claimed
                if (isset($claimedDestinations[$candidateField])) {
                    $alt = null;
                    foreach ($candidates as $c) {
                        if (! isset($claimedDestinations[$c['destination_field']]) && $c['score'] >= $this->config->thresholdReview) {
                            $alt = $c;
                            break;
                        }
                    }
                    if ($alt !== null) {
                        $destField = $alt['destination_field'];
                        $score     = $alt['score'];
                        $reason    = $alt['reason'];
                        $status    = 'review';
                    }
                } else {
                    $destField = $candidateField;
                    $score     = $top['score'];
                    $reason    = $top['reason'];

                    // Check if second candidate is nearly tied (within 6 points) -> require review
                    $second = $candidates[1] ?? null;
                    $nearTie = $second !== null && ($score - $second['score']) <= 6 && $second['score'] >= $this->config->thresholdReview;

                    if ($nearTie || $score < $this->config->thresholdSuggested) {
                        $status = 'review';
                        if ($nearTie) {
                            $reason .= " Multiple close candidates ({$top['label']} vs {$second['label']}).";
                        }
                    } elseif ($score >= $this->config->thresholdStrong) {
                        $status = 'strong';
                    } else {
                        $status = 'suggested';
                    }
                }
            } elseif ($this->aiAdapter->isAvailable()) {
                $aiHint = $this->aiAdapter->suggestAmbiguousColumn(
                    (string) $col['source_header'],
                    (string) ($col['detected_data_type'] ?? 'free_text'),
                    array_keys($registry)
                );
                if ($aiHint !== null && $aiHint['destination_field'] !== null && ! isset($claimedDestinations[$aiHint['destination_field']])) {
                    $destField = $aiHint['destination_field'];
                    $score     = 72;
                    $status    = 'review';
                    $reason    = $aiHint['reason'];
                }
            }

            if ($destField !== null) {
                $claimedDestinations[$destField] = true;
            }

            $mappedResults[] = [
                'source_column_index' => $col['source_column_index'],
                'source_header'       => $col['source_header'],
                'normalized_header'   => $entry['normHeader'],
                'detected_data_type'  => $col['detected_data_type'],
                'type_consistency'    => $col['type_consistency'],
                'profile_stats'       => $col['stats'],
                'sample_values'       => $col['sample_values'],
                'destination_field'   => $destField,
                'matching_score'      => $score,
                'mapping_status'      => $status,
                'mapping_reason'      => $reason,
                'candidate_scores'    => $candidates,
            ];
        }

        usort($mappedResults, static fn ($a, $b) => $a['source_column_index'] <=> $b['source_column_index']);

        return $mappedResults;
    }

    private function typeCompatibility(string $detectedType, string $expectedType, array $samples): float
    {
        if ($detectedType === 'empty') {
            return 0.25;
        }
        if ($detectedType === $expectedType) {
            return 1.0;
        }

        $compatMatrix = [
            'company_name' => ['free_text' => 0.72, 'person_name' => 0.45],
            'person_name'  => ['free_text' => 0.65, 'company_name' => 0.40],
            'phone'        => ['number' => 0.70],
            'email'        => ['free_text' => 0.25],
            'state'        => ['free_text' => 0.50, 'person_name' => 0.50, 'category' => 0.65],
            'district'     => ['free_text' => 0.50, 'person_name' => 0.50, 'state' => 0.35],
            'category'     => ['free_text' => 0.60, 'person_name' => 0.45, 'boolean' => 0.40],
            'date'         => ['number' => 0.45],
            'time'         => ['free_text' => 0.40],
            'free_text'    => ['company_name' => 0.65, 'person_name' => 0.60, 'category' => 0.60, 'url' => 0.50],
        ];

        return $compatMatrix[$expectedType][$detectedType] ?? 0.15;
    }

    private function masterCompatibility(string $fieldKey, array $samples, array $masterSets): float
    {
        if ($samples === []) {
            return 0.0;
        }

        $lookup = match ($fieldKey) {
            'state_id'     => $masterSets['states'] ?? [],
            'district_id'  => $masterSets['districts'] ?? [],
            'lead_type_id' => $masterSets['lead_types'] ?? [],
            'volume_id'    => $masterSets['volumes'] ?? [],
            'product_id'   => $masterSets['products'] ?? [],
            'meeting_type' => ['online' => 1, 'offline' => 1, 'virtual' => 1, 'video call' => 1, 'in person' => 1],
            default        => [],
        };

        if ($lookup === []) {
            return 0.0;
        }

        $hits = 0;
        foreach ($samples as $s) {
            $k = mb_strtolower(trim((string) $s), 'UTF-8');
            if (isset($lookup[$k])) {
                $hits++;
            }
        }

        return $hits / count($samples);
    }

    private function contradictionPenalty(string $fieldKey, string $detectedType, string $normHeader): float
    {
        if ($fieldKey === 'email' && in_array($detectedType, ['phone', 'number', 'date'], true)) {
            return 45.0;
        }
        if ($fieldKey === 'phone_number' && in_array($detectedType, ['email', 'date', 'url'], true)) {
            return 45.0;
        }
        if ($fieldKey === 'contact_person' && $detectedType === 'phone') {
            return 40.0;
        }
        if ($fieldKey === 'company_name' && in_array($detectedType, ['phone', 'email', 'date'], true)) {
            return 40.0;
        }
        if (in_array($fieldKey, ['follow_up_date', 'follow_up_time'], true) && in_array($detectedType, ['phone', 'email'], true)) {
            return 40.0;
        }
        // Ambiguous "contact" header with phone data should NOT map to contact_person
        if ($fieldKey === 'contact_person' && $normHeader === 'contact' && $detectedType === 'phone') {
            return 50.0;
        }

        return 0.0;
    }
}
