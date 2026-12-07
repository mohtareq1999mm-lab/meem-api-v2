<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * #185: private import evidence header.
 *
 * Deliberately has no lifecycle hooks, observers, or state transitions: a row
 * records bytes, identity, parser metadata, and malformed rows only.
 *
 * @property int $id
 * @property string $statement_key
 * @property string $provider_code
 * @property string $mode
 * @property string $account_code
 * @property string $original_name
 * @property string $disk
 * @property string $path
 * @property string $file_hash
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $parser_class
 * @property string $parser_version
 * @property int $parsed_line_count
 * @property array<int, array<string, mixed>>|null $malformed_rows
 * @property Carbon|null $created_at
 */
class SettlementImportFile extends Model
{
    protected $table = 'settlement_import_files';

    protected $fillable = [
        'statement_key',
        'provider_code',
        'mode',
        'account_code',
        'original_name',
        'disk',
        'path',
        'file_hash',
        'mime_type',
        'size_bytes',
        'parser_class',
        'parser_version',
        'parsed_line_count',
        'malformed_rows',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'parsed_line_count' => 'integer',
        'malformed_rows' => 'array',
    ];
}
