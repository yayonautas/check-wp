<?php
error_reporting(0);
// jump-go15.php
// versión 19/11/26
?>
<?php
    // necesario para multisites, renombrando el archivo como jump-go15.php

    $script = pathinfo(
    basename($_SERVER['SCRIPT_NAME']),
    PATHINFO_FILENAME);

    $at = strpos($script, '-go');
    if($at){
        $at = substr($script, $at+3) . '_';
    } else {$at = '';}

// se supone que el archivo está en una carpeta
require_once __DIR__ . '/../wp-config.php';

// necesario para multisites, renombrando el archivo como jump-go15.php
$table_prefix .= $at;

// la exportación es una descarga: tiene que salir antes que el HTML
if (($_GET['go'] ?? '') === 'exportar') {
    wp_exportar($table_prefix);
    exit;
}
?>

<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>check</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <!-- probar cambios en estilos -->
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono&family=IBM+Plex+Sans:wght@400;500&family=Newsreader:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="styles.css">

</head>
<body>
<article>


<?php

$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
// se resuelve por fin el problema de los charset
$conn -> set_charset("utf8");

if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}

// el título
$accion = $_GET['go'] ?? 'posts';
echo '<h1>> ' . wp_blogname($conn, $table_prefix) . '/' . $accion . '</h1>';

?>

<!-- muestra el menú -->
<form class="actions" method="get" action="">
  <button type="submit" name="go" value="posts">posts</button>
  <button type="submit" name="go" value="errores">errores</button>
  <button type="submit" name="go" value="category">category</button>
  <button type="submit" name="go" value="tags">tags</button>
  <button type="submit" name="go" value="jump">jump</button>
  <button type="submit" name="go" value="exportar">exportar</button>
</form>

<?php
// muestra el menú
$accion = $_GET['go'] ?? 'posts';


switch ($accion) {
    case 'terms':
        wp_terms($conn, $table_prefix);
        break;

    case 'posts':
        wp_posts($conn, $table_prefix);
        break;
    case 'errores':
        wp_errores($conn, $table_prefix);
        break;
    case 'category':
        categoria($conn, $table_prefix,'category');
        break;
    case 'tags':
        categoria($conn, $table_prefix,'post_tag');
        break;
    case 'jump_':
        wp_jump($conn, $table_prefix);
        break;
    case 'jump':
        header('Location: ../jump.php'); exit;
        break;
    default:
        wp_posts($conn, $table_prefix);
        break;
}


//wp_terms($conn);
//categoria($conn,'category');
//categoria($conn,'post_tag');
//wp_posts($conn);
//wp_posts_array($conn);
//jump($conn);

//cerrar la conexión
$conn->close();

// **************************************************************************

//lista errores
function wp_errores($conn, $prefijo){
    
$sql = "SELECT post_title, post_name, ID, guid, post_type 
    FROM `" . $prefijo . "posts` 
    WHERE post_type='post' and post_name != ' ' 
    ORDER BY ID DESC";
    
  $result = $conn->query($sql);
    
if ($result->num_rows > 0) {
    
    $errores = 0;
    $wp_siteurl = wp_siteurl($conn, $prefijo);

    while($row = $result->fetch_assoc()) {

        // calcula el final del guid para poder compararlo con el ID
        $desde = strpos($row['guid'], '?p=');
        $zid = substr($row['guid'], $desde + 3);

        if ($zid != $row['ID']){
            
            $errores = $errores + 1;
            
            $url_new = "<a href='" . $wp_siteurl . "?p=" . $row['ID'] . "'>"  
                . $row['ID']
                . " : "
                . $row['post_title']
                . "</a> ";

            $url_old = "<a href='" . $row['guid'] . "'>"  
                . substr($row['guid'], 8)
                . "</a> ";

        
      $enlace = $url_new . $url_old . " <br> ";
      echo $enlace;
        } 
        
    }

 } else {
    echo "No se encontraron registros.";
}

echo "<h1>" . $errores . " errores</h1>";

}



// **************************************************************************

