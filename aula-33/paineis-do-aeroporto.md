# Prática: Painéis do Aeroporto

**Banco utilizado:** `bd_aeroporto` — **V002 (segunda versão)**.

A V001 não possuía relacionamento entre passageiros e voos nem cadastro de companhias aéreas. Por isso, foi necessário versionar o banco: a migração V002 criou `PASSAGEM`, criou `COMPANHIA_AEREA` e adicionou `id_COMPANHIA` em `VOO`. Os testes finais dos cinco painéis foram realizados considerando a V002.

---

# 1. Modelo estrela

## Grão

Para evitar misturar registros de voos com registros de passageiros, o modelo utiliza duas tabelas fato:

- **`FATO_VOO`:** uma linha representa um voo cadastrado no OLTP, identificado por `id_VOO`.
- **`FATO_PASSAGEIRO_VOO`:** uma linha representa uma passagem de um passageiro associada a um voo, identificada por `id_PASSAGEM`.

| Medida | Tabela fato | Classificação | Significado |
|---|---|---|---|
| `qtd_voos` | `FATO_VOO` | Aditiva | Valor 1 por registro de voo; pode ser somado por período, destino, companhia ou status. |
| `qtd_passageiros` | `FATO_PASSAGEIRO_VOO` | Aditiva | Valor 1 por passagem associada a um voo; representa passagens, não necessariamente pessoas distintas. |
| `passageiros_distintos` | Derivada de `FATO_PASSAGEIRO_VOO` | Não aditiva | Contagem distinta de passageiros no período ou recorte; não deve ser somada entre meses ou grupos. |
| `participacao_percentual` | Derivada de `FATO_VOO` | Não aditiva | Percentual de voos da companhia sobre o total do recorte; deve ser recalculado após os filtros. |

## Dimensões e atributos principais

| Dimensão | Atributos principais | Origem no OLTP |
|---|---|---|
| `DIM_TEMPO` | `sk_tempo`, data completa, dia, mês, nome do mês, trimestre, ano e ano-mês | `VOO.data_partida`, `VOO.data_chegada` e datas de `PASSAGEM` quando necessárias |
| `DIM_AEROPORTO` | `sk_aeroporto`, `codigo_iata`, `nome_aeroporto`, cidade, estado e país | `VOO.origem` e `VOO.destino` |
| `DIM_AERONAVE` | `sk_aeronave`, `modelo` e `capacidade` | `AERONAVE` |
| `DIM_STATUS_VOO` | `sk_status_voo`, `status` | `VOO.status` |
| `DIM_COMPANHIA` | `sk_companhia`, `codigo_companhia` e `nome_companhia` | `COMPANHIA_AEREA` — V002 |
| `DIM_STATUS_PASSAGEM` | `sk_status_passagem`, `status_passagem` | `PASSAGEM.status_passagem` — V002 |

A `DIM_TEMPO` possui ano e mês para permitir análises mensais. A `DIM_AEROPORTO` é utilizada em dois papéis na `FATO_VOO`: origem e destino.

## Estrutura das fatos

- **`FATO_VOO`:** `sk_data_partida`, `sk_data_chegada`, `sk_origem`, `sk_destino`, `sk_aeronave`, `sk_status_voo`, `sk_companhia`, `id_voo_oltp` e `qtd_voos`.
- **`FATO_PASSAGEIRO_VOO`:** `sk_data_partida`, `sk_origem`, `sk_destino`, `sk_companhia`, `sk_status_passagem`, `id_passagem_oltp`, `id_voo_oltp`, `id_passageiro_oltp` e `qtd_passageiros`.

## Desenho do modelo dimensional

```text
 DIM_TEMPO -----------+                         DIM_TEMPO -----------+
 DIM_AEROPORTO (origem)+                         DIM_AEROPORTO (origem)+
 DIM_AEROPORTO (dest.)+--> FATO_VOO              DIM_AEROPORTO (dest.)+--> FATO_PASSAGEIRO_VOO
 DIM_AERONAVE --------+                         DIM_COMPANHIA -------+
 DIM_STATUS_VOO ------+                         DIM_STATUS_PASSAGEM -+
 DIM_COMPANHIA -------+
```

**Uma única tabela fato atende aos cinco painéis?** Não é recomendável. `FATO_VOO` tem uma linha por voo, enquanto `FATO_PASSAGEIRO_VOO` tem uma linha por passagem/passageiro em um voo. Juntar os dois grãos em uma única fato poderia repetir os dados do voo e provocar contagem duplicada.

---

# 2. Fichas dos cinco painéis

## Painel 1 — Destinos mais frequentes

```yaml
PAINEL: Destinos mais frequentes do aeroporto
Pergunta de negócio: Quais destinos recebem mais voos que partem do aeroporto selecionado?
Indicador (medida): Soma de qtd_voos.
Dimensões usadas: DIM_AEROPORTO (origem e destino) e DIM_TEMPO.
Filtros do painel: Aeroporto de origem e período.
Gráfico sugerido: Gráfico de barras, em ordem decrescente, com os 10 destinos mais frequentes.
Operação OLAP: DICE — combinação de filtros de aeroporto de origem e período.
```

