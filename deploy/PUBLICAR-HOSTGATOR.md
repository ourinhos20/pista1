# Publicar o PISTA1 na HostGator (plano compartilhado)

O site institucional fica em `https://seudominio.com.br/` e o sistema fica num endereço escondido, por exemplo `https://seudominio.com.br/p1-gestao-7k2q/login`. Nenhum link do site aponta para o sistema.

## Antes de começar (uma vez só, no cPanel)

1. **SSL grátis**: em *SSL/TLS Status*, ative o certificado do domínio. O sistema só funciona em HTTPS.
2. **Versão do PHP**: em *MultiPHP Manager* (ou *Selecionar versão do PHP*), escolha **PHP 8.3** (mínimo 8.2) para o domínio. Deixe ativas as extensões `pdo_mysql`, `mbstring`, `intl`, `fileinfo`, `openssl`, `tokenizer`, `xml`, `ctype`, `bcmath`, `zip` e `gd`.
3. **Banco MySQL**: em *Bancos de dados MySQL*:
   - crie um banco (ex.: `usuario_pista1`);
   - crie um usuário com **senha forte**;
   - adicione o usuário ao banco com **todos os privilégios**.
4. **Acesso SSH**: em *Acesso SSH* (ou *Terminal*), confirme que o SSH está liberado. Ele é usado para rodar os comandos de instalação.

## 1. Gerar o pacote (no seu computador)

Na pasta do projeto:

```powershell
powershell -ExecutionPolicy Bypass -File deploy\empacotar.ps1
```

O arquivo `deploy\saida\pista1-AAAAMMDD-HHMM.zip` sai com duas pastas: `pista1` e `public_html`.

## 2. Enviar os arquivos

Pelo *Gerenciador de Arquivos* do cPanel (ou FTP):

1. Envie o zip para `/home/SEU_USUARIO/` e use **Extrair**.
2. A pasta `pista1` deve ficar em `/home/SEU_USUARIO/pista1`, **fora** do `public_html`.
3. Mova o **conteúdo** da pasta `public_html` extraída para dentro do `public_html` do servidor. Faça backup antes, se houver um site antigo lá.

## 3. Configurar o `.env`

1. Em `/home/SEU_USUARIO/pista1`, copie `.env.producao.exemplo` para `.env`.
2. Preencha o `.env`:
   - `APP_URL`: o seu domínio, com https;
   - `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD`: os dados do banco criado no cPanel;
   - `PAINEL_PATH`: um endereço secreto, só com letras, números e hífen (ex.: `p1-gestao-7k2q`). **Anote esse endereço.**
   - `OFICINA_ENDERECO` e os demais dados da oficina.
   - `BOT_TOKEN`: só se for usar o bot do WhatsApp (veja "Bot do WhatsApp" mais abaixo). Pode ficar vazio.
   - `GOOGLE_DRIVE_CLIENT_ID` e `GOOGLE_DRIVE_CLIENT_SECRET`: para o backup ir sozinho para o Google Drive (veja "Backup" mais abaixo). Podem ficar vazios no começo.
3. Confira que `APP_DEBUG=false`. Com `true`, um erro mostraria senhas na tela.

## 4. Instalar (pelo Terminal/SSH)

```bash
cd ~/pista1
php artisan key:generate --force
php artisan migrate --force
php artisan pista1:criar-admin
php artisan config:cache
php artisan route:cache
php artisan view:cache
chmod -R 775 storage bootstrap/cache
chmod 600 .env
```

- Se `php` não for a versão 8.3 no terminal, use `/opt/cpanel/ea-php83/root/usr/bin/php` no lugar de `php`.
- O comando `pista1:criar-admin` cria o **administrador (suporte)**: o único que mexe em usuários, senhas e backup, e que também vê tudo da oficina.
- Entre no sistema com ele e, em **Sistema › Usuários**, crie os sócios (perfil **Sócio**), o balcão e os mecânicos. Depois, em **Financeiro › Sócios**, cadastre cada sócio com a participação (%) e ligue ao usuário dele.
- O sócio vê tudo da oficina (OS, valores, financeiro, excluir), mas **não** entra em Usuários nem em Backup.
- **Não** rode `db:seed` em produção. Os dados de demonstração são bloqueados lá de propósito.

