# 15 · Raio-X de desempenho

Menu **Raio-X** (usuários logados): a partir da OAB, reúne as decisões publicadas no DJEN nos
últimos 12 meses, classifica cada uma do ponto de vista do cliente com IA (Claude) e mostra a taxa de
êxito por instância, vara, colegiado, tema e parte contrária, além do custo de cada êxito.

![Raio-X](img/raio-x.png)

## Fluxo

```mermaid
flowchart LR
    U[Usuário pede pela OAB] --> S[solicitado]
    S -->|admin: Gerar| P[processando]
    P -->|ColetarRaioXJob: páginas do DJEN| M[montar processos]
    M -->|ClassificarProcessoRaioXJob por processo com decisão| C{ambíguos?}
    C -->|sim| CF[conferencia]
    C -->|não| PR[pronto]
    CF -->|admin confere| PR
    PR -->|admin: Liberar + e-mail| L[liberado: o dono vê]
```

| Status        | Significado                                                                                                                   |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `solicitado`  | Pedido feito (com `RAIOX_AVISOS_EMAIL=true`, os admins recebem o e-mail `RaioXSolicitado`). Confira se a OAB é de quem pediu. |
| `processando` | Coleta e classificação na fila (a tela do admin atualiza sozinha).                                                            |
| `conferencia` | Há casos ambíguos (confiança baixa, lado do cliente indefinido ou falha da IA).                                               |
| `pronto`      | Tudo classificado; falta liberar.                                                                                             |
| `liberado`    | O dono vê o relatório (e recebe o e-mail `RaioXLiberado`, se os avisos estiverem ligados).                                    |
| `falhou`      | O DJEN não respondeu na coleta (mensagem em `erro`).                                                                          |

O admin também pode criar um Raio-X para qualquer conta (pelo e-mail) e vê o relatório antes de
liberar (com aviso de prévia). Gerar de novo apaga a coleta e a classificação anteriores.

## Coleta e classificação

- **Coleta** (`GeradorRaioX::coletar`): `FiltroConsulta(numeroOab, ufOab, dataInicio, dataFim)` paginado de
  100 em 100 (até `RAIOX_MAX_PAGINAS`), com pausa de ~3 s entre páginas (limite de 20/min da Comunica API).
  `ColetarRaioXJob` coleta 15 páginas por tarefa e se reencadeia: cada tarefa fica abaixo do `retry_after`
  (90 s) da fila. As publicações vão para `raiox_publicacoes` (texto puro, destinatários e advogados).
- **Montagem**: um `raiox_processos` por número. Só os processos com publicação "com cara de decisão"
  (`DetectorDecisao`: sentença, acórdão, procedente, provimento, acordo homologado, extinção...) vão para a
  IA; os outros ficam `sem_decisao` (ativos sem decisão no período, sem custo).
- **Classificação** (`ClassificadorIA`): uma chamada por processo, num lote (`Bus::batch`), com as 6
  publicações mais relevantes. Prompt fixo em `ClassificadorIA::SISTEMA` (com cache) e **saída estruturada**
  (JSON Schema estrito): `resultado` (êxito, êxito parcial, acordo, insucesso, sem decisão),
  `extincao_sem_merito`, `instancia` (sentença, recurso do cliente, recurso da parte contrária, outra),
  `orgao_julgador`, `vara_origem`, `grupo_origem`, `tema` (lista fixa do modelo de relatório),
  `parte_contraria` (normalizada: "Bradesco"), `polo_cliente`, `data_decisao`, `hash_decisao`, `confianca` e
  `justificativa`.
- **Conferência**: vão para a fila do admin os casos com `confianca` baixa, polo do cliente indefinido numa
  decisão, recusa da IA, resposta inválida ou erro da API. Até serem conferidos, ficam fora das taxas.

## Progresso e tempo de processamento (`ProgressoRaioX`)

