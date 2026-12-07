<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Copy, KeyRound, UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import AdminNav from '@/components/admin/AdminNav.vue';
import EstadoVazio from '@/components/EstadoVazio.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatarDataHora } from '@/lib/formatar';
import type { ContaExterna } from '@/types/admin';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Administração', href: '/admin' },
            { title: 'Contas externas', href: '/admin/contas-externas' },
        ],
    },
});

defineProps<{ contas: ContaExterna[]; urlLogin: string }>();

const form = useForm({ nome: '', email: '', senha: '', externo: true });

/** Dados da última conta criada, para o admin passar à pessoa (só nesta tela, não são salvos). */
const criada = ref<{ nome: string; email: string; senha: string } | null>(null);
const copiado = ref(false);

function gerarSenha() {
    const letras = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    const bytes = crypto.getRandomValues(new Uint32Array(14));
    form.senha = Array.from(bytes, (b) => letras[b % letras.length]).join('');
}

function criar() {
    const dados = { nome: form.nome, email: form.email, senha: form.senha };

    form.post(route('admin.usuarios.store'), {
        preserveScroll: true,
        onSuccess: () => {
            criada.value = {
                ...dados,
                email: dados.email.trim().toLowerCase(),
            };
            copiado.value = false;
            form.reset();
        },
    });
}

function textoAcesso(urlLogin: string): string {
    if (!criada.value) {
        return '';
    }

    return [
        `Olá, ${criada.value.nome}! Sua conta no FarolJuris está pronta.`,
        `Acesse: ${urlLogin}`,
        `E-mail: ${criada.value.email}`,
        `Senha inicial: ${criada.value.senha}`,
        'Depois de entrar, troque a senha em Configurações → Segurança e cadastre sua chave da Anthropic em Configurações → Chave da IA para usar o Raio-X.',
    ].join('\n');
}

async function copiar(urlLogin: string) {
    try {
        await navigator.clipboard.writeText(textoAcesso(urlLogin));
        copiado.value = true;
    } catch {
        copiado.value = false;
    }
}

function tornarInterna(c: ContaExterna) {
    if (
        !window.confirm(
            `${c.nome} passará a usar a chave da plataforma (o custo da IA fica com vocês) e sai desta lista. Confirmar?`,
        )
    ) {
        return;
    }

    router.patch(
        route('admin.usuarios.update', c.id),
        { externo: false },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Contas externas · Administração" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-5 p-4 md:p-6">
        <header>
            <h1 class="text-2xl font-semibold tracking-tight">
                Contas externas
            </h1>
            <p class="max-w-3xl text-sm text-muted-foreground">
                Pessoas de fora da equipe. Cada uma usa a própria chave da
                Anthropic no Raio-X, então o custo da IA fica na conta dela.
            </p>
        </header>

        <AdminNav />

        <div class="grid gap-5 lg:grid-cols-[22rem_minmax(0,1fr)]">
            <section
                aria-labelledby="nova-externa"
                class="grid content-start gap-4"
            >
                <form
                    class="grid gap-4 rounded-xl border bg-card p-5 shadow-xs"
                    data-testid="form-conta-externa"
                    @submit.prevent="criar"
                >
                    <h2
                        id="nova-externa"
                        class="flex items-center gap-2 font-semibold"
                    >
                        <UserPlus class="size-4" aria-hidden="true" />
                        Cadastrar conta externa
                    </h2>

                    <div class="grid gap-1.5">
                        <Label for="ext-nome">Nome</Label>
                        <Input id="ext-nome" v-model="form.nome" required />
                        <InputError :message="form.errors.nome" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="ext-email">E-mail</Label>
                        <Input
                            id="ext-email"
                            v-model="form.email"
                            type="email"
                            required
                        />
                        <InputError :message="form.errors.email" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="ext-senha">Senha inicial</Label>
                        <div class="flex gap-2">
                            <Input
                                id="ext-senha"
                                v-model="form.senha"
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
                        <InputError :message="form.errors.senha" />
                    </div>

                    <p class="text-xs text-muted-foreground">
                        A conta já nasce com o e-mail confirmado. Nenhum e-mail
                        é enviado: você passa o acesso para a pessoa.
                    </p>

                    <Button type="submit" :disabled="form.processing">
                        Cadastrar
                    </Button>
                </form>

                <div
                    v-if="criada"
                    class="grid gap-3 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-100"
                    data-testid="acesso-criado"
                >
                    <p class="font-medium">
                        Conta criada. Passe estes dados para
                        {{ criada.nome }}:
                    </p>
                    <pre
                        class="overflow-x-auto rounded-md bg-background/70 p-3 font-mono text-xs whitespace-pre-wrap text-foreground"
                        >{{ textoAcesso(urlLogin) }}</pre>
                    <p class="text-xs">
                        A senha só aparece agora; depois desta tela não dá para
                        vê-la de novo.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="justify-self-start"
                        @click="copiar(urlLogin)"
                    >
                        <component
                            :is="copiado ? Check : Copy"
                            class="size-4"
                            aria-hidden="true"
                        />
                        {{ copiado ? 'Copiado' : 'Copiar mensagem' }}
                    </Button>
                </div>
            </section>

            <section aria-labelledby="lista-externas" class="grid gap-3">
                <h2 id="lista-externas" class="sr-only">Contas externas</h2>

                <EstadoVazio
                    v-if="contas.length === 0"
                    titulo="Nenhuma conta externa ainda"
                    descricao="Cadastre a primeira no formulário ao lado."
                >
                    <template #icone><KeyRound class="size-10" /></template>
                </EstadoVazio>

                <div v-else class="overflow-x-auto rounded-xl border bg-card">
                    <table class="w-full min-w-[44rem] text-sm">
                        <thead
                            class="border-b text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2.5 font-medium">Conta</th>
                                <th class="px-4 py-2.5 font-medium">
                                    Chave da IA
                                </th>
                                <th class="px-4 py-2.5 font-medium">Raio-X</th>
                                <th class="px-4 py-2.5 font-medium">
                                    Último acesso
                                </th>
                                <th class="px-4 py-2.5">
                                    <span class="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="c in contas"
                                :key="c.id"
                                class="border-b align-top last:border-0"
                                data-testid="conta-externa"
                            >
                                <td class="px-4 py-2.5">
                                    <p class="font-medium">{{ c.nome }}</p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ c.email }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        desde
                                        {{ formatarDataHora(c.cadastro) }}
                                    </p>
                                </td>
                                <td class="px-4 py-2.5">
                                    <template v-if="c.chaveFinal">
                                        <p class="font-mono text-xs">
                                            sk-ant-…{{ c.chaveFinal }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            verificada em
                                            {{
                                                formatarDataHora(
                                                    c.chaveVerificadaEm,
                                                )
                                            }}
                                        </p>
                                    </template>
                                    <Badge v-else variant="destructive"
                                        >Não cadastrada</Badge
                                    >
                                </td>
                                <td class="px-4 py-2.5">
                                    <template v-if="c.ultimoRaioX">
                                        <p>
                                            {{ c.raiox }}
                                            {{
                                                c.raiox === 1
                                                    ? 'pedido'
                                                    : 'pedidos'
                                            }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            último: OAB
                                            {{ c.ultimoRaioX.oab }} ·
                                            {{ c.ultimoRaioX.statusRotulo }}
                                        </p>
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-2.5 whitespace-nowrap tabular-nums"
                                >
                                    {{ formatarDataHora(c.ultimoAcesso) }}
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        @click="tornarInterna(c)"
                                        >Tornar interna</Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</template>
