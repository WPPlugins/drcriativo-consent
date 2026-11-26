<?php
/**
 * Plugin Name:       Dr. Criativo Consent
 * Plugin URI:        https://opt.drcriativo.com.br/
 * Description:       Banner de consentimento de cookies com bloqueio real de tags, Consent Mode v2 e registro da prova. Cores, textos e lista de cookies vêm do painel — aqui só entra o identificador do site.
 * Version:           1.9.4
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Dr. Criativo
 * Author URI:        https://drcriativo.com.br/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:        https://opt.drcriativo.com.br/
 * Text Domain:       drcriativo-consent
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTE PLUGIN É TÃO PEQUENO
 *
 * Ele não tem o banner dentro. Não tem as cores, os textos, a lista de
 * cookies, nem o registro do consentimento. Tudo isso mora na plataforma e
 * chega pela tag que este arquivo imprime.
 *
 * Isso é de propósito, e é o que faz uma correção na biblioteca chegar em
 * todos os sites de uma vez, sem ninguém atualizar plugin nenhum. Só a casca
 * mora aqui — e casca não precisa de atualização frequente.
 *
 * ---------------------------------------------------------------------------
 * SOBRE CÓPIA
 *
 * Este código é GPL e pode ser redistribuído. Não há nada aqui que valha a
 * pena copiar: sem uma conta na plataforma, o plugin imprime uma tag que não
 * responde. E um site que aponte para o identificador de outro carrega o
 * banner mas tem todo consentimento recusado por origem não autorizada — ou
 * seja, fica com o bloqueio e sem a prova, que é justamente o que se compra.
 *
 * Proteção que mora no arquivo do cliente é proteção que o cliente apaga.
 * A nossa mora no servidor.
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('DRCC_VERSAO',     '1.9.4');
define('DRCC_PLATAFORMA', 'https://opt.drcriativo.com.br');
define('DRCC_ARQUIVO',    __FILE__);

/**
 * Tags de medição conhecidas: prefixo do handle => [nome, categoria].
 *
 * Vem da vida real: descobrir "qual é o identificador da tag do Site Kit"
 * exigia abrir o código-fonte da página e caçar um id. Quem instala o plugin
 * não vai fazer isso. Então o plugin olha o que o próprio site carrega e
 * oferece, com um clique, o que reconhece daqui.
 *
 * Só entram tags que gravam cookie ou mandam dado para fora. Produtos Google
 * entram como 'analytics'/'ads' mesmo respeitando o Consent Mode: quem prefere
 * bloqueio total pode ligar; quem prefere o modo do Google, é só não marcar.
 */
const DRCC_TAGS_CONHECIDAS = [
    'google_gtagjs'      => ['Google (Site Kit / gtag)',      'analytics'],
    'gtm4wp'             => ['Google Tag Manager (GTM4WP)',   'analytics'],
    'google-tag-manager' => ['Google Tag Manager',            'analytics'],
    'pys'                => ['PixelYourSite (Meta, TikTok…)', 'ads'],
    'facebook-pixel'     => ['Pixel da Meta',                 'ads'],
    'meta-pixel'         => ['Pixel da Meta',                 'ads'],
    'facebook-signal'    => ['Facebook for WooCommerce',      'ads'],
    'tutor-pro-fb'       => ['Login com Facebook (Tutor LMS)', 'functional'],
    'hotjar'             => ['Hotjar',                        'analytics'],
    'clarity'            => ['Microsoft Clarity',             'analytics'],
    'tiktok'             => ['TikTok Pixel',                  'ads'],
    'pinterest'          => ['Pinterest Tag',                 'ads'],
    'linkedin'           => ['LinkedIn Insight',              'ads'],
    'rdstation'          => ['RD Station',                    'analytics'],
    'hubspot'            => ['HubSpot',                       'analytics'],
    'smartlook'          => ['Smartlook',                     'analytics'],
    'trustindex'         => ['Trustindex (avaliações)',       'functional'],
    'jivochat'           => ['JivoChat',                      'functional'],
    'tawk'               => ['Tawk.to',                       'functional'],
];

/** Bloqueados desde a instalação, até alguém revisar a lista (ver handlesBloqueados). */
const DRCC_AUTO_BLOQUEIO = ['pys', 'facebook-pixel', 'meta-pixel', 'facebook-signal', 'tutor-pro-fb', 'hotjar',
                            'clarity', 'tiktok', 'pinterest', 'linkedin', 'smartlook'];

/**
 * A parte que roda para o visitante.
 */
final class DRCC_Tag
{
    public static function init(): void
    {
        /*
         * A tag é um script enfileirado — wp_enqueue_script, como o repositório
         * pede — e a impressão continua na prioridade -9999.
         *
         * É a prioridade que garante a ordem, não o fato de o plugin estar em
         * mu-plugins. O wp_head executa por prioridade: quem tem o número menor
         * imprime primeiro, independentemente de qual plugin carregou antes.
         * Registrando no init e imprimindo aqui, a nossa tag sai antes do
         * GTM4WP, do Site Kit e de qualquer script enfileirado na prioridade 1.
         *
         * O que este número NÃO alcança: <script> escrito à mão no header.php
         * do tema, acima da chamada de wp_head(). Para isso existe o
         * DRCC_Colados, que reescreve a página pronta, e a verificação na tela
         * de configuração — detectar e avisar é mais honesto que prometer uma
         * garantia que não se tem.
         */
        add_action('init', [self::class, 'enfileirar'], 0);
        add_action('wp_head', [self::class, 'imprimir'], -9999);
        add_filter('script_loader_tag', [self::class, 'atributos'], 9999, 3);

        add_filter('script_loader_tag', [self::class, 'bloquearTag'], 9999, 2);

        // O LiteSpeed não pode adiar nem combinar o nosso script: adiá-lo
        // quebraria justamente a ordem que faz o bloqueio existir.
        add_action('wp_print_footer_scripts', [self::class, 'anotarTagsConhecidas'], 999);
        add_filter('litespeed_optm_js_defer_exc', [self::class, 'excluirDoCache']);
        add_filter('litespeed_optm_js_comb_exc',  [self::class, 'excluirDoCache']);
    }

