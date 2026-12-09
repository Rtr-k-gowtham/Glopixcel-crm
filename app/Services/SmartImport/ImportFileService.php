<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportSessionModel;
use App\Services\ActivityLogService;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\SmartImport;
use RuntimeException;
use ZipArchive;

class ImportFileService
{
    private SmartImport $config;

    public function __construct()
    {
        $this->config = config(SmartImport::class);
    }

    /**
     * Validate and securely store an uploaded spreadsheet outside public/.
     *
     * @return array<string, mixed>
     */
    public function handleUpload(UploadedFile $file, int $userId): array
    {
        if (! $file->isValid()) {
            throw new RuntimeException('Upload failed: ' . $file->getErrorString());
        }

        $size = (int) $file->getSize();
        if ($size <= 0) {
            throw new RuntimeException('The uploaded file is empty.');
        }
        if ($size > $this->config->maxFileSizeBytes) {
            $maxMb = (int) round($this->config->maxFileSizeBytes / (1024 * 1024));
            throw new RuntimeException("File exceeds the maximum allowed size of {$maxMb} MB.");
        }

        $ext = strtolower($file->getClientExtension());
        if (! in_array($ext, $this->config->allowedExtensions, true)) {
            throw new RuntimeException('Unsupported file format. Allowed formats: ' . implode(', ', $this->config->allowedExtensions));
        }

        $tempPath = $file->getTempName();
        $this->validateFileSignatureAndSafety($tempPath, $ext);

        $storageDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'smart_import';
        if (! is_dir($storageDir)) {
            mkdir($storageDir, 0775, true);
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $file->move($storageDir, $storedName);
        $fullPath = $storageDir . DIRECTORY_SEPARATOR . $storedName;

        $checksum   = hash_file('sha256', $fullPath) ?: '';
        $importCode = 'GLX-IMP-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));

        $sessionModel = model(ImportSessionModel::class);
        $sessionId    = (int) $sessionModel->insert([
            'import_code'        => $importCode,
            'user_id'            => $userId,
            'original_file_name' => $file->getClientName(),
            'stored_file_path'   => $storedName,
            'file_type'          => $ext,
            'file_size'          => $size,
            'file_checksum'      => $checksum,
            'import_mode'        => 'insert_only',
            'matching_key'       => 'phone_number',
            'duplicate_strategy' => 'skip',
            'status'             => 'uploaded',
        ], true);

        (new ActivityLogService())->log(
            'smart_import',
            'uploaded',
            "Uploaded {$file->getClientName()} ({$importCode})",
            null,
            $userId
        );

        return $sessionModel->find($sessionId) ?? [];
    }

    public function getSessionFilePath(array $session): string
    {
        $file = basename((string) ($session['stored_file_path'] ?? ''));

        return WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'smart_import' . DIRECTORY_SEPARATOR . $file;
    }

    /**
     * Validate magic bytes, encryption, and ZIP decompression limits.
     */
    public function validateFileSignatureAndSafety(string $path, string $ext): void
    {
        $fp = fopen($path, 'rb');
        if ($fp === false) {
            throw new RuntimeException('Unable to read uploaded file.');
        }
        $header = fread($fp, 8) ?: '';
        fclose($fp);

        if (in_array($ext, ['xlsx', 'xlsm', 'ods'], true)) {
            if (! str_starts_with($header, "PK\x03\x04")) {
                throw new RuntimeException("File signature does not match a valid .{$ext} archive.");
            }

            if (class_exists(ZipArchive::class)) {
                $zip = new ZipArchive();
                if ($zip->open($path) !== true) {
                    throw new RuntimeException('Unable to open spreadsheet archive; file may be corrupted.');
                }

                $totalUncompressed = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    if ($stat === false) {
                        continue;
                    }
                    $name = (string) ($stat['name'] ?? '');
                    if (stripos($name, 'EncryptedPackage') !== false || stripos($name, 'encryption') !== false) {
                        $zip->close();
                        throw new RuntimeException('Password-protected or encrypted spreadsheets are not supported.');
                    }
                    $totalUncompressed += (int) ($stat['size'] ?? 0);
                    if ($totalUncompressed > $this->config->maxDecompressedBytes) {
                        $zip->close();
                        throw new RuntimeException('Spreadsheet archive exceeds safe decompression limits.');
                    }
                }
                $zip->close();
            }
        } elseif ($ext === 'xls') {
            $oleSig = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
            if (! str_starts_with($header, $oleSig)) {
                throw new RuntimeException('File signature does not match a valid .xls workbook.');
            }
        } else {
            // CSV / TSV: reject binary payloads containing NUL bytes outside UTF-16 BOM
            $hasUtf16Bom = str_starts_with($header, "\xFF\xFE") || str_starts_with($header, "\xFE\xFF");
            if (! $hasUtf16Bom && str_contains($header, "\x00")) {
                throw new RuntimeException('Uploaded text file appears to be binary or corrupted.');
            }
        }
    }
}
