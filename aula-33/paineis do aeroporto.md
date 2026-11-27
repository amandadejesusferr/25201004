# Prática: Painéis do Aeroporto — respostas e passo a passo

Este arquivo reúne uma resposta-base para as quatro tarefas da atividade e um roteiro para executar, no MySQL Workbench, as consultas que são possíveis com o banco `bd_aeroporto` atual.

> **Orientação principal:** não é necessário alterar o OLTP para esta atividade. O enunciado pede que sejam utilizadas as tabelas existentes e que os dados ausentes sejam registrados como **lacunas do modelo**. Portanto, as consultas do OLTP abaixo são executáveis; as consultas que usam o modelo estrela são propostas analíticas e dependem da criação futura do Data Warehouse.

---

## 1. Entendendo o banco atual

O banco `bd_aeroporto` é um banco **OLTP**, voltado ao cadastro e à operação do sistema. As tabelas mais relevantes para a atividade são:

| Tabela | Campos relevantes | Como pode ajudar nos painéis |
|---|---|---|
| `VOO` | `id_VOO`, `num_voo`, `origem`, `destino`, `status`, `data_partida`, `data_chegada`, `id_AERONAVE`, `deleted_at` | Contagem de voos, destinos, evolução mensal e status |
| `AERONAVE` | `id_AERONAVE`, `modelo`, `capacidade`, `status` | Análises por modelo e capacidade da aeronave |
| `PASSAGEIRO` | `id_PASSAGEIRO`, `nome`, `cpf` | Cadastro de passageiros, mas não permite saber em quais voos viajaram |
| `LOG_VOO` | dados anteriores e novos de algumas alterações de voo | Auditoria de alterações, não substitui um histórico completo de status |
| `USUARIOS` | `email`, `senha_hash`, `perfil` | Controle de acesso; não é necessária para os painéis propostos |
| `auditoria` | tabela, registro, ação, usuário e data | Auditoria geral; não é necessária para os cinco painéis |

### 1.1 O que é possível e o que está faltando?

| Painel | Situação no OLTP atual | Motivo |
|---|---|---|
| 1. Destinos mais frequentes | **Possível** | `VOO` já tem origem e destino |
| 2. Passageiros por mês | **Lacuna** | `PASSAGEIRO` não está relacionado com `VOO` |
| 3. Número de voos | **Possível** | Cada registro de `VOO` possui um `id_VOO` e uma data de partida |
| 4. Companhia aérea mais atuante | **Lacuna** | Não existe tabela de companhia aérea nem vínculo entre companhia e voo |
| 5. Voos por status | **Possível** | `VOO` já possui o campo `status` |

**Atenção ao significado dos números:** os dados de teste estão marcados para dezembro de 2026. Como essas datas são futuras em relação à data desta atividade, os registros representam voos cadastrados/programados, não necessariamente voos já realizados ou passageiros efetivamente transportados.

Também é necessário escolher o aeroporto de referência para o Painel 1. Nos exemplos abaixo, será utilizado `Brasília (BSB)`, pois aparece nos dados de teste. Se a dupla escolher outro aeroporto, basta trocar o valor do filtro.

---

# Tarefa 1 — Modelo estrela

## 2. Grão das tabelas fato

O **grão** descreve exatamente o que cada linha da tabela fato representa. Como contar voos e contar passageiros são processos com níveis de detalhe diferentes, a proposta é utilizar duas tabelas fato relacionadas às mesmas dimensões — uma **constelação de fatos**.

### Fato 1 — `FATO_VOO`

> Uma linha de `FATO_VOO` representa um voo cadastrado no sistema, identificado pelo seu `id_VOO` de origem.

Essa fato atende principalmente aos painéis de destinos, número de voos, companhia aérea e status.

### Fato 2 — `FATO_PASSAGEIRO_VOO`

> Uma linha de `FATO_PASSAGEIRO_VOO` representa um passageiro associado a um voo, ou seja, um registro de embarque/passagem de um passageiro em determinado voo.

Essa fato atende ao painel de passageiros por mês. Ela só poderá ser alimentada depois que o OLTP possuir uma relação entre passageiros e voos.

## 3. Medidas