    /** O identificador cadastrado no painel. */
    public static function slug(): string
    {
        return trim((string) get_option('drcc_slug', ''));
    }

    /**
     * Guarda quais tags conhecidas este site carrega, para a tela de
     * configuração poder oferecê-las com um clique.
     *
     * Roda no rodapé da página, quando o WordPress já sabe tudo que foi
     * carregado. Grava no máximo uma vez por dia, e só quando a lista muda —
     * página de visitante não é lugar de escrever no banco à toa.
     */
    public static function anotarTagsConhecidas(): void
    {
        $ultimo = (int) get_option('drcc_tags_em', 0);
        if ($ultimo > time() - DAY_IN_SECONDS || !function_exists('wp_scripts')) {
            return;
        }

        $vistas = [];
        foreach (wp_scripts()->done as $handle) {
            foreach (DRCC_TAGS_CONHECIDAS as $prefixo => $info) {
                if (strpos((string) $handle, $prefixo) === 0) {
                    $vistas[$prefixo] = true;
                }
            }
        }
        $vistas = array_keys($vistas);
        sort($vistas);

        update_option('drcc_tags_em', time(), false);
        if ($vistas !== (array) get_option('drcc_tags_vistas', [])) {
            update_option('drcc_tags_vistas', $vistas, false);
        }
    }

    /**
     * Enfileira a tag. Quem imprime é o WordPress — nós só dizemos onde e como.
     *
     * Roda no init (prioridade 0) para que o handle já exista quando o wp_head
     * começar; a impressão antecipada acontece em imprimir().
     */
    public static function enfileirar(): void
    {
        if (!self::ativo()) {
            return;
        }

        wp_register_script(
            'drcc-consent',
            DRCC_PLATAFORMA . '/c/' . rawurlencode(self::slug() !== '' ? self::slug() : 'avulso') . '.js',
            [],
            null,
            false
        );
        wp_enqueue_script('drcc-consent');
    }

    /** Imprime só a nossa tag, na posição em que ela precisa estar. */
    public static function imprimir(): void
    {
        if (!self::ativo() || !wp_script_is('drcc-consent', 'registered')) {
            return;
        }

        /*
         * NÃO usar wp_print_scripts(): ele dispara a ação global 'wp_print_scripts'
         * antes de imprimir. Como este hook roda em wp_head -9999 — antes do
         * wp_enqueue_scripts — a ação dispara cedo demais. Quem escuta nela para
         * localizar dados (o WooCommerce localiza woocommerce_params e
         * wc_checkout_params ali) faz a localização com a fila ainda vazia, e
         * como did_action() já fica 1, nunca repete: o checkout quebra com
         * "woocommerce_params is not defined" e o cupom não abre.
         * do_items() imprime só o nosso handle, sem disparar a ação.
         */
        wp_scripts()->do_items(['drcc-consent']);
    }

    /**
     * data-no-optimize e data-no-defer não são otimismo: LiteSpeed, WP Rocket,
     * Autoptimize e Perfmatters trocam o type de toda tag <script> e executam
     * depois do carregamento — ou seja, depois do GTM. Sem estes atributos a
     * biblioteca vira enfeite, e quebra em silêncio.
     */
    public static function atributos(string $tag, string $handle): string
    {
        if ($handle !== 'drcc-consent') {
            return $tag;
        }

        return str_replace('<script ', '<script data-no-optimize="1" data-no-defer="1" ', $tag);
    }

    /**
     * Reescreve a tag de um script de rastreamento para o formato bloqueado.
     *
     * O Consent Mode v2 é padrão do Google, e só os produtos Google obedecem.
     * O Pixel da Meta não — é padrão de outra empresa. Verificado em produção:
     * com consentimento negado, o PixelYourSite ainda disparava
     * connect.facebook.net e gravava o cookie _fbp.
     *
     * O navegador não executa type="text/plain"; quando a categoria é aceita,
     * o bloqueador recria a tag e executa na ordem original.
     */
    public static function bloquearTag(string $tag, string $handle): string
    {
        if (!self::ativo()) {
            return $tag;
        }

        $categoria = null;
        foreach (self::handlesBloqueados() as $prefixo => $cat) {
            if ($prefixo !== '' && strpos($handle, $prefixo) === 0) {
                $categoria = $cat;
                break;
            }
        }
        if ($categoria === null) {
            return $tag;
        }

        // Tira o type existente (inclusive litespeed/javascript, se o
        // LiteSpeed já tiver passado por aqui) e põe o nosso.
        $tag = preg_replace('/\stype=(["\'])[^"\']*\1/i', '', $tag) ?? $tag;

        return str_replace(
            '<script ',
            '<script type="text/plain" data-zc-category="' . esc_attr($categoria) . '" '
                . 'data-no-optimize="1" data-no-defer="1" ',
            $tag
        );
    }

