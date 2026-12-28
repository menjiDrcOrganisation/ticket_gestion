<?php

namespace App\Models;

use App\Enums\Devise;
use App\Enums\TransactionStatut;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference',
        'idempotency_key',
        'montant',
        'montant_unitaire',
        'nombre_billet',
        'numero_telephone',
        'nom_complet_client',
        'email_client',
        'statut',
        'type',
        'methode_paiement',
        'gateway',
        'devise',
        'description',
        'billet_id',
        'evenement_id',
        'type_billet_id',
        'provider_reference',
        'gateway_reference',
        'callback_payload',
        'payment_started_at',
        'paid_at',
        'failed_at',
        'expires_at',
        'stock_reserved_at',
        'stock_released_at',
        'ticket_email_sent_at',
        'ticket_email_attempts',
        'ticket_email_error',
        'refunded_at',
        'refunded_by',
        'refund_reference',
        'refund_reason',
    ];

    protected $hidden = ['callback_payload'];

    protected function casts(): array
    {
        return [
            'statut' => TransactionStatut::class,
            'montant' => 'decimal:2',
            'montant_unitaire' => 'decimal:2',
            'callback_payload' => 'array',
            'payment_started_at' => 'datetime',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'expires_at' => 'datetime',
            'stock_reserved_at' => 'datetime',
            'stock_released_at' => 'datetime',
            'ticket_email_sent_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function billet(): BelongsTo
    {
        return $this->belongsTo(Billet::class)->withTrashed();
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class, 'evenement_id')->withTrashed();
    }

    public function typeBillet(): BelongsTo
    {
        return $this->belongsTo(TypeBillet::class, 'type_billet_id');
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TransactionEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function log(string $type, string $message, array $data = [], ?User $user = null): TransactionEvent
    {
        return $this->events()->create([
            'type' => $type,
            'message' => $message,
            'data' => $data ?: null,
            'user_id' => $user?->id ?? auth()->id(),
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    public function deviseEnum(): Devise
    {
        return Devise::tryFrom((string) $this->devise) ?? Devise::CDF;
    }

    public function montantFormate(): string
    {
        return $this->deviseEnum()->format($this->montant);
    }

    public function gatewayLabel(): string
    {
        return match (strtolower((string) $this->gateway)) {
            'maishapay' => 'MaishaPay',
            'flexpay' => 'FlexPay',
            'fake' => 'Simulation',
            default => $this->gateway ?: '—',
        };
    }

    /**
     * Encaissements payés ventilés par agrégateur puis par devise : chaque agrégateur verse sur son propre
     * compte marchand, les montants ne doivent jamais être additionnés entre FlexPay et MaishaPay.
     *
     * @return array<string, array<string, array{total: float, n: int}>> [gateway => [devise => …]]
     */
    public static function encaissementsParPasserelle(?\Illuminate\Database\Eloquent\Builder $query = null): array
    {
        $lignes = (clone ($query ?? self::query()))
            ->whereIn('statut', TransactionStatut::paidValues())
            ->setEagerLoads([])
            ->reorder()
            ->groupBy('gateway', 'devise')
            ->selectRaw('gateway, devise, SUM(montant) as total, COUNT(*) as n')
            ->get();

        $resultat = [];
        foreach ($lignes as $ligne) {
            $resultat[$ligne->gateway ?: 'inconnue'][$ligne->devise] = ['total' => (float) $ligne->total, 'n' => (int) $ligne->n];
        }
        ksort($resultat);

        return $resultat;
    }

    public function isPaid(): bool
    {
        return $this->statut?->isPaid() ?? false;
    }

    /**
     * Paiement reçu mais incohérent (montant, devise ou paiement déjà utilisé) : la commande attend un arbitrage manuel.
     * Le client ne doit pas pouvoir repayer, sinon il serait débité deux fois.
     */
    public function enControle(): bool
    {
        return $this->statut === TransactionStatut::ECHOUE
            && $this->events()->whereIn('type', ['amount_mismatch', 'currency_mismatch', 'amount_missing', 'provider_reference_reused'])->exists();
    }

    public function hasReservedStock(): bool
    {
        return $this->stock_reserved_at !== null && $this->stock_released_at === null;
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }
}
