<?php

use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use App\Data\RaioX\RespostaModelo;
use App\Data\RaioX\UsoIA;
use App\Enums\RaioX\StatusRaioX;
use App\Models\IA\ChamadaIA;
use App\Models\User;
use App\Services\Djen\Contracts\ComunicacaoGateway;
use App\Services\Djen\Gateways\FakeComunicacaoGateway;
use App\Services\IA\ChaveIARecusadaException;
use App\Services\IA\Contracts\VerificadorChaveIA;
use App\Services\IA\CustoIA;
use App\Services\RaioX\Contracts\ModeloLinguagem;
use App\Services\RaioX\GeradorRaioX;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

const CHAVE_TESTE = 'sk-ant-api03-chave-de-teste-1234567890abcd';

beforeEach(function () {
    $this->app->instance(ComunicacaoGateway::class, new FakeComunicacaoGateway(CarbonImmutable::parse('2026-11-06')));
    config(['raiox.coleta.pausa_ms' => 0, 'raiox.custos.cotacao_usd_brl' => 5.0]);
});

function erroAnthropic(string $classe, int $status, string $mensagem): Throwable
{
    return new $classe(
        request: new Psr7Request('POST', 'https://api.anthropic.com/v1/messages'),
        response: new Psr7Response($status, ['content-type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => 'x', 'message' => $mensagem]])),
    );
}

/**
 * Liga o driver `claude` com um ModeloLinguagem falso que guarda a chave recebida.
 *
 * @return ArrayObject<int, string|null> Chaves usadas em cada chamada.
 */
function modeloQueGuardaChave(?Throwable $erro = null): ArrayObject
{
    $chaves = new ArrayObject;
    config(['raiox.ia.driver' => 'claude', 'raiox.ia.api_key' => 'sk-ant-da-plataforma']);

    app()->bind(ModeloLinguagem::class, fn ($app, array $params = []) => new class($chaves, $params['api_key'] ?? 'sk-ant-da-plataforma', $erro) implements ModeloLinguagem
    {
        public function __construct(private ArrayObject $chaves, private ?string $chave, private ?Throwable $erro) {}

        public function gerarJson(string $sistema, string $usuario, array $esquema): RespostaModelo
        {
            $this->chaves[] = $this->chave;

            if ($this->erro) {
                throw $this->erro;
            }

            return new RespostaModelo(
                ['resultado' => 'exito', 'extincao_sem_merito' => false, 'instancia' => 'sentenca', 'orgao_julgador' => '', 'vara_origem' => '',
                    'grupo_origem' => 'nao_identificada', 'tema' => 'outros', 'parte_contraria' => '', 'polo_cliente' => 'ativo',
                    'data_decisao' => '', 'hash_decisao' => '', 'confianca' => 'alta', 'justificativa' => 'ok'],
                'end_turn', tokensEntrada: 1000, tokensSaida: 100,
            );
        }

        public function nome(): string
        {
            return 'claude-opus-5-5';
        }
    });

    return $chaves;
}

function relatorioPara(User $user)
{
    return $user->relatoriosRaioX()->create(['oab' => '54321', 'uf' => 'AM', 'inicio' => '2025-11-06', 'fim' => '2026-11-06']);
}

// ---- Configurações → Chave da IA ----

it('salva a chave cifrada e só devolve os 4 últimos caracteres', function () {
    $user = User::factory()->create(['externo' => true]);

    $this->actingAs($user)->put(route('chave-ia.update'), ['chave' => CHAVE_TESTE])
        ->assertRedirect(route('chave-ia.edit'))
        ->assertSessionHasNoErrors();

    $user->refresh();
    $noBanco = DB::table('users')->where('id', $user->id)->value('chave_ia');

    expect($user->chave_ia)->toBe(CHAVE_TESTE)
        ->and($noBanco)->not->toContain('sk-ant')
        ->and($user->chave_ia_final)->toBe('abcd')
        ->and($user->chave_ia_verificada_em)->not->toBeNull()
        ->and($user->toArray())->not->toHaveKey('chave_ia');

    $this->actingAs($user)->get(route('chave-ia.edit'))
        ->assertOk()
        ->assertDontSee(CHAVE_TESTE)
        ->assertInertia(fn (Assert $page) => $page->component('settings/ChaveIA')
            ->where('chave.configurada', true)
            ->where('chave.final', 'abcd')
            ->where('chave.obrigatoria', true));
});

it('recusa chave fora do formato ou que a Anthropic não aceita', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('chave-ia.update'), ['chave' => 'minha-chave-qualquer-123456'])
        ->assertSessionHasErrors('chave');

    $this->app->instance(VerificadorChaveIA::class, new class implements VerificadorChaveIA
    {
        public function verificar(string $chave): ?string
        {
            return 'A Anthropic não reconheceu esta chave.';
        }
    });

    $this->actingAs($user)->put(route('chave-ia.update'), ['chave' => CHAVE_TESTE])
        ->assertSessionHasErrors(['chave' => 'A Anthropic não reconheceu esta chave.']);

    expect($user->fresh()->temChaveIA())->toBeFalse();
});

