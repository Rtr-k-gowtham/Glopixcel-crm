<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use Config\SmartImport;

/**
 * Optional AI-Assisted Mapping Adapter.
 * Strictly disabled by default and never required for Smart Import operation.
 * Never sends full customer spreadsheets; only sanitized headers and synthetic pattern tokens.
 */
class AiMappingAdapterService
{
    private SmartImport $config;

    public function __construct()
    {
        $this->config = config(SmartImport::class);
    }

    public function isAvailable(): bool
    {
        return $this->config->aiEnabled
            && $this->config->aiProvider !== 'none'
            && $this->config->aiEndpoint !== ''
            && $this->config->aiApiKey !== '';
    }

    /**
     * Request structured destination field suggestion for an ambiguous header using masked metadata only.
     *
     * @return array{destination_field: ?string, reason: string}|null
     */
    public function suggestAmbiguousColumn(string $header, string $detectedType, array $allowedFieldKeys): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }

        // Only send sanitized header + abstract type (zero customer PII)
        $payload = [
            'model'    => $this->config->aiModel ?: 'gpt-4o-mini',
            'messages' => [
                [
                    'role'    => 'system',
                    'content' => 'Return strict JSON {"destination_field":"<key|null>","reason":"<short>"} choosing ONLY from allowed keys: ' . implode(',', $allowedFieldKeys),
                ],
                [
                    'role'    => 'user',
                    'content' => json_encode([
                        'header'        => substr($header, 0, 80),
                        'detected_type' => $detectedType,
                    ]),
                ],
            ],
            'temperature' => 0,
        ];

        $client = service('curlrequest');
        try {
            $resp = $client->post($this->config->aiEndpoint, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->config->aiApiKey,
                    'Content-Type'  => 'application/json',
                ],
                'json'    => $payload,
                'timeout' => 5,
            ]);
            if ($resp->getStatusCode() !== 200) {
                return null;
            }
            $data    = json_decode((string) $resp->getBody(), true);
            $content = (string) ($data['choices'][0]['message']['content'] ?? '');
            $parsed  = json_decode($content, true);
            if (! is_array($parsed)) {
                return null;
            }
            $field = $parsed['destination_field'] ?? null;
            if ($field !== null && ! in_array($field, $allowedFieldKeys, true)) {
                return null;
            }

            return [
                'destination_field' => $field,
                'reason'            => 'AI assistant suggestion: ' . substr((string) ($parsed['reason'] ?? ''), 0, 180),
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
