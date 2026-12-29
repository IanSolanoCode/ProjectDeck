<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;

class FriendCodeGenerator
{
    public const PREFIX = 'PD';

    public const SEGMENTS = 2;

    public const SEGMENT_LENGTH = 4;

    /**
     * Formato válido de un código de compañero: PD-XXXX-XXXX.
     */
    public const PATTERN = '/^PD-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}$/';

    /**
     * Alfabeto sin caracteres que se confunden al dictar o copiar: 0, O, 1, I, L.
     */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Genera un código único con formato PD-XXXX-XXXX.
     */
    public function generate(): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = $this->randomCode();

            if (! User::query()->where('friend_code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('No se pudo generar un código de compañero único.');
    }

    private function randomCode(): string
    {
        $segments = [];

        for ($segment = 0; $segment < self::SEGMENTS; $segment++) {
            $chunk = '';

            for ($position = 0; $position < self::SEGMENT_LENGTH; $position++) {
                $chunk .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            $segments[] = $chunk;
        }

        return self::PREFIX.'-'.implode('-', $segments);
    }
}