it('remove a chave', function () {
    $user = User::factory()->create();
    $user->definirChaveIA(CHAVE_TESTE);

    $this->actingAs($user)->delete(route('chave-ia.destroy'))->assertRedirect(route('chave-ia.edit'));

    expect($user->fresh())->chave_ia->toBeNull()->chave_ia_final->toBeNull();
});

// ---- Pedido e geração do Raio-X ----

it('conta externa sem chave não pede Raio-X; com chave pede', function () {
    $user = User::factory()->create(['externo' => true]);

    $this->actingAs($user)->get(route('raiox.index'))
        ->assertInertia(fn (Assert $page) => $page->where('chaveIA', ['obrigatoria' => true, 'configurada' => false]));

    $this->actingAs($user)->post(route('raiox.store'), ['oab' => '54321', 'uf' => 'AM'])->assertSessionHasErrors('oab');
    expect($user->relatoriosRaioX()->count())->toBe(0);

    $user->definirChaveIA(CHAVE_TESTE);

    $this->actingAs($user)->post(route('raiox.store'), ['oab' => '54321', 'uf' => 'AM'])->assertSessionHasNoErrors();
    expect($user->relatoriosRaioX()->count())->toBe(1);
});

it('conta interna pede Raio-X sem chave (usa a da plataforma)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('raiox.store'), ['oab' => '54321', 'uf' => 'AM'])->assertSessionHasNoErrors();

    expect($user->relatoriosRaioX()->count())->toBe(1);
});

it('o admin não gera Raio-X de conta externa sem chave', function () {
    Queue::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    $r = relatorioPara(User::factory()->create(['externo' => true]));

    $this->actingAs($admin)->post(route('admin.raiox.gerar', $r))->assertSessionHasErrors('relatorio');

    expect($r->fresh()->status)->toBe(StatusRaioX::Solicitado);
});

it('classifica com a chave da conta e registra o custo como pago pela conta', function () {
    config(['queue.default' => 'sync']);
    $chaves = modeloQueGuardaChave();
    $user = User::factory()->create(['externo' => true]);
    $user->definirChaveIA(CHAVE_TESTE);
    $r = relatorioPara($user);

    app(GeradorRaioX::class)->iniciar($r);
    $r->refresh();

    expect($chaves->count())->toBeGreaterThan(0)
        ->and(array_unique($chaves->getArrayCopy()))->toBe([CHAVE_TESTE])
        ->and($r->ia_chave)->toBe('propria')
        ->and($r->status)->toBeIn([StatusRaioX::Conferencia, StatusRaioX::Pronto])
        ->and(ChamadaIA::query()->where('relatorio_id', $r->id)->pluck('origem_chave')->unique()->all())->toBe(['propria']);
});

it('sem chave própria usa a chave da plataforma', function () {
    config(['queue.default' => 'sync']);
    $chaves = modeloQueGuardaChave();
    $r = relatorioPara(User::factory()->create());

    app(GeradorRaioX::class)->iniciar($r);

    expect(array_unique($chaves->getArrayCopy()))->toBe(['sk-ant-da-plataforma'])
        ->and($r->fresh()->ia_chave)->toBe('plataforma');
});