// consulta la tabla wp_posts
// escribe una lista con los enlaces y algunos datos útiles
// solamente si tienen la fila 'visita: '
function wp_posts($conn, $prefijo){
    

$wp_siteurl = wp_siteurl($conn, $prefijo);
    
$sql = "SELECT post_title, post_name, ID, guid, post_type, post_content 
    FROM `" . $prefijo . "posts` 
    WHERE post_type='post' and post_name != ' ' 
    ORDER BY ID DESC";
    
  $result = $conn->query($sql);
    
if ($result->num_rows > 0) {
    
    $errores = 0;
    $wp_siteurl = wp_siteurl($conn, $prefijo);
    wp_url($conn, $prefijo);


    while($row = $result->fetch_assoc()) {

        // calcula el final del guid para poder compararlo con el ID
        $desde = strpos($row['guid'], '?p=');
        $zid = substr($row['guid'], $desde + 3);

        if ($zid != $row['ID']) 
            $errores = $errores + 1;
        
        $desde = strpos($row['post_content'],'visita: <a href=');        
        if($desde){
            $hasta = strpos($row['post_content'],'>',  $desde);
            $url = substr($row['post_content'], $desde + 17, $hasta - $desde - 18);
            
        } else { $url = '';}
        
        //

        if($url=='')
            $url = "#";

        $url_post = "<a href='" . $wp_siteurl . "?p=" . $row['ID'] . "'>"  
            . $row['post_title']
            . "</a> ";

        $url_txt = pp_acorta_url($url);
        $url_link = "<a href='" . $url . "'>"  
            . $url_txt
            . "</a> ";
        
        $enlace = $url_post . $url_link . " <br> ";

        echo $enlace;


    }

 } else {
    echo "No se encontraron registros.";
}

echo "<h1>" . $result->num_rows . " entradas, " . $errores . " errores</h1>";

}


// ****************************
// consulta la tabla wp_terms
// escribe una lista con los términos y su número de índice
function wp_terms($conn, $prefijo){
    
  echo "<h1>wp_terms: name, [term_id], ". date('h:i:s', time()). "</h1>";

  $sql = "SELECT term_id,name,slug 
    FROM `" . $prefijo . "terms`"; 

  $result = $conn->query($sql);

if ($result->num_rows > 0) {

    while($row = $result->fetch_assoc()) {
        $enlace = "<a href=https://pepesegura.es/tags/" . $row['slug'] . ">"  
       . $row['term_id'] . " | "
        . $row['name'] . " | " 
        . $row['slug']
        . "</a> ";
      echo $enlace;
    }

 } else {
    echo "No se encontraron registros.";
}

}

// consulta la tabla wp_posts
// crea un array con los números 
// escribe una lista con los enlaces y algunos datos útiles
function wp_posts_array($conn){
    
  echo "<h1>wp_terms: name, [term_id] ". date('h:i:s', time()). "</h1>";


//$sql = "SELECT ID, post_title, post_name, guid, post_type, post_content FROM `wppi_posts` WHERE post_type='post' and post_name != ' '";

    // una consulta para llenar el array
    $sql = "SELECT ID, guid, post_type, post_content FROM `wppi_posts` WHERE post_type='post' and post_name != ' '";

    $result = $conn->query($sql);

if ($result->num_rows > 0) {

    $posts_array = array();
    while($row = $result->fetch_assoc()) {
        
        $posts_array[] = $row['ID'];
        echo "<p>" . $row['ID'] . " : " . $row['guid'];
    }
    
    $random = rand(0,count($posts_array));
    echo "<p>entradas = " . count($posts_array);
    echo "<p>resultado = " . $posts_array[$random];
    echo "<p>";

 } else {
    echo "No se encontraron registros.";
}

    $sql = "SELECT ID, guid, post_content FROM `wppi_posts` WHERE ID =" . $posts_array[$random];
    $result = $conn->query($sql);

if ($result->num_rows > 0) {

    while($row = $result->fetch_assoc()) {
        
        $desde = strpos($row['post_content'],'visita: <a href=');
        
        // si no se encuentra el enlace 
        if($desde){
            $hasta = strpos($row['post_content'],'>',  $desde);
            $url = substr($row['post_content'], $desde + 16, $hasta - $desde - 16);
            
        } else { $url = '';}
        
        //

        if($url!=''){
      
      $enlace = "<a href='" . $row['guid'] . "'>"  
        . 'name: '.$row['post_name'] . ' '
        . '| url: '. $url . ' '
        . "</a> ";
      echo $enlace;
        }
    }

 } else {
    echo "No se encontraron registros.";
}

}


