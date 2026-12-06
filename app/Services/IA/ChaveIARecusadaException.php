<?php

namespace App\Services\IA;

use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use RuntimeException;
use Throwable;

/**
 * A Anthropic recusou a chave (inválida, sem permissão ou sem crédito). Não adianta tentar os
 * outros processos: o Raio-X para e a conta é avisada para trocar ou recarregar a chave.
 */
final class ChaveIARecusadaException extends RuntimeException
{
    /** Converte um erro da API em recusa de chave, ou nulo se o erro for de outro tipo. */
    public static function de(Throwable $e): ?self
    {
        $mensagem = match (true) {
            $e instanceof AuthenticationException => 'A Anthropic não aceitou a chave da IA (chave inválida ou apagada).',
            $e instanceof PermissionDeniedException => 'A chave da IA não tem permissão para usar o modelo.',
            $e instanceof PaymentRequiredException,
            $e instanceof BadRequestException && self::semCredito($e) => 'A conta da Anthropic dessa chave está sem crédito.',
            default => null,
        };

        return $mensagem !== null ? new self($mensagem, previous: $e) : null;
    }

    private static function semCredito(APIStatusException $e): bool
    {
        // A redação pode mudar; é uma heurística para dar uma mensagem melhor.
        return (bool) preg_match('/credit balance|billing/i', (string) $e->getAPIMessage());
    }
}
