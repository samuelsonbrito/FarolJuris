<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\IA\Contracts\VerificadorChaveIA;
use App\Services\Rastreio\Rastreador;
use App\Support\Rastreio\TipoEvento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chave da Anthropic da própria conta (BYOK). A chave nunca volta para o navegador:
 * a tela só recebe os 4 últimos caracteres.
 */
class ChaveIAController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/ChaveIA', [
            'chave' => [
                'configurada' => $user->temChaveIA(),
                'final' => $user->chave_ia_final,
                'verificadaEm' => $user->chave_ia_verificada_em?->toIso8601String(),
                'obrigatoria' => $user->externo,
            ],
            'modelo' => (string) config('raiox.ia.modelo'),
        ]);
    }

    public function update(Request $request, VerificadorChaveIA $verificador, Rastreador $rastreador): RedirectResponse
    {
        $dados = $request->validate(
            ['chave' => ['required', 'string', 'min:20', 'max:300', 'regex:/^sk-ant-[A-Za-z0-9_\-]+$/']],
            ['chave.regex' => 'A chave da Anthropic começa com "sk-ant-". Copie a chave inteira, sem espaços.'],
            ['chave' => 'chave'],
        );

        $chave = trim($dados['chave']);

        if ($erro = $verificador->verificar($chave)) {
            return back()->withErrors(['chave' => $erro]);
        }

        $request->user()->definirChaveIA($chave);
        $rastreador->evento(TipoEvento::CHAVE_IA_ATUALIZADA, [], $request->user(), $request);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chave verificada e salva.']);

        return to_route('chave-ia.edit');
    }

    public function destroy(Request $request, Rastreador $rastreador): RedirectResponse
    {
        $request->user()->definirChaveIA(null);
        $rastreador->evento(TipoEvento::CHAVE_IA_REMOVIDA, [], $request->user(), $request);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chave removida.']);

        return to_route('chave-ia.edit');
    }
}
