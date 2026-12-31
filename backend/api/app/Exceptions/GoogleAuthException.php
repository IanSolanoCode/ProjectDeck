<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Error de dominio del acceso con Google que la UI debe mostrar en español.
 *
 * `errorCode` viaja como ?google_error=... en la redirección al login.
 */
class GoogleAuthException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
