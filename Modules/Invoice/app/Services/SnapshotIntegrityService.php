<?php

declare(strict_types=1);

namespace Modules\Invoice\Services;

/**
 * Canonical snapshot hashing — parity port of legacy app/Services/Invoice/SnapshotIntegrityService.php
 * (all lines).
 *
 * Keys are sorted recursively before encoding, so the hash is independent of key order and stable across
 * re-encodes. verify() is constant-time.
 */
class SnapshotIntegrityService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function computeHash(array $data): string
    {
        $sorted = $this->sortRecursive($data);
        $json = json_encode($sorted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', (string) $json);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function verify(array $data, string $expectedHash): bool
    {
        return hash_equals($expectedHash, $this->computeHash($data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sortRecursive(array $data): array
    {
        ksort($data);

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }
}