| Medida | Fato | Classificação | Observação |
|---|---|---|---|
| `qtd_voos` | `FATO_VOO` | Aditiva | Cada linha representa um voo e recebe valor 1; pode ser somada por mês, destino, status etc. |
| `qtd_passageiros` | `FATO_PASSAGEIRO_VOO` | Aditiva | Cada registro de embarque recebe valor 1; soma a quantidade de embarques. |
| `duracao_minutos` | `FATO_VOO` | Aditiva para total de minutos; a média é não aditiva | Pode-se somar a duração dos voos para obter minutos totais de operação. Para média, deve-se calcular `SUM(duracao_minutos) / COUNT(voos)`, e não somar médias prontas. |
| `participacao_percentual` | Derivada da agregação | Não aditiva | É uma razão: voos da companhia divididos pelo total de voos. Deve ser recalculada para cada filtro/período. |

Para evitar dupla contagem, `FATO_VOO` deve manter uma linha por voo e `FATO_PASSAGEIRO_VOO` uma linha por passageiro em cada voo. Não se deve juntar diretamente as duas fatos e depois contar voos sem cuidado, pois um voo com vários passageiros apareceria repetido.

## 4. Dimensões e atributos

| Dimensão | Atributos principais | Origem ou situação no OLTP |
|---|---|---|
| `DIM_TEMPO` | `sk_tempo`, data completa, dia, número do mês, nome do mês, trimestre, ano, ano-mês | Gerada a partir de `VOO.data_partida` e `VOO.data_chegada` |
| `DIM_AEROPORTO` | `sk_aeroporto`, código, nome, cidade, estado, país | Hoje origem e destino estão como texto em `VOO`; será necessário padronizar esses valores |
| `DIM_AERONAVE` | `sk_aeronave`, modelo, capacidade, status | `AERONAVE` |
| `DIM_STATUS_VOO` | `sk_status_voo`, descrição do status | `VOO.status` |
| `DIM_COMPANHIA` | `sk_companhia`, código e nome da companhia | **Lacuna:** criar cadastro de companhias e vínculo com `VOO` |
| `DIM_PASSAGEIRO` | `sk_passageiro`, identificador de origem e atributos não sensíveis necessários | `PASSAGEIRO`, depois de existir o vínculo com voo; evitar levar CPF para o DW se não for necessário |

A `DIM_TEMPO` precisa ter, no mínimo, ano e mês para permitir a evolução mensal. A mesma dimensão pode ser usada com papéis diferentes: data de partida e data de chegada. Da mesma forma, `DIM_AEROPORTO` será usada nos papéis de origem e destino.

## 5. Estrutura proposta das fatos

### `FATO_VOO`

**Chaves/dimensões:**

- `sk_data_partida`
- `sk_data_chegada`
- `sk_origem`
- `sk_destino`
- `sk_aeronave`
- `sk_status_voo`
- `sk_companhia` — prevista, mas depende da lacuna do OLTP
- `id_voo_oltp` — identificador do registro original, útil para rastreabilidade
- `num_voo` — pode ser mantido como dimensão degenerada, se desejado

**Medidas:** `qtd_voos = 1` e `duracao_minutos`.

### `FATO_PASSAGEIRO_VOO`

**Chaves/dimensões:**

- `sk_passageiro`
- `sk_data_partida`
- `sk_origem`
- `sk_destino`
- `sk_companhia` — depende da lacuna do OLTP
- `id_voo_oltp` — referência ao voo de origem

**Medida:** `qtd_passageiros = 1` para cada passageiro associado a um voo.

## 6. Desenho lógico da constelação

O diagrama abaixo representa duas estrelas que compartilham dimensões. `DIM_AEROPORTO` é utilizada duas vezes na fato de voos: como origem e como destino.

```mermaid
flowchart TB
    T[DIM_TEMPO] --> FV[FATO_VOO]
    AO[DIM_AEROPORTO - origem] --> FV
    AD[DIM_AEROPORTO - destino] --> FV
    AE[DIM_AERONAVE] --> FV
    S[DIM_STATUS_VOO] --> FV
    C[DIM_COMPANHIA - prevista] --> FV

    T2[DIM_TEMPO] --> FP[FATO_PASSAGEIRO_VOO]
    AO2[DIM_AEROPORTO - origem] --> FP
    AD2[DIM_AEROPORTO - destino] --> FP
    C2[DIM_COMPANHIA - prevista] --> FP
    P[DIM_PASSAGEIRO] --> FP
```

