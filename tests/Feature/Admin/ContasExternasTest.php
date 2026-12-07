<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('só o admin vê o menu de contas externas', function () {
    $this->get(route('admin.contas-externas'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.contas-externas'))->assertForbidden();
});

it('lista só as contas externas, sem expor a chave', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $comChave = User::factory()->create(['externo' => true, 'name' => 'Dra. Com Chave']);
    $comChave->definirChaveIA('sk-ant-api03-chave-de-teste-1234567890wxyz');
    $comChave->relatoriosRaioX()->create(['oab' => '54321', 'uf' => 'AM', 'inicio' => '2025-11-06', 'fim' => '2026-11-06']);
    User::factory()->create(['externo' => true, 'name' => 'Dr. Sem Chave']);
    User::factory()->create(['name' => 'Interna']);

    $this->actingAs($admin)->get(route('admin.contas-externas'))
        ->assertOk()
        ->assertDontSee('chave-de-teste')
        ->assertInertia(fn (Assert $page) => $page->component('Admin/ContasExternas')
            ->has('contas', 2)
            ->where('contas.0.nome', 'Dr. Sem Chave')
            ->where('contas.0.chaveFinal', null)
            ->where('contas.1.nome', 'Dra. Com Chave')
            ->where('contas.1.chaveFinal', 'wxyz')
            ->where('contas.1.raiox', 1)
            ->where('contas.1.ultimoRaioX.oab', '54321/AM')
            ->where('urlLogin', route('login')));
});

it('a conta cadastrada pelo menu aparece na lista como externa', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->from(route('admin.contas-externas'))
        ->post(route('admin.usuarios.store'), ['nome' => 'Dra. Nova', 'email' => 'nova@exemplo.com', 'senha' => 'senha-forte-123', 'externo' => true])
        ->assertRedirect(route('admin.contas-externas'));

    $this->actingAs($admin)->get(route('admin.contas-externas'))
        ->assertInertia(fn (Assert $page) => $page->has('contas', 1)->where('contas.0.email', 'nova@exemplo.com'));
});
