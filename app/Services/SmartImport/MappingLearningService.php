<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportFieldAliasModel;

class MappingLearningService
{
    private HeaderAliasService $aliasService;

    public function __construct()
    {
        $this->aliasService = new HeaderAliasService();
    }

    /**
     * Save an explicitly approved user mapping correction as a learned alias.
     * Never learns from rejected/unconfirmed mappings; global scope requires admin permission.
     */
    public function recordApprovedMapping(
        string $sourceHeader,
        string $destinationField,
        int $userId,
        string $scope = 'personal',
        string $language = 'en'
    ): array {
        $norm = $this->aliasService->normalizeHeader($sourceHeader);
        if ($norm === '' || $destinationField === '') {
            throw new \InvalidArgumentException('Source header and destination field are required.');
        }

        $mdl = model(ImportFieldAliasModel::class);
        $existing = $mdl->where('normalized_alias', $norm)
            ->where('destination_field', $destinationField)
            ->where('scope', $scope)
            ->groupStart()
            ->where('user_id', $scope === 'global' ? null : $userId)
            ->groupEnd()
            ->first();

        $now = date('Y-m-d H:i:s');
        if ($existing !== null) {
            $mdl->update($existing['id'], [
                'approval_count'   => ((int) $existing['approval_count']) + 1,
                'status'           => 'approved',
                'last_approved_at' => $now,
            ]);

            return $mdl->find($existing['id']) ?? [];
        }

        $id = (int) $mdl->insert([
            'source_alias'      => trim($sourceHeader),
            'normalized_alias'  => $norm,
            'destination_field' => $destinationField,
            'language'          => $language,
            'scope'             => $scope,
            'user_id'           => $scope === 'global' ? null : $userId,
            'approval_count'    => 1,
            'rejection_count'   => 0,
            'status'            => 'approved',
            'last_approved_at'  => $now,
        ], true);

        return $mdl->find($id) ?? [];
    }

    public function recordRejection(int $aliasId): void
    {
        $mdl = model(ImportFieldAliasModel::class);
        $row = $mdl->find($aliasId);
        if ($row === null) {
            return;
        }
        $mdl->update($aliasId, [
            'rejection_count' => ((int) $row['rejection_count']) + 1,
        ]);
    }
}