// funcion original que aprovecha las tablas de YOAST SEO
function categoria($conn, $prefijo, $sub_type){
    
    $sql = "SELECT object_id, object_type, object_sub_type, permalink, breadcrumb_title
            FROM `" . $prefijo . "yoast_indexable` 
        WHERE object_sub_type= '$sub_type' 
        ORDER BY `permalink` ASC ";

    $result = $conn->query($sql);


    if ($result->num_rows > 0) {

    while($row = $result->fetch_assoc()) {
      $enlace = "<a href='" . $row["permalink"] . "'>" . $row["breadcrumb_title"] . "</a>";
      echo $enlace;
    }

    } else {
    echo "No se encontraron registros.";
    }

}


// consulta la tabla wp_posts
// escribe una lista con los enlaces y algunos datos útiles
// solamente si tienen la fila 'visita: '

function wp_jump($conn, $prefijo){

$sql = "SELECT post_title, post_name, ID, guid, post_type, post_content 
FROM `" . $prefijo . "posts` 
WHERE post_type='post' and post_name != ' ' 
ORDER BY `ID` DESC";
    

$result = $conn->query($sql);

    
if ($result->num_rows > 0) {

    while($row = $result->fetch_assoc()) {
        
        $desde = strpos($row['post_content'],'visita: <a href=');
        
        // si no se encuentra el enlace 
        if($desde){
            $hasta = strpos($row['post_content'],'>',  $desde);
            $url = substr($row['post_content'], $desde + 17, $hasta - $desde - 18);
            
        } else { $url = '';}
        
        //

        if($url!='') {

          $enlace = "<a href='" . $url . "'>"  
            . $row['ID'] . ' | '
            . $url . ' | '
            . $row['post_title'] . ' '
            . "</a> ";
          echo $enlace;
        }
    }

 } else {
    echo "No se encontraron registros.";
}

}


?>
</article>
   <footer>© 2026 · Hecho con HTML y CSS</footer>

</body>
</html>


<?php

// busca la url del blog
function wp_blogname($conn, $prefijo){
    $sql = "SELECT option_name, option_value
    FROM `" . $prefijo . "options`
    WHERE option_name='blogname' "; 

    $result = $conn->query($sql);
    while($row = $result->fetch_assoc()) {
        $resultado = $row['option_value'];
    }
return $resultado;
}

// busca la url del blog
function wp_siteurl($conn, $prefijo){
    $sql = "SELECT option_name, option_value
    FROM `" . $prefijo . "options`
    WHERE option_name='siteurl' "; 

    $result = $conn->query($sql);
    while($row = $result->fetch_assoc()) {
        $resultado = $row['option_value'];
    }
return $resultado;
}

function wp_url($conn, $prefijo){
    $wp_siteurl = wp_siteurl($conn, $prefijo);
    $wp_blogname = wp_blogname($conn, $prefijo);
    $enlace = "<a href='" . $wp_siteurl . "'>> "  
        . $wp_blogname
        . "</a> ";
    echo $enlace;
    }

// acorta el texto de una url demasiado larga
function pp_acorta_url($url){
    $len = strlen($url);
    if ($len > 50) {
        $url = substr($url,0,35) . "[...]" . substr($url,$len-10,10);
    }
    return $url;
}

// **************************************************************************

