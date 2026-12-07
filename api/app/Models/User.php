<?php

namespace App\Models;

use Filament\Panel;
use App\Models\Scopes\ClubScope;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Passwords\CanResetPassword;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Behaviors\HasRoles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use App\Models\Behaviors\PrefersLocale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Filament\Models\Contracts\HasTenants;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Contracts\Translation\HasLocalePreference;

class User extends Authenticatable implements FilamentUser, HasLocalePreference, HasTenants
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, PrefersLocale, CanResetPassword;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'preferred_locale',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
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
            'is_super_admin' => 'boolean',
        ];
    }

    /**
     * Relationships
     * ------------------------------------------------------------------------
     */
    public function clubs(): MorphToMany
    {
        return $this->morphToMany(
            Club::class,
            'model',
            'model_has_roles',
            'model_id',
            'club_id'
        );
    }

    /**
     * Super admins are global (not bound to a club/team). The flag is intentionally
     * not mass assignable and can only be set via the Filament panel or the database.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    /**
     * Whether the user holds any role in the given club (independent of the current team).
     */
    public function belongsToClub(?int $clubId): bool
    {
        return $clubId !== null && $this->clubMembershipsQuery()->where('club_id', $clubId)->exists();
    }

    /**
     * Whether the user holds roles in clubs other than the given one. Such accounts are
     * shared between clubs, so a single club must not change their credentials or delete them.
     */
    public function belongsToOtherClubs(?int $clubId): bool
    {
        $query = $this->clubMembershipsQuery();

        if ($clubId !== null) {
            $query->where('club_id', '!=', $clubId);
        }

        return $query->exists();
    }

    private function clubMembershipsQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('model_has_roles')
            ->where('model_type', $this->getMorphClass())
            ->where('model_id', $this->getKey());
    }

    public function getTenants(Panel $panel): Collection
    {
        // Super admins see every club, regardless of their club-scoped roles.
        if ($this->isSuperAdmin()) {
            return Club::all();
        }

        return $this->clubs;
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->clubs()->whereKey($tenant)->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isSuperAdmin();
    }

    public function getDefaultClub(): ?Club
    {
        return $this->clubs()
            ->withoutGlobalScope(ClubScope::class)
            ->orderBy('clubs.id')
            ->first();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(
            (new ResetPassword($token))
                ->locale(app()->getLocale())
        );
    }
}
