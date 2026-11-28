<?php

declare(strict_types=1);

namespace Simplify\Hosting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A screenshot sent with a ticket message. The file sits on the panel's private local disk; only people who may see
 * the message can download it (TicketDesk::download).
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $message_id
 * @property string $name the file name the uploader gave it
 * @property string $path on the local disk
 * @property string $mime
 * @property int $size in bytes
 * @property Carbon|null $created_at
 */
final class TicketAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'simplify_hosting_ticket_attachments';

    protected $guarded = ['id'];

    protected $casts = ['ticket_id' => 'integer', 'message_id' => 'integer', 'size' => 'integer'];
}
