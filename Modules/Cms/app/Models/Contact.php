<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $subject
 * @property string $message
 * @property bool $is_read
 * @property bool $is_replay
 */
// Parity port of Marvel\Database\Models\Contact
// (legacy packages/marvel/src/Database/Models/Contact.php). Note the legacy `is_replay` spelling.
class Contact extends Model
{
    use SoftDeletes;

    protected $table = 'contacts';

    protected $fillable = [
        'name',
        'email',
        'subject',
        'message',
        'is_read',
        'is_replay',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'is_replay' => 'boolean',
    ];

    /**
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    public function scopeRead(Builder $query): Builder
    {
        return $query->where('is_read', true);
    }

    /**
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('is_read', false);
    }

    /**
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    public function scopeReplay(Builder $query): Builder
    {
        return $query->where('is_replay', true);
    }
}