- Cada geração grava `iniciado_em`, `coleta_concluida_em` e `gerado_em`, além de `paginas_total`/`paginas_coletadas`
  e `classificar_total`/`classificados` (atualizados a cada página e a cada processo lido).
- O ritmo é medido nos últimos 20 Raio-X concluídos: segundos por página coletada, segundos por processo classificado
  (já com os workers em paralelo) e fração de publicações que viram processos a classificar. Sem histórico, valores
  iniciais: 3,5 s/página, 5 s/processo e 6%.
- Enquanto processa, o resource traz `progresso {etapa, percentual (1–99), paginas, paginasTotal, classificados,
  classificarTotal, decorridoSegundos, restanteSegundos}`; as telas do usuário e do admin mostram a barra
  (`components/raiox/BarraProgresso.vue`) e se atualizam a cada 4 s. O admin vê o tempo médio dos Raio-X gerados e,
  em cada relatório concluído, quanto ele levou (`duracaoSegundos`).

## Custos de IA (Administração → Custos de IA)

- Cada chamada à IA grava uma linha em `ia_chamadas` (`ChamadaIA`): modelo, tokens de entrada, de leitura e de escrita
  em cache e de saída, `custo_usd`, a cotação usada (`cotacao_usd_brl`), `custo_brl`, resultado (`ok`, `recusa`,
  `invalido`, `erro`) e duração. Sem texto nem dado pessoal. Fica mesmo se o Raio-X for excluído (`relatorio_id` nulo).
- `App\Services\IA\CustoIA` calcula o valor pela tabela `raiox.custos.precos` (US$ por milhão de tokens; escrita em
  cache = 1,25 × entrada) e converte pela cotação `RAIOX_COTACAO_USD_BRL` (5,50 por padrão; atualize no `.env`). Modelo
  sem preço configurado: tokens gravados, valor em branco (o painel avisa).
- O painel (`admin.custos-ia`, `Admin/CustosIA.vue`) filtra por período e mostra: gasto em reais e em dólares, média por
  Raio-X e por chamada, tokens, falhas, gasto por dia, por Raio-X e a lista de chamadas. A lista de pedidos do Raio-X
  também mostra quanto cada um custou.

## Chave da IA por conta (contas externas)

- Conta **externa** (`users.externo`, marcada pelo admin) usa a **própria chave da Anthropic**: o custo da IA vai para a
  conta dela, não para a plataforma. Conta interna usa a `ANTHROPIC_API_KEY` do servidor. Não é cobrança (ainda não é
  SaaS): é só de quem é a chave.
- A conta cadastra a chave em **Configurações → Chave da IA** (`chave-ia.edit|update|destroy`, `settings/ChaveIA.vue`).
  Antes de salvar, `Contracts\VerificadorChaveIA` consulta o modelo configurado (`GET /v1/models/{modelo}`, sem gastar
  tokens); com `RAIOX_IA_DRIVER=fake` aceita qualquer chave. O saldo de crédito não é conferido nessa hora.
- A chave fica em `users.chave_ia` cifrada com a `APP_KEY` (cast `encrypted`, oculta na serialização); a tela só recebe
  os 4 últimos caracteres (`chave_ia_final`). **Trocar a `APP_KEY` invalida as chaves salvas**: as contas precisam
  cadastrar de novo.
- Conta externa sem chave não pede Raio-X (aviso na tela) e o admin não consegue gerar o dela.
- `FabricaClassificador` escolhe a chave de cada Raio-X: a da conta, se houver, senão a da plataforma. O relatório
  guarda `ia_chave` (`propria|plataforma`) e cada chamada guarda `ia_chamadas.origem_chave`.
- Se a Anthropic recusar a chave (401/403, 402 ou "sem crédito"), `ClassificadorIA` lança `ChaveIARecusadaException`:
  a tarefa cancela o lote, o Raio-X vai para **Falhou** e a conta vê o motivo (`erro_usuario`) com o caminho para
  trocar a chave. Os demais processos nem chamam a IA.
