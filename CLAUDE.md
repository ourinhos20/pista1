# PISTA1 — instruções para o Claude

## Idioma e tom
- **Responda sempre em português do Brasil.** Textos da interface, mensagens de commit e comentários no código também em PT-BR.
- O dono não é programador. Explique em linguagem simples, sem jargão, e diga o que muda no dia a dia da oficina.
- Faça commit/push **só quando ele pedir**. Mensagens de commit em PT-BR.

## O que é
Sistema de gestão da oficina **Pista 1 Mecânica Automotiva** (atendimento, OS, fichas A4, financeiro dos sócios, compras de peças) + **site institucional** público. Hospedagem: **HostGator, plano compartilhado** (ainda não publicado).

## Tecnologia e comandos
Laravel 12 (PHP 8.2+) + Inertia + React/TypeScript + Tailwind 4. Banco **SQLite** local, **MySQL** em produção.

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed      # dados de demonstração (usuários em database/seeders/DatabaseSeeder.php)
npm run build && php artisan serve
php artisan test                # testes (rodar sempre antes de entregar)
npx tsc --noEmit                # checagem de tipos do frontend
```
Publicação: `deploy/empacotar.ps1` gera o zip; passo a passo em `deploy/PUBLICAR-HOSTGATOR.md`.

## Onde fica cada coisa
- `routes/web.php`: o site fica em `/`, mais `/agendar` (o cliente agenda e já vira OS), `/orcamento/{token}` (o cliente aprova item por item) e `/api/bot/agendamento` (bot). **Todo o sistema** fica sob o prefixo escondido `PAINEL_PATH` (local: `/sistema`). No frontend, use sempre `route('nome')` e nunca caminhos fixos.
- `app/Support/OsPresenter.php`: **é aqui que se esconde dos mecânicos** o que eles não podem ver.
- `app/Enums/OsStatus.php` e `resources/js/lib/os.ts`: as etapas da OS e quem faz cada uma.
- `resources/js/components/erp.tsx`: componentes visuais (Block, Grid, Field, ReadOnly, Tool, Tabs, Situacao, Placa) e o menu.
- `resources/js/pages/print/*`: fichas A4 impressas. O menu **Fichas** do topo abre as mesmas fichas em branco (`/fichas/{tipo}`); a via do cliente em branco é só do balcão/master. As fichas abrem **na mesma aba** e o botão **Voltar** retorna à tela anterior (não usar nova aba nem `window.close`).
- Menu: **Nova OS não fica no menu** (é o botão + Nova OS na tela Ordens de serviço, ou F2).
- **Tela inicial** (balcão/sócio) = **Ordens de serviço** com os **Agendados para hoje** no topo (`/dashboard` só redireciona; mecânico vai para a Agenda). **Nada de faturamento ou valores na tela inicial** nem nas listas de OS: valores só dentro da OS e no Financeiro.
- **Uma tela (`resources/js/pages`) nunca importa outra tela**: o empacotador deixa a importada de fora e ela dá erro 500. Formulários compartilhados ficam em `resources/js/components` (`client-form`, `vehicle-form`, `supplier-form`). Há teste para isso.
- **Nunca usar `confirm()`/`alert()` do navegador** (alguns navegadores/apps bloqueiam e a ação não acontece). Usar `ask()`/`tell()` de `resources/js/components/ask-dialog.tsx`.
- **Excluir em lote:** listas de OS (e o painel), clientes, fornecedores e lançamentos do financeiro têm caixinhas para o sócio marcar e excluir (`useBulkDelete` em `resources/js/components/os-bulk.tsx`; `<Grid selection>`). Cliente com OS e fornecedor com compra não são excluídos.
- Ações da barra de ferramentas não podem sumir em telas menores (só no celular, quando há outro caminho: barra de baixo ou botão flutuante).
- `config/oficina.php`: dados da oficina (telefone, endereço, termos de garantia) e o `panel_path`.

## Regras de negócio (decididas pelo dono — não mudar sem ele pedir)
- **Perfis:** `admin` (administrador/suporte: tudo, mais **usuários, senhas e backup**; passa em qualquer `role:`), `master` (sócios: tudo da oficina, inclusive financeiro, custos e excluir, **menos** usuários e backup), `balcao` (atendimento) e `mecanico`. `isMaster()` vale para admin e sócio; `isAdmin()` só admin.
- **O mecânico nunca recebe** CPF, telefone, endereço, e-mail nem valores. O cliente aparece só pelo primeiro nome. Essa filtragem acontece **no servidor**, não basta esconder na tela.
- **Todos os mecânicos veem a agenda inteira** da oficina.
- **Fluxo da OS (sem gargalos):**
  1. Agendado: pelo bot, pelo site (`/agendar`) ou pelo balcão. Só dados básicos (nome, telefone, carro/ano, placa opcional, tipo, relato, horário). **O horário segue a agenda** (veja "Agenda de horários" abaixo). **O agendamento já cria a OS**; cliente e carro entram no cadastro sozinhos (`app/Support/OsIntake.php`). Na Nova OS dá para achar o cliente que já veio por nome, CPF, telefone ou placa.
  2. Recebido: o balcão clica em "Cliente chegou", confere a **placa (obrigatória aqui)** e completa o cadastro. O cadastro pode ser editado a qualquer momento. Se a placa já existir, a OS passa para o carro já cadastrado.
  3. Em diagnóstico: o mecânico toca em **Iniciar atendimento** (em "Recebido" a vistoria fica fechada, com o aviso para iniciar; o servidor também recusa) e faz **primeiro a vistoria de entrada** (km, combustível, itens, avarias); só depois consegue "Enviar para o balcão".
  4. Aguardando orçamento: o balcão lança os valores (margem manual, por enquanto) e clica em **Salvar orçamento** (grava valores e desconto e anota no histórico; dá para enviar ou imprimir depois). Depois, **Enviar orçamento ao cliente**: pelo WhatsApp (link para aprovar item por item) ou **Imprimir** a via do cliente (cliente na sala de espera). As duas opções passam a OS para "Aguardando aprovação". **Não existe conferência de preços pelo sócio** (foi tirada a pedido do dono: o sócio confere junto com o balcão na hora).
  5. Aguardando aprovação: o cliente aprova **item por item** no link. Não aprovou nada → volta para o balcão (se cobrar diagnóstico, o balcão inclui o item "Taxa de diagnóstico"). Aprovou → a OS mostra **"Orçamento aprovado"** e vai para **Aguardando pagamento**.
  6. Aguardando pagamento: **o mecânico não mexe no carro sem sinal ou pagamento.** O balcão lança o pagamento (na hora, Pix, cartão, transferência ou **link de pagamento da InfinitePay**: o balcão gera o link no site da InfinitePay, cola na OS e manda pelo WhatsApp; o link também aparece como "Pagar agora" na página do orçamento). Lançou o sinal/pagamento → a OS vai sozinha para execução. Sem pagamento, o balcão não libera; o sócio pode ("Liberar sem pagamento", fica no histórico).
  6b. Aguardando peças (opcional): ao lançar a compra ligada à OS, ela volta sozinha para execução.
  7. Em execução: item novo vira **complementar**; o cliente aprova pelo link sem parar o que já foi aprovado.
  8. Pronto. 9. Entregue (balcão).
  - Cada OS guarda desde quando está na etapa (`status_changed_at`); o painel acusa o que está parado há muito tempo.
  - **O tipo de serviço define a ficha do mecânico:** revisão/preventiva → só o checklist; defeito/outro → só relato e diagnóstico (sem tipo, as duas). O Imprimir da OS segue a mesma regra (`workFor` em `resources/js/lib/os.ts`).
  - O master faz e altera tudo.
  - **O balcão não pula etapas pelo "Alterar etapa"**: antes da aprovação do cliente não vai para pagamento/peças/execução/pronto, e sem sinal não libera o mecânico (o sócio pode). "Iniciar atendimento" é do mecânico (ou sócio); para o balcão, a OS em "Recebido" mostra "Na fila do mecânico".
  - **Entregar com valor em aberto** pede confirmação mostrando quanto falta e anota no histórico ("Entregue com R$ X a receber").
  - O mecânico pode **tirar a peça que pediu por engano** enquanto a OS está em recebido/diagnóstico e o item não tem valor; depois disso, só o balcão.
  - Item marcado **"Trocar" no checklist** aparece como sugestão com **Incluir** na aba Peças e serviços até virar item do orçamento.
- **Agenda de horários** (`app/Support/Agenda.php`, tela `agenda/index`, menu Atendimento › Agenda de horários e "Agenda" no rodapé do celular do balcão):
  - Cada agendamento é **orçamento** (rápido, horário de 30 min; cabem vários no dia) ou **serviço** (o carro fica; ocupa uma das vagas de serviço do dia). Revisão/preventiva sugerem serviço; o resto, orçamento (`booking_kind` na OS).
  - **Nova OS do balcão: uma pergunta só, "O que o cliente precisa?"** (Orçamento, Diagnóstico, Revisão, Preventiva), que preenche o tipo de agendamento e o tipo de serviço (`NEEDS` em `os/create.tsx`). **Conserto não é opção de entrada** (decisão do dono: sem diagnóstico não tem orçamento, sem orçamento não tem serviço); ele nasce do orçamento/diagnóstico aprovado. Dentro da OS o tipo de serviço continua editável (inclui "Outro").
  - **Volta do carro** (`return_at`): o cliente aprovou e levou o carro → na OS em aguardando pagamento, peças ou execução, o balcão toca em **Agendar a volta** (só vagas de serviço; encaixe com confirmação; dá para remarcar e desmarcar; fica no histórico). A volta ocupa uma vaga de serviço no dia, aparece na agenda e nos "Agendados para hoje" com a etiqueta **volta**, e o cartão do mecânico avisa quando o carro volta.
  - **Feriados fechados** (`Agenda::holiday`: nacionais, 25/01 e 09/07 de SP, Carnaval, Sexta-feira Santa e Corpus Christi, calculados pela Páscoa). Para abrir num feriado, o balcão toca em **"Abrir neste feriado"** na agenda (grava um dia com `scope` "aberto"). O site mostra "Segunda a sexta, 8h às 18h · Fechado sábados, domingos e feriados" (`OFICINA_HORARIO`; `OFICINA_ABERTURA` vai para o Google).
  - Regras decididas pelo dono (padrão, o sócio muda em "Regras da agenda"): **segunda a sexta** (sábado e domingo fechados), almoço 12h–13h, **orçamentos das 8h às 17h** (o último começa 16h30), 1 por vez; **3 serviços por dia**, chegada das 8h às 10h; pelo site, a partir de amanhã e até 30 dias.
  - Calendário do mês com as vagas usadas de cada dia (S = serviços, O = orçamentos) e a lista de horários do dia. Balcão e sócio **fecham o dia** (todo ou só para serviços) e reabrem; o mecânico só vê (sem dados do cliente).
  - **Três tipos no agendamento:** orçamento (horário de 30 min), **diagnóstico** (cobrado; scanner e testes **em até 1 hora**, com **horários próprios de 1 hora** das 8h às 17h, 1 por vez, sem tirar vaga de serviço nem de orçamento — tudo ajustável nas Regras; valor nas Regras da agenda, decidido pelo dono **R$ 180,00 fixo**, com opção "por hora"; a OS já nasce com o item "Taxa de diagnóstico", venha do balcão, do site ou do bot — `OsIntake`) e serviço. Site sem fotos e sem "tipo de serviço" (diagnóstico vira "defeito"; nos outros o balcão define).
  - **Proteção contra trote (site):** celular com DDD obrigatório; **1 horário em aberto por celular**; até 3 agendamentos por aparelho/internet por dia; no fim o cliente toca em **"Confirmar pelo WhatsApp"** (mensagem pronta para o número da oficina com o nº da OS). A OS do site nasce **"a confirmar"** (`confirmed_at` nulo, etiqueta nas listas e na agenda) até o balcão tocar em **Confirmado**. Balcão e bot já nascem confirmados. CPF não foi usado (não impede trote).
  - **Site e bot só aceitam horário livre** (o servidor confere na hora de gravar, com trava contra dois pegarem a mesma vaga). O **balcão pode encaixar** horário cheio ou fora da grade, com confirmação, e fica anotado no histórico. Na OS agendada há **Remarcar**.
- **Bot do WhatsApp:** `POST /api/bot/agendamento` com `Authorization: Bearer <BOT_TOKEN>`. Com `BOT_TOKEN` vazio, a rota fica desligada. Detalhes em `deploy/PUBLICAR-HOSTGATOR.md`.
- **Só o balcão ou o master lançam valores.** O mecânico pode pedir peça, mas sem preço.
- **Revisão:** o checklist é preenchido no celular e grava sozinho a cada toque. Critério (impresso na ficha e na tela): OK = bom; Atenção = funciona mas perto do limite, avisar e trocar na próxima; Trocar = entra no orçamento; em branco = não verificado/não se aplica. Botão "Resto OK" por grupo. Itens em `resources/js/lib/revisao.ts` (não renomear chaves já usadas: perde o que foi marcado nas OS antigas).
- **Financeiro:**
  - só master;
  - regime de caixa;
  - sócios (Financeiro › Sócios: investimento e pró-labore), três tipos de movimento:
    - **Investimento na oficina** (aporte, no código `aporte`): soma no total investido do sócio;
    - **Retirada**: abate do total investido (serve para ir devolvendo a quem investiu mais);
    - **Pró-labore** (`prolabore`): pagamento mensal do sócio. Vira **despesa paga** (categoria "Pró-labore dos sócios") nos lançamentos, sai do caixa e do resultado do mês, e **não mexe no total investido**. Excluir na tela de sócios exclui a despesa junto. Quadro "Pró-labore" mostra o mês e o ano de cada sócio.
    - Toda movimentação tem **lápis para alterar** (valor, data, sócio, descrição; o pró-labore corrige a despesa junto) e lixeira. A que veio de um lançamento (conta paga do bolso do sócio) se altera no próprio lançamento. Os lançamentos também têm o lápis.
  - a tela mostra **quanto cada um investiu** (investido − retiradas = Total). **Sem "parte ideal" nem "precisa aportar"** (não há valor combinado de entrada; decisão do dono). A participação (%) só divide o resultado do mês;
  - pagamentos da OS e compras de peças viram lançamentos automaticamente.
  - entrada pode ser **vinculada a uma OS** (puxa cliente e o valor que falta); o pagamento aparece na própria OS. Despesa nunca é ligada a OS;
  - **na OS, o pagamento é a etapa depois da aprovação** (aguardando pagamento, peças, execução, pronto ou entregue): sinal ou valor completo, Pix, cartão, transferência, link de pagamento. Antes disso o balcão não lança (o sócio pode). O "+ Lançar pagamento" fica discreto e pede confirmação antes de registrar;
  - o painel lista **carros prontos/entregues sem pagamento lançado** (`Finance::ordersToReceive`);
  - despesa paga do bolso do sócio vira **aporte** dele, e receita que ficou com o sócio vira **retirada** (ligadas ao lançamento: excluir/estornar desfaz);
  - "Baixar" pede a data e a forma de pagamento.
- **Sem catálogo de peças e sem controle de estoque** (foram removidos a pedido). Na compra e na OS, a peça é só uma descrição digitada.
- **Veículo:** marca e modelo vêm do **catálogo FIPE** (`database/data/veiculos-fipe.json`, carregado pela migração; componente `resources/js/components/vehicle-picker.tsx`). O modelo já traz versão e motor; dá para digitar livre se não estiver no catálogo. Também há **cor** e **chassi** (o mecânico anota o chassi na vistoria; o balcão também pode, pelo documento). Para atualizar o catálogo: `php artisan pista1:catalogo-fipe` (precisa de internet; `--so-importar` só recarrega o arquivo).
- **Fornecedores** ficam em Cadastros e em Compras. A ficha do fornecedor mostra o histórico de compras por mês.
- **Backup (Sistema › Backup, só admin):** todo dia às 3h (`pista1:backup`, agendado em `routes/console.php`; na HostGator precisa do cron `schedule:run`) gera um zip do banco (`app/Support/Backup.php`: SQLite por `VACUUM INTO`, MySQL exportado em PHP) e guarda as últimas 30 em `storage/app/backups`. Se o Google Drive estiver conectado (`app/Support/GoogleDrive.php`, permissão `drive.file`, chaves `GOOGLE_DRIVE_CLIENT_ID/SECRET` no `.env`), envia o zip e as fotos novas para a pasta "Pista1 Backup". A tela também tem "Fazer backup agora" e "Baixar".
- **Compras:** a OS é escolhida numa lista (puxa as peças pedidas). Por padrão **não** lança as peças de novo na OS (já estão no orçamento); só o custo entra na margem. A mesma NF do mesmo fornecedor não entra duas vezes. A tela mostra os carros "aguardando peças" com botão Comprar.

## Visual (importante)
- Estilo **ERP**, como Consinco/Bluesoft: barra de menus, barra de ferramentas com teclas F, grades densas, barra de status. **Sem códigos de tela** (ATD030 etc.) à vista: o dono quer simples e prático.
- O dono **não quer** "dashboard genérico com cara de IA": nada de cartões grandes, saudações ou gradientes.
- **Nada de texto óbvio** na tela (pedido repetido do dono): botões só com o nome, sem legendinha do tipo "horário rápido", "o carro fica", "cobrado" ou preço; sem frase explicando o que o botão faz.
- Cores: preto `#0f1012`, branco e cinza, vermelho `#d42a2a` só para ações e alertas. Fonte Inter.
- **Modo claro é o padrão** (`resources/js/hooks/use-appearance.tsx`, chave `pista1-aparencia`). Escuro só se a pessoa escolher em Minha conta › Aparência.
- No celular do mecânico: botões grandes, ação principal no rodapé (menos os botões de concluir, que ficam no fim da aba).
- Navegação: computador = barra de menus no topo; **tablet** (768–1023 px) = botão **Menu** no topo que abre a lista completa; **celular** = barra no rodapé (Ordens, Agenda, Clientes, Mais).
- **Sequência** na OS (recebido/diagnóstico, para todos os perfis): 1 Vistoria → 2 Diagnóstico/Checklist ("Concluir" grava `work_done_at`) → 3 Peças → 4 Fotos (opcional). Abas seguintes ficam apagadas e bloqueadas; o envio ao balcão exige vistoria e etapa 2 concluídas.
  - Quando a etapa muda (Cliente chegou, Iniciar atendimento, vistoria/diagnóstico concluídos), a tela da OS **abre sozinha a aba da etapa nova** (antes ficava parada numa aba bloqueada).
  - Quem está esperando outra pessoa (mecânico esperando o balcão; balcão esperando o mecânico ou o cliente aprovar) vê a OS **se atualizar sozinha a cada 20 s** (`usePoll` em `os/show.tsx`).
  - No celular, as peças e serviços do orçamento aparecem em **cartões** com Qtd e Valor unitário grandes (a tabela fica só no computador), e o "Incluir" também tem o valor.
  - **Campos de valor** começam vazios ("0,00" apagadinho) e **selecionam tudo ao tocar** (`selectOnFocus` em `os/show.tsx`): digitar substitui em vez de emendar.
  - **Concluir vistoria / checklist / diagnóstico fica só no fim da aba** (decisão do dono: a pessoa tem que descer e ver tudo antes de concluir). Na própria aba não há botão em cima (barra de ferramentas) nem fixo no rodapé do celular; fora dela, o botão de cima só leva até a aba ("Fazer vistoria de entrada", "Fazer checklist").
  - **Nova OS:** sair com dados digitados (barra de baixo, menu, tecla F) pede confirmação antes de perder o que foi preenchido.
  - **Datas no navegador:** "hoje" é sempre `todayIso()` de `resources/js/lib/finance.ts` (horário daqui). Nunca `new Date().toISOString()`: é o horário de Londres e, depois das 21h, vira o dia seguinte (conta de hoje aparecia como vencida).
  - **Parcelado** (lançamentos e compras): ao escolher 2x ou mais, o 1º vencimento vem para o mês seguinte e aparece o resumo da 1ª e da última parcela (`addMonths` em `lib/finance.ts`).
- **Avarias da lataria:** desenho técnico só em linhas (`public/images/vistoria-carro.webp`, 5 vistas recortadas da imagem que o dono mandou: os dois lados em cima; traseira, vista de cima e frente embaixo) em `resources/js/components/car-diagram.tsx`. Cada marca guarda a versão do desenho (`v: 3`); marcas antigas continuam no desenho em que foram feitas (sem `v` = só de cima; `v: 2` = 5 vistas desenhadas), para não mudarem de lugar. No celular o desenho fica maior e arrasta para o lado.
- **As fichas A4 precisam caber em uma folha.** Confira a altura do conteúdo de `.print-sheet`: deve ser ≤ ~1047 px com largura de 794 px.

## Site institucional (textos e fotos)
- **Diretriz do dono:** linguagem direta e concreta, sem clichê publicitário ("seu carro em boas mãos", "excelência", "qualidade e compromisso" etc.), sem superlativos e sem inventar diferenciais, equipamentos ou especialidades. Cada seção com uma finalidade; parágrafos curtos.
- Os textos ficam em `app/Http/Controllers/SiteController.php` (serviços, tipos de agendamento, passos, dúvidas) e `resources/views/site.blade.php`. **Sem preço nem duração** no site e na página de agendar (decisão do dono: "ninguém põe isso em site de oficina"; o valor do diagnóstico é informado pelo balcão). Horários livres vêm das Regras da agenda (`Agenda::rules()`).
- **Fotos provisórias** (Unsplash, licença gratuita) em `public/images/site/*.webp`, origem em `CREDITOS.txt`. Trocar pelas fotos reais da oficina com o mesmo nome. Imagem de compartilhamento: `public/images/pista1-og.jpg` (o `pista1-banner.jpg` tem o telefone antigo, não usar).

## Segurança (já configurada — manter)
- Não recriar cadastro público, "esqueci a senha" nem "excluir minha conta". Quem cria e redefine acessos é o administrador (suporte), na tela Usuários.
- **Nunca mandar `config('oficina')` inteiro para uma tela Inertia** (tem o token do bot e a chave do Google Drive): usar `OsPresenter::shop()`. As telas Blade públicas só imprimem campos soltos.
- O histórico da OS que vai para o mecânico passa por `OsPresenter::noteFor` (tira os "R$" e o nome de quem aprovou). Evento novo com valor deve ter o valor no formato `R$ 1.234,56`.
- **Em produção há CSP com nonce:** todo `<script>` inline em Blade precisa de `nonce="{{ Vite::cspNonce() }}"`.
- Fotos ficam em `storage/app/private`, reduzidas e sem EXIF/GPS, e só saem por rota autenticada ou pelo link secreto do orçamento.
- Os dados de demonstração são bloqueados em produção. O primeiro acesso é o administrador, criado com `php artisan pista1:criar-admin` (ele cria os sócios em Usuários). Senha esquecida: o administrador redefine em Usuários; se o administrador não entra, `php artisan pista1:nova-senha email` no terminal do cPanel (não há "esqueci a senha" por e-mail, decisão do dono).
- Nunca fazer commit de `.env`, `database.sqlite` ou `deploy/saida`.

## Pendências
- Publicar na HostGator: faltam o domínio, o endereço da oficina e o SSH liberado no cPanel.
- Na publicação: criar o cron do backup e conectar o Google Drive da oficina (passo a passo em `deploy/PUBLICAR-HOSTGATOR.md` › Backup). O envio ao Drive só foi testado com respostas simuladas do Google.
- Ainda não foi testado em MySQL de verdade; o primeiro `migrate` em produção vai confirmar.