    /**
     * handle (prefixo) => categoria.
     *
     * A chave é o PREFIXO do handle; descubra pelo id da tag no código-fonte
     * da página (id="pys-js" → handle 'pys').
     */
    public static function handlesBloqueados(): array
    {
        $salvos = get_option('drcc_handles', '');
        $mapa   = [];

        foreach (preg_split('/[\r\n]+/', (string) $salvos) ?: [] as $linha) {
            $linha = trim($linha);
            if ($linha === '' || strpos($linha, '=') === false) {
                continue;
            }
            [$h, $cat] = array_map('trim', explode('=', $linha, 2));
            if ($h !== '' && in_array($cat, ['functional', 'analytics', 'ads'], true)) {
                $mapa[$h] = $cat;
            }
        }

        /*
         * Enquanto ninguém mexeu na lista, os rastreadores que ignoram o
         * Consent Mode já saem bloqueados. Na migração de dezenas de sites,
         * depender de alguém marcar a caixa em cada um é garantir que algum
         * fica para trás — e esse fica rastreando sem permissão.
         * Google e chats ficam de fora: o Google obedece ao Consent Mode, e
         * chat bloqueado some da tela sem ninguém entender por quê.
         */
        if (trim((string) $salvos) === '' && !get_option('drcc_handles_revisado')) {
            foreach (DRCC_AUTO_BLOQUEIO as $prefixo) {
                if (!isset($mapa[$prefixo]) && isset(DRCC_TAGS_CONHECIDAS[$prefixo])) {
                    $mapa[$prefixo] = DRCC_TAGS_CONHECIDAS[$prefixo][1];
                }
            }
        }

        return $mapa;
    }

    public static function excluirDoCache(array $lista): array
    {
        $lista[] = 'opt.drcriativo.com.br';
        $lista[] = 'zc-consent';
        return $lista;
    }

    /** Deve imprimir a tag nesta requisição? */
    public static function ativo(): bool
    {
        /*
         * Sem identificador a tag continua saindo, apontando para o avulso:
         * quem acabou de instalar vê o aviso funcionando na hora, sem criar
         * conta. Quem quiser o painel e a prova de consentimento se cadastra
         * depois — pedir cadastro antes de entregar valor é o que fazia a
         * pessoa desinstalar sem nunca ter visto o banner.
         */
        if (is_admin()) {
            return false;
        }

        /*
         * Modo conferência: o banner só aparece com ?drcc_preview=1 na URL.
         * Permite validar em produção sem exibir para os visitantes enquanto
         * as cores e a lista de cookies ainda estão sendo ajustadas.
         */
        if (get_option('drcc_preview') === '1') {
            return isset($_GET['drcc_preview']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- leitura de flag, sem alterar estado
        }

        return true;
    }
}

/**
 * Buffer de resposta: abre, guarda o nível e FECHA explicitamente.
 *
 * O revisor do WordPress.org apontou ob_start() sem fechamento — e com razão:
 * buffer órfão, num ambiente compartilhado, desalinha a pilha de quem veio
 * depois. A sugestão dele (o filtro wp_template_enhancement_output_buffer,
 * do WordPress 6.9) não serve aqui: o próprio manual avisa que ele só alcança
 * o HTML de um template incluído e que o site pode optar por streaming — ou
 * seja, o bloqueio de rastreador viraria "quando der". Para consentimento,
 * "quando der" é o mesmo que não ter.
 *
 * Então o buffer continua nosso, mas com dono: todo ob_start() passa por
 * aqui, e todo buffer aberto é fechado no shutdown, explicitamente.
 */
final class DRCC_Buffer
{
    /** @var int[] níveis abertos por nós, do mais fundo para o mais raso */
    private static array $niveis = [];

    public static function abrir(callable $tratamento): void
    {
        if (!ob_start($tratamento)) {
            return;
        }

        self::$niveis[] = ob_get_level();
        add_action('shutdown', [self::class, 'fechar'], 0);
    }

    public static function fechar(): void
    {
        if (self::$niveis === []) {
            return;
        }

        // Fecha todos os nossos (e o que outros tenham aberto por cima deles):
        // no shutdown, o PHP faria isso de qualquer jeito, na mesma ordem.
        $minimo       = min(self::$niveis);
        self::$niveis = [];

        while (ob_get_level() >= $minimo) {
            if (!ob_end_flush()) {
                break;
            }
        }
    }
}

/**
 * Vídeos e mapas incorporados só carregam com consentimento.
 *
 * ---------------------------------------------------------------------------
 * O PROBLEMA
 *
 * Vídeo do YouTube e mapa do Google incorporados na página gravam cookies do
 * Google no navegador assim que a página abre — antes de o visitante decidir
 * qualquer coisa, e mesmo depois de ele recusar. Não são "necessários": a
 * página funciona sem eles, e o Google usa esses cookies para os próprios
 * fins (ANPD, Guia de Cookies, 2022).
 *
 * O QUE ESTE BLOCO FAZ
 *
 * Reescreve o HTML antes de ele sair do servidor:
 *   - <iframe> do YouTube e do Google Maps perdem o src e ganham data-zc-src.
 *     O bloqueador da plataforma mostra no lugar um quadro "clique para
 *     carregar", e carrega sozinho quando os funcionais forem aceitos.
 *   - YouTube passa para youtube-nocookie.com (modo de privacidade
 *     reforçada): mesmo depois de liberado, só grava cookie ao dar play.
 *   - O widget de vídeo do Elementor não usa <iframe> no HTML — é o
 *     JavaScript dele que cria o player com a API do YouTube. Por isso ele é
 *     trocado por um <iframe> comum, e o JavaScript do Elementor é desligado
 *     só para aquele widget (sem isso, ele baixaria a API do YouTube do mesmo
 *     jeito).
 *
 * Nada muda no conteúdo salvo do site: desligar a opção volta tudo ao que era.
 * ---------------------------------------------------------------------------
 */
final class DRCC_Embeds
{
    public static function init(): void
    {
        add_action('template_redirect', [self::class, 'iniciar'], 1);
    }

