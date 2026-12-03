<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExchangeRateService
{
    /** Taux USD → CDF, mis en cache (évite un appel réseau à chaque achat). */
    public function getUSDtoCDF(): float
    {
        $minutes = max(1, (int) config('kimia.exchange_rate.cache_minutes', 60));

        return (float) Cache::remember('kimia.fx.usd_cdf', now()->addMinutes($minutes), function () {
            try {
                $response = Http::timeout(5)->get((string) config('kimia.exchange_rate.url'));
                $rate = (float) ($response->json('rates.CDF') ?? 0);

                if ($response->successful() && $rate > 0) {
                    return $rate;
                }

                throw new \RuntimeException('Taux CDF introuvable');
            } catch (\Throwable $e) {
                Log::warning('ExchangeRateService : taux de secours utilisé', ['error' => $e->getMessage()]);

                return (float) config('kimia.exchange_rate.fallback_usd_cdf', 2800);
            }
        });
    }

    /** Convertit un montant entre CDF et USD. */
    public function convert(float $amount, string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return $amount;
        }

        $rate = $this->getUSDtoCDF();

        return $from === 'USD' ? $amount * $rate : $amount / $rate;
    }
}