### 6.1 Uma única tabela fato atende aos cinco painéis?

**Não é recomendável utilizar uma única tabela fato para os cinco painéis**, porque os processos possuem grãos diferentes. Na `FATO_VOO`, cada linha representa um voo. Na `FATO_PASSAGEIRO_VOO`, cada linha representa um passageiro em um voo. Se os dados de passageiros fossem repetidos na fato de voos, um voo com vários passageiros poderia aparecer várias vezes e inflar a contagem de voos. Duas fatos com dimensões compartilhadas evitam misturar essas granularidades.

---

# Tarefa 2 — Fichas dos cinco painéis

## Painel 1 — Destinos mais frequentes

```yaml
PAINEL: Destinos mais frequentes do aeroporto
Pergunta de negócio: Quais destinos recebem a maior quantidade de voos que partem do aeroporto selecionado?
Indicador (medida): Soma de qtd_voos.
Dimensões usadas: DIM_AEROPORTO (papéis de origem e destino) e, opcionalmente, DIM_TEMPO.
Filtros do painel: Aeroporto de origem e período analisado.
Gráfico sugerido: Gráfico de barras com os 10 destinos mais frequentes, em ordem decrescente.
Operação OLAP: SLICE — fixa um aeroporto de origem para analisar seus destinos.
```

**Explicação:** seleciona-se, por exemplo, Brasília (BSB) como origem e contam-se os voos agrupados por destino.

## Painel 2 — Número de passageiros por mês

```yaml
PAINEL: Número de passageiros por mês
Pergunta de negócio: Quantos embarques de passageiros foram registrados em cada mês?
Indicador (medida): Soma de qtd_passageiros.
Dimensões usadas: DIM_TEMPO, DIM_AEROPORTO e DIM_PASSAGEIRO, se necessário.
Filtros do painel: Período, aeroporto de origem e destino.
Gráfico sugerido: Gráfico de linhas ou colunas por mês.
Operação OLAP: ROLL UP — consolida os registros em uma visão mensal.
```

**Limitação:** o OLTP possui `PASSAGEIRO`, mas não relaciona passageiros a voos. É necessária uma tabela como `PASSAGEM` ou `EMBARQUE` com as chaves de passageiro e voo.

**Definição importante:** a medida proposta conta embarques. Se a mesma pessoa viajar em dois voos no mesmo mês, contará duas vezes. Se a direção quiser contar pessoas distintas, será necessário calcular passageiros distintos (`COUNT(DISTINCT id_passageiro)`).

## Painel 3 — Número de voos

```yaml
PAINEL: Número de voos
Pergunta de negócio: Quantos voos estão cadastrados/programados em determinado período?
Indicador (medida): Soma de qtd_voos ou contagem distinta de id_voo_oltp.
Dimensões usadas: DIM_TEMPO, DIM_AEROPORTO e DIM_STATUS_VOO.
Filtros do painel: Ano, mês, aeroporto de origem e status.
Gráfico sugerido: Cartão com o total e gráfico de colunas por mês.
Operação OLAP: ROLL UP — agrupa registros diários em meses ou anos.
```

**Explicação:** conta-se cada registro de voo uma única vez e agrupa-se por mês, ano ou outro período selecionado.

## Painel 4 — Companhia aérea mais atuante

```yaml
PAINEL: Companhia aérea mais atuante
Pergunta de negócio: Qual companhia realiza a maior quantidade de voos no aeroporto selecionado?
Indicador (medida): Soma de qtd_voos por companhia; participação percentual sobre o total filtrado.
Dimensões usadas: DIM_COMPANHIA, DIM_TEMPO e DIM_AEROPORTO.
Filtros do painel: Período e aeroporto de origem.
Gráfico sugerido: Gráfico de barras com ranking e participação percentual.
Operação OLAP: DICE — seleciona um recorte por período e aeroporto.
```

**Limitação:** não existe cadastro de companhias aéreas nem um campo em `VOO` que indique a companhia responsável. É necessário criar `COMPANHIA_AEREA` e relacioná-la com `VOO`.

## Painel 5 — Voos por status (painel livre)