    /**
     * '' = desligado · 'teste' = só com ?drcc_embeds=1 na URL · '1' = ligado
     */
    public static function ativo(): bool
    {
        if (!DRCC_Tag::ativo() || is_feed() || wp_doing_ajax()
            || (defined('REST_REQUEST') && REST_REQUEST)
            || isset($_GET['elementor-preview']) || is_customize_preview()) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- leitura de flag
            return false;
        }
        // Nunca gravada = ligado: vídeo e mapa gravam cookie de terceiro ao
        // carregar, e esperar alguém lembrar de ligar é deixar vazar.
        $modo = (string) get_option('drcc_embeds', '1');
        if ($modo === '1') {
            return true;
        }
        return $modo === 'teste' && isset($_GET['drcc_embeds']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- leitura de flag
    }

    public static function iniciar(): void
    {
        if (self::ativo()) {
            DRCC_Buffer::abrir([self::class, 'reescrever']);
        }
    }

    public static function reescrever(string $html): string
    {
        if ($html === '' || stripos($html, '<html') === false) {
            return $html;   // não é página (JSON, XML, arquivo): não mexe
        }

        $html = preg_replace_callback(
            '~<iframe\b[^>]*>~i',
            [self::class, 'iframe'],
            $html
        ) ?? $html;

        $html = preg_replace_callback(
            '~(<div\b[^>]*?\bdata-settings="([^"]*)"[^>]*?\bdata-widget_type=")video\.default("[^>]*>\s*<div class="elementor-wrapper[^"]*">\s*)<div class="elementor-video"></div>~i',
            [self::class, 'videoElementor'],
            $html
        ) ?? $html;

        return $html;
    }

    /** [provedor, src novo] para um endereço que precisa de consentimento, ou null. */
    public static function classificar(string $src): ?array
    {
        $src = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (strpos($src, '//') === 0) {
            $src = 'https:' . $src;
        }
        $host = strtolower((string) wp_parse_url($src, PHP_URL_HOST));

        if (preg_match('~(^|\.)(youtube\.com|youtube-nocookie\.com)$~', $host)) {
            $src = preg_replace('~^https?://(www\.)?youtube(-nocookie)?\.com/~i', 'https://www.youtube-nocookie.com/', $src) ?? $src;
            return ['YouTube', $src];
        }
        if (preg_match('~(^|\.)google\.[a-z.]+$~', $host)
            && (strpos($host, 'maps.') === 0 || strpos((string) wp_parse_url($src, PHP_URL_PATH), '/maps') === 0)) {
            return ['Google Maps', $src];
        }
        return null;
    }

    public static function iframe(array $m): string
    {
        $tag = $m[0];
        if (stripos($tag, 'data-zc-src') !== false) {
            return $tag;   // já tratado à mão
        }
        /*
         * Pode haver mais de um src: plugin de lazy-load (LiteSpeed, WP Rocket)
         * põe src="about:blank" e guarda o endereço real em outro atributo.
         * Procura em todos, e tira todos — senão o lazy-load carregaria o
         * endereço guardado por conta própria, sem consentimento.
         */
        if (!preg_match_all('~\s(?:data-(?:litespeed-|lazy-)?)?src\s*=\s*(["\'])(.*?)\1~is', $tag, $todos, PREG_SET_ORDER)) {
            return $tag;
        }
        $info = null;
        foreach ($todos as $s) {
            $info = self::classificar($s[2]);
            if ($info !== null) {
                break;
            }
        }
        if ($info === null) {
            return $tag;
        }
        [$provedor, $novo] = $info;

        foreach ($todos as $s) {
            $tag = str_replace($s[0], '', $tag);
        }
        $tag = preg_replace('~\sdata-lazyloaded\s*=\s*(["\'])[^"\']*\1~i', '', $tag) ?? $tag;
        return preg_replace(
            '~^<iframe\b~i',
            '<iframe data-zc-src="' . esc_attr($novo) . '" data-zc-category="functional"'
                . ' data-zc-provider="' . esc_attr($provedor) . '" data-no-lazy="1"',
            $tag
        ) ?? $m[0];
    }