- O painel de custos mostra quanto foi pago pelas contas (chave própria) e quanto pela plataforma.

## Métricas (`MetricasRaioX`)

- Cada processo conta uma vez, pela decisão mais recente do período, lida do lado do cliente.
- **Taxa de êxito** = (êxito + êxito parcial) ÷ decididos. Decididos não incluem `sem_decisao` nem os em conferência.
- Por instância (barras), por grupo de origem (rótulos com a capital da UF: "Varas cíveis de Manaus"),
  colegiados que julgaram recursos (cauda em "Outros colegiados"), vara a vara na capital, por tema, por
  parte contrária (cauda em "Demais partes contrárias").
- **Custo**: ativos = processos com publicação no período; custo total = custo fixo mensal × 12 + custo
  variável × ativos; custo por processo = total ÷ ativos; honorário mínimo = total ÷ êxitos; margem =
  honorário médio − mínimo. Os custos são informados pelo advogado na calculadora (tela e PDF).
- **Onde vai melhor/pior**: grupos com pelo menos `RAIOX_MINIMO_DESTAQUE` (5) decididos, acima ou abaixo de 40%.

## Entregas

| Entrega     | Onde                                                                                                                                                                       |
| ----------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dashboard   | `RaioX/Show.vue` (`raiox.show`)                                                                                                                                            |
| Calculadora | `components/raiox/CalculadoraCusto.vue` (`PUT raiox.custo`)                                                                                                                |
| Planilha    | `raiox.planilha` → `PlanilhaRaioX` (abas: Processos, Instância, Por vara de origem, Por vara na capital, Por colegiado, Por tema, Por parte contrária, Custo por processo) |
| PDF         | `raiox.pdf` → `resources/views/exports/raiox.blade.php` (dompdf)                                                                                                           |
| Admin       | `Admin/RaioX/Index.vue` (pedidos, gerar, liberar) e `Admin/RaioX/Conferencia.vue`                                                                                          |

## Configuração (`config/raiox.php`)

| Variável             | Padrão            |                                                                                                      |
| -------------------- | ----------------- | ---------------------------------------------------------------------------------------------------- |
| `ANTHROPIC_API_KEY`  | —                 | **obrigatória em produção** (chave da API da Anthropic)                                              |
| `RAIOX_IA_DRIVER`    | `claude`          | `fake` usa regras e dados de exemplo, sem IA (desenvolvimento e testes)                              |
| `RAIOX_IA_MODELO`    | `claude-opus-5-5` | modelo da classificação                                                                              |
| `RAIOX_IA_ESFORCO`   | `low`             | esforço (`output_config.effort`)                                                                     |
| `RAIOX_AVISOS_EMAIL` | `false`           | e-mails de pedido (admins) e de liberação (dono), pela fila; ligue quando o SMTP estiver configurado |
| `RAIOX_MESES`        | `12`              | período analisado                                                                                    |
| `RAIOX_MAX_PAGINAS`  | `60`              | teto de páginas de 100 publicações                                                                   |
| `RAIOX_PAUSA_MS`     | `3100`            | pausa entre páginas do DJEN                                                                          |

O admin vê o modelo e os tokens gastos em cada Raio-X. A ordem de grandeza: algumas dezenas a poucas
centenas de chamadas por OAB (só processos com decisão), cada uma com poucos milhares de tokens.

## LGPD e regras da OAB

- Publicações, processos e classificações ficam em `raiox_*` e somem com o relatório e com a conta
  (FK em cascata). O relatório só aparece para o dono depois de liberado.
- O texto das decisões vai para a API da Anthropic para classificação (pela chave da conta, quando ela tem uma).
- Os números são ferramenta de gestão interna; taxas de êxito não devem ser usadas em anúncios
  (Provimento 205/2021). O relatório diz isso no fim.
