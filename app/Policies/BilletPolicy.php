<?php

namespace App\Policies;

use App\Models\Billet;
use App\Models\User;

class BilletPolicy
{
    public function view(User $user, Billet $billet): bool
    {
        return $user->canSupervise() || $this->owns($user, $billet);
    }

    public function regenerate(User $user, Billet $billet): bool
    {
        return $user->isAdmin() || $this->owns($user, $billet);
    }

    public function resend(User $user, Billet $billet): bool
    {
        return $user->isAdmin() || $this->owns($user, $billet);
    }

    /** Annulation : admin ou organisateur propriétaire, jamais un billet déjà utilisé à l'entrée. */
    public function cancel(User $user, Billet $billet): bool
    {
        return ($user->isAdmin() || $this->owns($user, $billet)) && $billet->entreesConsommees() === 0;
    }

    private function owns(User $user, Billet $billet): bool
    {
        return $user->isOrganisateur() && $user->organisateur && $billet->evenement?->organisateur_id === $user->organisateur->id;
    }
}
