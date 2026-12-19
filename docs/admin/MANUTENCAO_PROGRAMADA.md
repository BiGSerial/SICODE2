# Avisos e manutenção (manutenção programada e avisos do sistema)

Aviso para todos os usuários com contagem regressiva e a saída do ar (`artisan down`) automática na hora marcada. Cada região (ES, SP)
agenda a sua, no próprio banco. Regra única em `App\Services\Maintenance\MaintenanceService`.

## Quem e onde

Administração → Sistema → **Avisos e manutenção** (`config.system.maintenance`, `Config\System\Maintenance` + `Config\System\Notices`). Só o **superadm**
(rota com `can:superadm` e conferência no componente).

## Agendar

- Início com pelo menos **30 minutos** de antecedência; duração prevista de 15 a 480 minutos (só informa a previsão de volta);
  mensagem de 10 a 500 caracteres.
- Uma manutenção agendada ou em andamento por vez (por região). Cancela-se a agendada enquanto não começou.
- Ao agendar é gerado o **link de entrada** (`secret`): com o sistema fora do ar, quem abre o link entra (cookie do Laravel) para conferir e
  liberar. Aparece só na tela do superadm.

## Janela de aviso (desde o agendamento)

Ao abrir qualquer tela com login, enquanto houver manutenção agendada que ainda não começou, abre a janela **Manutenção programada**
(dia, hora, previsão de volta e a mensagem). Aparece **uma vez de manhã (até 11h59) e uma à tarde (a partir das 12h)**: fechada (Entendi,
X ou Esc), não volta no período (`scheduled_maintenance_notices`: manutenção, usuário, período). Espera outras janelas da tela fecharem
(ex.: aviso de pendências).

## A faixa (todas as telas com login)

`<x-nav.maintenance-banner />` nos layouts `padrao`, `padrao_ext` e `company`; comportamento em `resources/js/ops/maintenance-banner.js`,
estilo em `resources/sass/ops/_maintenance.scss` (cores `--ops-maint-*`).

| Quando | O aviso |
|---|---|
| Mais de 2 h antes | Não aparece. |
| De 2 h até 30 min antes | Faixa no topo com a mensagem, o horário, a previsão de volta e a **contagem regressiva**. Pode ser fechada; volta ao abrir outra tela. |
| Últimos 30 min | Fica **fixa** (sem fechar) e vermelha. |
| Zerou ou o servidor respondeu 503 | Cobre a tela: "O sistema está em manutenção", com a previsão de volta. A página recarrega sozinha quando o sistema for liberado. |

- A contagem corre no navegador a partir dos segundos que o servidor mandou (o relógio do computador não importa).
- A tela consulta `GET /avisos/manutencao` (cache de 30 s no servidor) a cada 1 min com manutenção anunciada e a cada 5 min sem; assim a
  manutenção agendada ou cancelada com a tela aberta aparece ou some.
- Ação do Livewire que bate no sistema já em manutenção (503) cobre a tela em vez de abrir a janela de erro do Livewire.
- Quem entrou pelo link de entrada (página servida com o sistema em manutenção) não é coberto: vê a faixa vermelha "você entrou pelo
  link de entrada" e usa a tela normalmente para conferir e liberar.
- A faixa fica acima dos modais e do formulário de encerramento: quem está no meio de um formulário vê o aviso.

## Saída do ar e volta

- `sicode:maintenance-tick`, a cada minuto (Scheduler: "Manutenção programada"): na hora, marca a manutenção como em andamento e roda
  `artisan down --secret=<link> --render=errors.maintenance --retry=60 --refresh=120`. A página `errors/maintenance.blade.php` mostra a
  mensagem e a previsão de volta e se recarrega a cada 2 min.
- **Atraso de mais de 10 min** (agendador parado): não derruba; a manutenção fica "Não executada", para não pegar ninguém de surpresa.
- **A volta é manual:** o superadm entra pelo link e clica em **Liberar o sistema** (`artisan up`). Se alguém rodar `php artisan up` no
  servidor, o agendador registra a manutenção como liberada "pelo servidor".
- O modo manutenção do Laravel usa o driver `file` (`config/app.php`): vale para um servidor por região. Com mais de um servidor na mesma
  região, trocar para o driver `cache` com store compartilhado.

## Erros

D{UF}-620 a 629 (`docs/ERROS.md`).

## Tutorial

`manutencao-programada` (tela do superadm).


## Avisos do sistema

Recado em janela (ex.: "o endereço atual será descontinuado, acesse o novo"), na seção **Avisos do sistema** da mesma tela.

- Campos: título (5–120), mensagem (10–1.000), link opcional (http/https) com texto do botão (padrão "Abrir o link"), **perfis que
  veem** e período (até 90 dias, fim no futuro). Regras em `App\Services\Maintenance\SystemNoticeService`; erros DSP/DES-624 e 625.
- **Perfis** (`SystemNotice::PROFILES`): Usuários internos (todos que não são parceira), Parceiras (`onlyparner`), Superadm,
  Administradores (`admin`), Gestão (`management`), Engenheiros (`engineer`), Responsáveis (`responsible`), Despachantes
  (`can_dispatch`). Nenhum marcado = todos; com vários, vê quem tiver **qualquer** um. A tela mostra quantas pessoas o aviso alcança.
- Cada pessoa vê a janela **uma vez de manhã e uma à tarde** no período (`system_notice_views`: aviso, usuário, período). Fechada
  (Entendi, X ou Esc), não volta no período. Várias janelas (manutenção e avisos) abrem uma depois da outra.
- O que está no ar pode ser cancelado (some para todos). Tutorial `avisos-sistema` só na tela de cadastro: as janelas são o próprio aviso e não têm tutorial.

### Variáveis no texto

No título, na mensagem, no link e no texto do botão do aviso (e na mensagem da manutenção) dá para escrever `{APP_URL}` (endereço do
servidor) e `{APP_NAME}` (nome da aplicação). São trocadas na hora de mostrar, pelo `config('app.url')`/`config('app.name')` (vindos do
`.env` da região), em `App\Support\Notices\NoticeVars`. **Só essas duas**: nenhuma outra variável do `.env` é lida, para que senha,
chave ou conexão nunca apareçam a usuário. Variável nova entra na lista do `NoticeVars` (só se for funcional e pública).
