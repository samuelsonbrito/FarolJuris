import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import ChaveIA from './ChaveIA.vue';

vi.stubGlobal('route', (nome: string) => `/${nome}`);

const put = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    useForm: (dados: Record<string, unknown>) => ({
        ...dados,
        errors: {},
        processing: false,
        put,
        reset: vi.fn(),
    }),
    router: { delete: vi.fn() },
    Head: { render: () => null },
}));

type Props = InstanceType<typeof ChaveIA>['$props'];

function montar(chave: Partial<Props['chave']> = {}) {
    return mount(ChaveIA, {
        props: {
            chave: {
                configurada: false,
                final: null,
                verificadaEm: null,
                obrigatoria: false,
                ...chave,
            },
            modelo: 'claude-opus-5-5',
        },
    });
}

describe('settings/ChaveIA', () => {
    it('avisa a conta externa sem chave', () => {
        const w = montar({ obrigatoria: true });

        expect(w.find('[data-testid="chave-obrigatoria"]').exists()).toBe(true);
        expect(w.find('[data-testid="chave-atual"]').exists()).toBe(false);
    });

    it('mostra só o final da chave cadastrada', () => {
        const w = montar({
            configurada: true,
            final: 'abcd',
            verificadaEm: '2026-12-06T12:00:00Z',
            obrigatoria: true,
        });

        expect(w.find('[data-testid="chave-obrigatoria"]').exists()).toBe(
            false,
        );
        expect(w.find('[data-testid="chave-atual"]').text()).toContain(
            'sk-ant-…abcd',
        );
    });

    it('o campo da chave é do tipo senha', () => {
        expect(montar().find('#chave-ia').attributes('type')).toBe('password');
    });
});