    public static function videoElementor(array $m): string
    {
        $cfg = json_decode(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        if (!is_array($cfg) || ($cfg['video_type'] ?? 'youtube') !== 'youtube'
            || !preg_match('~(?:youtu\.be/|[?&]v=|/embed/|/shorts/|/live/)([A-Za-z0-9_-]{11})~', (string) ($cfg['youtube_url'] ?? ''), $id)) {
            return $m[0];
        }
        $id = $id[1];

        $sim = static fn (string $k): bool => ($cfg[$k] ?? '') === 'yes';

        $params = ['rel' => '0', 'playsinline' => '1'];
        if ($sim('autoplay')) { $params['autoplay'] = '1'; }
        if ($sim('mute'))     { $params['mute'] = '1'; }
        if ($sim('loop'))     { $params['loop'] = '1'; $params['playlist'] = $id; }
        if (array_key_exists('controls', $cfg) && $cfg['controls'] !== 'yes') { $params['controls'] = '0'; }
        if (!empty($cfg['start'])) { $params['start'] = (string) (int) $cfg['start']; }
        if (!empty($cfg['end']))   { $params['end'] = (string) (int) $cfg['end']; }

        $src = 'https://www.youtube-nocookie.com/embed/' . $id . '?' . http_build_query($params);

        // data-widget_type trocado: o JavaScript do Elementor não reconhece o
        // widget e não baixa a API do YouTube. As classes (e o CSS) ficam.
        return $m[1] . 'video.drcc' . $m[3]
            . '<iframe data-zc-src="' . esc_attr($src) . '" data-zc-category="functional"'
            . ' data-zc-provider="YouTube" data-no-lazy="1"'
            . ' allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture"'
            . ' allowfullscreen title="Vídeo do YouTube"></iframe>';
    }
}

/**
 * Rastreador colado à mão no código da página.
 *
 * ---------------------------------------------------------------------------
 * O bloqueio por handle (DRCC_Tag::bloquearTag) só alcança o que é
 * enfileirado com wp_enqueue_script. Na vida real, boa parte dos pixels
 * entra de outro jeito: colado em "Código personalizado" do Elementor, no
 * campo de cabeçalho do tema, ou impresso direto pelo plugin oficial do
 * Clarity. Esses passavam sem bloqueio.
 *
 * Aqui a página pronta é lida uma vez e todo <script> que carrega um
 * rastreador conhecido vira type="text/plain" com a categoria certa. Quando
 * o visitante aceita, o bloqueador recria e executa, na ordem original.
 *
 * Só entra no catálogo quem NÃO obedece ao Consent Mode do Google: Meta,
 * Clarity, Hotjar, TikTok, LinkedIn, Pinterest. Google Analytics e Ads
 * ficam de fora de propósito — rodam sem cookie até o aceite, e bloquear
 * derrubaria a medição sem ganho nenhum de privacidade.
 * ---------------------------------------------------------------------------
 */
final class DRCC_Colados
{
    /** trecho que identifica => [nome, categoria] */
    private const ASSINATURAS = [
        'connect.facebook.net' => ['Pixel da Meta', 'ads'],
        'fbq('                 => ['Pixel da Meta', 'ads'],
        'clarity.ms/tag'       => ['Microsoft Clarity', 'analytics'],
        'static.hotjar.com'    => ['Hotjar', 'analytics'],
        'analytics.tiktok.com' => ['TikTok Pixel', 'ads'],
        'snap.licdn.com'       => ['LinkedIn Insight', 'ads'],
        's.pinimg.com/ct/'     => ['Pinterest Tag', 'ads'],
    ];

    public static function init(): void
    {
        add_action('template_redirect', [self::class, 'iniciar'], 2);
    }

    /** Liga junto com a tag; dá para desligar com o filtro drcc_bloquear_colados. */
    public static function ativo(): bool
    {
        if (!DRCC_Tag::ativo() || is_feed() || wp_doing_ajax()
            || (defined('REST_REQUEST') && REST_REQUEST)
            || isset($_GET['elementor-preview']) || is_customize_preview()) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- leitura de flag
            return false;
        }
        return (bool) apply_filters('drcc_bloquear_colados', true);
    }

    public static function iniciar(): void
    {
        if (self::ativo()) {
            DRCC_Buffer::abrir([self::class, 'reescrever']);
        }
    }

    public static function reescrever(string $html): string
    {
        if ($html === '' || stripos($html, '<html') === false) {
            return $html;
        }
        return preg_replace_callback('~<script\b([^>]*)>(.*?)</script>~is', [self::class, 'script'], $html) ?? $html;
    }

    public static function script(array $m): string
    {
        [$tag, $attrs, $corpo] = $m;

        // Já tratado (por nós ou à mão), ou não é JavaScript (JSON-LD, template).
        if (stripos($attrs, 'data-zc-category') !== false
            || preg_match('~\stype\s*=\s*(["\'])(?!text/javascript|application/javascript|module|litespeed/javascript)[^"\']*\1~i', $attrs)) {
            return $tag;
        }

        $alvo = $attrs . ' ' . $corpo;
        foreach (self::ASSINATURAS as $trecho => [$nome, $categoria]) {
            if (stripos($alvo, $trecho) === false) {
                continue;
            }
            $attrs = preg_replace('~\stype\s*=\s*(["\'])[^"\']*\1~i', '', $attrs) ?? $attrs;
            return '<script type="text/plain" data-zc-category="' . esc_attr($categoria) . '"'
                . ' data-zc-colado="' . esc_attr($nome) . '" data-no-optimize="1" data-no-defer="1"'
                . $attrs . '>' . $corpo . '</script>';
        }
        return $tag;
    }
}

/**
 * Páginas de política publicadas a partir do painel.
 *
 * ---------------------------------------------------------------------------
 * O cliente aceita os documentos no painel da Dr. Criativo; aqui o texto
 * aceito vira página no WordPress — Privacidade, Cookies, Termos e, para
 * loja, Trocas e Devoluções — e o aviso passa a apontar para elas.
 *
 * O texto é o do ACEITE, não o do modelo: a página fica idêntica ao que o
 * cliente leu. Sem aceite, nada é publicado.
 *
 * Página que já existe no endereço de sempre (a "política genérica" antiga)
 * é assumida, não duplicada: o ID não muda, então menus e links continuam
 * funcionando, e o texto antigo fica nas revisões do WordPress. Página feita
 * no Elementor tem o layout guardado à parte (_drcc_elementor_antes), para
 * dar para voltar.
 *
 * Roda duas vezes por dia e no botão "Sincronizar agora" da tela do plugin.
 * Desliga com a opção drcc_paginas = '0' (botão na mesma tela).
 * ---------------------------------------------------------------------------
 */
final class DRCC_Paginas
{
    /** tipo => endereços aceitos, o primeiro é o usado ao criar */
    private const ENDERECOS = [
        'privacidade' => ['politica-de-privacidade', 'privacidade', 'politica-privacidade'],
        'cookies'     => ['politica-de-cookies', 'cookies', 'politica-cookies'],
        'termos'      => ['termos-de-uso', 'termos', 'termos-e-condicoes', 'termos-de-servico'],
        'trocas'      => ['politica-de-trocas-e-devolucoes', 'trocas-e-devolucoes', 'politica-de-troca', 'trocas'],
    ];

