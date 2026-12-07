<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RaioX\RelatorioRaioX;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu "Contas externas": cadastro e acompanhamento das contas que usam a própria chave da
 * Anthropic no Raio-X. A criação usa o mesmo `admin.usuarios.store` (ContasController).
 */
class ContasExternasController extends Controller
{
    use Concerns;

    public function __invoke(Request $request): Response
    {
        $contas = User::query()
            ->where('externo', true)
            ->select(['id', 'name', 'email', 'chave_ia_final', 'chave_ia_verificada_em', 'created_at'])
            ->withCount('relatoriosRaioX as raiox')
            ->addSelect([
                'ultimo_acesso' => DB::table('activity_logs')->selectRaw('max(created_at)')->whereColumn('activity_logs.user_id', 'users.id'),
            ])
            ->with(['relatoriosRaioX' => fn ($q) => $q->latest('id')->limit(1)])
            ->orderByDesc('id')
            ->get();

        return Inertia::render('Admin/ContasExternas', [
            'contas' => $contas->map(function (User $u) {
                /** @var RelatorioRaioX|null $ultimo */
                $ultimo = $u->relatoriosRaioX->first();

                return [
                    'id' => $u->id,
                    'nome' => $u->name,
                    'email' => $u->email,
                    // Só os 4 últimos caracteres: a chave nunca sai do banco.
                    'chaveFinal' => $u->chave_ia_final,
                    'chaveVerificadaEm' => self::quando($u->chave_ia_verificada_em),
                    'raiox' => (int) $u->raiox,
                    'ultimoRaioX' => $ultimo ? ['oab' => "{$ultimo->oab}/{$ultimo->uf}", 'status' => $ultimo->status->value, 'statusRotulo' => $ultimo->status->rotulo()] : null,
                    'cadastro' => self::quando($u->created_at),
                    'ultimoAcesso' => $u->ultimo_acesso ? self::quando(Carbon::parse($u->ultimo_acesso, 'UTC')) : null,
                ];
            })->all(),
            'urlLogin' => route('login'),
        ]);
    }
}
