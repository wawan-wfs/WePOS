<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles, SoftDeletes;

    protected string $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'name',
        'email',
        'password',
        'pin_hash',
        'face_descriptor',
        'face_photo',
        'commission_rate',
        'phone',
        'avatar',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'pin_hash',
        'face_descriptor',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'face_descriptor' => 'array',
            'commission_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Additional stores accessible to this user via multi-outlet assignment.
     */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'store_user')
            ->withPivot(['role_name', 'is_default'])
            ->withTimestamps();
    }

    /**
     * All active stores accessible by this user (current store + assigned stores).
     *
     * @return Collection<int, Store>
     */
    public function accessibleStores(): Collection
    {
        $assigned = $this->stores()->where('stores.is_active', true)->orderBy('stores.name')->get();
        if ($this->store && !$assigned->contains('id', $this->store_id)) {
            $assigned->prepend($this->store);
        }

        return $assigned->values();
    }

    /**
     * Attendance clock-in / clock-out records for this user.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class);
    }

    /**
     * Orders created by this user
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Shifts for this user
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /**
     * Get current open shift
     */
    public function getCurrentShift(): ?Shift
    {
        return $this->shifts()->where('status', 'open')->first();
    }

    /**
     * Check if user has open shift
     */
    public function hasOpenShift(): bool
    {
        return $this->shifts()->where('status', 'open')->exists();
    }

    /**
     * Get initials
     */
    public function getInitialsAttribute(): string
    {
        $words = explode(' ', $this->name);
        $initials = '';
        foreach ($words as $word) {
            $initials .= strtoupper(substr($word, 0, 1));
        }
        return substr($initials, 0, 2);
    }

    /**
     * Whether this user has a supervisor PIN configured.
     */
    public function hasPin(): bool
    {
        return !empty($this->pin_hash);
    }

    /**
     * Verify a 6-digit supervisor PIN against this user's stored hash.
     */
    public function verifyPin(string $pin): bool
    {
        return !empty($this->pin_hash) && Hash::check($pin, $this->pin_hash);
    }

    /**
     * Find an active user in the given store whose PIN matches and holds the given permission.
     */
    public static function findSupervisorByPin(int $storeId, string $pin, string $permission): ?self
    {
        if (!preg_match('/^\d{6}$/', $pin)) {
            return null;
        }

        $candidates = static::where('store_id', $storeId)
            ->where('is_active', true)
            ->whereNotNull('pin_hash')
            ->get();

        foreach ($candidates as $candidate) {
            if ($candidate->verifyPin($pin) && $candidate->can($permission)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Find any active user in the store matching a 6-digit PIN (used for attendance clock-in/out).
     */
    public static function findActiveByPin(int $storeId, string $pin): ?self
    {
        if (!preg_match('/^\d{6}$/', $pin)) {
            return null;
        }

        $candidates = static::where('store_id', $storeId)
            ->where('is_active', true)
            ->whereNotNull('pin_hash')
            ->get();

        foreach ($candidates as $candidate) {
            if ($candidate->verifyPin($pin)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Whether this staff member has a registered face recognition descriptor.
     */
    public function hasFace(): bool
    {
        return is_array($this->face_descriptor) && count($this->face_descriptor) >= 16;
    }

    /**
     * Compute cosine similarity (0..1+) between two numeric feature vectors.
     *
     * @param  array<int, float|int>  $a
     * @param  array<int, float|int>  $b
     */
    public static function cosineSimilarity(array $a, array $b): float
    {
        $len = min(count($a), count($b));
        if ($len === 0 || count($a) !== count($b)) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $len; $i++) {
            $va = (float) $a[$i];
            $vb = (float) $b[$i];
            $dot += $va * $vb;
            $normA += $va * $va;
            $normB += $vb * $vb;
        }

        $denom = sqrt($normA) * sqrt($normB);
        if ($denom <= 1e-12) {
            return 0.0;
        }

        return round($dot / $denom, 4);
    }

    /**
     * Find the closest active user in the store matching a face descriptor above threshold.
     *
     * @param  array<int, float|int>  $descriptor
     * @return array{user: self, score: float}|null
     */
    public static function findActiveByFace(int $storeId, array $descriptor, float $threshold = 0.78): ?array
    {
        if (count($descriptor) < 16) {
            return null;
        }

        $candidates = static::where('store_id', $storeId)
            ->where('is_active', true)
            ->whereNotNull('face_descriptor')
            ->get();

        $bestUser = null;
        $bestScore = 0.0;

        foreach ($candidates as $candidate) {
            $stored = $candidate->face_descriptor;
            if (!is_array($stored) || count($stored) !== count($descriptor)) {
                continue;
            }
            $score = static::cosineSimilarity($stored, $descriptor);
            if ($score >= $threshold && $score > $bestScore) {
                $bestScore = $score;
                $bestUser = $candidate;
            }
        }

        return $bestUser ? ['user' => $bestUser, 'score' => $bestScore] : null;
    }

    /**
     * Scope for active users
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for store users
     */
    public function scopeForStore($query, int $storeId)
    {
        return $query->where('store_id', $storeId);
    }
}
