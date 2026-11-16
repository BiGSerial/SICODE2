# Provas de atividades do upgrade (Laravel 13 + Livewire 4)

Objetivo: garantir que **nenhuma atividade quebre** em nenhum passo do upgrade. Teste automatizado não basta: a maioria das quebras do Livewire está no JS e no DOM, que só aparecem no navegador. Este kit abre as telas num navegador de verdade, como os usuários reais e com os dados reais, antes e depois de cada passo, e compara as duas rodadas.

## Ambiente de provas

| | |
|---|---|
| Stack | `scripts/upgrade/provas.sh up` (projeto `sicode-provas-upgrade`) |
| URL | `http://localhost:8110` |
| PHP | **8.4.27**, a mesma versão do servidor. A stack de dev do Orca (8103) usa 8.5. |
| Banco | `sicode_upgrade`: cópia da produção de 2026-11-10, com as migrations da branch |
| Código | o do worktree (mesmo volume e mesmo `vendor` da stack de dev) |
| Navegador | `mcr.microsoft.com/playwright:v1.62.0-noble`, em container (o host não tem as libs do Chromium) |

Comandos: `scripts/upgrade/provas.sh status|down|exec <cmd>`. A imagem PHP 8.4 sai do mesmo `docker/php-fpm/Dockerfile`, com o build arg `PHP_VERSION` (o padrão continua 8.5, então os outros worktrees não mudam).

## Como rodar

```bash
scripts/upgrade/provas/run.sh baseline                  # rodada de referência (antes de mexer)
scripts/upgrade/provas/run.sh fase1-passo2              # depois de cada passo
python3 -I scripts/upgrade/provas/compare.py storage/provas/baseline.jsonl storage/provas/fase1-passo2.jsonl
```

Os resultados ficam em `storage/provas/<rótulo>.jsonl` (fora do git), com os prints das telas que falharam em `storage/provas/<rótulo>-falhas/`. O `compare.py` sai com código 1 se houver regressão.

## O que cada rodada faz

1. **Login sem senha** (`sessoes.php`): cria a sessão de cada persona no store do Laravel, do mesmo jeito que o `SessionGuard` faz, e entrega o cookie já criptografado. O script se recusa a rodar fora do banco `sicode_upgrade`.
2. **Personas reais** (`roteiro.json`): o superadmin (despacho, relatórios, admin), o executor real com mais atividades abertas de **cada uma das 12 atividades** (Análise, Pré-análise, Análise Inc, Cadastro, Comissionamento, Desenho, Encerramento, Fiscalização, Fluxo Reverso, Levantamento, Pagamento, Publicação) e um usuário de parceira (Satel).
3. **Telas**: por atividade, despacho (`main`, `stack`, `dashboard`) e execução (`services/{s}`, `to_accompany`, `my_historic`). Além disso, Home, Painel da equipe, Relatório de produção, Encerramento, Jurídico, Engenharia, Reclamações, Administração, Wall e o `/partner`. São 97 telas.
4. **Interação sem gravar nada**, em cada tela:
   - digita na busca e limpa;
   - vai para a página 2;
   - clica no primeiro botão de **ver/abrir** (modal ou detalhe) e fecha com Esc.

   Botões com verbo de gravação (salvar, finalizar, assumir, despachar, excluir, aprovar…) nunca são clicados. Assim a cópia de produção fica igual entre as rodadas e as contagens podem ser comparadas.
5. **O que é registrado**: status HTTP, URL final (redirecionamento), erros de console e de JS, respostas de `/livewire/*` com 4xx/5xx, tela de erro do Laravel, número de linhas das tabelas, passos que conseguiu executar e tempo.

## Critério de "nenhuma atividade quebrou"

Comparando com a `baseline`: nenhuma tela que estava ok passa a ter erro, status, redirecionamento, número de linhas e passos iguais. O que já falhava na baseline está listado abaixo e não conta como regressão.

## Limites (o que esta prova não cobre)

- Ações que gravam (finalizar atividade, despachar, upload). Ficam com os testes de feature e com o checklist manual (`CHECKLIST_NAVEGADOR.md`), feito numa cópia descartável.
- O conteúdo exato dos gráficos: só o erro JS e a presença do contêiner.
- Telas que dependem de um registro específico na URL (`/juridico/demanda/{uuid}` etc.).

## Falhas que já existem na baseline (não são do upgrade)

| Tela | Falha |
|---|---|
| `/dispatch/{analises_inc}/dashboard`, `/dispatch/{cadastro}/dashboard` | 403 para o superadmin |
| `stack` de Comissionamento, Encerramento, Fiscalização e Levantamento; `services` e `my_historic` do Encerramento; `/engineers/notas_d5` | erro JS `Cannot read properties of null (reading 'split')` ao clicar em "ver" |
| `/dispatch/{levantamento}/dashboard` | passa de 60 s com os dados de produção (desempenho) |
| `/engineers` | TinyMCE: "document is not in standards mode" (falta `<!doctype html>` na página) |

## Rodadas

| Rótulo | Data | Código | Telas | Com falha | Observação |
|---|---|---|---|---|---|
| baseline | 2026-11-16 | `52c4c07f` (Carbon resolvido, Livewire 2) | 97 | 11 | referência antes da Fase 1; 232 chamadas Livewire sem falha |
