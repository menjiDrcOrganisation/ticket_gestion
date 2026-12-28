<?php

namespace Tests\Feature;

use App\Models\DemandeEvenement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneNumberValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_rejects_malformed_phone_contacts_and_accepts_a_formatted_number(): void
    {
        $payload = [
            'nom_evenement' => 'Concert de test',
            'contact_organisateur' => '123-45',
            'description' => 'Description du concert',
            'type_evenement' => 'Concert',
        ];

        $this->postJson('/api/v1/demande-evenement', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_organisateur');

        $payload['contact_organisateur'] = '+243 (810) 000-000';

        $this->postJson('/api/v1/demande-evenement', $payload)
            ->assertCreated();

        $this->assertSame(1, DemandeEvenement::count());
    }

    public function test_admin_cannot_create_an_organisateur_with_an_invalid_phone_number(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.organisateurs.store'), [
                'name' => 'Organisateur Test',
                'email' => 'organisateur-test@example.test',
                'password' => 'Password123',
                'telephone' => '123-45',
            ])
            ->assertSessionHasErrors('telephone');
    }
}
