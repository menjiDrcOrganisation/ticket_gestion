<?php

namespace App\Exceptions;

use RuntimeException;

/** Erreur métier d'achat, convertie en réponse JSON propre (jamais de trace technique côté client). */
class PurchaseException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly string $errorCode = 'purchase_error')
    {
        parent::__construct($message);
    }
}
