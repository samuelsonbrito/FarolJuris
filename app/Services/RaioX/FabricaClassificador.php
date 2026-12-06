<?php

namespace App\Services\RaioX;

use App\Models\RaioX\RelatorioRaioX;
use App\Services\RaioX\Contracts\ClassificadorDecisoes;
use App\Services\RaioX\Contracts\ModeloLinguagem;

/**
 * Escolhe o classificador de um Raio-X: com a chave da Anthropic da própria conta (BYOK), se ela
 * tiver uma; senão, o da plataforma (ANTHROPIC_API_KEY). Com o driver `fake`, nenhuma chave é usada.
 */
final class FabricaClassificador
{
    public const CHAVE_PROPRIA = 'propria';

    public const CHAVE_PLATAFORMA = 'plataforma';

    public function para(RelatorioRaioX $relatorio): ClassificadorDecisoes
    {
        if ($this->origem($relatorio) === self::CHAVE_PROPRIA) {
            return new ClassificadorIA(app()->make(ModeloLinguagem::class, ['api_key' => $relatorio->user->chave_ia]));
        }

        return app(ClassificadorDecisoes::class);
    }

    /** @return self::CHAVE_* */
    public function origem(RelatorioRaioX $relatorio): string
    {
        return config('raiox.ia.driver') !== 'fake' && $relatorio->user?->temChaveIA()
            ? self::CHAVE_PROPRIA
            : self::CHAVE_PLATAFORMA;
    }
}
