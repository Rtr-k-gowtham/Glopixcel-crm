<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportColumnModel;
use App\Models\ImportMappingProfileModel;
use App\Models\ImportSessionModel;

class MappingProfileService
{
    private HeaderAliasService $aliasService;

    public function __construct()
    {
        $this->aliasService = new HeaderAliasService();
    }

    /**
     * Build structural fingerprint from sorted normalized headers.
     *
     * @param list<string> $headers
     */
    public function computeFingerprint(array $headers): string
    {
        $norm = array_map(fn ($h) => $this->aliasService->normalizeHeader((string) $h), $headers);
        $norm = array_values(array_filter($norm, static fn ($h) => $h !== ''));
        sort($norm);

        return hash('sha256', implode('|', $norm));
    }

    /**
     * Find saved profiles ranked by structural compatibility with the uploaded headers.
     *
     * @param list<string> $headers
     *
     * @return list<array<string, mixed>>
     */
    public function findCompatibleProfiles(array $headers): array
    {
        $fp         = $this->computeFingerprint($headers);
        $normInput  = array_flip(array_map(fn ($h) => $this->aliasService->normalizeHeader((string) $h), $headers));
        $profiles   = model(ImportMappingProfileModel::class)->orderBy('updated_at', 'DESC')->findAll();
        $results    = [];

        foreach ($profiles as $p) {
            $mapCfg = json_decode((string) ($p['mapping_config'] ?? '{}'), true) ?: [];
            if ($p['structural_fingerprint'] === $fp) {
                $score = 100;
            } elseif ($mapCfg !== []) {
                $hits = 0;
                foreach (array_keys($mapCfg) as $srcHeader) {
                    $nh = $this->aliasService->normalizeHeader((string) $srcHeader);
                    if (isset($normInput[$nh])) {
                        $hits++;
                    }
                }
                $score = (int) round(($hits / max(1, count($mapCfg))) * 100);
            } else {
                $score = 0;
            }

            $p['compatibility_score'] = $score;
            $p['is_compatible']       = $score >= 50;
            $results[]                = $p;
        }

        usort($results, static fn ($a, $b) => $b['compatibility_score'] <=> $a['compatibility_score']);

        return $results;
    }

    /**
     * Save or update a reusable mapping profile from an existing session.
     *
     * @return array<string, mixed>
     */
    public function saveFromSession(int $sessionId, array $input, int $userId): array
    {
        $session = model(ImportSessionModel::class)->find($sessionId);
        if ($session === null) {
            throw new \RuntimeException('Import session not found.');
        }

        $columns = model(ImportColumnModel::class)->where('import_session_id', $sessionId)->findAll();
        $headers = [];
        $mapCfg  = [];
        $txCfg   = [];

        foreach ($columns as $col) {
            $headers[] = $col['source_header'];
            if (! empty($col['destination_field']) && (int) $col['is_ignored'] === 0) {
                $mapCfg[$col['source_header']] = $col['destination_field'];
            }
            $tx = json_decode((string) ($col['transformation_config'] ?? '[]'), true) ?: [];
            if ($tx !== []) {
                $txCfg[$col['source_header']] = $tx;
            }
        }

        $profileModel = model(ImportMappingProfileModel::class);
        $profileId    = ! empty($input['id']) ? (int) $input['id'] : null;

        $data = [
            'profile_name'           => trim((string) $input['profile_name']),
            'source_system'          => trim((string) ($input['source_system'] ?? '')) ?: null,
            'file_type'              => $session['file_type'],
            'structural_fingerprint' => $this->computeFingerprint($headers),
            'worksheet_config'       => $session['header_overrides'],
            'mapping_config'         => json_encode($mapCfg, JSON_UNESCAPED_UNICODE),
            'transformation_config'  => json_encode($txCfg, JSON_UNESCAPED_UNICODE),
            'duplicate_config'       => json_encode([
                'matching_key'       => $session['matching_key'],
                'duplicate_strategy' => $session['duplicate_strategy'],
            ]),
            'import_mode'            => $session['import_mode'],
            'updated_by'             => $userId,
        ];

        if ($profileId !== null) {
            $existing = $profileModel->find($profileId);
            if ($existing !== null) {
                $data['version'] = ((int) $existing['version']) + 1;
                $profileModel->update($profileId, $data);

                return $profileModel->find($profileId) ?? [];
            }
        }

        $data['version']    = 1;
        $data['created_by'] = $userId;
        $newId              = (int) $profileModel->insert($data, true);

        model(ImportSessionModel::class)->update($sessionId, ['mapping_profile_id' => $newId]);

        return $profileModel->find($newId) ?? [];
    }

    /**
     * Apply a compatible profile onto an active import session's columns.
     */
    public function applyToSession(int $sessionId, int $profileId): int
    {
        $profile = model(ImportMappingProfileModel::class)->find($profileId);
        if ($profile === null) {
            throw new \RuntimeException('Mapping profile not found.');
        }

        $mapCfg = json_decode((string) ($profile['mapping_config'] ?? '{}'), true) ?: [];
        $txCfg  = json_decode((string) ($profile['transformation_config'] ?? '{}'), true) ?: [];
        $dupCfg = json_decode((string) ($profile['duplicate_config'] ?? '{}'), true) ?: [];

        $normMap = [];
        foreach ($mapCfg as $src => $dest) {
            $normMap[$this->aliasService->normalizeHeader((string) $src)] = ['dest' => $dest, 'tx' => $txCfg[$src] ?? []];
        }

        $colMdl  = model(ImportColumnModel::class);
        $columns = $colMdl->where('import_session_id', $sessionId)->findAll();
        $applied = 0;

        foreach ($columns as $col) {
            $nh = (string) $col['normalized_header'];
            if (isset($normMap[$nh])) {
                $colMdl->update($col['id'], [
                    'destination_field'     => $normMap[$nh]['dest'],
                    'matching_score'        => 98,
                    'mapping_status'        => 'strong',
                    'mapping_reason'        => "Applied from saved profile '{$profile['profile_name']}'.",
                    'transformation_config' => json_encode($normMap[$nh]['tx'], JSON_UNESCAPED_UNICODE),
                    'is_ignored'            => 0,
                ]);
                $applied++;
            }
        }

        model(ImportSessionModel::class)->update($sessionId, [
            'mapping_profile_id' => $profileId,
            'import_mode'        => $profile['import_mode'] ?: 'insert_only',
            'matching_key'       => $dupCfg['matching_key'] ?? 'phone_number',
            'duplicate_strategy' => $dupCfg['duplicate_strategy'] ?? 'skip',
        ]);

        return $applied;
    }
}
