<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A suggestion of the classification assistant and the human decision that
 * followed (ISO 23081-1, metadata about processes and agents). Once decided,
 * the row is evidence: it can no longer be changed.
 */
class AssistantDecision extends Model
{
    /** The suggestions are shown before the decision. */
    public const ASSISTED = 'assisted';

    /** The archivist decides first; the suggestions are revealed afterwards. */
    public const ALONE = 'alone';

    public const ACCEPTED = 'accepted';

    public const CORRECTED = 'corrected';

    public const REJECTED = 'rejected';

    public const OWN = 'own';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'parameters' => 'array', 'suggestions' => 'array', 'suggested_at' => 'datetime',
            'decided_at' => 'datetime', 'is_example' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $d) {
            if ($d->getOriginal('decision') !== null) {
                throw new LogicException('A decision taken with the assistant cannot be changed.');
            }
        });
        static::deleting(fn () => throw new LogicException('A decision taken with the assistant cannot be deleted.'));
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isDecided(): bool
    {
        return $this->decision !== null;
    }

    public function label(): string
    {
        return 'AI-'.substr($this->uuid, 0, 8).' · '.$this->title;
    }

    public function decisionLabel(): string
    {
        return match ($this->decision) {
            self::ACCEPTED => __('Accepted'),
            self::CORRECTED => __('Corrected'),
            self::REJECTED => __('Rejected'),
            self::OWN => __('Decided without assistance'),
            default => __('Waiting for a decision'),
        };
    }

    /** Own decisions, or all of them for the roles that supervise the assistant. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        // Public demonstration accounts never see what real accounts wrote.
        if (str_ends_with((string) $user->email, '@demo.edrms')) {
            $query->whereIn('user_id', User::query()->where('email', 'like', '%@demo.edrms')->select('id'));
        }

        return $query->where(fn ($q) => $q->where('user_id', $user->id)
            ->when($user->hasAbility('assistant.supervise'), fn ($w) => $w
                ->orWhereNull('document_id')
                ->orWhereIn('document_id', Document::query()->visibleTo($user)->select('id'))));
    }
}
