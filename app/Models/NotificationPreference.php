<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    protected $fillable = [
        'user_id',
        'category',
        'in_app',
        'email',
        'digest_only',
    ];

    protected $casts = [
        'in_app' => 'boolean',
        'email' => 'boolean',
        'digest_only' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Older rows and callers use plural / alternate names. Map them onto one vocabulary. */
    public const CATEGORY_ALIASES = [
        'timesheets' => 'timesheet',
        'assets' => 'asset',
        'meetings' => 'meeting',
        'contracts' => 'contract',
        'delegations' => 'delegation',
        'projects' => 'project',
        'system' => 'general',
        'recruitment' => 'recruitment',
    ];

    public static function normalizeCategory(?string $category): string
    {
        $category = strtolower(trim((string) $category)) ?: 'general';

        return self::CATEGORY_ALIASES[$category] ?? $category;
    }

    /**
     * Get preference for a user + category, defaulting to sensible values.
     * Email is always on: every notification is emailed.
     */
    public static function resolveFor(User $user, string $category): self
    {
        $category = self::normalizeCategory($category);

        $pref = self::firstOrCreate(
            ['user_id' => $user->id, 'category' => $category],
            ['in_app' => true, 'email' => true, 'digest_only' => false]
        );

        if (! $pref->email || $pref->digest_only) {
            $pref->forceFill(['email' => true, 'digest_only' => false])->save();
        }

        return $pref;
    }
}