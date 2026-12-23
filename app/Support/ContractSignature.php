<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared helpers for embedding employee portal signatures into contract PDFs.
 */
class ContractSignature
{
    public const OLAM_CLIENT_NAME = 'Olam Food Ingredients';

    /**
     * Normalize any Olam client label (e.g. "Olam Food", "olamfood", "OFI") to the official name.
     */
    public static function normalizeClientName(?string $client): string
    {
        $raw = trim((string) $client);
        if ($raw === '') {
            return '';
        }
        $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $raw));
        if (str_contains($norm, 'olam')) {
            return self::OLAM_CLIENT_NAME;
        }
        return $raw;
    }

    public static function isOlam(?string $client): bool
    {
        return str_contains(strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $client)), 'olam');
    }

    /**
     * Resolve a stored signature filename/path into a base64 data URI (or null if not found).
     */
    public static function dataUri(?string $signature, array $subFolders = []): ?string
    {
        $signature = trim((string) $signature);
        if ($signature === '') {
            return null;
        }
        if (str_starts_with($signature, 'data:image')) {
            return $signature;
        }

        $clean = basename($signature);
        $relative = ltrim($signature, '/');

        $candidates = [
            public_path('images/signatures/' . $clean),
            public_path($relative),
            public_path('storage/images/signatures/' . $clean),
            public_path('storage/signatures/' . $clean),
            storage_path('app/public/images/signatures/' . $clean),
            storage_path('app/public/signatures/' . $clean),
            storage_path('app/public/' . $relative),
        ];
        foreach (array_merge($subFolders, ['olamfoodcon/signatures', 'olamfoodcon', 'melcomcon']) as $folder) {
            $candidates[] = public_path('images/' . trim($folder, '/') . '/' . $clean);
        }

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
                if ($ext === 'jpg') {
                    $ext = 'jpeg';
                }
                return 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($path));
            }
        }

        return null;
    }

    /**
     * Signature saved on the employee portal (newemployeedata), optionally only if signed on/after a date.
     *
     * @return array{signature: ?string, signed_at: ?string}
     */
    public static function portalSignature(string $staffId, $notBefore = null): array
    {
        if (!Schema::hasTable('newemployeedata') || !Schema::hasColumn('newemployeedata', 'signature')) {
            return ['signature' => null, 'signed_at' => null];
        }

        $hasDate = Schema::hasColumn('newemployeedata', 'signature_date');
        $row = DB::table('newemployeedata')
            ->where('staffid', $staffId)
            ->first($hasDate ? ['signature', 'signature_date'] : ['signature']);

        if (!$row || empty($row->signature)) {
            return ['signature' => null, 'signed_at' => null];
        }

        $signedAt = $hasDate ? ($row->signature_date ?? null) : null;
        if ($notBefore && $signedAt && strtotime((string) $signedAt) < strtotime((string) $notBefore)) {
            return ['signature' => null, 'signed_at' => null];
        }
        if ($notBefore && !$signedAt) {
            return ['signature' => null, 'signed_at' => null];
        }

        return ['signature' => $row->signature, 'signed_at' => $signedAt];
    }
}
