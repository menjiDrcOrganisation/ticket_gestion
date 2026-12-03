<?php

namespace Database\Seeders;

use App\Enums\EvenementStatut;
use App\Models\Evenement;
use App\Models\Scan;
use App\Models\TypeBillet;
use App\Models\TypeEvenement;
use App\Models\User;
use App\Services\EvenementCreationService;
use App\Services\ScanService;
use App\Services\TicketPurchaseService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

/**
 * Jeu de démonstration produit par les VRAIS services (création d'événement, achat, paiement simulé, scan),
 * pour que le back-office montre des données cohérentes. Interdit en production.
 */
class DemoSeeder extends Seeder
{
    public function run(EvenementCreationService $events, TicketPurchaseService $purchase, ScanService $scans): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoSeeder interdit en production.');

            return;
        }

        Mail::fake();
        config(['kimia.payments.default' => 'fake']);

        $admin = User::firstOrCreate(['email' => 'admin@kimiaticket.test'], ['name' => 'Admin Démo', 'password' => 'Admin12345', 'role' => 'admin']);
        $admin->admin()->firstOrCreate([], ['telephone' => '+243840000000']);
        User::firstOrCreate(['email' => 'superviseur@kimiaticket.test'], ['name' => 'Super Admin Démo', 'password' => 'Super12345', 'role' => User::ROLE_SUPER_ADMIN]);

        $types = TypeBillet::pluck('id', 'nom_type');
        $concert = TypeEvenement::firstOrCreate(['nom_type' => 'Concert'])->id;
        $affiche = UploadedFile::fake()->image('affiche.jpg', 800, 1000);

        $catalogue = [
            ['Nuit de la Rumba', 12, ['Entrée générale' => [300, 15000, 'CDF'], 'VIP' => [80, 50000, 'CDF']], 'organisateur@kimiaticket.test', 'Mama Kimia Prod'],
            ['Kin Urban Festival', 25, ['Entrée générale' => [500, 10, 'USD'], 'VVIP' => [40, 100, 'USD']], 'organisateur@kimiaticket.test', 'Mama Kimia Prod'],
            ['Gala de la Gombe', 40, ['Tribune d\'honneur' => [120, 75000, 'CDF']], 'gala@kimiaticket.test', 'Gombe Events'],
        ];

        foreach ($catalogue as [$nom, $dans, $tarifs, $email, $orga]) {
            if (Evenement::where('nom', $nom)->exists()) {
                continue;
            }

            $date = now()->addDays($dans)->toDateString();
            $creation = $events->create([
                'nom_evenement' => $nom,
                'type_evenement_id' => $concert,
                'nom_organisateur' => $orga,
                'email_organisateur' => $email,
                'telephone' => '+243810000000',
                'adresse' => 'Boulevard du 30 Juin, Gombe',
                'salle' => 'Salle des Fêtes',
                'date_debut' => $date,
                'date_fin' => $date,
                'heure_debut' => '19:00',
                'heure_fin' => '23:59',
                'ticket_type_id' => array_map(fn ($n) => $types[$n], array_keys($tarifs)),
                'quantite' => collect($tarifs)->mapWithKeys(fn ($t, $n) => [$types[$n] => $t[0]])->all(),
                'prix' => collect($tarifs)->mapWithKeys(fn ($t, $n) => [$types[$n] => $t[1]])->all(),
                'devise' => collect($tarifs)->mapWithKeys(fn ($t, $n) => [$types[$n] => $t[2]])->all(),
                'nom_artiste' => 'Artiste invité',
                'acroche' => 'Scanne. Entre. Vibre.',
                'a_propos' => 'Événement de démonstration Kimia Ticket.',
                'photo_affiche' => $affiche,
                'publier' => true,
            ]);

            $evenement = $creation['evenement'];
            $user = User::where('email', $email)->first();
            if ($creation['organisateur_code']) {
                $user->update(['password' => 'Organi12345']);
            }

            // Ventes simulées via le processus officiel
            $noms = ['Patrick Mbuyi', 'Grace Kabongo', 'Jonathan Ilunga', 'Merveille Tshala', 'Christelle Mukendi', 'Daniel Kasongo', 'Ruth Nsimba', 'Fiston Lukusa'];
            foreach ($noms as $i => $client) {
                $tarif = $evenement->tarifs()->inRandomOrder()->first();
                $tx = $purchase->initier([
                    'id_evenement' => $evenement->id,
                    'type_billet' => $tarif->type_billet_id,
                    'nombre_reel' => random_int(1, 3),
                    'nom_complet_client' => $client,
                    'numero_client' => '+24381'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
                    'email_client' => $i % 3 ? null : 'client'.$i.'@example.com',
                    'service' => ['MPESA', 'ORANGE', 'AIRTEL'][$i % 3],
                    'devise' => $tarif->devise,
                    'passerelle' => 'fake',
                ]);

                if ($i === 7) {
                    continue; // une commande reste en attente
                }

                $purchase->demarrerPaiement($tx->reference);
                $tx = $purchase->reconcile($tx->fresh(), 'demo');
                $tx->update(['paid_at' => now()->subDays(random_int(0, 10))->subHours(random_int(0, 12))]);

                if ($i < 3) {
                    $scans->consume($user, $tx->billet->code_billet, 1, $evenement->id, '127.0.0.1', 'DemoSeeder');
                }
            }
        }

        Evenement::where('nom', 'Gala de la Gombe')->first()?->update(['statut' => EvenementStatut::SUSPENDU, 'statut_motif' => 'Changement de salle en cours']);

        // Un événement créé sans organisateur, à attribuer plus tard
        if (! Evenement::where('nom', 'Festival à attribuer')->exists()) {
            $date = now()->addDays(60)->toDateString();
            $events->create([
                'nom_evenement' => 'Festival à attribuer', 'type_evenement_id' => $concert, 'organisateur_mode' => 'plus_tard',
                'adresse' => 'Stade des Martyrs, Lingwala', 'salle' => 'Stade des Martyrs', 'date_debut' => $date, 'date_fin' => $date,
                'heure_debut' => '16:00', 'heure_fin' => '23:00', 'ticket_type_id' => [$types['Entrée générale']],
                'quantite' => [$types['Entrée générale'] => 1000], 'prix' => [$types['Entrée générale'] => 10000], 'devise' => [$types['Entrée générale'] => 'CDF'],
                'nom_artiste' => 'Plateau', 'acroche' => 'Scanne. Entre. Vibre.', 'a_propos' => 'Démo', 'photo_affiche' => $affiche, 'publier' => true,
            ]);
        }

        // Comptes de démonstration : mots de passe connus, pas de changement forcé à la première connexion
        User::where('email', 'like', '%@kimiaticket.test')->update(['must_change_password' => false]);

        $this->command?->info('Démo prête : superviseur@kimiaticket.test / Super12345 · admin@kimiaticket.test / Admin12345 · organisateur@kimiaticket.test / Organi12345');
        $this->command?->info(Scan::count().' scans, '.\App\Models\Transaction::count().' commandes.');
    }
}
