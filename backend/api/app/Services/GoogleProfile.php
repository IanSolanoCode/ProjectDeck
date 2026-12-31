<?php

namespace App\Services;

/**
 * Datos mínimos de un perfil de Google ya extraídos de Socialite.
 */
final readonly class GoogleProfile
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public bool $emailVerified,
    ) {}
}
