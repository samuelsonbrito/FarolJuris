<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Search, UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import AdminNav from '@/components/admin/AdminNav.vue';
import EstadoVazio from '@/components/EstadoVazio.vue';
import InputError from '@/components/InputError.vue';
import Paginacao from '@/components/Paginacao.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { visitarAdmin } from '@/lib/admin';
import { formatarDataHora, formatarValor } from '@/lib/formatar';
import type { UsuarioAdmin, UsuariosProps } from '@/types/admin';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Administração', href: '/admin' },
            { title: 'Usuários', href: '/admin/usuarios' },
        ],
    },
});

const props = defineProps<UsuariosProps>();

const carregando = ref(false);
const q = ref(props.filtros.q ?? '');

// Nova conta: o cadastro pelo site está fechado; o admin cria e passa a senha inicial.
const novaAberta = ref(false);
const nova = useForm({ nome: '', email: '', senha: '', externo: true });

function gerarSenha() {
    const letras = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    const bytes = crypto.getRandomValues(new Uint32Array(14));
    nova.senha = Array.from(bytes, (b) => letras[b % letras.length]).join('');
}

function criarConta() {
    nova.post(route('admin.usuarios.store'), {
        preserveScroll: true,
        onSuccess: () => {
            nova.reset();
            novaAberta.value = false;
        },
    });
}

function alternarExterno(u: UsuarioAdmin) {
    const texto = u.externo
        ? `${u.nome} passará a usar a chave da plataforma (o custo da IA fica com vocês). Confirmar?`
        : `${u.nome} passará a usar a própria chave da Anthropic e precisará cadastrá-la para pedir Raio-X. Confirmar?`;

    if (!window.confirm(texto)) {
        return;
    }

    router.patch(
        route('admin.usuarios.update', u.id),
        { externo: !u.externo },
        { preserveScroll: true },
    );
}

function visitar(mudancas: Record<string, string | number | null> = {}) {
    visitarAdmin(
        'admin.usuarios',
        { q: q.value, ...mudancas },
        (c) => (carregando.value = c),
    );
}
</script>