```yaml
PAINEL: Voos por status
Pergunta de negócio: Como os voos estão distribuídos de acordo com o status registrado?
Indicador (medida): Soma de qtd_voos por status.
Dimensões usadas: DIM_STATUS_VOO e DIM_TEMPO.
Filtros do painel: Ano, mês e período.
Gráfico sugerido: Gráfico de barras ou rosca; também pode mostrar a evolução mensal por status.
Operação OLAP: DRILL DOWN — parte de uma visão anual e detalha por mês ou dia.
```

**Explicação:** o campo `VOO.status` já existe. Entretanto, o banco guarda o status atual e não um histórico completo de cada mudança de status. Assim, o painel mostra o status existente no momento da extração, não necessariamente o status histórico em uma data passada.

---

# Tarefa 3 — Estrutura das cinco consultas

> **Importante:** as consultas desta seção partem do modelo dimensional proposto. Elas são estruturas para a atividade e **não executarão no `bd_aeroporto` atual**, pois as tabelas fato e dimensões ainda não foram criadas. Na seção “Passo a passo de execução” há consultas separadas que executam diretamente no OLTP atual.

## Consulta 1 — Destinos mais frequentes

```sql
SELECT
    destino.nome_aeroporto AS destino,
    SUM(f.qtd_voos) AS total_voos
FROM FATO_VOO f
JOIN DIM_AEROPORTO origem
    ON origem.sk_aeroporto = f.sk_origem
JOIN DIM_AEROPORTO destino
    ON destino.sk_aeroporto = f.sk_destino
WHERE origem.codigo_iata = 'BSB'
GROUP BY
    destino.codigo_iata,
    destino.nome_aeroporto
ORDER BY total_voos DESC
LIMIT 10;
```

- **`GROUP BY`:** código e nome do destino.
- **`WHERE`:** aeroporto de origem (`BSB`, no exemplo).
- **OLAP:** `SLICE`.

## Consulta 2 — Passageiros por mês

```sql
SELECT
    t.ano,
    t.mes,
    t.nome_mes,
    SUM(fp.qtd_passageiros) AS total_passageiros
FROM FATO_PASSAGEIRO_VOO fp
JOIN DIM_TEMPO t
    ON t.sk_tempo = fp.sk_data_partida
GROUP BY
    t.ano,
    t.mes,
    t.nome_mes
ORDER BY
    t.ano,
    t.mes;
```

- **`GROUP BY`:** ano, número do mês e nome do mês.
- **`WHERE`:** pode ser acrescentado para limitar período ou aeroporto; não é obrigatório para mostrar toda a série.
- **OLAP:** `ROLL UP`.
- **Lacuna:** depende de existir o relacionamento passageiro-voo no OLTP e de carregar `FATO_PASSAGEIRO_VOO`.

## Consulta 3 — Número de voos por mês

```sql
SELECT
    t.ano,
    t.mes,
    t.nome_mes,
    SUM(f.qtd_voos) AS total_voos
FROM FATO_VOO f
JOIN DIM_TEMPO t
    ON t.sk_tempo = f.sk_data_partida
WHERE t.ano = 2026
GROUP BY
    t.ano,
    t.mes,
    t.nome_mes
ORDER BY
    t.ano,
    t.mes;
```

- **`GROUP BY`:** ano, número do mês e nome do mês.
- **`WHERE`:** ano igual a 2026.
- **OLAP:** `ROLL UP`.
- A fato deve ter uma linha por voo e `qtd_voos = 1`. Como alternativa de conferência, pode-se utilizar `COUNT(DISTINCT f.id_voo_oltp)`.

## Consulta 4 — Companhia aérea mais atuante

```sql
WITH voos_por_companhia AS (
    SELECT
        c.codigo_companhia,
        c.nome_companhia,
        SUM(f.qtd_voos) AS total_voos
    FROM FATO_VOO f
    JOIN DIM_COMPANHIA c
        ON c.sk_companhia = f.sk_companhia
    JOIN DIM_TEMPO t
        ON t.sk_tempo = f.sk_data_partida
    JOIN DIM_AEROPORTO a
        ON a.sk_aeroporto = f.sk_origem
    WHERE t.ano = 2026
      AND a.codigo_iata = 'BSB'
    GROUP BY
        c.codigo_companhia,
        c.nome_companhia
)
SELECT
    codigo_companhia,
    nome_companhia,
    total_voos,
    ROUND(
        100.0 * total_voos / SUM(total_voos) OVER (),
        2
    ) AS participacao_percentual
FROM voos_por_companhia
ORDER BY total_voos DESC
LIMIT 1;
```

