<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Rastreio\Rastreador;
use App\Support\Rastreio\TipoEvento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/**
 * Admin cria contas (o cadastro pelo site está fechado) e marca quais são externas: conta externa
 * usa a própria chave da Anthropic no Raio-X. Acesso de admin continua só pelo `admin:promover`.
 */
class ContasController extends Controller
{
    public function store(Request $request, Rastreador $rastreador): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'senha' => ['required', 'string', Password::defaults()],
            'externo' => ['boolean'],
        ], ['email.unique' => 'Já existe uma conta com esse e-mail.']);

        $user = User::create(['name' => trim($dados['nome']), 'email' => $dados['email'], 'password' => $dados['senha']]);
        $user->forceFill(['email_verified_at' => now(), 'externo' => (bool) ($dados['externo'] ?? false)])->save();

        $rastreador->evento(TipoEvento::USUARIO_CADASTRADO, ['via' => 'admin', 'usuario_id' => $user->id, 'externo' => $user->externo], $request->user(), $request);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Conta criada para {$user->email}. Passe a senha inicial para a pessoa."]);

        return back();
    }

    public function update(Request $request, User $usuario, Rastreador $rastreador): RedirectResponse
    {
        $dados = $request->validate(['externo' => ['required', 'boolean']]);

        $usuario->forceFill(['externo' => (bool) $dados['externo']])->save();

        $rastreador->evento(TipoEvento::USUARIO_ATUALIZADO, ['usuario_id' => $usuario->id, 'externo' => $usuario->externo], $request->user(), $request);
        Inertia::flash('toast', ['type' => 'success', 'message' => $usuario->externo
            ? "{$usuario->name} agora usa a própria chave da IA."
            : "{$usuario->name} agora usa a chave da plataforma."]);

        return back();
    }
}