<template>
    <Head title="Usuários · Administração" />

    <div
        class="mx-auto flex w-full max-w-7xl flex-col gap-5 p-4 md:p-6"
        :class="carregando && 'opacity-60 transition-opacity'"
    >
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Usuários</h1>
                <p class="text-sm text-muted-foreground">
                    Contas, uso de cada uma e último acesso. Totais de todo o
                    histórico.
                </p>
            </div>

            <Dialog v-model:open="novaAberta">
                <DialogTrigger as-child>
                    <Button data-testid="nova-conta">
                        <UserPlus class="size-4" aria-hidden="true" />
                        Nova conta
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <form class="grid gap-4" @submit.prevent="criarConta">
                        <DialogHeader>
                            <DialogTitle>Nova conta</DialogTitle>
                            <DialogDescription>
                                A conta já nasce com o e-mail confirmado. Passe
                                o e-mail e a senha inicial para a pessoa; ela
                                pode trocar a senha em Configurações →
                                Segurança.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid gap-1.5">
                            <Label for="nova-nome">Nome</Label>
                            <Input
                                id="nova-nome"
                                v-model="nova.nome"
                                required
                            />
                            <InputError :message="nova.errors.nome" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="nova-email">E-mail</Label>
                            <Input
                                id="nova-email"
                                v-model="nova.email"
                                type="email"
                                required
                            />
                            <InputError :message="nova.errors.email" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="nova-senha">Senha inicial</Label>
                            <div class="flex gap-2">
                                <Input
                                    id="nova-senha"
                                    v-model="nova.senha"
                                    autocomplete="new-password"
                                    class="font-mono"
                                    required
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="gerarSenha"
                                    >Gerar</Button
                                >
                            </div>
                            <InputError :message="nova.errors.senha" />
                        </div>
                        <label class="flex items-start gap-2 text-sm">
                            <input
                                v-model="nova.externo"
                                type="checkbox"
                                class="mt-0.5 size-4 accent-primary"
                                data-testid="nova-externo"
                            />
                            <span>
                                <span class="font-medium">Usuário externo</span>
                                <span class="block text-muted-foreground">
                                    Usa a própria chave da Anthropic no Raio-X
                                    (a IA é paga pela conta dele). Sem marcar, a
                                    IA usa a chave da plataforma.
                                </span>
                            </span>
                        </label>

                        <DialogFooter>
                            <Button type="submit" :disabled="nova.processing">
                                Criar conta
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </header>

        <AdminNav />

        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div
                v-for="(item, i) in [
                    ['Contas', totais.usuarios],
                    ['E-mail confirmado', totais.verificados],
                    ['Externas', totais.externos],
                    ['Administradores', totais.admins],
                ]"
                :key="i"
                class="rounded-xl border bg-card p-4 shadow-xs"
            >
                <dt class="text-xs font-medium text-muted-foreground">
                    {{ item[0] }}
                </dt>
                <dd class="mt-1.5 text-2xl font-semibold tabular-nums">
                    {{ formatarValor(item[1] as number) }}
                </dd>
            </div>
        </dl>

        <form
            class="relative w-full max-w-sm"
            role="search"
            @submit.prevent="visitar({ pagina: null })"
        >
            <Search
                class="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                aria-hidden="true"
            />
            <label class="sr-only" for="f-q">Buscar por nome ou e-mail</label>
            <Input
                id="f-q"
                v-model="q"
                class="h-9 pl-8"
                placeholder="Nome ou e-mail"
            />
        </form>

        <EstadoVazio
            v-if="usuarios.data.length === 0"
            titulo="Nenhuma conta encontrada"
        />

        <div v-else class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full min-w-[60rem] text-sm">
                <thead class="border-b text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2.5 font-medium">Conta</th>
                        <th class="px-4 py-2.5 font-medium">Chave da IA</th>
                        <th class="px-4 py-2.5 font-medium">Cadastro</th>
                        <th class="px-4 py-2.5 font-medium">Último acesso</th>
                        <th class="px-4 py-2.5 text-right font-medium">
                            Alvos
                        </th>
                        <th class="px-4 py-2.5 text-right font-medium">
                            Alertas
                        </th>
                        <th class="px-4 py-2.5 text-right font-medium">
                            Buscas
                        </th>
                        <th class="px-4 py-2.5 text-right font-medium">
                            Exportações
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="u in usuarios.data"
                        :key="u.id"
                        class="border-b last:border-0"
                    >
                        <td class="px-4 py-2.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    :href="
                                        route('admin.atividade', {
                                            periodo: '90d',
                                            usuario: u.id,
                                        })
                                    "
                                    class="font-medium hover:underline"
                                    >{{ u.nome }}</Link
                                >
                                <Badge v-if="u.admin">Admin</Badge>
                                <Badge v-if="!u.verificado" variant="outline"
                                    >E-mail não confirmado</Badge
                                >
                                <Badge v-if="u.whatsapp" variant="secondary"
                                    >WhatsApp</Badge
                                >
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ u.email }}
                            </div>
                        </td>
                        <td class="px-4 py-2.5" data-testid="chave-conta">
                            <div class="flex flex-col items-start gap-1">
                                <span v-if="!u.externo" class="text-xs"
                                    >Plataforma</span
                                >
                                <Badge
                                    v-else
                                    :variant="
                                        u.temChaveIA ? 'outline' : 'destructive'
                                    "
                                    >{{
                                        u.temChaveIA
                                            ? 'Própria'
                                            : 'Própria · não cadastrada'
                                    }}</Badge
                                >
                                <button
                                    type="button"
                                    class="text-left text-xs text-muted-foreground underline-offset-2 hover:underline"
                                    @click="alternarExterno(u)"
                                >
                                    {{
                                        u.externo
                                            ? 'Usar a da plataforma'
                                            : 'Tornar externa'
                                    }}
                                </button>
                            </div>
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap tabular-nums">
                            {{ formatarDataHora(u.cadastro) }}
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap tabular-nums">
                            {{ formatarDataHora(u.ultimoAcesso) }}
                        </td>
                        <td class="px-4 py-2.5 text-right tabular-nums">
                            {{ formatarValor(u.alvos) }}
                        </td>
                        <td class="px-4 py-2.5 text-right tabular-nums">
                            {{ formatarValor(u.alertas) }}
                        </td>
                        <td class="px-4 py-2.5 text-right tabular-nums">
                            <Link
                                v-if="u.buscas"
                                :href="
                                    route('admin.buscas', {
                                        periodo: '90d',
                                        usuario: u.id,
                                    })
                                "
                                class="hover:underline"
                                >{{ formatarValor(u.buscas) }}</Link
                            >
                            <template v-else>0</template>
                        </td>
                        <td class="px-4 py-2.5 text-right tabular-nums">
                            {{ formatarValor(u.exportacoes) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Paginacao
            v-if="usuarios.meta.ultimaPagina > 1"
            :pagina="usuarios.meta.pagina"
            :ultima-pagina="usuarios.meta.ultimaPagina"
            :desabilitado="carregando"
            @mudar="(p) => visitar({ pagina: p })"
        />
    </div>
</template>
