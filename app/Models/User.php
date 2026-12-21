<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\Document;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Campos atribuíveis em massa. `role`, `plan_id`, `is_blocked` ficam de fora
     * de propósito: só mudam por ações explícitas (admin / billing).
     */
    protected $fillable = [
        'name', 'email', 'password', 'phone', 'bio', 'city', 'lat', 'lng',
        'preferred_sports', 'lgpd_consent_at', 'marketing_opt_in', 'avatar_path',
    ];

    protected $hidden = ['password', 'remember_token', 'cpf_cnpj', 'cpf_cnpj_hash'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'cpf_cnpj' => 'encrypted',
            'preferred_sports' => 'array',
            'lgpd_consent_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'is_blocked' => 'boolean',
            'last_login_at' => 'datetime',
            'plan_expires_at' => 'datetime',
            'lat' => 'float',
            'lng' => 'float',
        ];
    }

    // ---- Papéis -------------------------------------------------------------
    public function isSuperadmin(): bool
    {
        return $this->role === Role::Superadmin;
    }

    public function isOrganizer(): bool
    {
        return in_array($this->role, [Role::Organizer, Role::Superadmin], true);
    }

    public function hasRole(Role|string ...$roles): bool
    {
        foreach ($roles as $r) {
            if ($this->role === ($r instanceof Role ? $r : Role::from($r))) {
                return true;
            }
        }

        return false;
    }

    /** Define o documento (CPF/CNPJ) guardando versão criptografada e hash de busca. */
    public function setDocument(?string $doc): void
    {
        $digits = Document::digits($doc);
        $this->cpf_cnpj = $digits ?: null;
        $this->cpf_cnpj_hash = $digits ? Document::hash($digits) : null;
    }

    protected function maskedDocument(): Attribute
    {
        return Attribute::get(fn () => Document::mask($this->cpf_cnpj));
    }

    protected function initials(): Attribute
    {
        return Attribute::get(function () {
            $parts = preg_split('/\s+/', trim($this->name));

            return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).mb_substr(end($parts) ?: '', 0, 1));
        });
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn () => $this->avatar_path ? asset('storage/'.$this->avatar_path) : null);
    }

    // ---- Relações -----------------------------------------------------------
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function organizedEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'organizer_id');
    }

    /** Partidas em que o usuário é co-organizador. */
    public function managedEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_managers')->withTimestamps();
    }

    public function participations(): HasMany
    {
        return $this->hasMany(EventParticipant::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function asaasCustomer(): HasOne
    {
        return $this->hasOne(AsaasCustomer::class);
    }

    public function activeSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->whereIn('status', ['active', 'overdue'])->latestOfMany();
    }
}