- **`GROUP BY`:** código e nome da companhia.
- **`WHERE`:** ano e aeroporto de origem selecionados.
- **OLAP:** `DICE`.
- **Lacuna:** depende da dimensão de companhia e de seu vínculo com os voos. A função de janela requer MySQL 8.0 ou superior.

## Consulta 5 — Voos por status e mês

```sql
SELECT
    s.status,
    t.ano,
    t.mes,
    t.nome_mes,
    SUM(f.qtd_voos) AS total_voos
FROM FATO_VOO f
JOIN DIM_STATUS_VOO s
    ON s.sk_status_voo = f.sk_status_voo
JOIN DIM_TEMPO t
    ON t.sk_tempo = f.sk_data_partida
WHERE t.ano = 2026
GROUP BY
    s.status,
    t.ano,
    t.mes,
    t.nome_mes
ORDER BY
    t.ano,
    t.mes,
    total_voos DESC;
```

- **`GROUP BY`:** status, ano, número do mês e nome do mês.
- **`WHERE`:** ano selecionado.
- **OLAP:** `DRILL DOWN`, pois a visão anual pode ser detalhada em meses.

## Resumo das consultas

| Painel | Medida | Agrupamento (`GROUP BY`) | Filtro (`WHERE`) | OLAP |
|---|---|---|---|---|
| Destinos | Soma dos voos | Destino | Aeroporto de origem | Slice |
| Passageiros por mês | Soma dos passageiros | Ano e mês | Período/aeroporto, se necessário | Roll up |
| Número de voos | Soma dos voos | Ano e mês | Ano/período | Roll up |
| Companhia mais atuante | Soma dos voos | Companhia | Ano e aeroporto | Dice |
| Voos por status | Soma dos voos | Status, ano e mês | Ano/período | Drill down |

---

# Tarefa 4 — ETL e wireframe

## 7. Resumo do ETL em três etapas

**EXTRACT (Extração):** extrair os dados de `VOO` e `AERONAVE` e, após a criação dos relacionamentos necessários, extrair também `PASSAGEIRO`, `PASSAGEM/EMBARQUE` e `COMPANHIA_AEREA` do OLTP.

**TRANSFORM (Transformação):** padronizar nomes e códigos dos aeroportos, tratar status e datas, calcular a duração dos voos, aplicar a regra para registros excluídos (`deleted_at`) e associar as chaves substitutas das dimensões.

**LOAD (Carga):** carregar primeiro as dimensões (`DIM_TEMPO`, `DIM_AEROPORTO`, `DIM_AERONAVE`, `DIM_STATUS_VOO`, `DIM_COMPANHIA` e `DIM_PASSAGEIRO`) e depois as fatos (`FATO_VOO` e `FATO_PASSAGEIRO_VOO`).

## 8. Wireframe — Painel de número de voos