    /**
     * Formato das páginas publicadas. Muda quando muda a FORMA de publicar, e
     * serve para republicar as páginas antigas (que senão ficariam como
     * estavam, sem o modelo novo).
     */
    private const FORMATO = '2';

    public static function init(): void
    {
        add_action('init', [self::class, 'agendar']);
        add_action('drcc_paginas_sync', [self::class, 'sincronizar']);
    }

    public static function ligado(): bool
    {
        // Sem a opção gravada (site que já tinha o plugin e só atualizou): desligado.
        // Instalação nova liga na ativação (ver register_activation_hook).
        return DRCC_Tag::slug() !== '' && get_option('drcc_paginas', '0') === '1';
    }

    public static function agendar(): void
    {
        $agendado = wp_next_scheduled('drcc_paginas_sync');
        if (self::ligado() && !$agendado) {
            wp_schedule_event(time() + 120, 'twicedaily', 'drcc_paginas_sync');
        } elseif (!self::ligado() && $agendado) {
            wp_clear_scheduled_hook('drcc_paginas_sync');
        }
    }

    /** @return array{ok: bool, recado: string, paginas?: array} */
    public static function sincronizar(): array
    {
        if (!self::ligado()) {
            return ['ok' => false, 'recado' => 'Publicação automática desligada.'];
        }
        $api = DRCC_PLATAFORMA . '/api/documentos.php?s=' . rawurlencode(DRCC_Tag::slug());
        $r = wp_remote_get($api, ['timeout' => 15]);
        $dados = is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200
            ? null : json_decode((string) wp_remote_retrieve_body($r), true);
        if (!is_array($dados) || !isset($dados['documentos'])) {
            $status = ['em' => time(), 'ok' => false, 'recado' => 'Não consegui falar com o painel agora.', 'paginas' => []];
            update_option('drcc_paginas_status', $status, false);
            return $status;
        }

        $paginas = [];
        $erros   = [];
        foreach ($dados['documentos'] as $doc) {
            $tipo = (string) ($doc['tipo'] ?? '');
            if (!isset(self::ENDERECOS[$tipo]) || empty($doc['html'])) {
                continue;
            }
            $id = self::pagina($tipo);

            if ($id && get_post_meta($id, '_drcc_hash', true) === (string) $doc['hash']
                && get_post_meta($id, '_drcc_formato', true) === self::FORMATO
                && get_post_status($id) === 'publish') {
                $paginas[$tipo] = ['id' => $id, 'url' => get_permalink($id), 'versao' => (string) $doc['versao']];
                continue;   // já está igual ao aceite, no formato de hoje
            }

            // O texto já traz versão e data de revisão no topo: vai como foi aceito.
            $post = [
                'post_type'    => 'page',
                'post_status'  => 'publish',
                'post_title'   => (string) $doc['titulo'],
                'post_content' => (string) $doc['html'],
            ];
            if ($id) {
                $post['ID'] = $id;
                // A página deixa de ser do construtor: o texto é conteúdo puro.
                if (get_post_meta($id, '_elementor_edit_mode', true) === 'builder') {
                    update_post_meta($id, '_drcc_elementor_antes', 'builder');
                    delete_post_meta($id, '_elementor_edit_mode');
                }
                $res = wp_update_post(wp_slash($post), true);
            } else {
                $post['post_name'] = self::ENDERECOS[$tipo][0];
                $res = wp_insert_post(wp_slash($post), true);
            }
            if (is_wp_error($res) || !$res) {
                $erros[] = $tipo;
                continue;
            }
            $id = (int) $res;
            update_post_meta($id, '_drcc_doc', $tipo);
            update_post_meta($id, '_drcc_hash', (string) $doc['hash']);
            update_post_meta($id, '_drcc_versao', (string) $doc['versao']);
            update_post_meta($id, '_drcc_formato', self::FORMATO);

            /*
             * Modelo próprio da página (ver DRCC_Documento). É o que impede um
             * modelo do Elementor que cobre "singular" — posts e páginas — de
             * assumir a página e não imprimir o texto. O modelo antigo fica
             * guardado para voltar.
             */
            $modeloAtual = (string) get_post_meta($id, '_wp_page_template', true);
            if ($modeloAtual !== DRCC_Documento::MODELO) {
                if ($modeloAtual !== '') {
                    update_post_meta($id, '_drcc_template_antes', $modeloAtual);
                }
                update_post_meta($id, '_wp_page_template', DRCC_Documento::MODELO);
            }
            $paginas[$tipo] = ['id' => $id, 'url' => get_permalink($id), 'versao' => (string) $doc['versao']];

            // A página de privacidade do WordPress (rodapé de formulários, LGPD do core).
            $atualWp = (int) get_option('wp_page_for_privacy_policy');
            if ($tipo === 'privacidade' && (!$atualWp || get_post_status($atualWp) !== 'publish')) {
                update_option('wp_page_for_privacy_policy', $id);
            }
        }

        // Conta ao painel onde publicou: os links do aviso passam a apontar para cá.
        if ($paginas) {
            wp_remote_post($api, [
                'timeout' => 10,
                'headers' => ['Content-Type' => 'application/json'],
                'body'    => wp_json_encode(['paginas' => array_map(static fn ($p) => $p['url'], $paginas)]),
            ]);
        }

        $status = [
            'em'      => time(),
            'ok'      => !$erros,
            'recado'  => $erros ? 'Não consegui publicar: ' . implode(', ', $erros) . '.'
                       : ($paginas ? 'Páginas em dia com o que foi aceito no painel.'
                                   : 'Nenhum documento aceito no painel ainda.'),
            'paginas' => $paginas,
        ];
        update_option('drcc_paginas_status', $status, false);
        return $status;
    }