it('para o Raio-X na primeira recusa da chave e explica à conta', function () {
    config(['queue.default' => 'sync']);
    $chaves = modeloQueGuardaChave(erroAnthropic(AuthenticationException::class, 401, 'invalid x-api-key'));
    $user = User::factory()->create(['externo' => true]);
    $user->definirChaveIA(CHAVE_TESTE);
    $r = relatorioPara($user);

    app(GeradorRaioX::class)->iniciar($r);
    $r->refresh();

    expect($r->status)->toBe(StatusRaioX::Falhou)
        ->and($chaves->count())->toBe(1) // os demais processos nem chamam a IA
        ->and($r->erro_usuario)->toContain('Configurações → Chave da IA');

    $this->actingAs($user)->get(route('raiox.index'))
        ->assertInertia(fn (Assert $page) => $page->where('relatorios.0.erroUsuario', $r->erro_usuario));
});

it('reconhece falta de crédito como recusa da chave', function () {
    $e = ChaveIARecusadaException::de(erroAnthropic(BadRequestException::class, 400, 'Your credit balance is too low to access the Anthropic API.'));
    $outro = ChaveIARecusadaException::de(erroAnthropic(BadRequestException::class, 400, 'messages: field required'));

    expect($e?->getMessage())->toContain('sem crédito')
        ->and($outro)->toBeNull();
});

// ---- Admin: contas ----

it('o admin cria conta externa já confirmada', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->post(route('admin.usuarios.store'), [
        'nome' => 'Dra. Fulana', 'email' => ' Fulana@Exemplo.com ', 'senha' => 'senha-forte-123', 'externo' => true,
    ])->assertSessionHasNoErrors();

    $nova = User::query()->where('email', 'fulana@exemplo.com')->firstOrFail();

    expect($nova->externo)->toBeTrue()
        ->and($nova->is_admin)->toBeFalse()
        ->and($nova->email_verified_at)->not->toBeNull();

    $this->actingAs($admin)->post(route('admin.usuarios.store'), [
        'nome' => 'Outra', 'email' => 'fulana@exemplo.com', 'senha' => 'senha-forte-123',
    ])->assertSessionHasErrors('email');
});

it('o admin alterna conta externa e interna; quem não é admin não', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('admin.usuarios.store'), ['nome' => 'X', 'email' => 'x@exemplo.com', 'senha' => 'senha-forte-123'])->assertForbidden();
    $this->actingAs($user)->patch(route('admin.usuarios.update', $user), ['externo' => true])->assertForbidden();

    $this->actingAs($admin)->patch(route('admin.usuarios.update', $user), ['externo' => true])->assertRedirect();
    expect($user->fresh()->externo)->toBeTrue();

    $this->actingAs($admin)->get(route('admin.usuarios'))
        ->assertInertia(fn (Assert $page) => $page->where('totais.externos', 1)
            ->where('usuarios.data', fn ($lista) => collect($lista)->firstWhere('id', $user->id)['externo'] === true
                && collect($lista)->firstWhere('id', $user->id)['temChaveIA'] === false));
});

it('o comando usuario:criar aceita --externo', function () {
    $this->artisan('usuario:criar', ['email' => 'ext@exemplo.com', '--senha' => 'senha-forte-123', '--externo' => true])->assertSuccessful();

    expect(User::query()->where('email', 'ext@exemplo.com')->value('externo'))->toBeTrue();
});

it('o painel de custos separa o que as contas pagaram', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $custo = app(CustoIA::class);
    $custo->registrar(new UsoIA('claude-opus-5-5', entrada: 1_000_000), null); // US$ 4 da plataforma
    $custo->registrar(new UsoIA('claude-opus-5-5', saida: 100_000), null, origemChave: 'propria'); // US$ 2 da conta

    $this->actingAs($admin)->get(route('admin.custos-ia', ['periodo' => '7d']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('resumo.usd', 6)
            ->where('resumo.pagoPelasContas.usd', 2)
            ->where('resumo.pagoPelasContas.chamadas', 1)
            ->where('chamadas.data.0.origemChave', 'propria'));
});
