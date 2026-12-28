<?php
/**
 * Plugin Name: Enlaces para Blogroll
 * Description: Lista los enlaces «visita:» de las entradas, los exporta para Blogroll y recuerda cuáles ya se han exportado.
 * Version: 1.1.0
 * Requires at least: 5.9
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

// opción con los enlaces ya exportados: [md5(url) => fecha Unix]
const EBR_OPCION = 'enlaces_blogroll_exportados';
const EBR_PAGINA = 'enlaces-blogroll';
const EBR_PERMISO = 'manage_options';
const EBR_POR_PAGINA = 100;
// blogroll importa como mucho 5000 enlaces por archivo
const EBR_MAX_ARCHIVO = 5000;

add_action('admin_menu', 'ebr_menu');
add_action('admin_post_enlaces_blogroll', 'ebr_procesar');

function ebr_menu() {
    add_management_page('Enlaces para Blogroll', 'Enlaces Blogroll', EBR_PERMISO, EBR_PAGINA, 'ebr_pagina');
}

// **************************************************************************
// datos

// enlaces de las entradas publicadas y sin contraseña, sin repetir url:
// [md5(url) => [url, titulo, tags, fecha, entradas => [ID => título]]]
function ebr_enlaces() {
    global $wpdb;

    $posts = $wpdb->get_results(
        "SELECT ID, post_title, post_content, post_date_gmt
        FROM {$wpdb->posts}
        WHERE post_type = 'post' AND post_status = 'publish' AND post_password = ''
        AND post_content LIKE '%visita:%'
        ORDER BY post_date DESC, ID DESC"
    );
    update_object_term_cache(wp_list_pluck($posts, 'ID'), 'post');

    $enlaces = array();
    foreach ($posts as $post) {
        $visitas = ebr_visitas($post->post_content);
        if (!$visitas) continue;

        $tags = ebr_tags((int) $post->ID);
        $titulo_post = ebr_texto($post->post_title);

        foreach ($visitas as $visita) {
            $clave = md5($visita['url']);
            if (isset($enlaces[$clave])) {
                $enlaces[$clave]['tags'] = array_values(array_unique(array_merge($enlaces[$clave]['tags'], $tags)));
            } else {
                $enlaces[$clave] = array(
                    'url' => $visita['url'],
                    'titulo' => $visita['titulo'] !== '' ? $visita['titulo'] : $titulo_post,
                    'tags' => $tags,
                    'fecha' => $post->post_date_gmt,
                    'entradas' => array(),
                );
            }
            $enlaces[$clave]['entradas'][(int) $post->ID] = $titulo_post;
        }
    }
    return $enlaces;
}

// busca en el contenido todos los 'visita: <a href="url">título</a>'
function ebr_visitas($contenido) {
    $patron = '~visita:(?:\s|&nbsp;)*<a\s[^>]*?href=(["\'])(.*?)\1[^>]*>(.*?)</a>~is';
    preg_match_all($patron, $contenido, $visitas, PREG_SET_ORDER);

    $enlaces = array();
    foreach ($visitas as $visita) {
        $url = ebr_texto($visita[2]);
        // blogroll solo admite direcciones web
        if (preg_match('~^https?://~i', $url))
            $enlaces[] = array('url' => $url, 'titulo' => ebr_texto($visita[3]));
    }
    return $enlaces;
}

// categorías y etiquetas de la entrada; blogroll las separa por espacios
// y comas, así que 'Diseño Web' pasa a 'diseño-web'
function ebr_tags($post_id) {
    $tags = array();
    foreach (array('category', 'post_tag') as $taxonomia) {
        $terminos = get_the_terms($post_id, $taxonomia);
        if (!is_array($terminos)) continue;
        foreach ($terminos as $termino) {
            $tag = mb_strtolower(preg_replace('/[\s,]+/u', '-', ebr_texto($termino->name)), 'UTF-8');
            if ($tag !== '') $tags[] = $tag;
        }
    }
    return array_values(array_unique($tags));
}

// títulos de las entradas donde aparece el enlace, uno por línea;
// se salta los que ya son el título del enlace
function ebr_descripcion($enlace) {
    return implode("\n", array_unique(array_diff($enlace['entradas'], array($enlace['titulo'], ''))));
}

// quita las marcas HTML y convierte las entidades (&amp; => &)
function ebr_texto($html) {
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function ebr_exportados() {
    $exportados = get_option(EBR_OPCION, array());
    return is_array($exportados) ? $exportados : array();
}

// **************************************************************************
// acciones: exportar y marcar

function ebr_procesar() {
    if (!current_user_can(EBR_PERMISO)) wp_die('No tienes permiso para hacer esto.', '', array('response' => 403));
    check_admin_referer('enlaces_blogroll');

    $operacion = sanitize_key($_POST['operacion'] ?? '');
    $marcados = array_map('sanitize_key', array_filter((array) ($_POST['enlaces'] ?? array()), 'is_string'));
    $enlaces = ebr_enlaces();
    $exportados = ebr_exportados();
    $seleccion = array_intersect_key($enlaces, array_flip($marcados));

    switch ($operacion) {
        case 'exportar_pendientes':
            ebr_descargar(array_diff_key($enlaces, $exportados), $exportados);
            break;
        case 'exportar_todos':
            ebr_descargar($enlaces, $exportados);
            break;
        case 'exportar_seleccion':
            ebr_descargar($seleccion, $exportados);
            break;
        case 'marcar':
            // conserva la fecha de los que ya estaban exportados
            update_option(EBR_OPCION, $exportados + array_fill_keys(array_keys($seleccion), time()), false);
            break;
        case 'desmarcar':
            update_option(EBR_OPCION, array_diff_key($exportados, $seleccion), false);
            break;
        default:
            ebr_volver('');
    }
    ebr_volver($seleccion ? 'guardado' : 'vacio');
}

// envía el JSON, apunta los enlaces como exportados y termina
function ebr_descargar($enlaces, $exportados) {
    if (!$enlaces) ebr_volver('vacio');
    $enlaces = array_slice($enlaces, 0, EBR_MAX_ARCHIVO, true);

    $bookmarks = array();
    foreach ($enlaces as $enlace) {
        $bookmarks[] = array(
            'url' => $enlace['url'],
            'title' => $enlace['titulo'],
            'description' => ebr_descripcion($enlace),
            'tags' => $enlace['tags'],
            'is_public' => true,
            'created_at' => str_replace(' ', 'T', $enlace['fecha']) . 'Z',
        );
    }
    $json = wp_json_encode(array('bookmarks' => $bookmarks),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) wp_die('No se pudo preparar el archivo.');

    update_option(EBR_OPCION, array_fill_keys(array_keys($enlaces), time()) + $exportados, false);

    $blog = sanitize_title(ebr_texto(get_option('blogname')));
    while (ob_get_level()) ob_end_clean();
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="blogroll-' . $blog . '-' . wp_date('Y-m-d') . '.json"');
    echo $json;
    exit;
}

function ebr_volver($aviso) {
    $estado = ebr_estado($_POST['estado'] ?? '');
    wp_safe_redirect(ebr_url(array_filter(array('estado' => $estado, 'aviso' => $aviso))));
    exit;
}

// **************************************************************************
// la página: Herramientas > Enlaces Blogroll

function ebr_url($args = array()) {
    return add_query_arg(array('page' => EBR_PAGINA) + $args, admin_url('tools.php'));
}

function ebr_estado($valor) {
    return in_array($valor, array('pendientes', 'exportados'), true) ? $valor : '';
}

function ebr_pagina() {
    $enlaces = ebr_enlaces();
    $exportados = ebr_exportados();
    $estado = ebr_estado($_GET['estado'] ?? '');

    $listas = array(
        '' => $enlaces,
        'pendientes' => array_diff_key($enlaces, $exportados),
        'exportados' => array_intersect_key($enlaces, $exportados),
    );
    $nombres = array('' => 'Todos', 'pendientes' => 'Pendientes', 'exportados' => 'Exportados');
    $avisos = array(
        'guardado' => array('success', 'Cambios guardados.'),
        'vacio' => array('warning', 'No había ningún enlace que tratar.'),
    );
    $aviso = $avisos[sanitize_key($_GET['aviso'] ?? '')] ?? null;

    $paginas = max(1, (int) ceil(count($listas[$estado]) / EBR_POR_PAGINA));
    $pagina = min($paginas, max(1, absint($_GET['paged'] ?? 1)));
    $filas = array_slice($listas[$estado], ($pagina - 1) * EBR_POR_PAGINA, EBR_POR_PAGINA, true);
    ?>
    <div class="wrap">
      <h1>Enlaces para Blogroll</h1>
      <?php if ($aviso): ?>
        <div class="notice notice-<?php echo esc_attr($aviso[0]); ?> is-dismissible"><p><?php echo esc_html($aviso[1]); ?></p></div>
      <?php endif; ?>
      <p>Enlaces «visita:» de las entradas publicadas. Descarga el archivo y súbelo en Blogroll, en Ajustes &gt; Importar enlaces.</p>

      <ul class="subsubsub">
        <?php foreach ($nombres as $clave => $nombre): ?>
          <li><a href="<?php echo esc_url(ebr_url(array_filter(array('estado' => $clave)))); ?>"<?php if ($clave === $estado) echo ' class="current" aria-current="page"'; ?>><?php echo esc_html($nombre); ?> <span class="count">(<?php echo count($listas[$clave]); ?>)</span></a><?php if ($clave !== 'exportados') echo ' |'; ?></li>
        <?php endforeach; ?>
      </ul>

      <form id="ebr-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="clear:both">
        <input type="hidden" name="action" value="enlaces_blogroll">
        <input type="hidden" name="estado" value="<?php echo esc_attr($estado); ?>">
        <?php wp_nonce_field('enlaces_blogroll'); ?>

        <p>
          <button class="button button-primary" name="operacion" value="exportar_pendientes"<?php disabled(!$listas['pendientes']); ?>>Exportar pendientes (<?php echo count($listas['pendientes']); ?>)</button>
          <button class="button" name="operacion" value="exportar_todos"<?php disabled(!$enlaces); ?>>Exportar todos</button>
        </p>
        <p>
          Seleccionados:
          <button class="button" name="operacion" value="exportar_seleccion">Exportar</button>
          <button class="button" name="operacion" value="marcar">Marcar como exportados</button>
          <button class="button" name="operacion" value="desmarcar">Marcar como pendientes</button>
        </p>

        <table class="wp-list-table widefat striped">
          <thead>
            <tr>
              <td class="manage-column column-cb check-column"><input type="checkbox" aria-label="Seleccionar todos"></td>
              <th scope="col">Enlace</th>
              <th scope="col">Entrada</th>
              <th scope="col">Etiquetas</th>
              <th scope="col">Exportado</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$filas): ?>
              <tr><td colspan="5">No hay enlaces en esta lista.</td></tr>
            <?php endif; ?>
            <?php foreach ($filas as $clave => $enlace): ?>
              <tr>
                <th scope="row" class="check-column"><input type="checkbox" name="enlaces[]" value="<?php echo esc_attr($clave); ?>" aria-label="<?php echo esc_attr('Seleccionar ' . $enlace['titulo']); ?>"></th>
                <td style="overflow-wrap:anywhere"><strong><?php echo esc_html($enlace['titulo']); ?></strong><br><a href="<?php echo esc_url($enlace['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($enlace['url']); ?></a></td>
                <td>
                  <?php foreach ($enlace['entradas'] as $id => $titulo): ?>
                    <a href="<?php echo esc_url(get_permalink($id)); ?>"><?php echo esc_html($titulo !== '' ? $titulo : '#' . $id); ?></a><br>
                  <?php endforeach; ?>
                </td>
                <td><?php echo esc_html(implode(', ', $enlace['tags'])); ?></td>
                <td><?php echo isset($exportados[$clave]) ? esc_html(wp_date('d/m/Y H:i', (int) $exportados[$clave])) : 'Pendiente'; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </form>

      <?php if ($paginas > 1): ?>
        <div class="tablenav"><div class="tablenav-pages"><?php
          echo wp_kses_post(paginate_links(array(
              'base' => ebr_url(array_filter(array('estado' => $estado))) . '%_%',
              'format' => '&paged=%#%',
              'current' => $pagina,
              'total' => $paginas,
          )));
        ?></div></div>
      <?php endif; ?>
    </div>

    <script>
    // descarga el archivo sin salir de la página y la recarga para actualizar el estado
    document.getElementById('ebr-form').addEventListener('submit', async (e) => {
      const boton = e.submitter;
      if (!boton || !boton.value.startsWith('exportar')) return;
      e.preventDefault();
      const datos = new FormData(e.target);
      datos.append('operacion', boton.value);
      boton.disabled = true;
      try {
        // getAttribute: el campo oculto «action» tapa la propiedad form.action
        const res = await fetch(e.target.getAttribute('action'), { method: 'POST', body: datos });
        const nombre = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') || '');
        if (!res.ok) throw new Error(res.status);
        if (!nombre) { location.href = res.url; return; }
        const url = URL.createObjectURL(await res.blob());
        const a = document.createElement('a');
        a.href = url;
        a.download = nombre[1];
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => location.reload(), 500);
      } catch (error) {
        boton.disabled = false;
        alert('No se pudo descargar el archivo. Recarga la página e inténtalo de nuevo.');
      }
    });
    </script>
    <?php
}