    /** Página já nossa (pela marca) ou a que existe no endereço de sempre. */
    private static function pagina(string $tipo): int
    {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- busca pontual (1 pagina), nao um listao
        $nossas = get_posts([
            'post_type'   => 'page',
            'post_status' => ['publish', 'draft', 'private', 'pending'],
            'meta_key'    => '_drcc_doc',
            'meta_value'  => $tipo,
            'numberposts' => 1,
            'fields'      => 'ids',
        ]);
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        if ($nossas) {
            return (int) $nossas[0];
        }
        // Primeiro a página PUBLICADA no endereço de sempre — é ela que o menu
        // e o rodapé do site usam.
        foreach (self::ENDERECOS[$tipo] as $endereco) {
            $p = get_page_by_path($endereco, OBJECT, 'page');
            if ($p && $p->post_status === 'publish') {
                return (int) $p->ID;
            }
        }
        // Depois, a de privacidade que o WordPress cria sozinho na instalação
        // (costuma estar em rascunho, esquecida).
        if ($tipo === 'privacidade') {
            $wp = (int) get_option('wp_page_for_privacy_policy');
            if ($wp && get_post_type($wp) === 'page' && get_post_status($wp) !== 'trash') {
                return $wp;
            }
        }
        return 0;
    }
}

/**
 * Modelo das páginas de política publicadas pelo plugin.
 *
 * ---------------------------------------------------------------------------
 * POR QUE UM MODELO PRÓPRIO, E NÃO O DO TEMA
 *
 * O texto da política precisa aparecer. Só que um site pode ter um modelo do
 * Elementor (Theme Builder) cobrindo "singular" — posts E páginas — e nem todo
 * modelo imprime o conteúdo: o do APAS mostrou só o título, e a política
 * inteira (gravada certa) ficou invisível.
 *
 * O Elementor (Pro) respeita o modelo da PRÓPRIA página: se
 * `_wp_page_template` não for "default", ele não assume. Então as nossas
 * páginas ganham um modelo do plugin — cabeçalho do site, o texto, rodapé — e
 * o texto aparece em qualquer tema, com ou sem construtor.
 * ---------------------------------------------------------------------------
 */
final class DRCC_Documento
{
    /** Valor gravado em `_wp_page_template`. */
    public const MODELO = 'drcc-documento';

    /** Nome que aparece no seletor de modelo, no editor da página. */
    private const NOME = 'Documento (Dr. Criativo Consent)';

    public static function init(): void
    {
        add_filter('theme_page_templates', [self::class, 'registrar']);
        add_filter('page_template', [self::class, 'servir']);
    }

    /**
     * O modelo aparece no seletor da página (o cliente pode voltar atrás).
     *
     * @param mixed $modelos
     * @return mixed
     */
    public static function registrar($modelos)
    {
        if (!is_array($modelos)) {
            $modelos = [];
        }
        $modelos[self::MODELO] = self::NOME;
        return $modelos;
    }

    public static function caminho(): string
    {
        return plugin_dir_path(DRCC_ARQUIVO) . 'templates/documento.php';
    }

    /**
     * Entrega o nosso arquivo quando a página está no nosso modelo.
     *
     * @param mixed $modelo
     * @return mixed
     */
    public static function servir($modelo)
    {
        if (get_page_template_slug(get_queried_object_id()) !== self::MODELO) {
            return $modelo;
        }
        $caminho = self::caminho();
        return is_file($caminho) ? $caminho : $modelo;
    }
}

/**
 * Atualização automática pelo painel da Dr. Criativo.
 *
 * ---------------------------------------------------------------------------
 * Plugin fora do repositório oficial não se atualiza sozinho: o WordPress só
 * pergunta ao wordpress.org. Estes filtros ensinam o WordPress a perguntar
 * também à plataforma, pelo mesmo caminho — a atualização aparece em
 * Painel > Atualizações e na lista de plugins, com "Ver detalhes".
 *
 * Atualização automática ligada por padrão para este plugin. Ele é só a
 * casca da tag; o que muda nele são correções de compatibilidade (cache,
 * construtor de páginas), e cliente que não atualiza fica justamente com o
 * problema que a correção resolvia. O dono do site ainda pode desligar em
 * Plugins > "Desativar atualizações automáticas".
 *
 * O cabeçalho "Update URI" impede que o wordpress.org ofereça um plugin de
 * mesmo nome no lugar deste. Na versão publicada no repositório oficial, o
 * gerador remove este bloco inteiro — lá quem atualiza é o próprio
 * wordpress.org.
 * ---------------------------------------------------------------------------
 */
final class DRCC_Atualizacao
{
    private const CACHE = 'drcc_atualizacao';

