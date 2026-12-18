# Carta de pagamento

A Medição/Pagamento anexa a carta de pagamento ao encerrar a atividade; a parceira dona do informe (ou da parcial) baixa a carta no
portal, depois de assinar o recebimento. Regra única em `App\Services\Payment\Letters\PaymentLetterService`.

## Encerramento (Medição/Pagamento)

> **Por ora a carta é opcional** (`config('sicode.payment_letter.required')`, env `SICODE_PAYMENT_LETTER_REQUIRED`, padrão `false`):
> dá para encerrar sem anexar nem marcar "Não há carta", e nada é gravado em `payment_letters`. Quem anexa ou marca "Não há carta"
> segue as regras abaixo (formato, tamanho, motivo ≥ 20). Com `true`, volta a obrigação descrita a seguir.

O modal de encerramento (`Services\Payment\Forms\Jobform`) tem o bloco **Carta de pagamento**. Com a carta obrigatória, ENCERRAR só libera com:

- o arquivo da carta (PDF, JPG ou PNG, até 20 MB), **ou**
- "Não há carta de pagamento" marcado e o **motivo** (mínimo de 20 caracteres), que fica registrado para auditoria.

O que acontece com a carta depende da medição (`PaymentLetterService::plan`):

| Medição | Modo | Carta para a parceira |
|---|---|---|
| Parcial (parcial não tem D5) | `attach_release` | Liberada no encerramento |
| Final sem D5 | `attach_release` | Liberada no encerramento |
| Final que despacha D5 (1º ciclo, inclusive "Criar D5" no encerramento) | `attach_retain` | **Retida**: invisível até a Medição encerrar a D5 |
| Final do 2º ciclo (D5 fiscalizada, arquivada) com carta retida | `release_retained` | Nada a anexar: a carta retida é **liberada agora** |
| Final do 2º ciclo sem carta retida (D5 antiga ou 1º ciclo sem carta) | `attach_release` | Pede a carta ou o motivo, e libera |

A data que a parceira vê é sempre a **liberação** (`released_at`), nunca a do anexo (`attached_at`). As duas ficam gravadas.

## Cartas em lote (pela pilha da Medição)

Botão **Cartas em lote** no Acompanhamento da Medição (`Services\Payment\Letters\Batch`, regra em `PaymentLetterBatch`). O usuário
escolhe se o lote é de **informes finais** ou **parciais**, sobe os arquivos (PDF, JPG ou PNG, até 20 MB cada, até 200 por lote) e associa.

- **Nome do arquivo:** `ORDEM - CENTRO DE TRABALHO - NOTA/OV` (ex.: `200000098587 - ENGELGUA - 4900402693.pdf`; aceita `_` no lugar
  de ` - ` e ignora o que vier depois da Nota/OV, como ` (1)`).
- **Casamento:** a ordem acha, na **pilha do usuário** (medições em aberto com ele nesta atividade, sem RI e sem as finalizadas), a obra
  cujo informe tem a ordem (final: informes do escopo da medição, senão o informe da nota; parcial: a parcial do vínculo). Depois a
  Nota/OV do nome tem de ser a da obra. O centro de trabalho só aparece no resultado.
- **Resultado por arquivo** (resumo ao fim, as que não entraram primeiro): Associada · Associada (substituiu a anterior) · Nome fora
  do padrão · Arquivo não aceito · Lote errado (a medição é do outro tipo) · Ordem fora da sua pilha · Nota/OV não confere ·
  Repetida no lote (dois arquivos para a mesma obra; vale o primeiro).
- **Guardada até o encerramento:** a carta é gravada e assinada (`payment_letters.status = staged`, evento `stage`), mas não aparece para
  a parceira nem para a Engenharia. Carta nova para a mesma medição substitui a anterior (`discarded`).
- **No encerramento** o bloco da carta avisa "Carta associada em lote" (arquivo, quando e quem). Sem outro arquivo e sem "Não há carta",
  é ela que vale: o `plan()` decide como sempre (libera, ou retém pela D5) e a carta ganha o vínculo (informe, D5, empresa) e a
  assinatura do anexo (`from = staged`). Anexar outra ou marcar "Não há carta" descarta a do lote. Tudo vai ao histórico da nota.

## Assinatura e integridade

- Ao anexar, o sistema grava o **SHA-256 do arquivo** (`payment_letters.sha256`) e a **assinatura do registro**
  (`signature` = SHA-256 do JSON `signature_payload`: arquivo, nota, informe/parcial/D5, empresa, quem e quando). O motivo de
  "sem carta" também é assinado.