```text
+--------------------------------------------------------------------------+
|                 PAINEL OPERACIONAL DO AEROPORTO                          |
|                         BANCO DE DADOS: V002                              |
+--------------------------------------------------------------------------+
| PERIODO: Dezembro/2026                 VISAO GERAL: Todas as origens       |
+-------------------+-------------------+-------------------+--------------+
| REGISTROS DE VOO  | VOOS CONFIRMADOS  | PASSAGENS ATIVAS  | PESSOAS       |
|        7          |         7         |         5         | DISTINTAS: 4  |
+-------------------+-------------------+-------------------+--------------+
| VOOS POR MES                         | VOOS POR STATUS                    |
|                                      |                                     |
| Dez/2026  ########  7                | CONFIRMADO  ################  7    |
|                                      |                                     |
+--------------------------------------+-------------------------------------+
| VOOS POR COMPANHIA                   | DESTINOS COM ORIGEM EM BSB          |
|                                      |                                     |
| LATAM  ################  3 (42,86%)  | Sao Paulo (GRU)  ########  2        |
| GOL    #############     2 (28,57%)  | Lisboa (LIS)     ####      1        |
| AZUL   #############     2 (28,57%)  | Salvador (SSA)   ####      1        |
|                                      |                                     |
+--------------------------------------+-------------------------------------+
| OBSERVACAO: os totais gerais abrangem 7 registros. O quadro de destinos   |
| considera somente 4 registros com origem em Brasilia (BSB).               |
+--------------------------------------------------------------------------+
```
- Os filtros indicam o período analisado: dezembro de 2026. Os indicadores gerais não restringem a origem a BSB.
- Os cartões superiores mostram os resultados gerais: 7 registros de voo, 7 com status CONFIRMADO, 5 passagens ativas e 4 passageiros distintos.
- O gráfico de voos por mês mostra os 7 registros em dezembro de 2026.
- O gráfico de status mostra que os 7 registros retornados estavam CONFIRMADO.
- O ranking de companhias mostra Latam com 3 voos (42,86%), GOL com 2 (28,57%) e Azul com 2 (28,57%).
- O quadro de destinos é um recorte separado, filtrado pela origem Brasília (BSB): São Paulo (2), Lisboa (1) e Salvador (1).
- Os valores representam os resultados dos testes do banco V002.

---

# Lacunas do modelo OLTP

| Lacuna identificada na V001 | O que foi feito na V002 | Situação após a alteração |
|---|---|---|
| Não havia relacionamento entre `PASSAGEIRO` e `VOO`. Assim, não era possível saber quais passageiros estavam associados a cada voo. | Foi criada a tabela `PASSAGEM`, com `id_PASSAGEIRO` e `id_VOO` como chaves estrangeiras. Também foram incluídos `status_passagem`, `data_emissao` e `data_embarque`. | **Resolvida estruturalmente.** Agora é possível associar passageiros a voos e consultar passagens por mês. Para contar somente embarques efetivos, devem ser considerados os registros com status `EMBARCADA`. |
| Não existia cadastro de companhias aéreas nem vínculo entre companhia e voo. | Foi criada a tabela `COMPANHIA_AEREA` e adicionada a coluna `id_COMPANHIA` à tabela `VOO`, com chave estrangeira para o cadastro de companhias. | **Resolvida estruturalmente.** Agora cada voo pode ser associado a uma companhia e o painel 4 pode gerar o ranking. A coluna aceita `NULL`, portanto é necessário preencher a companhia dos voos que ainda não possuem associação. |
| Origem e destino eram armazenados como textos diretamente em `VOO`. | Os valores existentes foram utilizados nos testes e podem ser padronizados na transformação do ETL. | **Ainda é uma melhoria recomendada.** O OLTP continua sem uma tabela própria de aeroportos. Recomenda-se criar `AEROPORTO`, com código, nome, cidade e país, para evitar variações de escrita e facilitar os relacionamentos. |
| Não estava definido um aeroporto padrão para o painel de destinos. | Para o teste do painel 1, foi utilizado Brasília (BSB) como aeroporto de origem, por meio de filtro na consulta. | **Tratada como decisão de análise.** O painel deve manter o aeroporto como filtro ou informar claramente qual aeroporto está sendo analisado. |
| O banco registra o status atual do voo, mas não todo o histórico de mudanças de status. | Foi mantido o campo `VOO.status` para o painel 5. | **Continua como limitação.** O painel mostra a situação registrada no momento da consulta. Para analisar a evolução histórica dos status, será necessária uma tabela específica de histórico de status. |
| O campo `VOO.deleted_at` permite exclusão lógica, mas os relatórios precisam definir como tratar esses registros. | Nas consultas de teste da V002, foram considerados apenas voos com `deleted_at IS NULL`. | **Regra definida para esta atividade.** Voos excluídos logicamente não entram nos indicadores apresentados. |
| O script de teste contém dois registros que parecem representar o mesmo voo, mas possuem `id_VOO` diferentes. | A possível duplicidade foi identificada na conferência dos resultados e registrada como questão de qualidade dos dados. | **Não resolvida pela V002.** `COUNT(DISTINCT id_VOO)` evita duplicação causada por junções, mas não elimina dois cadastros do mesmo voo com IDs diferentes. É necessária uma regra de negócio para identificar e tratar duplicidades. |
