<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { KeyRound, ShieldCheck } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatarDataHora } from '@/lib/formatar';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Chave da IA', href: '/settings/chave-ia' }],
    },
});

const props = defineProps<{
    chave: {
        configurada: boolean;
        /** Só os 4 últimos caracteres: a chave nunca volta para o navegador. */
        final: string | null;
        verificadaEm: string | null;
        obrigatoria: boolean;
    };
    modelo: string;
}>();

const form = useForm({ chave: '' });

function salvar() {
    form.put(route('chave-ia.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function remover() {
    if (
        !window.confirm(
            props.chave.obrigatoria
                ? 'Sem a chave você não poderá pedir novos Raio-X. Remover mesmo assim?'
                : 'Remover a chave? Os próximos Raio-X usarão a chave da plataforma.',
        )
    ) {
        return;
    }

    router.delete(route('chave-ia.destroy'), { preserveScroll: true });
}
</script>

<template>
    <Head title="Chave da IA" />

    <h1 class="sr-only">Chave da IA</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Chave da IA (Anthropic)"
            description="O Raio-X lê as decisões com a IA Claude. Com a sua chave, o custo dessas leituras vai direto para a sua conta na Anthropic."
        />

        <Alert
            v-if="chave.obrigatoria && !chave.configurada"
            variant="destructive"
            data-testid="chave-obrigatoria"
        >
            <KeyRound class="size-4" aria-hidden="true" />
            <AlertTitle>Cadastre sua chave para usar o Raio-X</AlertTitle>
            <AlertDescription>
                Sua conta usa a própria chave da Anthropic. Sem ela, não é
                possível pedir um Raio-X.
            </AlertDescription>
        </Alert>

        <div
            v-if="chave.configurada"
            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card p-4"
            data-testid="chave-atual"
        >
            <div class="flex items-center gap-3">
                <ShieldCheck
                    class="size-5 text-emerald-600 dark:text-emerald-400"
                    aria-hidden="true"
                />
                <div>
                    <p class="font-mono text-sm">sk-ant-…{{ chave.final }}</p>
                    <p class="text-xs text-muted-foreground">
                        Verificada em {{ formatarDataHora(chave.verificadaEm) }}
                    </p>
                </div>
            </div>
            <Button variant="outline" size="sm" @click="remover">
                Remover chave
            </Button>
        </div>

        <form class="space-y-4" @submit.prevent="salvar">
            <div class="grid gap-2">
                <Label for="chave-ia">
                    {{ chave.configurada ? 'Trocar a chave' : 'Chave da API' }}
                </Label>
                <Input
                    id="chave-ia"
                    v-model="form.chave"
                    type="password"
                    autocomplete="off"
                    spellcheck="false"
                    placeholder="sk-ant-api03-…"
                    :aria-invalid="Boolean(form.errors.chave)"
                />
                <InputError :message="form.errors.chave" />
            </div>
            <Button type="submit" :disabled="form.processing || !form.chave">
                {{ form.processing ? 'Verificando…' : 'Verificar e salvar' }}
            </Button>
        </form>

        <div class="space-y-2 text-sm text-muted-foreground">
            <p class="font-medium text-foreground">Como conseguir a chave</p>
            <ol class="list-decimal space-y-1 pl-5">
                <li>
                    Crie uma conta em
                    <a
                        href="https://console.anthropic.com"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline underline-offset-2"
                        >console.anthropic.com</a
                    >
                    e compre créditos (Billing). Dá para ligar a recarga
                    automática com um valor pequeno.
                </li>
                <li>Em <em>API Keys</em>, crie uma chave e copie-a inteira.</li>
                <li>
                    Cole aqui. Conferimos a chave com a Anthropic antes de
                    salvar.
                </li>
            </ol>
            <p>
                A chave é guardada cifrada e nunca é mostrada de novo (só os 4
                últimos caracteres). O Raio-X usa o modelo
                <code class="text-xs">{{ modelo }}</code
                >. Se a chave for recusada ou ficar sem crédito, o Raio-X para e
                avisa aqui.
            </p>
        </div>
    </div>
</template>
