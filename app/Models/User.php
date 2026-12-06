<?php

namespace App\Models;

use App\Models\RaioX\RelatorioRaioX;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $whatsapp
 * @property bool $is_admin
 * @property bool $externo Conta de fora da equipe: usa a própria chave da Anthropic no Raio-X
 * @property string|null $chave_ia Chave da Anthropic da conta (cifrada no banco)
 * @property string|null $chave_ia_final Últimos 4 caracteres, para mostrar na tela
 * @property Carbon|null $chave_ia_verificada_em
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'chave_ia'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** Igual ao default do banco, para valer também em modelos recém-criados. */
    protected $attributes = [
        'is_admin' => false,
        'externo' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected static function booted(): void
    {
        // A FK apaga as exportações em cascata no banco, sem eventos Eloquent;
        // apagando antes por Eloquent, os arquivos também saem do disco (LGPD).
        static::deleting(function (self $user): void {
            $user->exportacoes()->each(fn (Exportacao $e) => $e->delete());
        });
    }

    /** @return HasMany<MonitoringTarget, $this> */
    public function monitoringTargets(): HasMany
    {
        return $this->hasMany(MonitoringTarget::class);
    }

    /** @return HasMany<Exportacao, $this> */
    public function exportacoes(): HasMany
    {
        return $this->hasMany(Exportacao::class);
    }

    /** @return HasMany<RelatorioRaioX, $this> */
    public function relatoriosRaioX(): HasMany
    {
        return $this->hasMany(RelatorioRaioX::class);
    }

    /** Destino do canal App\Notifications\Channels\WhatsAppChannel. */
    public function routeNotificationForWhatsapp(): ?string
    {
        return $this->whatsapp;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
            'externo' => 'boolean',
            'chave_ia' => 'encrypted',
            'chave_ia_verificada_em' => 'datetime',
        ];
    }

    public function temChaveIA(): bool
    {
        return filled($this->chave_ia);
    }

    /** Conta externa sem chave própria: não pode pedir Raio-X (a IA seria paga pela plataforma). */
    public function precisaChaveIA(): bool
    {
        return $this->externo && ! $this->temChaveIA();
    }

    /** Guarda a chave cifrada e os 4 últimos caracteres para exibição. */
    public function definirChaveIA(?string $chave): void
    {
        $chave = $chave !== null ? trim($chave) : null;

        $this->forceFill([
            'chave_ia' => $chave ?: null,
            'chave_ia_final' => $chave ? mb_substr($chave, -4) : null,
            'chave_ia_verificada_em' => $chave ? now() : null,
        ])->save();
    }
}
