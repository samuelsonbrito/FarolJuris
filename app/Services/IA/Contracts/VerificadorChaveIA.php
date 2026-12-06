<?php

namespace App\Services\IA\Contracts;

/** Confere se uma chave da Anthropic funciona antes de guardá-la. */
interface VerificadorChaveIA
{
    /** @return string|null Nulo se a chave funciona; senão, o motivo para mostrar ao usuário. */
    public function verificar(string $chave): ?string;
}
