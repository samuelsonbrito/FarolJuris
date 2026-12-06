<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chave da Anthropic de cada conta (BYOK): a conta externa paga a própria IA.
 * A chave fica cifrada com a APP_KEY (cast `encrypted`); só os 4 últimos caracteres aparecem na tela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('externo')->default(false)->after('is_admin');
            $table->text('chave_ia')->nullable()->after('externo');
            $table->string('chave_ia_final', 8)->nullable()->after('chave_ia');
            $table->timestamp('chave_ia_verificada_em')->nullable()->after('chave_ia_final');
        });

        Schema::table('raiox_relatorios', function (Blueprint $table) {
            // De quem é a chave usada na classificação: `propria` (da conta) ou `plataforma`.
            $table->string('ia_chave', 12)->nullable()->after('ia_modelo');
            // Mensagem de falha que pode ser mostrada à conta (ex.: chave recusada).
            $table->text('erro_usuario')->nullable()->after('erro');
        });

        Schema::table('ia_chamadas', function (Blueprint $table) {
            $table->string('origem_chave', 12)->default('plataforma')->after('modelo');
        });
    }

    public function down(): void
    {
        Schema::table('ia_chamadas', fn (Blueprint $table) => $table->dropColumn('origem_chave'));
        Schema::table('raiox_relatorios', fn (Blueprint $table) => $table->dropColumn(['ia_chave', 'erro_usuario']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['externo', 'chave_ia', 'chave_ia_final', 'chave_ia_verificada_em']));
    }
};
