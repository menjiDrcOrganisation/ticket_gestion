<?php

namespace App\Services;

use App\Enums\EvenementStatut;
use App\Enums\RetraitStatut;
use App\Enums\TransactionStatut;
use App\Models\AuditLog;
use App\Models\DemandeEvenement;
use App\Models\Evenement;
use App\Models\Retrait;
use App\Models\Scan;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du back-office (issue #36).
 * Règles : une vente est datée par `paid_at` (et non `created_at`), les montants CDF et USD
 * ne sont jamais additionnés, et seuls les paiements confirmés comptent comme chiffre d'affaires.
 */
class DashboardMetricsService
{
    public function adminData(?int $periodDays = 30, ?int $eventId = null): array
    {
        $days = in_array($periodDays, [7, 30, 90], true) ? $periodDays : 30;
        $now = CarbonImmutable::now();
        $start = $now->subDays($days - 1)->startOfDay();
        $previousStart = $start->subDays($days);
        $paid = TransactionStatut::paidValues();

        $paidQuery = fn () => Transaction::query()->whereIn('statut', $paid)->whereNotNull('paid_at')
            ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId));

        // ---- KPIs de la période
        $revenue = $paidQuery()->whereBetween('paid_at', [$start, $now])
            ->groupBy('devise')->selectRaw('devise, SUM(montant) as total, SUM(nombre_billet) as billets, COUNT(*) as commandes')
            ->get()->keyBy('devise');
        $previousRevenue = $paidQuery()->where('paid_at', '>=', $previousStart)->where('paid_at', '<', $start)
            ->groupBy('devise')->selectRaw('devise, SUM(montant) as total')->pluck('total', 'devise');

        $billetsVendus = (int) $revenue->sum('billets');
        $billetsPrecedents = (int) $paidQuery()->where('paid_at', '>=', $previousStart)->where('paid_at', '<', $start)->sum('nombre_billet');

        $today = $paidQuery()->where('paid_at', '>=', $now->startOfDay());

        // ---- Courbe des ventes par jour et par devise
        $byDay = $paidQuery()->whereBetween('paid_at', [$start, $now])
            ->selectRaw('DATE(paid_at) as jour, devise, SUM(nombre_billet) as billets, SUM(montant) as total')
            ->groupBy('jour', 'devise')->get();

        $labels = $billetsSeries = $cdfSeries = $usdSeries = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $start->addDays($i)->toDateString();
            $labels[] = $start->addDays($i)->format('d/m');
            $rows = $byDay->where('jour', $d);
            $billetsSeries[] = (int) $rows->sum('billets');
            $cdfSeries[] = round((float) $rows->where('devise', 'CDF')->sum('total'), 2);
            $usdSeries[] = round((float) $rows->where('devise', 'USD')->sum('total'), 2);
        }

        $byType = $paidQuery()->join('type_billets', 'type_billets.id', '=', 'transactions.type_billet_id')
            ->whereBetween('transactions.paid_at', [$start, $now])
            ->selectRaw('type_billets.nom_type as label, SUM(transactions.nombre_billet) as total')
            ->groupBy('type_billets.nom_type')->orderByDesc('total')->limit(6)->get();

        // ---- Entonnoir des transactions sur la période (par date de création)
        $funnel = Transaction::query()->whereBetween('created_at', [$start, $now])
            ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))
            ->groupBy('statut')->selectRaw('statut, COUNT(*) as n')->pluck('n', 'statut');
        $totalTx = (int) $funnel->sum();
        $paidTx = (int) collect($paid)->sum(fn ($s) => $funnel[$s] ?? 0);

        // ---- Listes
        $topEvenements = $paidQuery()->with('evenement:id,nom,statut,date_debut')
            ->whereBetween('paid_at', [$start, $now])->whereNotNull('evenement_id')
            ->selectRaw('evenement_id, devise, SUM(nombre_billet) as billets_vendus, SUM(montant) as montant_total')
            ->groupBy('evenement_id', 'devise')->orderByDesc('billets_vendus')->limit(6)->get();

        $remplissageQuery = $eventId === null
            ? Evenement::query()->whereIn('statut', [EvenementStatut::OUVERT->value, EvenementStatut::SUSPENDU->value])
            : Evenement::withTrashed()->whereKey($eventId);

        $remplissage = $remplissageQuery
            ->withSum('tarifs as initial', 'quantite_initiale')
            ->withSum('tarifs as restant', 'nombre_billet')
            ->orderBy('date_debut')->limit(6)->get()
            ->map(fn ($e) => [
                'evenement' => $e,
                'initial' => (int) $e->initial,
                'vendus' => max(0, (int) $e->initial - (int) $e->restant),
                'taux' => $e->initial > 0 ? round(((int) $e->initial - (int) $e->restant) / $e->initial * 100) : 0,
            ]);

        $pendingStatuses = [RetraitStatut::EN_ATTENTE->value];

        return [
            'periodDays' => $days,
            'eventId' => $eventId,
            'kpis' => [
                'evenementsOuverts' => Evenement::query()
                    ->when($eventId !== null, fn ($query) => $query->whereKey($eventId))
                    ->where('statut', EvenementStatut::OUVERT->value)->count(),
                'evenementsSuspendus' => Evenement::query()
                    ->when($eventId !== null, fn ($query) => $query->whereKey($eventId))
                    ->where('statut', EvenementStatut::SUSPENDU->value)->count(),
                'billetsVendus' => $billetsVendus,
                'billetsVariation' => $this->variation($billetsVendus, $billetsPrecedents),
                'caCDF' => (float) ($revenue['CDF']->total ?? 0),
                'caUSD' => (float) ($revenue['USD']->total ?? 0),
                'caCDFVariation' => $this->variation((float) ($revenue['CDF']->total ?? 0), (float) ($previousRevenue['CDF'] ?? 0)),
                'caUSDVariation' => $this->variation((float) ($revenue['USD']->total ?? 0), (float) ($previousRevenue['USD'] ?? 0)),
                'commandesPayees' => (int) $revenue->sum('commandes'),
                'billetsAujourdhui' => (int) (clone $today)->sum('nombre_billet'),
                'caAujourdhuiCDF' => (float) (clone $today)->where('devise', 'CDF')->sum('montant'),
                'caAujourdhuiUSD' => (float) (clone $today)->where('devise', 'USD')->sum('montant'),
                'tauxConversion' => $totalTx > 0 ? round($paidTx / $totalTx * 100, 1) : 0,
                'transactionsEnAttente' => Transaction::whereIn('statut', [TransactionStatut::EN_ATTENTE->value, TransactionStatut::PAIEMENT_EN_COURS->value])
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))->count(),
                'demandesEvenementEnAttente' => DemandeEvenement::where('statut', 'en_attente')->count(),
                'retraitsEnAttente' => Retrait::whereIn('statut', $pendingStatuses)->count(),
                'billetsSansPdf' => Transaction::where('statut', TransactionStatut::PAYE_SANS_BILLET->value)
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))->count(),
                'emailsEnEchec' => Transaction::whereIn('statut', $paid)->whereNotNull('email_client')->whereNull('ticket_email_sent_at')->where('ticket_email_attempts', '>', 0)
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))->count(),
                'rembourseCDF' => (float) Transaction::where('statut', TransactionStatut::REMBOURSE->value)->whereBetween('refunded_at', [$start, $now])->where('devise', 'CDF')
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))->sum('montant'),
                'rembourseUSD' => (float) Transaction::where('statut', TransactionStatut::REMBOURSE->value)->whereBetween('refunded_at', [$start, $now])->where('devise', 'USD')
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))->sum('montant'),
                'entreesScannees' => (int) Scan::where('resultat', Scan::ACCEPTE)->whereBetween('created_at', [$start, $now])
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))->sum('quantite'),
                'scansRefuses' => Scan::where('resultat', Scan::REFUSE)->whereBetween('created_at', [$start, $now])
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))->count(),
            ],
            'funnel' => collect(TransactionStatut::cases())
                ->mapWithKeys(fn ($s) => [$s->value => ['label' => $s->label(), 'tone' => $s->tone(), 'n' => (int) ($funnel[$s->value] ?? 0)]])
                ->filter(fn ($row) => $row['n'] > 0)->all(),
            'charts' => [
                'labels' => $labels,
                'billets' => $billetsSeries,
                'cdf' => $cdfSeries,
                'usd' => $usdSeries,
                'typeLabels' => $byType->pluck('label')->all(),
                'typeValues' => $byType->pluck('total')->map(fn ($v) => (int) $v)->all(),
            ],
            'queues' => [
                'demandesEnAttente' => DemandeEvenement::whereIn('statut', ['en_attente', 'attente', 'pending'])->latest()->limit(5)->get(),
                'retraitsEnAttente' => Retrait::with('organisateur.user')->whereIn('statut', $pendingStatuses)->latest()->limit(5)->get(),
            ],
            'lists' => [
                'topEvenements' => $topEvenements,
                'remplissage' => $remplissage,
                'transactionsEchouees' => Transaction::with('evenement:id,nom')
                    ->whereIn('statut', [TransactionStatut::ECHOUE->value])
                    ->when($eventId !== null, fn ($query) => $query->where('evenement_id', $eventId))
                    ->latest('updated_at')->limit(6)->get(),
                'activityRecent' => AuditLog::with('user:id,name')->latest()->limit(6)->get(),
            ],
            'alerts' => [
                'eventsWithoutSales' => Evenement::where('statut', EvenementStatut::OUVERT->value)
                    ->when($eventId !== null, fn ($query) => $query->whereKey($eventId))
                    ->whereDoesntHave('transactions', fn ($q) => $q->whereIn('statut', $paid)->where('paid_at', '>=', $now->subDay()))
                    ->orderBy('date_debut')->limit(5)->get(['id', 'nom', 'date_debut']),
                'retraitsRetard' => Retrait::whereIn('statut', $pendingStatuses)->where('created_at', '<=', $now->subHours(72))->count(),
                'failedRate24h' => $this->failedRate($eventId),
                'stockFaible' => DB::table('evenement_type_billets')
                    ->join('evenements', 'evenements.id', '=', 'evenement_type_billets.evenement_id')
                    ->join('type_billets', 'type_billets.id', '=', 'evenement_type_billets.type_billet_id')
                    ->where('evenements.statut', EvenementStatut::OUVERT->value)
                    ->whereNull('evenements.deleted_at')
                    ->when($eventId !== null, fn ($query) => $query->where('evenements.id', $eventId))
                    ->where('evenement_type_billets.nombre_billet', '>', 0)
                    ->whereRaw('evenement_type_billets.nombre_billet <= 0.1 * COALESCE(evenement_type_billets.quantite_initiale, evenement_type_billets.nombre_billet)')
                    ->limit(5)->get(['evenements.nom', 'type_billets.id as type_billet_id', 'type_billets.nom_type', 'evenement_type_billets.nombre_billet']),
            ],
        ];
    }

    private function failedRate(?int $eventId = null): float
    {
        $since = now()->subDay();
        $query = fn () => Transaction::where('created_at', '>=', $since)
            ->when($eventId !== null, fn ($builder) => $builder->where('evenement_id', $eventId));
        $total = $query()->count();
        $failed = $query()->where('statut', TransactionStatut::ECHOUE->value)->count();

        return $total > 0 ? round($failed / $total * 100, 1) : 0.0;
    }

    private function variation(float $current, float $previous): ?float
    {
        if ($previous <= 0) {
            return $current > 0 ? null : 0.0;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }

    /** Indicateurs d'un organisateur (ou d'un de ses événements). */
    public function organisateurData(array $eventIds): array
    {
        $paid = TransactionStatut::paidValues();

        $revenue = Transaction::whereIn('evenement_id', $eventIds)->whereIn('statut', $paid)
            ->groupBy('devise')->selectRaw('devise, SUM(montant) as total, SUM(nombre_billet) as billets')->get()->keyBy('devise');

        $tarifs = \App\Models\EvenementTypeBillet::with('typeBillet')->whereIn('evenement_id', $eventIds)->get();
        $initial = (int) $tarifs->sum(fn ($t) => $t->quantite_initiale ?? $t->nombre_billet);
        $vendus = (int) $revenue->sum('billets');

        $scannes = (int) Scan::whereIn('evenement_id', $eventIds)->where('resultat', Scan::ACCEPTE)->sum('quantite');

        $start = now()->subDays(13)->startOfDay();
        $byDay = Transaction::whereIn('evenement_id', $eventIds)->whereIn('statut', $paid)->where('paid_at', '>=', $start)
            ->selectRaw('DATE(paid_at) as jour, SUM(nombre_billet) as billets')->groupBy('jour')->pluck('billets', 'jour');

        $labels = $series = [];
        for ($i = 0; $i < 14; $i++) {
            $d = $start->copy()->addDays($i);
            $labels[] = $d->format('d/m');
            $series[] = (int) ($byDay[$d->toDateString()] ?? 0);
        }

        return [
            'billetsVendus' => $vendus,
            'caCDF' => (float) ($revenue['CDF']->total ?? 0),
            'caUSD' => (float) ($revenue['USD']->total ?? 0),
            'placesInitiales' => $initial,
            'tauxRemplissage' => $initial > 0 ? round($vendus / $initial * 100) : 0,
            'entreesScannees' => $scannes,
            'tauxPresence' => $vendus > 0 ? round($scannes / $vendus * 100) : 0,
            'tarifs' => $tarifs,
            'chart' => ['labels' => $labels, 'billets' => $series],
            'derniersAchats' => Transaction::with('typeBillet')->whereIn('evenement_id', $eventIds)->whereIn('statut', $paid)
                ->latest('paid_at')->limit(6)->get(),
            'derniersScans' => Scan::with(['billet:id,nom_auteur,code_billet', 'user:id,name'])->whereIn('evenement_id', $eventIds)
                ->latest('id')->limit(6)->get(),
        ];
    }
}
