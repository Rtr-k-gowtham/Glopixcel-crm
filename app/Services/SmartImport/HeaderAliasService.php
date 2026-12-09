<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportFieldAliasModel;
use Config\SmartImport;
use Normalizer;

class HeaderAliasService
{
    private SmartImport $config;
    private FuzzyMatchingService $fuzzy;

    public function __construct()
    {
        $this->config = config(SmartImport::class);
        $this->fuzzy  = new FuzzyMatchingService();
    }

    /**
     * Normalize header string per specification:
     * lowercase, trim, split camelCase, underscores -> spaces, strip punctuation, normalize Unicode, collapse spaces.
     */
    public function normalizeHeader(string $header): string
    {
        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($header, Normalizer::FORM_C);
            if ($normalized !== false) {
                $header = $normalized;
            }
        }

        // Split camelCase / PascalCase boundaries (e.g. companyName -> company Name)
        $header = preg_replace('/([a-z\p{Ll}])([A-Z\p{Lu}])/u', '$1 $2', $header) ?? $header;
        $header = str_replace(['_', '-', '/', '.', '|'], ' ', $header);
        // Remove punctuation while preserving Unicode letters (e.g. Tamil), numbers, and whitespace
        $header = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $header) ?? $header;
        $header = mb_strtolower(trim($header), 'UTF-8');

        return preg_replace('/\s+/u', ' ', $header) ?? $header;
    }

    /**
     * Load all active aliases (registry + global approved + user personal).
     *
     * @return array<string, list<array{alias: string, normalized: string, weight: float, source: string}>>
     */
    public function getAliasesByField(?int $userId = null): array
    {
        $map = [];
        foreach ($this->config->getFieldRegistry() as $fieldKey => $def) {
            $map[$fieldKey] = [];
            foreach ($def['aliases'] as $alias) {
                $map[$fieldKey][] = [
                    'alias'      => $alias,
                    'normalized' => $this->normalizeHeader($alias),
                    'weight'     => 1.0,
                    'source'     => 'registry',
                ];
            }
        }

        $builder = model(ImportFieldAliasModel::class)
            ->where('status', 'approved')
            ->groupStart()
            ->where('scope', 'global');
        if ($userId !== null) {
            $builder->orGroupStart()->where('scope', 'personal')->where('user_id', $userId)->groupEnd();
        }
        $builder->groupEnd();

        foreach ($builder->findAll() as $row) {
            $dest = (string) $row['destination_field'];
            if (! isset($map[$dest])) {
                continue;
            }
            $map[$dest][] = [
                'alias'      => (string) $row['source_alias'],
                'normalized' => (string) $row['normalized_alias'],
                'weight'     => min(1.25, 1.0 + ((int) $row['approval_count']) * 0.05),
                'source'     => $row['scope'] === 'personal' ? 'personal_learned' : 'global_learned',
            ];
        }

        return $map;
    }

    /**
     * Find best alias match score (0.0 - 1.0) for a normalized header against a specific field's aliases.
     *
     * @return array{score: float, matched_alias: ?string, is_ambiguous: bool, source: string}
     */
    public function matchFieldAliases(string $normalizedHeader, string $fieldKey, array $aliasesForField): array
    {
        if ($normalizedHeader === '') {
            return ['score' => 0.0, 'matched_alias' => null, 'is_ambiguous' => false, 'source' => 'none'];
        }

        $registry       = $this->config->getFieldRegistry();
        $ambiguousList  = $registry[$fieldKey]['ambiguous_aliases'] ?? [];
        $bestScore      = 0.0;
        $bestAlias      = null;
        $bestSource     = 'none';
        $isExact        = false;
        $isAmbiguous    = in_array($normalizedHeader, $ambiguousList, true);

        foreach ($aliasesForField as $entry) {
            $normAlias = $entry['normalized'];
            if ($normalizedHeader === $normAlias) {
                $score = $isAmbiguous ? 0.78 : 1.0;
                if ($score >= $bestScore) {
                    $bestScore  = $score;
                    $bestAlias  = $entry['alias'];
                    $bestSource = $entry['source'];
                    $isExact    = true;
                }
                continue;
            }

            $sim = $this->fuzzy->similarity($normalizedHeader, $normAlias);
            if ($sim > $bestScore) {
                $bestScore  = $sim;
                $bestAlias  = $entry['alias'];
                $bestSource = $entry['source'];
            }
        }

        return [
            'score'         => $bestScore,
            'matched_alias' => $bestAlias,
            'is_exact'      => $isExact,
            'is_ambiguous'  => $isAmbiguous,
            'source'        => $bestSource,
        ];
    }
}