### Esqueceu a senha?

- **Alguém esqueceu:** o administrador entra em **Sistema › Usuários**, clica no nome da pessoa e digita uma senha nova.
- **O administrador esqueceu:** abra o **Terminal** do cPanel e rode (com o e-mail de login dele):

```bash
cd ~/pista1
php artisan pista1:nova-senha socio@email.com
```

O comando pede a senha nova duas vezes, reativa o acesso e derruba as sessões abertas com a senha antiga. Só funciona para quem entra no cPanel, então guarde bem a senha da HostGator.

## 5. Testar

- `https://seudominio.com.br/` abre o site.
- `https://seudominio.com.br/SEU-PAINEL_PATH/login` abre o login do sistema.
- `https://seudominio.com.br/login` e `https://seudominio.com.br/.env` devem dar **erro** (404 ou 403).

## Atualizar uma versão nova

1. Gere um pacote novo (passo 1).
2. Envie e substitua os arquivos em `pista1/` e `public_html/`. **Não apague** o `.env` nem a pasta `pista1/storage`.
3. No terminal:

```bash
cd ~/pista1
php artisan down
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

## Backup

O sistema faz sozinho, **todo dia às 3h**, uma cópia completa do banco (clientes, carros, OS, orçamentos, compras e financeiro). Ele guarda as últimas 30 cópias no servidor e, se o Google Drive estiver conectado, envia cada uma para a pasta **Pista1 Backup** do Drive da oficina, junto com as fotos das OS. Tudo aparece em **Sistema › Backup** (só o administrador), que também tem **Fazer backup agora** e **Baixar**.

### 1. Ligar o horário automático (uma vez, no cPanel)

Em **cPanel › Cron Jobs**, adicione:
- Configuração comum: **Uma vez por minuto** (`* * * * *`);
- Comando: `cd ~/pista1 && php artisan schedule:run > /dev/null 2>&1` (se precisar, use `/opt/cpanel/ea-php83/root/usr/bin/php` no lugar de `php`).

Sem isso, o backup só acontece quando alguém clica em **Fazer backup agora**.

### 2. Conectar o Google Drive (uma vez, uns 15 minutos)

1. Entre em <https://console.cloud.google.com> com a **conta Google da oficina** e crie um projeto (ex.: "Pista1").
2. Em **APIs e serviços › Biblioteca**, procure **Google Drive API** e clique em **Ativar**.
3. Em **Tela de consentimento OAuth** (ou **Google Auth Platform**): tipo **Externo**, nome do app "Pista1 Backup" e o seu e-mail. Depois, em **Público**, clique em **Publicar app** (colocar em produção). Se ficar em "Teste", o Google derruba a conexão a cada 7 dias.
4. Em **Credenciais › Criar credenciais › ID do cliente OAuth**: tipo **Aplicativo da Web**. Em **URIs de redirecionamento autorizados**, cole o **Endereço de retorno** que aparece em **Sistema › Backup** (algo como `https://seudominio.com.br/SEU-PAINEL_PATH/backup/google/retorno`).
5. Copie o **ID do cliente** e a **Chave secreta do cliente** para o `.env` (`GOOGLE_DRIVE_CLIENT_ID` e `GOOGLE_DRIVE_CLIENT_SECRET`) e rode `php artisan config:cache`.
6. No sistema, em **Sistema › Backup**, clique em **Conectar Google Drive**, entre com a conta da oficina e permita. Se o Google mostrar "app não verificado", clique em **Avançado › Acessar** (é o seu próprio sistema).

O sistema só enxerga a pasta que ele mesmo cria no Drive; não lê nem mexe no resto.

### Restaurar

