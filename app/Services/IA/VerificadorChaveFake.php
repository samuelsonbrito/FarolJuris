<?php

namespace App\Services\IA;

use App\Services\IA\Contracts\VerificadorChaveIA;

/** Com RAIOX_IA_DRIVER=fake (desenvolvimento e testes): aceita qualquer chave, sem rede. */
final class VerificadorChaveFake implements VerificadorChaveIA
{
    public function verificar(string $chave): ?string
    {
        return null;
    }
}
