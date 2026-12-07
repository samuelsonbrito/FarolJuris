import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import type { ContaExterna } from '@/types/admin';
import ContasExternas from './ContasExternas.vue';

vi.stubGlobal('route', (nome: string) => `/${nome}`);

const post = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    useForm: (dados: Record<string, unknown>) => ({
        ...dados,
        errors: {},
        processing: false,
        post,
        reset: vi.fn(),
    }),
    router: { patch: vi.fn() },
    Head: { render: () => null },
}));

const conta: ContaExterna = {
    id: 1,
    nome: 'Dra. Fulana',
    email: 'fulana@exemplo.com',
    chaveFinal: null,
    chaveVerificadaEm: null,
    raiox: 0,
    ultimoRaioX: null,
    cadastro: '2026-12-07T10:00:00-04:00',
    ultimoAcesso: null,
};

function montar(contas: ContaExterna[]) {
    return mount(ContasExternas, {
        props: { contas, urlLogin: 'https://faroljuris.com.br/login' },
        global: { stubs: { AdminNav: true } },
    });
}

describe('Admin/ContasExternas', () => {
    it('mostra o formulário e o estado vazio', () => {
        const w = montar([]);

        expect(w.find('[data-testid="form-conta-externa"]').exists()).toBe(
            true,
        );
        expect(w.text()).toContain('Nenhuma conta externa ainda');
    });

    it('marca a conta sem chave e mostra só o final da chave cadastrada', () => {
        const w = montar([
            conta,
            {
                ...conta,
                id: 2,
                chaveFinal: 'wxyz',
                chaveVerificadaEm: conta.cadastro,
            },
        ]);
        const linhas = w.findAll('[data-testid="conta-externa"]');

        expect(linhas).toHaveLength(2);
        expect(linhas[0].text()).toContain('Não cadastrada');
        expect(linhas[1].text()).toContain('sk-ant-…wxyz');
    });

    it('cria a conta sempre como externa', async () => {
        const w = montar([]);
        await w.find('[data-testid="form-conta-externa"]').trigger('submit');

        expect(post).toHaveBeenCalledWith(
            '/admin.usuarios.store',
            expect.anything(),
        );
    });
});