- Baixe a cópia (em **Sistema › Backup** ou no Drive, pasta `Pista1 Backup/banco`). É um `.zip` com o `banco.sql` e um `LEIA-ME.txt`.
- No **phpMyAdmin**, escolha o banco do sistema, aba **Importar**, e envie o `banco.sql`. Isso **substitui** os dados atuais pelos da cópia.
- As fotos ficam no Drive em `Pista1 Backup/fotos` (no nome, "/" vira "__"). Para restaurar, volte cada uma para `~/pista1/storage/app/private` com o caminho original.

### Cuidados

- Se o plano tiver, mantenha também o backup automático da HostGator.
- **Nunca apague** a pasta `~/pista1/storage` numa atualização: lá ficam as fotos, as cópias e a conexão com o Drive.

## Links públicos (para divulgar)

- `https://seudominio.com.br/agendar`: o cliente pede um horário e manda fotos. O pedido já vira uma OS "Agendado" e aparece em **Atendimento › Agendamentos online (bot/site)** e no painel inicial. Vale colocar esse link na bio do Instagram e na mensagem automática do WhatsApp Business.
- `https://seudominio.com.br/orcamento/...`: link individual de cada OS, que o próprio sistema monta ao clicar em **Orçamento no WhatsApp**. Não precisa divulgar.
- As fotos são reduzidas no próprio celular antes do envio (cerca de 300 KB cada), então o limite de upload padrão da HostGator é suficiente.

## Bot do WhatsApp (opcional)

Qualquer plataforma de bot que faça "requisição HTTP" (Botconversa, Typebot, ManyChat, n8n, Z-API...) pode criar o agendamento direto no sistema.

1. No `.env` do servidor, preencha `BOT_TOKEN` com uma senha longa e rode `php artisan config:cache`.
2. No bot, configure a requisição:
   - Método `POST`, endereço `https://seudominio.com.br/api/bot/agendamento`;
   - Cabeçalho `Authorization: Bearer <BOT_TOKEN>`;
   - Corpo JSON com: `nome`, `telefone` (com DDD), `carro`, `ano`, `placa` (opcional), `tipo` (defeito, revisao, preventiva ou outro), `descricao`, `data_hora` (ex.: `10/12/2026 09:00`, opcional) e `agendamento` (`orcamento` ou `servico`; sem ele, revisão/preventiva = serviço e o resto = orçamento).
3. A resposta traz `mensagem` (ex.: "Agendamento registrado para 10/12 às 09:00"), que o bot pode repetir ao cliente.
4. **Agenda:** o horário precisa estar livre na agenda (mesmas regras do site). Se estiver cheio, fechado ou fora da grade, a resposta é **409** com `erro` e `sugestoes` (os próximos horários livres, ex.: `["03/12/2026 08:00", ...]`) para o bot oferecer ao cliente.
5. Para o bot mostrar os horários livres de um dia antes de agendar: `GET https://seudominio.com.br/api/bot/horarios?data=03/12/2026&agendamento=orcamento` (mesmo cabeçalho). Responde `livres` (ex.: `["08:00","08:30"]`) e, se o dia estiver cheio, `sugestoes`.

Com `BOT_TOKEN` vazio, esse endereço fica desligado.

## Segurança já configurada no sistema

- O sistema fica escondido em `PAINEL_PATH`. Não há cadastro público nem "esqueci a senha": só o administrador cria e redefine acessos.
- Login limitado a 5 tentativas por e-mail. A sessão cai se a senha for trocada ou se o usuário for desativado.
- Senhas com no mínimo 8 caracteres, com letras e números.
- O mecânico não recebe CPF, telefone, endereço nem valores (o filtro é feito no servidor).
- Cabeçalhos de segurança em todas as respostas:
  - política de conteúdo (CSP);
  - HSTS;
  - proteção contra o sistema ser aberto dentro de outro site;
  - sistema marcado como "não indexar" no Google.
- Cookies de sessão criptografados e enviados só por HTTPS. O código e o `.env` ficam fora da pasta pública.
