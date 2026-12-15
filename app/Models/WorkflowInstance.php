<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowInstance extends Model
{
    protected $fillable = ['workflow_template_id', 'document_id', 'mail_item_id', 'started_by', 'status', 'current_step', 'comment'];

    protected $attributes = ['status' => 'running', 'current_step' => 0];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'current_step' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkflowTemplate::class, 'workflow_template_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function mailItem(): BelongsTo
    {
        return $this->belongsTo(MailItem::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(WorkflowTask::class)->orderBy('id');
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }
}
