<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_ORGANISATEUR = 'organisateur';

    public const ROLE_SCANNEUR = 'scanneur';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'actif',
        'must_change_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'actif' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function admin(): HasOne
    {
        return $this->hasOne(Admin::class);
    }

    public function organisateur(): HasOne
    {
        return $this->hasOne(Organisateur::class);
    }

    public function scanneur(): HasOne
    {
        return $this->hasOne(Scanneur::class);
    }

    /** Administrateur opérationnel (le super administrateur n'en est PAS un : il ne fait que superviser). */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** Peut consulter le back-office global (admin ou super admin). */
    public function canSupervise(): bool
    {
        return $this->isAdmin() || $this->isSuperAdmin();
    }

    public function isOrganisateur(): bool
    {
        return $this->role === self::ROLE_ORGANISATEUR;
    }

    public function isScanneur(): bool
    {
        return $this->role === self::ROLE_SCANNEUR;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /** Rôles de comptes que cet utilisateur peut créer ou administrer. */
    public function rolesGerables(): array
    {
        return match (true) {
            $this->isSuperAdmin() => [self::ROLE_ADMIN],
            $this->isAdmin() => [self::ROLE_ORGANISATEUR, self::ROLE_SCANNEUR],
            default => [],
        };
    }

    public function peutGererCompte(self $cible): bool
    {
        return $this->is($cible) || in_array($cible->role, $this->rolesGerables(), true);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => 'Super administrateur',
            self::ROLE_ADMIN => 'Administrateur',
            self::ROLE_ORGANISATEUR => 'Organisateur',
            self::ROLE_SCANNEUR => 'Contrôleur',
            default => ucfirst((string) $this->role),
        };
    }

    /** Page d'accueil selon le rôle. */
    public function homeRoute(): string
    {
        return match ($this->role) {
            self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN => route('dashboard.admin.viewDash'),
            self::ROLE_ORGANISATEUR => route('dashboard_orginasateur.show'),
            self::ROLE_SCANNEUR => route('scanneur.showScanner'),
            default => route('login'),
        };
    }
}
