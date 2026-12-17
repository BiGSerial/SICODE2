# Decisão: gramática da linha das listas

Tela-piloto: **Engenharia → Notas D5 → Aguardando resolução** (`livewire/d5/waiting-resolution.blade.php`).
**Decidido (17/12/2026): opção B, com o carimbo do informe e as ordens em colunas separadas** (o carimbo não se mistura com ordem). Ficaram 9 colunas na Engenharia; o Responsável usa a mesma tabela sem as colunas de acompanhamento. A regra virou o §4.1 do `docs/PADRAO_LISTAS_OPERACIONAIS.md`.

## 1. O problema (diagnóstico)

| Sintoma | Causa |
|---|---|
| Linhas de alturas diferentes, conteúdo "desencontrado" | Cada célula tinha um número de linhas (1 a 4: etiqueta + nº + data + hora no Informe; nome + empresa + selo no Responsável). |
| Colunas em zigue-zague | Metade centralizada e metade à esquerda; cabeçalho centralizado sobre conteúdo à esquerda. |
| Sobreposição conforme resolução/zoom | `table-layout: fixed` + larguras em px no `colgroup`, com conteúdo que não quebra (selo, data, etiqueta): quando é mais largo que a coluna, ele **vaza por cima da vizinha**. |
| "Carnaval" de cor | Até 3 selos coloridos na mesma célula (Etapa + status; D5 + Passivo + Ciclo 2; nome + selo de status). |
| Informação repetida | Veja §3. |

## 2. Regras propostas (valem para as duas opções)

1. **Duas linhas no máximo por célula**: principal (0,86rem, tinta) e apoio (0,72rem, cinza). Cada linha numa linha só, cortada com reticências; o texto inteiro vai no `title`. Componente: `<x-ops.cell :sub="…">principal</x-ops.cell>`.
2. **Nada vaza da célula**: tudo dentro de `td` tem `max-width: 100%`; quando não cabe, a lista rola na horizontal (já existia), nunca sobrepõe. Medido no navegador: 0 elementos fora da célula a 100 %, 150 % e 175 % de zoom.
3. **Alinhamento**: texto, número de nota e datas à esquerda; cabeçalho na mesma borda do conteúdo; caixa de seleção e ação nas pontas.
4. **Um selo forte por célula.** Estado secundário é ponto + texto (`<x-ops.state tone>`); clicável quando abre algo (histórico de status).
5. **Sem repetição** (§3). O Excel não muda: tela mescla, exportação separa.

## 3. Repetições retiradas

| Antes | Por que é repetido | Agora |
|---|---|---|
| Selo "Ciclo 2" | A cor do selo da D5 já diz o ciclo (azul 1º, verde 2º, cinza finalizada) | Só a cor (o `title` diz o ciclo) |
| "Fornecedor" + "D5 com a Empreiteira"; "Fiscalização" + "Fiscalização D5" | O status repete a etapa | Status só quando acrescenta ("Liberando Carta", "D5 Devolvida à Empreiteira"); completo no `title` |
| Tempo "com a parceira" | Já é a etapa Fornecedor | "desde o despacho" (de onde a contagem começa) |
| Responsável "—" + "Não atribuído" | Mesma coisa duas vezes | Só "Não atribuído" |
| Título do painel = título da tela | Já está no topo | O painel mostra a quantidade ("524 D5") |
| Explicação longa do "Tempo" no subtítulo | Texto de ajuda, não de leitura | No `title` do cabeçalho "Tempo" |

## 4. As duas opções

**A · 13 colunas** — uma informação por coluna, com as regras do §2.
- A favor: cada coluna ordena/filtra por si; leitura de uma coluna só é direta; mudança pequena nas outras listas.
- Contra: largura mínima ≈ 1 570 px; em notebook (1366) e com zoom rola na horizontal.

**B · 8 colunas** (escolhida, com Informe e Ordens separados = 9) — pares que se leem juntos na mesma célula, em duas linhas:

| Coluna | Linha principal | Linha de apoio | Fica no `title` |
|---|---|---|---|
| D5 · Nota | selo da D5 (+ Passivo) | nº da nota · rubrica | — |
| Informe | etiqueta F/G #nº | data de entrega | — |
| Ordens | 1ª ordem | demais ordens | todas as ordens |
| Empreiteira · Motivo | empreiteira | motivo · codificação | — |
| Despacho · Retorno | Desp. dd/mm/aaaa | Ret. dd/mm/aaaa | horas |
| Etapa · Tempo | selo da etapa + status (se acrescenta) | ● N dias · prev./desde o despacho (na cor do prazo) | regra da previsão |
| Responsável | nome | ● status · empresa | — |

- A favor: largura mínima ≈ 1 220 px (cabe em mais telas sem rolar); a linha se lê como uma frase (quem, o quê, quando, onde está, com quem); menos cabeçalhos.
- Contra: perde-se a hora do despacho/retorno na tela (fica no `title`); ordenar por "Retorno" sozinho pede o seletor de ordem, não o clique no cabeçalho.

## 5. Recomendação

**B**, com as regras do §2 viradas padrão em `docs/PADRAO_LISTAS_OPERACIONAIS.md` e o seguinte critério de fusão para as demais listas: *dois dados vão para a mesma célula quando um qualifica o outro* (nota → rubrica, empreiteira → motivo, etapa → tempo nela, pessoa → status) *ou quando são do mesmo tipo e se comparam* (despacho/retorno). Nunca fundir dois dados que o usuário filtra ou ordena separadamente com frequência sem oferecer a ordem no seletor.

## 6. Depois da decisão

1. ~~Remover o seletor temporário e a opção não escolhida.~~ Feito.
2. ~~Escrever o §4.1 no padrão.~~ Feito. Falta a regra no teste de padrão: escrever o §4.1 "Gramática da linha" no `PADRAO_LISTAS_OPERACIONAIS.md` e uma regra no teste de padrão (ex.: célula com mais de um `<x-ops.badge>` sem `sm`).
3. Aplicar às listas da Engenharia e do Responsável, depois às de despacho/serviço, revendo tutorial de cada uma.
