<?php

// Dados da oficina usados no site, nas fichas impressas e no WhatsApp.
return [
    'name' => env('OFICINA_NOME', 'Pista 1 Mecânica Automotiva'),
    'phone' => env('OFICINA_TELEFONE', '(11) 94469-6014'),
    'whatsapp' => env('OFICINA_WHATSAPP', '5511944696014'), // só dígitos, com 55 + DDD
    'instagram' => env('OFICINA_INSTAGRAM', '@mecanicapista1'),
    'address' => env('OFICINA_ENDERECO', 'Rua Francisco Peixoto Bizerra, 1405 - Jardim Brasil - CEP 02222-011'),
    // bairro e região, usados nos títulos do site e no Google
    'district' => env('OFICINA_BAIRRO', 'Jardim Brasil'),
    'region' => env('OFICINA_REGIAO', 'Zona Norte de São Paulo'),
    'city' => env('OFICINA_CIDADE', 'São Paulo - SP'),
    'hours' => env('OFICINA_HORARIO', 'Segunda a sexta, 8h às 18h · Fechado sábados, domingos e feriados'),
    // o mesmo horário no formato que o Google lê (dados estruturados do site)
    'opening' => env('OFICINA_ABERTURA', 'Mo-Fr 08:00-18:00'),
    'document' => env('OFICINA_CNPJ', ''),
    'terms' => env('OFICINA_TERMOS', 'Prazo para retirada: 30 dias (após o prazo, reajuste de 10% a cada 30 dias vencidos). Garantia de 90 dias.'),

    /*
     * Endereço escondido do sistema. O site fica em "/" e o sistema em "/{panel_path}".
     * Em produção, troque por algo difícil de adivinhar (ex.: PAINEL_PATH=p1-gestao-7k2).
     */
    'panel_path' => trim(env('PAINEL_PATH', 'sistema'), '/'),

    /*
     * Senha (token) do bot de WhatsApp para criar agendamentos em POST /api/bot/agendamento.
     * Vazio = entrada do bot desligada. Use um texto longo e aleatório.
     */
    'bot_token' => env('BOT_TOKEN', ''),

    /*
     * Backup automático: todo dia de madrugada (agendador do Laravel, cron do cPanel).
     * Guarda as últimas cópias no servidor e envia para o Google Drive da oficina, se conectado.
     * O Google Drive precisa de um "ID do cliente OAuth" criado no Google Cloud (ver deploy/PUBLICAR-HOSTGATOR.md).
     */
    'backup' => [
        'dir' => env('BACKUP_DIR', storage_path('app/backups')),
        'keep' => (int) env('BACKUP_MANTER', 30),
        'hour' => env('BACKUP_HORARIO', '03:00'),
        'google_client_id' => env('GOOGLE_DRIVE_CLIENT_ID', ''),
        'google_client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET', ''),
    ],
];
