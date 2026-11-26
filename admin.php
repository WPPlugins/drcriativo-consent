<?php
/**
 * Dr. Criativo Consent — tela de configuração e autoverificação
 *
 * A autoverificação é a parte que justifica este plugin existir.
 *
 * A ordem das tags pode dar errado de um jeito que não aparece: o banner sobe
 * bonito, o cliente vê tudo funcionando, e o rastreamento já disparou antes
 * dele. Ninguém abre o código-fonte para conferir. Então o plugin confere
 * sozinho: busca a própria home, acha a posição da nossa tag e a da primeira
 * tag de medição, e diz na cara se está certo ou errado.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class DRCC_Admin
{
    private const CACHE_VERIFICACAO = 'drcc_verificacao';

    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_init', [self::class, 'registrar']);

        add_filter(
            'plugin_action_links_' . plugin_basename(DRCC_ARQUIVO),
            [self::class, 'linkConfiguracao']
        );

        // Aviso no topo do wp-admin enquanto a conta não existir.
        add_action('admin_notices', [self::class, 'avisoTopo']);

        // "Buscar meu site": descobre o identificador pelo domínio, sem o
        // usuário ter de copiar nada do painel.
        add_action('admin_init', [self::class, 'buscarSlug']);

        // CSS e JS das nossas telas: enfileirados, como manda o repositório.
        add_action('admin_enqueue_scripts', [self::class, 'enfileirarPainel']);
    }

    /**
     * Estilos e scripts do plugin, pelo caminho do WordPress.
     *
     * São poucos KB: vão como inline nos handles vazios (src = false), em vez
     * de arquivos .css/.js — assim a lista de estilos e o texto do diálogo
     * continuam no mesmo arquivo que os usa, e o WordPress cuida da ordem,
     * do cache e dos atributos.
     */
    public static function enfileirarPainel(): void
    {
        $pagina = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- leitura de tela, sem alterar estado

        if ($pagina === 'drcriativo-consent') {
            wp_register_style('drcc-painel', false, [], DRCC_VERSAO);
            wp_enqueue_style('drcc-painel');
            wp_add_inline_style('drcc-painel', self::estiloMarca() . self::estiloPassos());

            wp_register_script('drcc-painel', false, [], DRCC_VERSAO, true);
            wp_enqueue_script('drcc-painel');
            wp_add_inline_script('drcc-painel', self::scriptSugeridas());
        }

        // Diálogo ao desativar: só na lista de plugins, onde ele faz sentido.
        $tela = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($tela && isset($tela->id) && $tela->id === 'plugins') {
            wp_register_script('drcc-desativar', false, [], DRCC_VERSAO, true);
            wp_enqueue_script('drcc-desativar');
            wp_add_inline_script('drcc-desativar', self::scriptDesativar());
        }
    }

    /**
     * Menu próprio, na lateral, e não escondido em Configurações.
     *
     * Consentimento não é ajuste de sistema que se mexe uma vez: é a tela
     * onde se confere se o aviso está no ar, se alguma tag escapou e se a
     * instalação continua certa. Quem instalou o plugin precisa achar isso
     * sem procurar.
     *
     * Posição 80 deixa o item perto de Configurações, no fim do menu, longe
     * de Posts e Páginas — é plugin de infraestrutura, não de conteúdo.
     */
    public static function menu(): void
    {
        add_menu_page(
            'Dr. Criativo Consent',
            'Dr. Criativo Consent',
            'manage_options',
            'drcriativo-consent',
            [self::class, 'tela'],
            self::icone(),
            80
        );
    }

    /**
     * Ícone do menu: robozinho da casa, em SVG embutido.
     *
     * Vai como data URI porque o WordPress pinta o ícone do menu com a cor do
     * tema do painel (branco, cinza, azul...), e só faz isso com SVG de uma
     * cor só, usando currentColor. Imagem PNG ficaria com a cor errada nos
     * temas escuros e borrada em tela retina.
     */
    /** O cookie da marca, em tamanho de título e na cor de biscoito. */
    private static function cookieGrande(int $px = 44): string
    {
        return '<span class="drcc-cookie" aria-hidden="true" style="width:' . $px . 'px;height:' . $px . 'px">'
             . self::iconeSvg() . '</span>';
    }

    /**
     * Assinatura da casa no rodapé das telas do plugin: discreta, com link.
     * Só no painel do WordPress — nunca no site público, onde o selo do
     * plano Free é o único crédito, e ele vem da plataforma, não daqui.
     */
    private static function assinatura(): string
    {
        $logo = plugins_url('assets/assinatura-drcriativo.png', DRCC_ARQUIVO);
        return '<p class="drcc-assinatura"><a href="https://drcriativo.com.br/?utm_source=plugin&amp;utm_medium=painel-wp"'
             . ' target="_blank" rel="noopener">Desenvolvido com <span aria-hidden="true">&hearts;</span> por '
             . '<img src="' . esc_url($logo) . '" alt="Dr. Criativo Sistemas" width="75" height="22"></a></p>';
    }

    /** Estilo da marca nas telas do plugin: cor de biscoito, nada de pirotecnia. */
    private static function estiloMarca(): string
    {
        return '.drcc-cookie{display:inline-flex;color:#b8741a;flex:none}'
             . '.drcc-cookie svg{width:100%;height:100%}'
             . '.drcc-boasvindas{display:flex;gap:16px;align-items:center;max-width:820px;margin:18px 0 6px;'
             . 'padding:20px 22px;border-radius:8px;background:linear-gradient(135deg,#fff8ee,#fff);'
             . 'border:1px solid #f0dcc0}'
             . '.drcc-boasvindas h1{margin:0 0 4px;padding:0;font-size:22px}'
             . '.drcc-boasvindas p{margin:0;font-size:14px;color:#50575e}'
             . '.drcc-intro{max-width:760px;font-size:14px;margin:14px 0 0}'
             . '.drcc-assinatura{margin:26px 0 0;opacity:.8}'
             . '.drcc-assinatura:hover{opacity:1}'
             . '.drcc-assinatura a{display:inline-flex;align-items:center;gap:6px;color:#50575e;text-decoration:none;font-size:12px}'
             . '.drcc-assinatura img{height:18px;width:auto}';
    }

    /** Regras que só a tela de primeiros passos usa. */
    private static function estiloPassos(): string
    {
        return '.drcc-passos{max-width:820px;margin-top:18px}'
             . '.drcc-passo{display:flex;gap:16px;align-items:flex-start;background:#fff;'
             . 'border:1px solid #dcdcde;border-radius:6px;padding:18px 20px;margin-bottom:14px}'
             . '.drcc-passo h2{margin:0 0 6px;font-size:16px}'
             . '.drcc-passo p{margin:0 0 10px;max-width:62ch}'
             . '.drcc-num{flex:none;width:30px;height:30px;border-radius:50%;background:#b8741a;'
             . 'color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center}';
    }

    /**
     * Marcar uma tag sugerida escreve a linha dela no textarea.
     *
     * Fica aqui, e não no meio da marcação: o WordPress enfileira como inline
     * script da nossa tela, com a ordem e o cache dele.
     */
    private static function scriptSugeridas(): string
    {
        return <<<'JS'
document.addEventListener('change', function (e) {
  if (!e.target.classList.contains('drcc-sugerida')) { return; }
  var campo = document.getElementById('drcc_handles');
  if (!campo) { return; }
  var linha = e.target.dataset.linha;
  var linhas = campo.value.split(/\r?\n/).filter(function (l) { return l.trim() !== ''; });
  var i = linhas.indexOf(linha);
  if (e.target.checked && i === -1) { linhas.push(linha); }
  if (!e.target.checked && i > -1) { linhas.splice(i, 1); }
  campo.value = linhas.join('\n');
});
JS;
    }

    /**
     * Diálogo ao desativar.
     *
     * Não impede — impedir seria hostil, e um plugin que não se deixa desativar
     * é recusado no repositório. Mas põe a consequência na tela, porque quem
     * desativa um plugin de consentimento raramente sabe que está religando o
     * rastreamento para todo mundo.
     */
    private static function scriptDesativar(): string
    {
        $js = <<<'JS'
(function () {
  var alvo = document.querySelector('tr[data-plugin="__ARQUIVO__"] .deactivate a');
  if (!alvo) { return; }
  alvo.addEventListener('click', function (e) {
    var ok = window.confirm(
      'Desativar o Dr. Criativo Consent?\n\n' +
      'O banner some do site e as tags de medição passam a disparar para ' +
      'todo visitante, sem pedir consentimento.\n\n' +
      'Os consentimentos já registrados continuam guardados na plataforma.'
    );
    if (!ok) { e.preventDefault(); }
  });
})();
JS;

        return str_replace('__ARQUIVO__', esc_js(plugin_basename(DRCC_ARQUIVO)), $js);
    }

    /** Menu do WordPress: o mesmo SVG, embutido como imagem. */
    private static function icone(): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode(self::iconeSvg());
    }

    private static function iconeSvg(): string
    {
        /*
         * Um cookie mordido. A mordida foi calculada (interseção de dois
         * círculos), não desenhada a olho, e as gotas de chocolate são
         * VAZADAS (fill-rule="evenodd"): mostram a cor do menu por trás, então
         * o biscoito funciona no tema escuro e no claro do WordPress.
         */
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">'
             . '<path fill-rule="evenodd" d="'
             . 'M13.46 2.53A8.6 8.6 0 1 0 17.92 7.05A3.6 3.6 0 0 1 13.46 2.53Z'
             . 'M7.85 8.2a1.25 1.25 0 1 0-2.5 0 1.25 1.25 0 0 0 2.5 0Z'
             . 'M11.5 11.4a1.1 1.1 0 1 0-2.2 0 1.1 1.1 0 0 0 2.2 0Z'
             . 'M8 14.2a1.2 1.2 0 1 0-2.4 0 1.2 1.2 0 0 0 2.4 0Z'
             . 'M14 15.3a1.15 1.15 0 1 0-2.3 0 1.15 1.15 0 0 0 2.3 0Z'
             . 'M10.4 6a.9.9 0 1 0-1.8 0 .9.9 0 0 0 1.8 0Z'
             . 'M15.6 11a.95.95 0 1 0-1.9 0 .95.95 0 0 0 1.9 0Z'
             . '"/></svg>';

        return $svg;
    }

    public static function registrar(): void
    {
        register_setting('drcc', 'drcc_slug', [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'limparSlug'],
            'default'           => '',
        ]);
        register_setting('drcc', 'drcc_preview', [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'limparPreview'],
            'default'           => '',
        ]);
        register_setting('drcc', 'drcc_embeds', [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'limparEmbeds'],
            'default'           => '',
        ]);
        register_setting('drcc', 'drcc_handles', [
            'type'              => 'string',
            'sanitize_callback' => [self::class, 'limparHandles'],
            'default'           => '',
        ]);
    }

    /** Salvar a lista, mesmo vazia, é revisar: o bloqueio automático sai de cena. */
    public static function limparHandles($v): string
    {
        /*
         * options.php grava TODAS as opções do grupo, mesmo as que não vieram
         * no formulário (vêm como null). A tela de primeiros passos só manda
         * o identificador — sem esta checagem, salvar ali apagaria a lista e
         * marcaria como revisada, desligando o bloqueio automático.
         */
        if (!isset($_POST['drcc_handles'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce validado pelo options.php do register_setting
            return (string) get_option('drcc_handles', '');
        }
        update_option('drcc_handles_revisado', 1, false);
        return sanitize_textarea_field((string) $v);
    }

    public static function limparEmbeds($v): string
    {
        // Tela de primeiros passos não manda este campo: mantém o que valia.
        if (!isset($_POST['drcc_embeds'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce validado pelo options.php do register_setting
            return (string) get_option('drcc_embeds', '1');
        }
        return in_array($v, ['', 'teste', '1'], true) ? (string) $v : '';
    }

    public static function limparSlug($v): string
    {
        $v = strtolower(trim((string) $v));
        $v = preg_replace('/[^a-z0-9-]/', '', $v) ?? '';

        // Salvou algo diferente: a verificação guardada não vale mais.
        delete_transient(self::CACHE_VERIFICACAO);

        return $v;
    }

    /** Modo conferência: '1' ou vazio. Qualquer outra coisa vira vazio. */
    public static function limparPreview($v): string
    {
        return ((string) $v === '1') ? '1' : '';
    }

    public static function linkConfiguracao(array $links): array
    {
        array_unshift(
            $links,
            '<a href="' . esc_url(admin_url('admin.php?page=drcriativo-consent')) . '">Configurar</a>'
        );
        return $links;
    }

    public static function avisoTopo(): void
    {
        if (DRCC_Tag::slug() !== '' || !current_user_can('manage_options')) {
            return;
        }
        $tela = function_exists('get_current_screen') ? (get_current_screen()->id ?? '') : '';
        if (!in_array($tela, ['dashboard', 'plugins', 'toplevel_page_drcriativo-consent'], true)) {
            return;
        }

        $url   = admin_url('admin.php?page=drcriativo-consent');
        $criar = self::urlCadastro();

        echo '<div class="notice notice-success"><p><strong>Dr. Criativo Consent: o aviso já está no ar.</strong> '
           . 'Nesta versão gratuita ele usa textos padrão e não guarda a prova de consentimento. '
           . 'Criando a conta (grátis, 1 site) você escolhe as cores, os textos e a lista de cookies, '
           . 'e passa a ter o registro de cada escolha. '
           . '<a class="button button-primary" style="margin-left:8px" href="' . esc_url($criar) . '" target="_blank" rel="noopener">Criar conta grátis</a> '
           . '<a class="button" style="margin-left:4px" href="' . esc_url($url) . '">Já tenho conta</a>'
           . '</p></div>';
    }

    /**
     * Endereço do cadastro com o domínio e o nome do site já preenchidos.
     *
     * O UTM não é enfeite: sem ele não dá para saber quantos dos que baixaram o
     * plugin chegaram a abrir o cadastro. Foi assim que o funil ficou no escuro
     * por um mês.
     */
    public static function urlCadastro(): string
    {
        $host = preg_replace('~^www\.~', '', (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: ''));

        return DRCC_PLATAFORMA . '/cadastro/free?' . http_build_query([
            'dominio'      => $host,
            'empresa'      => get_bloginfo('name'),
            'utm_source'   => 'plugin',
            'utm_medium'   => 'painel-wp',
            'utm_campaign' => 'primeiros-passos',
        ]);
    }

    /**
     * "Buscar meu site": pergunta à plataforma qual é o identificador deste
     * domínio e salva sozinho — sem o usuário ter de copiar do painel.
     */
    public static function buscarSlug(): void
    {
        if (empty($_GET['drcc_buscar']) || !current_user_can('manage_options')) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ação de leitura, nonce conferido abaixo
            return;
        }
        check_admin_referer('drcc_buscar');

        $host = preg_replace('~^www\.~', '', (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: ''));
        $url  = DRCC_PLATAFORMA . '/api/plugin.php?' . http_build_query([
            'acao'    => 'descobrir',
            'dominio' => $host,
        ]);

        $r = wp_remote_get($url, [
            'timeout'    => 12,
            'sslverify'  => false,
            'user-agent' => 'DrCriativoConsent/' . DRCC_VERSAO,
        ]);

        $destino = admin_url('admin.php?page=drcriativo-consent');
        $slug    = '';

        if (!is_wp_error($r) && (int) wp_remote_retrieve_response_code($r) === 200) {
            $j = json_decode((string) wp_remote_retrieve_body($r), true);
            $slug = isset($j['slug']) ? (string) $j['slug'] : '';
        }

        if ($slug !== '' && preg_match('/^[a-z0-9][a-z0-9-]{1,62}$/', $slug)) {
            update_option('drcc_slug', $slug);
            $destino = add_query_arg('drcc_encontrado', '1', $destino);
        } else {
            $destino = add_query_arg('drcc_naoencontrado', '1', $destino);
        }

        wp_safe_redirect($destino);
        exit;
    }

    /* ---------------------------------------------------------------- *
     * Autoverificação                                                   *
     * ---------------------------------------------------------------- */

    /**
     * Lê a própria home e compara a posição da nossa tag com a da primeira
     * tag de medição.
     *
     * @return array{estado: string, recado: string, detalhe: string}
     */
    public static function verificarOrdem(): array
    {
        $r = wp_remote_get(home_url('/'), [
            'timeout'    => 12,
            'sslverify'  => false,   // certificado interno não deve travar a checagem
            'user-agent' => 'DrCriativoConsent/' . DRCC_VERSAO,
            // Cabeçalho que faz o nosso próprio cache de página devolver o
            // HTML fresco, e não uma versão guardada de antes da instalação.
            'headers'    => ['Cache-Control' => 'no-cache'],
        ]);

        if (is_wp_error($r)) {
            return [
                'estado'  => 'indefinido',
                'recado'  => 'Não consegui ler a home do site para conferir.',
                'detalhe' => $r->get_error_message(),
            ];
        }

        $html = (string) wp_remote_retrieve_body($r);
        if ($html === '') {
            return [
                'estado'  => 'indefinido',
                'recado'  => 'A home respondeu vazia.',
                'detalhe' => 'Código HTTP ' . wp_remote_retrieve_response_code($r),
            ];
        }

        $nossa = strpos($html, 'opt.drcriativo.com.br/c/');

        if ($nossa === false) {
            return [
                'estado'  => 'ruim',
                'recado'  => 'A tag do consentimento não aparece no HTML da home.',
                'detalhe' => 'Se o site tem plugin de cache, limpe o cache e confira de novo. '
                           . 'Se o modo conferência estiver ligado, é esperado — a tag só sai '
                           . 'com ?drcc_preview=1 na URL.',
            ];
        }

        $medicao = null;
        $qual    = '';
        foreach ([
            'googletagmanager.com' => 'Google Tag Manager / gtag',
            'google-analytics.com' => 'Google Analytics',
            'connect.facebook.net' => 'Pixel da Meta',
            'static.hotjar.com'    => 'Hotjar',
            'clarity.ms'           => 'Microsoft Clarity',
            'analytics.tiktok.com' => 'TikTok',
        ] as $agulha => $nome) {
            $p = strpos($html, $agulha);
            if ($p !== false && ($medicao === null || $p < $medicao)) {
                $medicao = $p;
                $qual    = $nome;
            }
        }

        if ($medicao === null) {
            return [
                'estado'  => 'bom',
                'recado'  => 'A tag está instalada. Nenhuma tag de medição foi encontrada na home.',
                'detalhe' => 'Quando você acrescentar Google Ads, Analytics ou Pixel, '
                           . 'volte aqui e confira de novo — a ordem é o que importa.',
            ];
        }

        if ($nossa < $medicao) {
            return [
                'estado'  => 'bom',
                'recado'  => 'Ordem correta: o consentimento carrega antes de ' . $qual . '.',
                'detalhe' => 'O bloqueio está valendo. Confira também em aba anônima, '
                           . 'com o DevTools na aba Rede.',
            ];
        }

        return [
            'estado'  => 'ruim',
            'recado'  => $qual . ' está carregando ANTES do consentimento.',
            'detalhe' => 'O banner aparece, mas o rastreamento acontece antes de o visitante '
                       . 'decidir. Causas comuns: plugin de otimização adiando o JavaScript '
                       . '(exclua "opt.drcriativo.com.br" das opções de adiar e combinar), ou '
                       . 'a tag escrita à mão no header.php do tema, acima de wp_head().',
        ];
    }

    /**
     * Pergunta à plataforma se o identificador existe, está ativo e se este
     * domínio está autorizado a registrar consentimento.
     *
     * O resultado fica em transient por uma hora: é informação que muda pouco
     * e não vale bater no servidor a cada abertura da tela.
     */
    public static function verificarPainel(bool $forcar = false): array
    {
        $slug = DRCC_Tag::slug();
        if ($slug === '') {
            return ['ok' => false, 'situacao' => 'sem_slug', 'recado' => ''];
        }

        if (!$forcar) {
            $cache = get_transient(self::CACHE_VERIFICACAO);
            if (is_array($cache)) {
                return $cache;
            }
        }

        $url = DRCC_PLATAFORMA . '/api/verificar.php?' . http_build_query([
            's'      => $slug,
            'origem' => untrailingslashit(home_url()),
        ]);

        $r = wp_remote_get($url, [
            'timeout'    => 12,
            'user-agent' => 'DrCriativoConsent/' . DRCC_VERSAO,
        ]);

        if (is_wp_error($r)) {
            return [
                'ok'       => false,
                'situacao' => 'indisponivel',
                'recado'   => 'Não consegui falar com a plataforma agora: '
                            . $r->get_error_message(),
            ];
        }

        $dados = json_decode((string) wp_remote_retrieve_body($r), true);
        if (!is_array($dados)) {
            return [
                'ok'       => false,
                'situacao' => 'resposta_invalida',
                'recado'   => 'A plataforma respondeu algo que não entendi.',
            ];
        }

        set_transient(self::CACHE_VERIFICACAO, $dados, HOUR_IN_SECONDS);

        return $dados;
    }

    /* ---------------------------------------------------------------- *
     * Tela                                                              *
     * ---------------------------------------------------------------- */
    /**
     * Primeira tela de quem acabou de instalar (enquanto não há identificador).
     *
     * Quem instala um plugin de consentimento não sabe que precisa de uma
     * conta, nem onde está o identificador. Sem isto, a pessoa via uma caixa
     * de texto vazia pedindo "identificador do site" e desistia. Três passos,
     * na ordem, com o link do cadastro já preenchido com o domínio dela.
     */
    private static function primeirosPassos(): void
    {
        $host  = wp_parse_url(home_url(), PHP_URL_HOST) ?: '';
        $nome  = get_bloginfo('name');
        $criar = self::urlCadastro();
        $buscar = wp_nonce_url(
            admin_url('admin.php?page=drcriativo-consent&drcc_buscar=1'),
            'drcc_buscar'
        );
        $encontrado     = !empty($_GET['drcc_encontrado']);      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe a mensagem
        $naoEncontrado  = !empty($_GET['drcc_naoencontrado']);   // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe a mensagem
        ?>
        <div class="wrap drcc-tela">
          <div class="drcc-boasvindas">
            <?php echo self::cookieGrande(56); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML estatico da marca ?>
            <div>
              <h1>Bem-vindo ao Dr. Criativo Consent</h1>
              <p>O aviso de cookies que <strong>bloqueia de verdade</strong> — e guarda a prova de
                 cada escolha. Feito no Brasil, para a LGPD.</p>
            </div>
          </div>

          <p class="drcc-intro">São três passos, e em poucos minutos o aviso está no ar,
             segurando Google Analytics, pixels e anúncios até o visitante escolher.</p>

          <div class="drcc-passos">
            <div class="drcc-passo">
              <span class="drcc-num">1</span>
              <div>
                <h2>Criar a sua conta</h2>
                <p>É de graça, sem prazo e sem cartão: o plano Free cobre um site.
                   Abrimos o cadastro já com o endereço <code><?php echo esc_html($host) ?></code>
                   e o nome <code><?php echo esc_html($nome) ?></code> preenchidos.</p>
                <p>
                  <a class="button button-primary button-hero" href="<?php echo esc_url($criar) ?>" target="_blank" rel="noopener">
                    Criar conta grátis
                  </a>
                  <a class="button button-hero" href="<?php echo esc_url(DRCC_PLATAFORMA . '/entrar') ?>" target="_blank" rel="noopener">
                    Já tenho conta
                  </a>
                </p>
              </div>
            </div>

            <div class="drcc-passo">
              <span class="drcc-num">2</span>
              <div>
                <h2>Conectar o site</h2>
                <?php if ($encontrado): ?>
                  <div class="notice notice-success inline"><p>Site encontrado: o identificador foi salvo sozinho. 🎉</p></div>
                <?php elseif ($naoEncontrado): ?>
                  <div class="notice notice-warning inline"><p>Não achei um site com o domínio <code><?php echo esc_html($host) ?></code> na sua conta. Confira se ele já está em <strong>Meus sites</strong> no painel — ou cole o identificador abaixo.</p></div>
                <?php endif; ?>
                <p>Se você já criou a conta, o plugin descobre o identificador sozinho —
                   não precisa copiar nada do painel.</p>
                <p>
                  <a class="button button-primary" href="<?php echo esc_url($buscar) ?>">Buscar meu site automaticamente</a>
                </p>
                <p class="description">Ou, se preferir, cole o identificador curto (por exemplo <code>minhaloja</code>):</p>
                <form method="post" action="options.php">
                  <?php settings_fields('drcc'); ?>
                  <input type="text" name="drcc_slug" value="" class="regular-text code"
                         placeholder="identificador do site" autocomplete="off">
                  <?php submit_button('Salvar e continuar', 'secondary', 'submit', false); ?>
                </form>
              </div>
            </div>

            <div class="drcc-passo">
              <span class="drcc-num">3</span>
              <div>
                <h2>Conferir</h2>
                <p>Assim que você salvar, esta tela confere sozinha se o aviso está
                   carregando no site e se ele vem <strong>antes</strong> das tags de medição —
                   que é o que faz o bloqueio valer. Se algo estiver fora de ordem, a gente diz o que fazer.</p>
              </div>
            </div>
          </div>

          <p class="description" style="margin-top:20px">
            Dúvida? Fale com a gente em
            <a href="https://opt.drcriativo.com.br/" target="_blank" rel="noopener">opt.drcriativo.com.br</a>.
          </p>
          <?php echo self::assinatura(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML estatico da assinatura ?>
        </div>
        <?php
    }

    public static function tela(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $forcar = isset($_GET['drcc_reverificar'])
               && check_admin_referer('drcc_reverificar');

        $slug    = DRCC_Tag::slug();
        $painel  = $slug !== '' ? self::verificarPainel($forcar) : null;
        $ordem   = $slug !== '' ? self::verificarOrdem() : null;
        $preview = get_option('drcc_preview') === '1';
        if ($slug === '') {
            self::primeirosPassos();
            return;
        }
        ?>
        <div class="wrap">
          <h1 style="display:flex;align-items:center;gap:10px"><?php echo self::cookieGrande(30); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML estatico da marca ?> Dr. Criativo Consent</h1>
          <p class="description" style="max-width:760px;font-size:14px">
            As cores, os textos e a lista de cookies deste site são mantidos no
            painel da Dr. Criativo. Aqui entra apenas o identificador — mudou lá,
            muda aqui, sem tocar no site de novo.
          </p>

          <?php if ($slug !== ''): ?>
            <h2 style="margin-top:28px">Situação</h2>
            <table class="widefat" style="max-width:900px;margin-bottom:8px">
              <tbody>
                <tr>
                  <td style="width:190px"><strong>Cadastro no painel</strong></td>
                  <td><?php self::selo($painel['ok'] ?? false, (string) ($painel['recado'] ?? '')); ?></td>
                </tr>
                <tr>
                  <td><strong>Ordem das tags</strong></td>
                  <td>
                    <?php
                    self::selo(
                        ($ordem['estado'] ?? '') === 'bom',
                        (string) ($ordem['recado'] ?? ''),
                        ($ordem['estado'] ?? '') === 'indefinido'
                    );
                    ?>
                    <p class="description" style="margin:6px 0 0">
                      <?php echo esc_html((string) ($ordem['detalhe'] ?? '')) ?>
                    </p>
                  </td>
                </tr>
                <?php if ($preview): ?>
                <tr>
                  <td><strong>Modo conferência</strong></td>
                  <td>
                    <span style="color:#996800">ligado</span> — o banner só aparece
                    para quem abrir a URL com <code>?drcc_preview=1</code>.
                    Os visitantes não veem nada.
                  </td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>

            <p>
              <a class="button" href="<?php echo esc_url(wp_nonce_url(
                    admin_url('admin.php?page=drcriativo-consent&drcc_reverificar=1'),
                    'drcc_reverificar'
                 )) ?>">Verificar de novo</a>
              <span class="description" style="margin-left:8px">
                Depois de mexer em plugin de cache ou de tags, limpe o cache e verifique.
              </span>
            </p>
          <?php endif; ?>

          <?php self::secaoPaginas(); ?>

          <form method="post" action="options.php" style="margin-top:28px;max-width:760px">
            <?php settings_fields('drcc'); ?>

            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><label for="drcc_slug">Identificador do site</label></th>
                <td>
                  <input type="text" id="drcc_slug" name="drcc_slug" class="regular-text"
                         value="<?php echo esc_attr($slug) ?>" placeholder="exemplo">
                  <p class="description">
                    Está na tela do site, no painel da Dr. Criativo, na aba
                    <em>Instalação</em>. Só letras minúsculas, números e hífen.
                  </p>
                </td>
              </tr>

              <tr>
                <th scope="row">Modo conferência</th>
                <td>
                  <label>
                    <input type="checkbox" name="drcc_preview" value="1" <?php checked($preview); ?>>
                    Exibir o banner apenas com <code>?drcc_preview=1</code> na URL
                  </label>
                  <p class="description">
                    Para validar cores e lista de cookies em produção sem mostrar
                    ao visitante. <strong>Lembre de desligar</strong> — com isto
                    ligado, o site fica sem consentimento para o público.
                  </p>
                </td>
              </tr>

              <tr>
                <th scope="row"><label for="drcc_embeds">Vídeos e mapas</label></th>
                <td>
                  <?php $embeds = (string) get_option('drcc_embeds', '1'); ?>
                  <select id="drcc_embeds" name="drcc_embeds">
                    <option value="" <?php selected($embeds, ''); ?>>Carregar sempre (sem consentimento)</option>
                    <option value="teste" <?php selected($embeds, 'teste'); ?>>Testar: só com ?drcc_embeds=1 na URL</option>
                    <option value="1" <?php selected($embeds, '1'); ?>>Só carregar com consentimento (recomendado)</option>
                  </select>
                  <p class="description">
                    Vídeos do YouTube e mapas do Google incorporados gravam cookies do Google
                    assim que a página abre. Com a opção recomendada, quem ainda não aceitou vê
                    um quadro "clique para carregar", e o YouTube passa para o modo de
                    privacidade reforçada. Vale para os widgets de vídeo e de mapa do Elementor
                    e para qualquer &lt;iframe&gt; desses serviços. Limpe o cache depois de mudar.
                  </p>
                </td>
              </tr>

              <tr>
                <th scope="row"><label for="drcc_handles">Tags que ignoram o Consent Mode</label></th>
                <td>
                  <?php
                  /*
                   * O que o site carrega de verdade, reconhecido pelo catálogo
                   * (DRCC_TAGS_CONHECIDAS). Descobrir o identificador de uma tag
                   * na mão, no código-fonte da página, é trabalho que ninguém faz
                   * — então o plugin oferece o que já viu, com um clique.
                   */
                  $vistas   = (array) get_option('drcc_tags_vistas', []);
                  $jaBloq   = DRCC_Tag::handlesBloqueados();
                  $oferecer = [];
                  foreach ($vistas as $prefixo) {
                      if (isset(DRCC_TAGS_CONHECIDAS[$prefixo]) && !isset($jaBloq[$prefixo])) {
                          $oferecer[$prefixo] = DRCC_TAGS_CONHECIDAS[$prefixo];
                      }
                  }
                  ?>
                  <?php if ($oferecer): ?>
                    <div class="notice notice-info inline" style="margin:0 0 10px;padding:10px 12px">
                      <p style="margin:0 0 8px"><strong>Encontramos estas tags no seu site:</strong></p>
                      <?php foreach ($oferecer as $prefixo => [$nome, $cat]): ?>
                        <label style="display:block;margin:2px 0">
                          <input type="checkbox" class="drcc-sugerida" data-linha="<?php echo esc_attr($prefixo . ' = ' . $cat) ?>">
                          <?php echo esc_html($nome) ?>
                          <code><?php echo esc_html($prefixo) ?></code>
                          <span class="description">→ <?php echo esc_html($cat) ?></span>
                        </label>
                      <?php endforeach; ?>
                      <p class="description" style="margin:8px 0 0">
                        Marque as que devem esperar o consentimento e salve. Produtos Google
                        respeitam o Consent Mode sozinhos; marcar significa bloquear de vez,
                        que é mais rígido e mede menos.
                      </p>
                    </div>
                  <?php elseif ($vistas): ?>
                    <p class="description" style="margin:0 0 10px">
                      Nenhuma tag conhecida pendente: o que encontramos no site já está na lista abaixo.
                    </p>
                  <?php endif; ?>
                  <textarea id="drcc_handles" name="drcc_handles" rows="4" class="large-text code"
                            placeholder="pys = ads"><?php
                      // Ainda no bloqueio automático: mostra o que está valendo, para
                      // que salvar a tela mantenha exatamente o mesmo comportamento.
                      $lista = (string) get_option('drcc_handles', '');
                      if (trim($lista) === '' && !get_option('drcc_handles_revisado')) {
                          $lista = implode(PHP_EOL, array_map(static fn ($h, $c) => "$h = $c",
                              array_keys($jaBloq), $jaBloq));
                      }
                      echo esc_textarea($lista);
                  ?></textarea>
                  <p class="description">
                    Uma por linha, no formato <code>prefixo = categoria</code>.
                    Categorias: <code>functional</code>, <code>analytics</code>, <code>ads</code>.
                  </p>
                  <p class="description">
                    O Consent Mode v2 é padrão <strong>do Google</strong>, e só os produtos
                    Google obedecem. O Pixel da Meta não — se o site usa PixelYourSite,
                    acrescente <code>pys = ads</code>. Descubra o prefixo pelo
                    <code>id</code> da tag no código-fonte da página
                    (<code>id="pys-js"</code> → <code>pys</code>).
                  </p>
                </td>
              </tr>
            </table>

            <?php submit_button('Salvar'); ?>
          </form>

          <?php if ($slug !== ''): ?>
            <h2>Conferir por fora</h2>
            <p class="description">
              A verificação acima lê o HTML do servidor. Para ter certeza do que
              acontece no navegador do visitante, abra o site em aba anônima com
              o DevTools na aba Rede: <strong>antes de aceitar</strong> não pode
              haver requisição para <code>google-analytics.com</code>,
              <code>doubleclick.net</code> nem <code>facebook.com/tr</code>, nem
              cookie <code>_ga</code>, <code>_gcl_au</code> ou <code>_fbp</code>.
            </p>
          <?php endif; ?>
          <?php echo self::assinatura(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML estatico da assinatura ?>
        </div>
        <?php
    }

    /**
     * Páginas de política: o que já foi publicado a partir do painel, e os
     * botões de sincronizar e de ligar/desligar (DRCC_Paginas).
     */
    private static function secaoPaginas(): void
    {
        $base = admin_url('admin.php?page=drcriativo-consent');

        if (isset($_GET['drcc_paginas']) && check_admin_referer('drcc_paginas')) {
            $acao = sanitize_key(wp_unslash((string) $_GET['drcc_paginas']));
            if ($acao === 'ligar' || $acao === 'desligar') {
                update_option('drcc_paginas', $acao === 'ligar' ? '1' : '0', false);
                DRCC_Paginas::agendar();
            }
            if ($acao === 'ligar' || $acao === 'sincronizar') {
                DRCC_Paginas::sincronizar();
            }
        }

        $ligado = DRCC_Paginas::ligado();
        $st     = (array) get_option('drcc_paginas_status', []);
        $nomes  = ['privacidade' => 'Política de Privacidade', 'cookies' => 'Política de Cookies',
                   'termos' => 'Termos de Uso', 'trocas' => 'Trocas e Devoluções'];
        $link   = static fn (string $acao): string => wp_nonce_url(add_query_arg('drcc_paginas', $acao, $base), 'drcc_paginas');
        ?>
        <h2 style="margin-top:28px">Páginas de política</h2>
        <p class="description" style="max-width:760px">
          Quando o responsável pelo site aceita os documentos no painel da Dr. Criativo,
          o texto aceito é publicado aqui como página do WordPress, e o aviso de cookies
          passa a apontar para ela. Se já existir uma página no mesmo endereço, ela é
          atualizada — o texto antigo fica nas revisões da página.
        </p>
        <?php if (!$ligado): ?>
          <p><a class="button button-primary" href="<?php echo esc_url($link('ligar')); ?>">Ligar a publicação automática</a></p>
        <?php else: ?>
          <table class="widefat" style="max-width:900px;margin-bottom:8px">
            <tbody>
            <?php foreach ($nomes as $tipo => $nome):
                $p = $st['paginas'][$tipo] ?? null; ?>
              <tr>
                <td style="width:210px"><strong><?php echo esc_html($nome) ?></strong></td>
                <td>
                  <?php if ($p): ?>
                    <?php self::selo(true, 'Publicada · versão ' . $p['versao']); ?>
                    <a href="<?php echo esc_url((string) $p['url']) ?>" target="_blank" style="margin-left:8px">ver página</a>
                  <?php else: ?>
                    <span class="description">Aguardando o aceite no painel<?php echo $tipo === 'trocas' ? ' (só para loja virtual)' : '' ?>.</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <p>
            <a class="button" href="<?php echo esc_url($link('sincronizar')); ?>">Sincronizar agora</a>
            <a href="<?php echo esc_url($link('desligar')); ?>" style="margin-left:10px">Desligar</a>
            <?php if (!empty($st['em'])): ?>
              <span class="description" style="margin-left:10px">
                <?php echo esc_html((string) ($st['recado'] ?? '')) ?>
                Última conferência: <?php echo esc_html(wp_date('d/m/Y H:i', (int) $st['em'])) ?>.
              </span>
            <?php endif; ?>
          </p>
        <?php endif;
    }

    private static function selo(bool $ok, string $texto, bool $indefinido = false): void
    {
        $cor = $indefinido ? '#996800' : ($ok ? '#0a7d3e' : '#b3261e');
        $sim = $indefinido ? '—' : ($ok ? '✓' : '✕');
        printf(
            '<span style="color:%s;font-weight:600">%s</span> %s',
            esc_attr($cor),
            esc_html($sim),
            esc_html($texto)
        );
    }
}
