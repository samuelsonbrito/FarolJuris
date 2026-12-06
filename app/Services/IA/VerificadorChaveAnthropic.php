<?php

namespace App\Services\IA;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use App\Services\IA\Contracts\VerificadorChaveIA;

/**
 * Verifica a chave consultando o modelo configurado (GET /v1/models/{modelo}): não gasta tokens
 * e confirma que a chave existe e enxerga o modelo. Não confere o saldo de crédito.
 */
final class VerificadorChaveAnthropic implements VerificadorChaveIA
{
    public function verificar(string $chave): ?string
    {
        $modelo = (string) config('raiox.ia.modelo');

        try {
            (new Client(apiKey: $chave))->models->retrieve($modelo, requestOptions: ['timeout' => 15, 'maxRetries' => 1]);

            return null;
        } catch (AuthenticationException) {
            return 'A Anthropic não reconheceu esta chave. Confira se copiou a chave inteira.';
        } catch (PermissionDeniedException) {
            return 'Esta chave não tem permissão para usar a API.';
        } catch (NotFoundException) {
            return "Esta chave não tem acesso ao modelo usado no Raio-X ({$modelo}).";
        } catch (APIConnectionException) {
            return 'Não foi possível falar com a Anthropic agora. Tente de novo em instantes.';
        } catch (AnthropicException $e) {
            report($e);

            return 'A Anthropic não confirmou a chave. Tente de novo em instantes.';
        }
    }
}
