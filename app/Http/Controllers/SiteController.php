<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * Site institucional público (não tem nenhum link para o sistema).
 * Textos: só informação concreta e verdadeira (serviços, prazos, valores e regras que o sistema já segue).
 * Nada de slogan, superlativo ou diferencial que a oficina não tenha.
 */
class SiteController extends Controller
{
    public function __invoke(): View
    {
        $shop = config('oficina');
        $wa = 'https://wa.me/'.$shop['whatsapp'].'?text='.rawurlencode('Olá! Vim pelo site e gostaria de agendar um horário na Pista 1.');
        $instagramUrl = 'https://instagram.com/'.ltrim($shop['instagram'], '@');
        $address = trim((string) $shop['address']);
        $mapsUrl = $address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($shop['name'].' '.$address.' '.$shop['city']) : null;

        // Endereço quebrado em partes para o Google ("Rua X, 1405 - Bairro - CEP 00000-000")
        preg_match('/\d{5}-?\d{3}/', $address, $cep);
        $street = trim(explode(' - ', $address)[0] ?? '');

        // Dados estruturados para o Google (JSON_HEX_TAG impede fechar o <script> por engano)
        $jsonLd = json_encode(array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'AutoRepair',
            'name' => $shop['name'],
            'description' => 'Oficina mecânica no '.$shop['district'].', '.$shop['region'].'. Revisão, freios, suspensão, injeção eletrônica, motor, elétrica, embreagem e câmbio.',
            'telephone' => '+'.$shop['whatsapp'],
            'image' => url('/images/pista1-og.jpg'),
            'logo' => url('/images/pista1-logo.png'),
            'url' => url('/'),
            'hasMap' => $mapsUrl,
            'address' => $address ? array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $street,
                'addressLocality' => 'São Paulo',
                'addressRegion' => 'SP',
                'postalCode' => $cep[0] ?? null,
                'addressCountry' => 'BR',
            ]) : null,
            'openingHours' => $shop['opening'] ?? 'Mo-Fr 08:00-18:00',
            'sameAs' => [$instagramUrl],
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);

        return view('site', [
            'shop' => $shop,
            'wa' => $wa,
            'jsonLd' => $jsonLd,
            'instagramUrl' => $instagramUrl,
            'mapsUrl' => $mapsUrl,
            // [título, o que está incluído, foto]
            'services' => [
                ['Revisão completa', 'Checklist de 53 itens: motor, arrefecimento, freios, suspensão, elétrica, pneus, transmissão e escape. Cada item é marcado como OK, Atenção ou Trocar.', 'maos'],
                ['Troca de óleo e filtros', 'Óleo na especificação do motor e troca dos filtros de óleo, ar, combustível e cabine.', 'revisao'],
                ['Freios', 'Pastilhas, discos, lonas, fluido e regulagem do freio de mão.', 'freios'],
                ['Suspensão e direção', 'Amortecedores, bandejas, pivôs, terminais, bieletas e alinhamento.', 'suspensao'],
                ['Injeção eletrônica', 'Leitura de falhas com scanner, limpeza de bicos, velas e bobinas.', 'injecao'],
                ['Motor e arrefecimento', 'Correias, bomba d’água, radiador, vazamentos e superaquecimento.', 'motor'],
                ['Elétrica', 'Bateria, alternador, motor de partida, faróis e lanternas.', 'eletrica'],
                ['Embreagem e câmbio', 'Troca do kit de embreagem e do óleo do câmbio.', 'embreagem'],
            ],
            // os três tipos de agendamento (os mesmos da página /agendar). Sem preço nem duração (decisão do dono: não é público)
            'kinds' => [
                ['Orçamento', 'Para quando você já sabe o serviço e quer o valor. Avaliamos o carro e enviamos o orçamento pelo WhatsApp.'],
                ['Diagnóstico', 'Para luz de injeção acesa, falha, ruído ou outro defeito sem causa conhecida. Leitura com scanner e testes.'],
                ['Serviço', 'Revisão, troca de óleo ou reparo já combinado. O carro fica na oficina durante o serviço.'],
            ],
            'steps' => [
                ['Agendamento', 'Pelo site ou pelo WhatsApp. No site, você escolhe um horário livre na agenda.'],
                ['Vistoria de entrada', 'Registramos quilometragem, nível de combustível e avarias da lataria antes de começar.'],
                ['Orçamento', 'O orçamento chega pelo WhatsApp para você aprovar.'],
                ['Entrega', 'Avisamos pelo WhatsApp quando o carro estiver pronto.'],
            ],
            'faq' => [
                ['Quais as formas de pagamento?', 'Dinheiro, Pix, cartão de débito ou crédito, transferência ou link de pagamento enviado pelo WhatsApp.'],
            ],
        ]);
    }
}
