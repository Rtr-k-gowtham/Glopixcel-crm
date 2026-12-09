<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use CodeIgniter\Database\BaseConnection;

class DuplicateDetectionService
{
    private BaseConnection $db;
    private FuzzyMatchingService $fuzzy;

    private array $dbByPhone = [];
    private array $dbByEmail = [];
    private array $dbByLeadCode = [];
    private array $dbLeadsAll = [];

    public function __construct()
    {
        $this->db    = db_connect();
        $this->fuzzy = new FuzzyMatchingService();
        $this->preloadCrmLeads();
    }

    private function preloadCrmLeads(): void
    {
        $rows = $this->db->table('leads l')
            ->select('l.id, l.lead_code, l.company_name, l.phone_number, l.contact_person, l.email, l.state_id, l.district_id, l.lead_type_id, l.meeting_type, l.volume_id, l.product_id')
            ->where('l.deleted_at', null)
            ->get()
            ->getResultArray();

        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $this->dbLeadsAll[$id] = $r;

            $phoneNorm = $this->phoneTail((string) $r['phone_number']);
            if ($phoneNorm !== '') {
                $this->dbByPhone[$phoneNorm][] = $r;
            }
            if (! empty($r['email'])) {
                $em = mb_strtolower(trim((string) $r['email']), 'UTF-8');
                $this->dbByEmail[$em][] = $r;
            }
            $this->dbByLeadCode[strtoupper(trim((string) $r['lead_code']))] = $r;
        }
    }

    /**
     * Evaluate incoming normalized row against existing CRM leads and previously seen file rows.
     *
     * @return array{
     *     duplicate_status: string,
     *     duplicate_score: int,
     *     matched_record_id: ?int,
     *     matched_fields: list<string>,
     *     conflicting_fields: list<string>,
     *     suggested_action: string,
     *     existing_record: ?array<string, mixed>
     * }
     */
    public function detect(array $normalized, array &$seenInFile, string $matchingKey = 'phone_number', string $defaultStrategy = 'skip'): array
    {
        $phoneTail = $this->phoneTail((string) ($normalized['phone_number'] ?? ''));
        $emailNorm = mb_strtolower(trim((string) ($normalized['email'] ?? '')), 'UTF-8');
        $compNorm  = mb_strtolower(trim((string) ($normalized['company_name'] ?? '')), 'UTF-8');
        $distId    = $normalized['district_id'] ?? null;
        $leadCode  = strtoupper(trim((string) ($normalized['lead_code'] ?? '')));

        // 1. Check exact matching key for Update/Insert modes
        $candidates = [];
        if ($matchingKey === 'lead_code' && $leadCode !== '' && isset($this->dbByLeadCode[$leadCode])) {
            $candidates[] = $this->dbByLeadCode[$leadCode];
        }
        if ($phoneTail !== '' && isset($this->dbByPhone[$phoneTail])) {
            foreach ($this->dbByPhone[$phoneTail] as $c) {
                $candidates[$c['id']] = $c;
            }
        }
        if ($emailNorm !== '' && isset($this->dbByEmail[$emailNorm])) {
            foreach ($this->dbByEmail[$emailNorm] as $c) {
                $candidates[$c['id']] = $c;
            }
        }

        // Multiple existing CRM records match -> conflict requiring manual review!
        if (count($candidates) > 1) {
            $first = reset($candidates);

            return [
                'duplicate_status'   => 'conflict',
                'duplicate_score'    => 90,
                'matched_record_id'  => (int) $first['id'],
                'matched_fields'     => ['multiple_records_matched'],
                'conflicting_fields' => ['ambiguous_match'],
                'suggested_action'   => 'manual_review',
                'existing_record'    => $first,
            ];
        }

        // Within-file duplicate check
        $fileKey = $phoneTail !== '' ? ('p:' . $phoneTail) : ($emailNorm !== '' ? ('e:' . $emailNorm) : '');
        if ($fileKey !== '' && isset($seenInFile[$fileKey])) {
            return [
                'duplicate_status'   => 'exact_duplicate',
                'duplicate_score'    => 98,
                'matched_record_id'  => null,
                'matched_fields'     => [$phoneTail !== '' ? 'phone_number (in file)' : 'email (in file)'],
                'conflicting_fields' => [],
                'suggested_action'   => 'skip',
                'existing_record'    => null,
            ];
        }
        if ($fileKey !== '') {
            $seenInFile[$fileKey] = true;
        }

        if (count($candidates) === 1) {
            $existing = reset($candidates);
            $matched  = [];
            $conflict = [];
            $score    = 0;

            if ($phoneTail !== '' && $this->phoneTail((string) $existing['phone_number']) === $phoneTail) {
                $matched[] = 'phone_number';
                $score += 50;
            }
            if ($emailNorm !== '' && mb_strtolower((string) ($existing['email'] ?? ''), 'UTF-8') === $emailNorm) {
                $matched[] = 'email';
                $score += 35;
            }

            $exCompNorm = mb_strtolower(trim((string) $existing['company_name']), 'UTF-8');
            $compSim    = $compNorm !== '' ? $this->fuzzy->similarity($compNorm, $exCompNorm) : 0.0;

            if ($compSim >= 0.90) {
                $matched[] = 'company_name';
                $score += 35;
            } elseif ($compNorm !== '' && $compSim < 0.55) {
                // Shared company phone number with different company/contact -> treat as possible/conflict, NOT blind overwrite!
                $conflict[] = 'company_name';
                $score -= 10;
            }

            $exContact = mb_strtolower(trim((string) ($existing['contact_person'] ?? '')), 'UTF-8');
            $inContact = mb_strtolower(trim((string) ($normalized['contact_person'] ?? '')), 'UTF-8');
            if ($exContact !== '' && $inContact !== '' && $this->fuzzy->similarity($inContact, $exContact) < 0.55) {
                $conflict[] = 'contact_person';
            }

            // Do not treat shared phone alone as definitive identical contact when company/contact differs
            $dupStatus = 'exact_duplicate';
            if ($conflict !== [] && ! in_array('company_name', $matched, true)) {
                $dupStatus = 'possible_duplicate';
            } elseif ($score < 75) {
                $dupStatus = 'possible_duplicate';
            }

            $suggested = match ($defaultStrategy) {
                'update'       => $dupStatus === 'exact_duplicate' ? 'update' : 'manual_review',
                'fill_missing' => 'fill_missing',
                'create_new'   => 'insert',
                default        => 'skip',
            };

            return [
                'duplicate_status'   => $dupStatus,
                'duplicate_score'    => max(50, min(100, $score)),
                'matched_record_id'  => (int) $existing['id'],
                'matched_fields'     => $matched,
                'conflicting_fields' => $conflict,
                'suggested_action'   => $suggested,
                'existing_record'    => $existing,
            ];
        }

        // Fuzzy company + district check for possible duplicates
        if ($compNorm !== '' && $distId !== null) {
            foreach ($this->dbLeadsAll as $existing) {
                if ((int) ($existing['district_id'] ?? 0) !== (int) $distId) {
                    continue;
                }
                $sim = $this->fuzzy->similarity($compNorm, mb_strtolower((string) $existing['company_name'], 'UTF-8'));
                if ($sim >= 0.88) {
                    return [
                        'duplicate_status'   => 'possible_duplicate',
                        'duplicate_score'    => (int) round($sim * 100),
                        'matched_record_id'  => (int) $existing['id'],
                        'matched_fields'     => ['company_name', 'district_id'],
                        'conflicting_fields' => ['phone_number'],
                        'suggested_action'   => 'manual_review',
                        'existing_record'    => $existing,
                    ];
                }
            }
        }

        return [
            'duplicate_status'   => 'new',
            'duplicate_score'    => 0,
            'matched_record_id'  => null,
            'matched_fields'     => [],
            'conflicting_fields' => [],
            'suggested_action'   => 'insert',
            'existing_record'    => null,
        ];
    }

    private function phoneTail(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }
}
