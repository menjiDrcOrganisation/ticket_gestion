<?php

namespace App\Policies;

use App\Models\Evenement;
use App\Models\User;

class EvenementPolicy
{
    /** Lecture : admins, super admin (supervision) et l'organisateur attribué. */
    public function view(User $user, Evenement $evenement): bool
    {
        return $user->canSupervise() || $this->owns($user, $evenement);
    }

    /** Création et modification : administrateurs uniquement (jamais le super admin). */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Evenement $evenement): bool
    {
        return $user->isAdmin();
    }

    /** Attribuer ou changer l'organisateur : administrateurs. */
    public function assign(User $user, Evenement $evenement): bool
    {
        return $user->isAdmin();
    }

    public function changeStatus(User $user, Evenement $evenement): bool
    {
        return $user->isAdmin() || $this->owns($user, $evenement);
    }

    public function delete(User $user, Evenement $evenement): bool
    {
        return $user->isAdmin() && ! $evenement->hasSales();
    }

    private function owns(User $user, Evenement $evenement): bool
    {
        return $user->isOrganisateur() && $user->organisateur && $evenement->organisateur_id !== null
            && $evenement->organisateur_id === $user->organisateur->id;
    }
}
