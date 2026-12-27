<?php

namespace Tests\Feature;

use App\Enums\TransactionStatut;
use App\Http\Controllers\Web\Shared\EvenementRapportController;
use App\Services\TicketPurchaseService;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class EvenementRapportTest extends TestCase
{
    use RefreshDatabase;

    public function test_rapport_utilise_les_statuts_enum_pour_calculer_ventes_et_reservations(): void
    {
        $evenement = $this->evenementEnVente(stock: 100, prix: 10000);
        $achats = app(TicketPurchaseService::class);

        $achatPaye = $achats->initier($this->achat($evenement, [
            'nombre_reel' => 2,
            'passerelle' => 'fake',
        ]));
        $achatPaye->update(['statut' => TransactionStatut::PAYE, 'paid_at' => now()]);

        $achats->initier($this->achat($evenement, [
            'nombre_reel' => 3,
            'passerelle' => 'fake',
        ]));

        $pdf = Mockery::mock(DomPdf::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('setOption')->once()->andReturnSelf();
        $pdf->shouldReceive('download')->once()->andReturn(
            response('pdf', 200, ['Content-Type' => 'application/pdf'])
        );

        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $view, array $data) use ($evenement): bool {
                $this->assertSame('evenements.rapport-pdf', $view);
                $this->assertSame($evenement->id, $data['evenement']->id);
                $this->assertSame(2, $data['billetsVendus']);
                $this->assertSame(95, $data['billetsRestants']);
                $this->assertSame(3, $data['billetsReservationnes']);
                $this->assertSame(100, $data['placesInitiales']);
                $this->assertSame(20000.0, $data['ventesCDF']);
                $this->assertSame(0.0, $data['ventesUSD']);
                $this->assertCount(1, $data['reservations']);
                $this->assertTrue($data['reservations']->first()->statut->isPending());

                return true;
            })
            ->andReturn($pdf);

        $request = Request::create('/evenements/'.$evenement->id.'/rapport-pdf');
        $request->setUserResolver(fn () => $this->admin());
        $response = app(EvenementRapportController::class)->download($request, $evenement->fresh());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }
}