// descarga un JSON con los enlaces 'visita: ' de las entradas publicadas
// para importarlo en blogroll (Ajustes > Importar enlaces)
function wp_exportar($prefijo){

    $conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    $conn->set_charset("utf8mb4");

    $etiquetas = wp_etiquetas_por_post($conn, $prefijo);
    $enlaces = array();
    $entradas = array();

    $sql = "SELECT ID, post_title, post_content, post_date_gmt
        FROM `" . $prefijo . "posts`
        WHERE post_type='post' and post_status='publish'
        ORDER BY ID DESC";

    $result = $conn->query($sql);

    while($row = $result->fetch_assoc()) {
        $tags = $etiquetas[$row['ID']] ?? array();
        $entrada = pp_texto($row['post_title']);

        foreach (pp_enlaces_visita($row['post_content']) as $visita) {
            $url = $visita['url'];

            // blogroll guarda cada url una sola vez: si se repite, junta las etiquetas
            if (isset($enlaces[$url])) {
                $enlaces[$url]['tags'] = array_values(array_unique(
                    array_merge($enlaces[$url]['tags'], $tags)));
                $entradas[$url][] = $entrada;
                continue;
            }

            $enlaces[$url] = array(
                'url' => $url,
                'title' => $visita['titulo'] !== '' ? $visita['titulo'] : $entrada,
                'description' => '',
                'tags' => $tags,
                'is_public' => true,
                'created_at' => str_replace(' ', 'T', $row['post_date_gmt']) . 'Z',
            );
            $entradas[$url] = array($entrada);
        }
    }

    // la descripción son los títulos de las entradas donde aparece el enlace,
    // uno por línea, sin repetir el título del enlace
    foreach ($enlaces as $url => $enlace) {
        $enlaces[$url]['description'] = implode("\n",
            array_unique(array_diff($entradas[$url], array($enlace['title'], ''))));
    }

    $blog = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(wp_blogname($conn, $prefijo))), '-');
    $conn->close();

    // descarta cualquier salida anterior para no estropear el JSON
    while (ob_get_level()) ob_end_clean();

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="blogroll-' . $blog . '-' . date('Y-m-d') . '.json"');
    header('Cache-Control: no-store');
    echo json_encode(array('bookmarks' => array_values($enlaces)),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

// devuelve las categorías y etiquetas de cada entrada: [ID => [etiqueta, ...]]
function wp_etiquetas_por_post($conn, $prefijo){

    $sql = "SELECT r.object_id, t.name
        FROM `" . $prefijo . "term_relationships` r
        JOIN `" . $prefijo . "term_taxonomy` x ON x.term_taxonomy_id = r.term_taxonomy_id
        JOIN `" . $prefijo . "terms` t ON t.term_id = x.term_id
        WHERE x.taxonomy IN ('category', 'post_tag')
        ORDER BY x.taxonomy, t.name";

    $result = $conn->query($sql);
    $etiquetas = array();

    while($row = $result->fetch_assoc()) {
        // blogroll separa las etiquetas por espacios y comas: 'diseño web' pasa a 'diseño-web'
        $tag = mb_strtolower(preg_replace('/[\s,]+/u', '-', pp_texto($row['name'])), 'UTF-8');
        if ($tag !== '' && !in_array($tag, $etiquetas[$row['object_id']] ?? array(), true))
            $etiquetas[$row['object_id']][] = $tag;
    }

    return $etiquetas;
}

// busca en el contenido todos los 'visita: <a href="url">título</a>'
function pp_enlaces_visita($contenido){

    $patron = '~visita:(?:\s|&nbsp;)*<a\s[^>]*?href=(["\'])(.*?)\1[^>]*>(.*?)</a>~is';
    preg_match_all($patron, $contenido, $visitas, PREG_SET_ORDER);

    $enlaces = array();
    foreach ($visitas as $visita) {
        $url = pp_texto($visita[2]);
        if ($url !== '')
            $enlaces[] = array('url' => $url, 'titulo' => pp_texto($visita[3]));
    }
    return $enlaces;
}

// quita las marcas HTML y convierte las entidades (&amp; => &)
function pp_texto($html){
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

?>