## Painel 2 — Número de passageiros por mês

```yaml
PAINEL: Número de passageiros por mês
Pergunta de negócio: Quantas passagens e quantos passageiros distintos estão associados aos voos em cada mês?
Indicador (medida): Soma de qtd_passageiros para passagens; COUNT(DISTINCT id_passageiro_oltp) para pessoas distintas.
Dimensões usadas: DIM_TEMPO e DIM_STATUS_PASSAGEM.
Filtros do painel: Período e status da passagem.
Gráfico sugerido: Gráfico de linhas ou colunas por mês.
Operação OLAP: ROLL UP — consolidação dos registros em uma visão mensal.
```

## Painel 3 — Número de voos

```yaml
PAINEL: Número de voos
Pergunta de negócio: Quantos voos estão cadastrados/programados em cada mês?
Indicador (medida): Soma de qtd_voos.
Dimensões usadas: DIM_TEMPO.
Filtros do painel: Ano e período.
Gráfico sugerido: Cartão com o total de voos e gráfico de colunas por mês.
Operação OLAP: ROLL UP — agrupamento dos registros por mês ou ano.
```

## Painel 4 — Companhia aérea mais atuante

```yaml
PAINEL: Companhia aérea mais atuante
Pergunta de negócio: Qual companhia realiza a maior quantidade de voos no aeroporto selecionado?
Indicador (medida): Soma de qtd_voos por companhia e participação percentual no total do recorte.
Dimensões usadas: DIM_COMPANHIA, DIM_TEMPO e DIM_AEROPORTO.
Filtros do painel: Período e, opcionalmente, aeroporto de origem.
Gráfico sugerido: Gráfico de barras em ordem decrescente, com participação percentual.
Operação OLAP: DICE — seleção de um recorte por período e aeroporto.
```

## Painel 5 — Voos por status (painel livre)

```yaml
PAINEL: Voos por status
Pergunta de negócio: Como os voos estão distribuídos de acordo com o status registrado?
Indicador (medida): Soma de qtd_voos por status.
Dimensões usadas: DIM_STATUS_VOO e DIM_TEMPO.
Filtros do painel: Ano e período.
Gráfico sugerido: Gráfico de barras ou rosca; evolução mensal por status.
Operação OLAP: DRILL DOWN — detalhamento da visão geral por mês ou dia.
```

---

# 3. Estrutura das cinco consultas SQL

As consultas abaixo são estruturas analíticas do Data Warehouse proposto. Partem das tabelas fato e utilizam as dimensões necessárias. Os nomes das colunas são os definidos no modelo dimensional da seção 1.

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
JOIN DIM_TEMPO t
    ON t.sk_tempo = f.sk_data_partida
WHERE origem.codigo_iata = 'BSB'
  AND t.ano = 2026
GROUP BY
    destino.codigo_iata,
    destino.nome_aeroporto
ORDER BY total_voos DESC
LIMIT 10;
```

- **GROUP BY:** código e nome do destino.
- **WHERE:** aeroporto de origem e ano.
- **OLAP:** `SLICE`.

## Consulta 2 — Passageiros por mês

```sql
SELECT
    t.ano,
    t.mes,
    t.nome_mes,
    SUM(fp.qtd_passageiros) AS total_passagens_ativas,
    COUNT(DISTINCT fp.id_passageiro_oltp) AS passageiros_distintos
FROM FATO_PASSAGEIRO_VOO fp
JOIN DIM_TEMPO t
    ON t.sk_tempo = fp.sk_data_partida
JOIN DIM_STATUS_PASSAGEM sp
    ON sp.sk_status_passagem = fp.sk_status_passagem
WHERE sp.status_passagem IN ('EMITIDA', 'EMBARCADA')
GROUP BY
    t.ano,
    t.mes,
    t.nome_mes
ORDER BY
    t.ano,
    t.mes;
```

- **GROUP BY:** ano, número do mês e nome do mês.
- **WHERE:** status da passagem (`EMITIDA` ou `EMBARCADA`).
- **OLAP:** `ROLL UP`.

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

- **GROUP BY:** ano, número do mês e nome do mês.
- **WHERE:** ano de 2026.
- **OLAP:** `ROLL UP`.

## Consulta 4 — Companhia aérea mais atuante

```sql
-- Defina NULL para considerar todas as origens, como no resultado do wireframe.
-- Informe um código, por exemplo 'BSB', para filtrar um aeroporto específico.
SET @codigo_origem = NULL;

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
      AND (@codigo_origem IS NULL OR a.codigo_iata = @codigo_origem)
    GROUP BY
        c.codigo_companhia,
        c.nome_companhia
)
SELECT
    codigo_companhia,
    nome_companhia,
    total_voos,
    ROUND(
        100.0 * total_voos / NULLIF(SUM(total_voos) OVER (), 0),
        2
    ) AS participacao_percentual