- **Nome do arquivo:** o nome original com a versão, `carta_v1.pdf`, `carta_v2.pdf`… (`versionedName`): a versão conta as cartas já
  gravadas com o mesmo nome original e pula nome que já exista no disco, então carta idêntica nunca sobrescreve outra. O download
  (parceira, Engenharia e ZIP) entrega esse mesmo nome.
- A carta **não** entra na tabela `files` (senão apareceria nos anexos da nota antes de ser liberada). O arquivo fica em
  `payment_letters/<nota>` no disco de arquivos (prefixo SP/ES do `StorageContextResolver`); a operação física é do `FileStorageService`.
- Antes de cada download o arquivo é recalculado e comparado ao SHA-256 gravado. Divergiu: download bloqueado (D{UF}-596).

## Portal da parceira

Uma tela só (`Partner\PaymentLetters`), aberta pelas abas:

| Aba (menu) | Rota | Permissão |
|---|---|---|
| Informes de conclusão → Carta de pagamento | `partner.payment_letters.final` | `conclusion_reports.payment_letters` |
| Informes parciais → Carta de pagamento | `partner.payment_letters.partial` | `partial_reports.payment_letters` |

- Só aparecem cartas **liberadas, com arquivo, da empresa do usuário** (matriz vê as unidades). Retidas e "sem carta" não aparecem.
- **Aviso no menu:** o item Carta de pagamento de cada aba mostra em vermelho quantas cartas liberadas a empresa ainda não baixou
  (`Partner\Count\PaymentLettersCount`); com o grupo fechado, o cabeçalho ganha o ponto vermelho.
- No **primeiro** download, "Baixar carta" abre a **declaração de recebimento**. O usuário escreve o **nome completo** (nome e sobrenome) e marca o aceite.
- O aceite grava um `payment_letter_receipts`: declaração (texto e versão), nome digitado, **usuário logado**, empresa, IP,
  navegador, SHA-256 do arquivo, momento e assinatura (SHA-256 do conjunto), e marca `payment_letters.first_received_at`.
- **Assina-se uma vez por carta:** depois do recebimento (por qualquer usuário da empresa), "Baixar carta" entrega o arquivo direto
  (`PaymentLetterService::downloadReceived`), conferindo a visibilidade e o SHA-256, sem pedir a declaração de novo.

## Engenharia

Engenharia → Informes → Carta de pagamento → Cartas das parceiras (`Engineers\PaymentLetters`, rota `engineers.payment_letters`,
gate `engineer`): todas as cartas, final e parcial, com filtro de tipo, situação e empreiteira.

| Situação | O que a Engenharia vê | Download |
|---|---|---|
| Retida: aguardando D5 | Que a carta foi anexada (quando e por quem) e a D5 que segura a liberação | Não |
| Aguardando aceite da parceira | Data da liberação | Não |
| Assinada pela parceira | Quem assinou e quando; "Ver termo" mostra cada aceite (nome, usuário, dia, hora, IP, texto, assinatura) | Sim, quantas vezes quiser |
| Sem carta | O motivo registrado pela Medição | — |

**Em massa:** marcar as cartas e "Baixar selecionadas (ZIP)", ou "Baixar assinadas do filtro (ZIP)" no topo. Só entram cartas
assinadas, até 1.000 por ZIP. O ZIP é montado em fila (`Jobs\Files\GeneratePaymentLetterZipJob`, mesmo lote `file_download_batches`
dos arquivos, com `file_ids` = ids das cartas), uma pasta por nota; cada carta é conferida pelo SHA-256 e a que não confere fica de
fora e é citada no aviso. O link chega na Central de Notificações e expira em 24 h (`filesystems.download_batch_ttl_hours`).

## Histórico da nota (rastreio do atraso)

Cada passo entra no histórico da nota (`notetimelines`, `category = payment_letter`, `status = 0`, que não é status de atividade):

- carta anexada (liberada, ou retida com o número da D5) ou encerrada sem carta, com o motivo;
- carta liberada ao encerrar a D5, com a data em que tinha sido anexada;
- recebimento pela parceira, com o nome assinado e o usuário.

Com as datas da D5 (despacho, retorno, fiscalização) já existentes, dá para ver onde a liberação atrasou.

## Erros

D{UF}-590 a 599 (`docs/ERROS.md`).

## Tutoriais

`carta-pagamento` (lista da parceira, com simulação), `modal-carta-recebimento`, `modal-medicao-encerrar` (antigo `modal-medicao-carta`), `cartas-lote` e `modal-cartas-lote` (envio em lote), `engenharia-cartas` (com
simulação) e `modal-carta-termo` (`docs/TOURS.md`).

## Pendente

- Exportação Excel das listas (parceira e Engenharia).
