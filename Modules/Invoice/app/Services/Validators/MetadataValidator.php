<?php

declare(strict_types=1);

namespace Modules\Invoice\Services\Validators;

use Modules\Invoice\Contracts\SnapshotValidatorInterface;
use Modules\Invoice\Exceptions\SnapshotValidationException;

/**
 * Snapshot metadata must carry system version, locale and generation time — parity port of legacy
 * app/Services/Invoice/Validators/MetadataValidator.php (all lines).
 */
class MetadataValidator implements SnapshotValidatorInterface
{
    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function validate(array $snapshot): void
    {
        $metadata = (array) ($snapshot['metadata'] ?? []);

        if (! isset($metadata['system_version'])) {
            throw new SnapshotValidationException('metadata.system_version is required');
        }

        if (! isset($metadata['locale'])) {
            throw new SnapshotValidationException('metadata.locale is required');
        }

        if (! is_string($metadata['locale'])) {
            throw new SnapshotValidationException('metadata.locale must be a string');
        }

        if (! isset($metadata['generated_at'])) {
            throw new SnapshotValidationException('metadata.generated_at is required');
        }
    }
}