FROM voos_por_companhia
ORDER BY total_voos DESC
LIMIT 10;
```

- **GROUP BY:** código e nome da companhia, dentro da consulta `WITH`.
- **WHERE:** ano e, opcionalmente, aeroporto de origem. Para reproduzir os resultados do wireframe (todas as origens), manter `@codigo_origem = NULL`.
- **OLAP:** `DICE`.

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

- **GROUP BY:** status, ano, número do mês e nome do mês.
- **WHERE:** ano de 2026.
- **OLAP:** `DRILL DOWN`.

---

# 4. ETL e wireframe

## Resumo do ETL

- **EXTRACT:** extrair os dados de `VOO` e `AERONAVE`; na V002, também de `PASSAGEIRO`, `PASSAGEM` e `COMPANHIA_AEREA`.
- **TRANSFORM:** padronizar aeroportos, datas e status; desconsiderar voos com `deleted_at` preenchido; calcular medidas; verificar possíveis cadastros duplicados e associar as chaves substitutas das dimensões.
- **LOAD:** carregar primeiro as dimensões (`DIM_TEMPO`, `DIM_AEROPORTO`, `DIM_AERONAVE`, `DIM_STATUS_VOO`, `DIM_COMPANHIA` e `DIM_STATUS_PASSAGEM`) e, depois, as fatos (`FATO_VOO` e `FATO_PASSAGEIRO_VOO`).

## Wireframe — painel operacional

Valores do teste da V002: dezembro/2026, 7 registros de voo, 7 com status `CONFIRMADO`, 5 passagens ativas e 4 passageiros distintos. O ranking de destinos considera somente voos com origem em Brasília (BSB).

```text
+-----------------------------------------------------------------------+
|                  PAINEL OPERACIONAL DO AEROPORTO                      |
|                         BANCO: V002                                   |
+-----------------------------------------------------------------------+
| FILTRO: Dezembro/2026                 ORIGEM: Todas (visao geral)       |
+------------------+------------------+------------------+--------------+
| REGISTROS DE VOO | CONFIRMADOS      | PASSAGENS ATIVAS | PESSOAS      |
|       7          |       7          |       5          | DISTINTAS: 4 |
+------------------+------------------+------------------+--------------+
| VOOS POR MES                      | VOOS POR STATUS                  |
| Dez/2026  ################  7     | CONFIRMADO ###############  7    |
+-----------------------------------+----------------------------------+
| VOOS POR COMPANHIA                | DESTINOS — ORIGEM BSB            |
| LATAM  3 (42,86%)                 | Sao Paulo (GRU)  2               |
| GOL    2 (28,57%)                 | Lisboa (LIS)     1               |
| AZUL   2 (28,57%)                 | Salvador (SSA)   1               |
+-----------------------------------+----------------------------------+
| OBS.: o quadro de destinos considera 4 registros com origem em BSB.   |
+-----------------------------------------------------------------------+
```

---

# 5. Lacunas do modelo OLTP

A análise da V001 identificou lacunas que impediam os painéis 2 e 4. Foi necessário versionar o banco e aplicar a migração **V002 — segunda versão do `bd_aeroporto`**.

| Lacuna identificada na V001 | Alteração realizada na V002 ou tratamento | Situação |
|---|---|---|
| Não havia relacionamento entre passageiros e voos. | Criada a tabela `PASSAGEM`, com chaves estrangeiras para `PASSAGEIRO` e `VOO`, além de status e datas. | Resolvida estruturalmente; permite associar passageiros a voos e contar passagens por mês. |
| Não havia cadastro de companhias aéreas nem vínculo com voos. | Criada `COMPANHIA_AEREA` e adicionada a coluna `id_COMPANHIA` em `VOO`. | Resolvida estruturalmente; permite montar o ranking. É necessário preencher a companhia dos voos que ainda estejam sem associação. |
| Origem e destino eram textos em `VOO`, sem cadastro próprio de aeroportos. | Os textos existentes foram usados nos testes; a padronização pode ser feita no ETL. | Pendente como melhoria: criar uma tabela `AEROPORTO` com código, nome, cidade e país. |
| Não havia aeroporto padrão definido para o painel de destinos. | Foi utilizado BSB como filtro no teste do painel 1. | Tratado como filtro/decisão de análise. |
| Não há histórico completo de alterações de status de voo. | Foi utilizado o status atual de `VOO.status`. | Pendente: criar histórico de status caso seja necessário analisar mudanças ao longo do tempo. |
| Era necessário definir o tratamento de voos excluídos logicamente. | Nas consultas, considerar somente `VOO.deleted_at IS NULL`; no ETL, não carregar os registros excluídos. | Regra definida para os painéis. |
| Foram identificados dois registros que parecem representar o mesmo voo, com IDs diferentes (`id_VOO = 1` e `id_VOO = 7`). | A duplicidade foi registrada para validação e tratamento no ETL. | Pendente: `COUNT(DISTINCT id_VOO)` não elimina cadastros duplicados com IDs diferentes; é necessária uma regra de negócio para deduplicar. |

**Resultado do versionamento:** a V002 resolveu estruturalmente as lacunas de relacionamento passageiro–voo e companhia–voo, permitindo testar os painéis 2 e 4. Permanecem as melhorias de cadastro normalizado de aeroportos, histórico de status e regra de deduplicação.
