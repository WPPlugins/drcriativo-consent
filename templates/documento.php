<?php
/**
 * Modelo das políticas publicadas pelo Dr. Criativo Consent.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTE ARQUIVO EXISTE
 *
 * O texto da política é publicado como conteúdo puro da página. Só que sites
 * com Elementor (Theme Builder) podem ter um modelo cobrindo "singular" que
 * não imprime o conteúdo — e aí a política inteira some, sobrando o título.
 *
 * Este modelo é o da própria página: cabeçalho do site, o texto, rodapé. Com
 * ele, o Elementor Pro não assume a página (ele respeita `_wp_page_template`
 * quando não é "default") e o texto aparece em qualquer tema.
 *
 * A LARGURA
 *
 * A largura "encaixotada" do site costuma vir do container do Elementor — que
 * não existe numa página de fora dele. Então a caixa é feita aqui: 1140px por
 * padrão (o mesmo padrão do Elementor), ou a largura configurada no site,
 * quando dá para ler. O visual segue as classes do template de post do tema
 * (site-main, page-header, page-content), para herdar tipografia e margens.
 * ---------------------------------------------------------------------------
 *
 * @package drcriativo-consent
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Largura da caixa. O Elementor guarda a largura do container nas
 * configurações do site; quando não há valor (o padrão) ou o Elementor não
 * está por perto, fica 1140px, que é o próprio padrão dele.
 */
$drcc_largura = 1140;
if (class_exists('\Elementor\Plugin') && \Elementor\Plugin::$instance) {
    $drcc_km  = \Elementor\Plugin::$instance->kits_manager ?? null;
    $drcc_kit = $drcc_km ? $drcc_km->get_active_kit() : null;
    if ($drcc_kit) {
        $drcc_definida = $drcc_kit->get_settings('container_width');
        $drcc_numero   = is_array($drcc_definida) ? ($drcc_definida['size'] ?? null) : $drcc_definida;
        if (is_numeric($drcc_numero) && (int) $drcc_numero >= 600 && (int) $drcc_numero <= 2000) {
            $drcc_largura = (int) $drcc_numero;
        }
    }
}

/** Filtro para quem quiser ajustar a largura sem editar este arquivo. */
$drcc_largura = (int) apply_filters('drcc_documento_largura', $drcc_largura);

get_header();
?>

<style>
    .drcc-documento-caixa {
        max-width: <?php echo (int) $drcc_largura; ?>px;
        margin-inline: auto;
    }
</style>

<?php
while (have_posts()) :
    the_post();
    ?>
    <main id="content" <?php post_class('site-main'); ?>>
        <div class="drcc-documento-caixa">
            <div class="page-header">
                <?php the_title('<h1 class="entry-title">', '</h1>'); ?>
            </div>
            <div class="page-content entry-content">
                <?php the_content(); ?>
            </div>
        </div>
    </main>
    <?php
endwhile;

get_footer();
