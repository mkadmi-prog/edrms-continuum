<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One routing of a mail item (إحالة): to a unit or a person, with an instruction. */
class MailRouting extends Model
{
    protected $fillable = ['mail_item_id', 'from_user_id', 'to_org_unit_id', 'to_user_id', 'instruction', 'comment'];

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'to_org_unit_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
