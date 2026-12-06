<?php

declare(strict_types=1);

namespace Modules\Invoice\Services\Validators;

use Modules\Invoice\Contracts\SnapshotValidatorInterface;
use Modules\Invoice\Exceptions\UnsupportedSchemaException;

/**
 * Only known snapshot schema/version pairs may be issued — parity port of legacy
 * app/Services/Invoice/Validators/SnapshotVersionValidator.php (all lines).
 */
class SnapshotVersionValidator implements SnapshotValidatorInterface
{
    private const SUPPORTED_SCHEMA_VERSIONS = [2, 3];

    private const SUPPORTED_SNAPSHOT_VERSIONS = ['2.0.0', '2.1.0'];

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function validate(array $snapshot): void
    {
        $schema = $snapshot['snapshot_schema'] ?? null;
        $version = $snapshot['snapshot_version'] ?? null;

        if ($schema === null || ! is_int($schema)) {
            throw new UnsupportedSchemaException((string) (int) $schema);
        }

        if (! in_array($schema, self::SUPPORTED_SCHEMA_VERSIONS, true)) {
            throw new UnsupportedSchemaException((string) $schema);
        }

        if ($version !== null && ! in_array($version, self::SUPPORTED_SNAPSHOT_VERSIONS, true)) {
            throw new UnsupportedSchemaException((string) $schema);
        }
    }
}