    public static function init(): void
    {
        add_filter('pre_set_site_transient_update_plugins', [self::class, 'verificar']);
        add_filter('plugins_api', [self::class, 'detalhes'], 10, 3);
        add_filter('auto_update_plugin', [self::class, 'automatica'], 10, 2);
        add_action('upgrader_process_complete', static function (): void {
            delete_transient(self::CACHE);
        }, 10, 0);
    }

    private static function arquivo(): string
    {
        return plugin_basename(DRCC_ARQUIVO);
    }

    /** Pergunta à plataforma (com cache de 12 h; falha fica 1 h sem insistir). */
    public static function consultar(bool $forcar = false): ?array
    {
        $slug = DRCC_Tag::slug();
        if ($slug === '') {
            return null;
        }
        $cache = get_transient(self::CACHE);
        if (!$forcar && is_array($cache)) {
            return empty($cache['version']) ? null : $cache;
        }

        $url = add_query_arg([
            's'  => rawurlencode($slug),
            'v'  => DRCC_VERSAO,
            'wp' => get_bloginfo('version'),
        ], DRCC_PLATAFORMA . '/api/plugin.php');

        $resposta = wp_remote_get($url, ['timeout' => 8]);
        $dados    = is_wp_error($resposta) || wp_remote_retrieve_response_code($resposta) !== 200
            ? null
            : json_decode((string) wp_remote_retrieve_body($resposta), true);

        if (!is_array($dados) || empty($dados['version']) || empty($dados['package'])
            || strpos((string) $dados['package'], DRCC_PLATAFORMA . '/') !== 0) {
            set_transient(self::CACHE, ['falhou' => time()], HOUR_IN_SECONDS);
            return null;
        }

        set_transient(self::CACHE, $dados, 12 * HOUR_IN_SECONDS);
        return $dados;
    }

    private static function item(array $dados): object
    {
        return (object) [
            'id'           => DRCC_PLATAFORMA . '/drcriativo-consent',
            'slug'         => 'drcriativo-consent',
            'plugin'       => self::arquivo(),
            'new_version'  => (string) $dados['version'],
            'url'          => (string) ($dados['homepage'] ?? DRCC_PLATAFORMA),
            'package'      => (string) $dados['package'],
            'requires'     => (string) ($dados['requires'] ?? '5.6'),
            'requires_php' => (string) ($dados['requires_php'] ?? '7.4'),
            'icons'        => [],
            'banners'      => [],
        ];
    }

    /** @param mixed $transient */
    public static function verificar($transient)
    {
        if (!is_object($transient) || empty($transient->checked)) {
            return $transient;
        }
        $dados = self::consultar();
        if ($dados === null) {
            return $transient;
        }
        $item = self::item($dados);
        if (version_compare((string) $dados['version'], DRCC_VERSAO, '>')) {
            $transient->response[self::arquivo()] = $item;
        } else {
            unset($transient->response[self::arquivo()]);
            $transient->no_update[self::arquivo()] = $item;   // habilita o botão de atualização automática
        }
        return $transient;
    }

    /** Janela "Ver detalhes" da atualização. */
    public static function detalhes($resultado, $acao, $args)
    {
        if ($acao !== 'plugin_information' || !isset($args->slug) || $args->slug !== 'drcriativo-consent') {
            return $resultado;
        }
        $dados = self::consultar();
        if ($dados === null) {
            return $resultado;
        }
        return (object) [
            'name'          => 'Dr. Criativo Consent',
            'slug'          => 'drcriativo-consent',
            'version'       => (string) $dados['version'],
            'author'        => '<a href="https://drcriativo.com.br/">Dr. Criativo</a>',
            'homepage'      => (string) ($dados['homepage'] ?? DRCC_PLATAFORMA),
            'requires'      => (string) ($dados['requires'] ?? '5.6'),
            'requires_php'  => (string) ($dados['requires_php'] ?? '7.4'),
            'download_link' => (string) $dados['package'],
            'sections'      => [
                'description' => 'Banner de consentimento de cookies com bloqueio real de tags, Consent Mode v2 '
                               . 'e registro da prova do consentimento. Cores, textos e lista de cookies vêm do '
                               . 'painel da Dr. Criativo.',
                'changelog'   => (string) ($dados['changelog_html'] ?? ''),
            ],
        ];
    }

    /** @param mixed $atualizar */
    public static function automatica($atualizar, $item)
    {
        if (is_object($item) && isset($item->plugin) && $item->plugin === self::arquivo()) {
            return true;
        }
        return $atualizar;
    }
}

DRCC_Tag::init();
DRCC_Embeds::init();
DRCC_Colados::init();
DRCC_Paginas::init();
DRCC_Documento::init();
register_activation_hook(__FILE__, static function (): void {
    add_option('drcc_paginas', '1', '', false);   // só grava se ainda não existir
});
DRCC_Atualizacao::init();

if (is_admin()) {
    require_once plugin_dir_path(__FILE__) . 'admin.php';
    DRCC_Admin::init();
}
