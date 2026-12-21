<?php
require '../config/conn.php';

$isAjax = isset($_GET['ajax']);
$tabla_usv = 'limpiezasig.id_CatalogoUsv_INEGI_agrupado'; 
$p = isset($_GET['p']) ? (int)$_GET['p'] : 1;
if ($p < 1) $p = 1;
$limit = 10;
$offset = ($p - 1) * $limit;
$resTotal = mysqli_query($conn, "SELECT COUNT(*) FROM $tabla_usv");
$totalPuma = $resTotal->fetch_column();
$paginasPuma = ceil($totalPuma / $limit);
$resPuma = mysqli_query($conn, "SELECT despecov, despveg FROM $tabla_usv LIMIT $limit OFFSET $offset");

if ($isAjax) {
    while($f = mysqli_fetch_assoc($resPuma)) {
        echo "<tr><td>".htmlspecialchars($f['despecov'])."</td><td>".htmlspecialchars($f['despveg'])."</td></tr>";
    }
    echo "---SPLIT---";
    ?>
    <a href="#" class="pag-link btn-paginador" data-page="1"><i class="fa fa-angle-double-left"></i></a>
    
    <?php 
    $rango = 2; 
    $inicio = max(1, $p - $rango);
    $fin = min($paginasPuma, $p + $rango);
    for($i = $inicio; $i <= $fin; $i++): ?>
        <a href="#" class="pag-link btn-paginador <?= ($i == $p) ? 'active' : '' ?>" data-page="<?= $i ?>"><?= $i ?></a>
    <?php endfor; ?>
    
    <a href="#" class="pag-link btn-paginador" data-page="<?= $paginasPuma ?>"><i class="fa fa-angle-double-right"></i></a>
    <?php
    exit; 
}

if (isset($_GET['download_anexo3'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Anexo3_Catalogo_USV.csv"');
    $out = fopen('php://output', 'w+');
    fputcsv($out, ['clasesusvseries', 'usvseries']);
    $res = mysqli_query($conn, "SELECT despecov, despveg FROM $tabla_usv ORDER BY despecov ASC");
    while($f = mysqli_fetch_assoc($res)) fputcsv($out, $f);
    fclose($out);
    exit;
}
require '../includes/Diccionario.php';
$insDicc = new Diccionario();
$dic = $insDicc->mostrarDatos($url);

$terminosDescargables = [];
if ($xmlRaw) {
    $xmlData = simplexml_load_string($xmlRaw);
    $datos = []; $siguiente = []; $inicio = "";
    foreach ($xmlData->snibTerm as $term) {
        $id = (string)$term->fieldid;
        $despuesDe = (string)$term->ordenTabla->after;
        if ((string)$term->downloadGeoportal === 'true' || (string)$term->downloadSnib === 'true') {
            $datos[$id] = [
                'id' => $id, 'datatype' => (string)$term->datatype,
                'downloadGeoportal' => (string)$term->downloadGeoportal,
                'downloadSnib' => (string)$term->downloadSnib, 
                'dwcField' => (string)$term->dwcField
            ];
            if (!$despuesDe) $inicio = $id;
            else $siguiente[$despuesDe] = $id;
        }
    }
    while ($inicio) {
        $terminosDescargables[] = $datos[$inicio];
        $inicio = $siguiente[$inicio] ?? null;
    }
}
$secciones = ['dataRules' => 'Reglas:', 'syntaxRules' => 'Reglas de sintaxis:', 'infoRules' => 'Reglas de información:'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Diccionario SNIB</title>
    <link rel="stylesheet" href="../public/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-okaidia.min.css">
    <style>
    pre[class*="language-"], 
    pre[class*="language-"] code, 
    pre[class*="language-"] span,
    pre[class*="language-"] .token {
        text-decoration: none !important;
        border-bottom: none !important;
        border: none !important;
        box-shadow: none !important;
        background-image: none !important;
    }

     #anexo-3 { position: relative; min-height: 200px; transition: opacity 0.3s; }
    .loading-overlay {
        position: absolute; top: 0; left: 0; width: 100%; height: 100%;
        background: rgba(255, 255, 255, 0.8);
        display: none; flex-direction: column; justify-content: center; align-items: center;
        z-index: 100; color: #9B2247; font-weight: bold;
    }
    .loading-overlay i { font-size: 3rem; margin-bottom: 10px; }
    .is-loading { opacity: 0.5; pointer-events: none; }
</style>
</head>
<body>
    <div class="header-banner">
        <h1>SNIB</h1>
        <div>Sistema Nacional de Información sobre Biodiversidad</div>
    </div>
     
    <div class="container">
        <section class="metadata-container">
            <div class="metadata-card">
                <div class="metadata-card-header"><h2>Metadatos de este diccionario</h2></div>
                <div class="metadata-card-body">
                    <?php $metaFields = ['Título' => 'titulo', 'Última fecha de actualización' => 'ultimaFechaActualizacion', 'Versión' => 'version', 'Abstracto' => 'abstracto', 'Licencia de uso' => 'licenciaUso', 'Forma de citar' => 'formaDeCitar']; foreach($metaFields as $label => $key): ?>
                    <div class="metadata-item">
                        <span class="metadata-label" ><?= $label ?></span>
                        <div class="metadata-value">
                           <?php 
                                $texto = $dic['metadata'][$key];
                                $texto = preg_replace('!(https?://[^\s<]+)!', '<a href="$1" target="_blank" style="color: #0030b6; text-decoration: underline;">$1</a>', $texto);
                                if ($label === 'Abstracto' || $label === 'Abstracto' ) {
                                    $texto = nl2br($texto);
                                }
                                echo $texto;
                            ?>
                    </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="index-container" id="indice-terminos">
            <div class="index-card">
                <h2 class="index-main-title">Índice de términos</h2>
                <?php foreach ($dic['terms'] as $catName => $subcategorias): ?>
                <div class="category-group">
                    <div class="category-header category-toggle"><span class="chevron"></span><?php echo htmlspecialchars($catName); ?></div>
                    <div class="category-body">
                        <?php foreach ($subcategorias as $subName => $terminos): ?>
                            <div class="<?= !empty($subName) ? 'subcategory-group' : '' ?>">
                                <?php if(!empty($subName)): ?>
                                    <div class="subcategory-header category-toggle"><span class="chevron"></span><?php echo htmlspecialchars($subName); ?></div>
                                <?php endif; ?>
                                <div class="<?= !empty($subName) ? 'subcategory-body' : '' ?>">
                                    <div class="pill-container <?= empty($subName) ? 'direct' : '' ?>">
                                        <?php foreach ($terminos as $t): ?>
                                            <a href="#term-<?php echo $t['id']; ?>" class="term-pill"><?php echo $t['nombre']; ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="category-group">
                    <div class="category-header category-toggle">
                        <span class="chevron"></span>Anexos
                    </div>
                    <div class="category-body">
                        <div class="pill-container">
                            <a href="#anexo-1" class="term-pill">Anexo 1: Tabla de Descargas</a>
                            <a href="#anexo-2" class="term-pill">Anexo 2: Archivo SQL</a>
                            <a href="#anexo-3" class="term-pill">Anexo 3: Catálogo USV</a>
                        </div>
                    </div>
                </div>

            </div>
        </section>

        <section class="content">
            <h1 class="main-title" style="text-align: center; color: var(--secondary-color); margin: 40px 0; border-bottom: 3px solid #9B2247;">Definición detallada de términos</h1>
            <?php foreach ($dic['terms'] as $categoria => $subcategorias): ?>
                <h2 class="detail-category-title"><?php echo htmlspecialchars($categoria); ?></h2>
                <?php foreach ($subcategorias as $sub => $terminos): ?>
                    <?php if (!empty($sub)): ?><h3 class="detail-subcategory-title"><?php echo htmlspecialchars($sub); ?></h3><?php endif; ?>
                    <?php foreach ($terminos as $t): ?>
                        <div class="term-block" id="term-<?php echo $t['id']; ?>">
                            <div class="term-title-wrapper"><h2><?php echo htmlspecialchars($t['nombre']); ?></h2></div>
                            <div class="term-details">
                                <p><strong>ID:</strong> <span><code><?php echo htmlspecialchars($t['id']); ?></code></span></p>
                                <p><strong>Equivalente DwC:</strong> <span><code><?php echo htmlspecialchars($t['dwcField'] ?: 'Sin equivalencia'); ?></code></span></p>
                                <p><strong>Descripción:</strong> <span><?php echo htmlspecialchars($t['descripcion']); ?></span></p>
                                <p><strong>Tipo de dato:</strong> <span><code><?php echo htmlspecialchars($t['datatype'] ?? 'varchar (150)'); ?></code></span></p>
                                <?php foreach ($secciones as $campo => $label): ?>
                                    <?php if (!empty($t[$campo])): ?> 
                                        <h4 class="rule-title"><?= $label ?></h4>
                                        <ol class="rules-list">
                                            <?php foreach ($t[$campo] as $regla): ?>
                                                <li>
                                                    <?php 
                                                        if (preg_match_all('/<subregla>(.*?)<\/subregla>/is', $regla, $matches)) {
                                                            echo preg_replace('/<subregla>.*?<\/subregla>/is', '', $regla);
                                                            echo '<ol class="subrules-list"><li>' . implode('</li><li>', $matches[1]) . '</li></ol>';                                                          
                                                        } else {
                                                            echo $regla;
                                                        }
                                                    ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ol>
                                    <?php endif; ?>
                                <?php endforeach; ?>

                                <?php 
                                    $ejemplos = $insDicc->obtenerDatosDinamicos($conn, $t['ejemplar_arr'], $t['campos_arr'], DB_TABLE_NAME, 'idejemplar'); 
                                    if ($ejemplos): ?>
                                        <div class="ejemplos-wrapper">
                                            <h3 class="ejemplos-title">Ejemplos</h3>
                                            <div class="ejemplos-scroll">
                                                <table class="table-ejemplos">
                                                    <thead>
                                                        <tr>
                                                            <th>Idejemplar</th>
                                                            <?php foreach($t['campos_arr'] as $c): ?> <th><?= $c ?></th> <?php endforeach; ?>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                            <?php 
                                                            foreach($t['ejemplar_arr'] as $idXml): 
                                                                if (isset($ejemplos[$idXml])): 
                                                                    $fila = $ejemplos[$idXml];
                                                            ?>
                                                            <tr>
                                                                <td><span class="id-box"><?= $idXml ?></span></td>
                                                                <?php foreach($t['campos_arr'] as $c): ?> 
                                                                    <td><?= htmlspecialchars($fila[$c] ?? 'NULL') ?></td> 
                                                                <?php endforeach; ?>
                                                            </tr>
                                                            <?php 
                                                                endif;
                                                            endforeach; 
                                                            ?>
                                                        </tbody>
                                                </table>
                                            </div>
                                        </div>
                                <?php endif; ?>

                                <div class="notes-section">
                                    <?php if (!empty($t['notes_list'])): ?>
                                        <h4 class="notes-label">Notas:</h4>
                                        <ul class="rules-list notes-list">
                                            <?php foreach ($t['notes_list'] as $nota): 
                                                $texto_nota = html_entity_decode($nota);                                          
                                                $texto_nota = preg_replace('/<a\b[^>]*>(.*?)<\/a>/i', '$1', $texto_nota);
                                                $texto_nota = preg_replace('/<p[^>]*>[\s|&nbsp;]*<\/p>/', '', $texto_nota);
                                                $texto_nota = preg_replace(
                                                    '/(https?:\/\/[^\s<"\'&]+)/i', 
                                                    '<a href="$1" target="_blank" style="color: #0030b6; text-decoration: underline;">$1</a>', 
                                                    $texto_nota
                                                );
                                            ?>
                                                <br>
                                                <li><?= $texto_nota ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </section>

            <h2 class="" id="anexo-1">Anexo 1</h2>
            <p><?php echo htmlspecialchars($dic['metadata']['anexo1'] ?? ''); ?></p>
            <table class="download-table">
                <thead><tr><th>Nombre de campo</th><th>Tipo de dato</th><th>Descarga geoportal</th><th>Descarga SNIB</th><th>Equivalencia DwC</th></tr></thead>
                <tbody>
                    <?php foreach ($terminosDescargables as $term): ?>
                    <tr>
                        <td><code><?= $term['id'] ?></code></td>
                        <td><?= $term['datatype'] ?></td>
                        <td align="center"><i class="fas <?= ($term['downloadGeoportal']=='true')?'fa-check-circle':'fa-times-circle' ?>" style="color: <?= ($term['downloadGeoportal']=='true')?'#28a745':'#ccc' ?>; font-size: 20px;"></i></td>
                        <td align="center"><i class="fas <?= ($term['downloadSnib']=='true')?'fa-check-circle':'fa-times-circle' ?>" style="color: <?= ($term['downloadSnib']=='true')?'#28a745':'#ccc' ?>; font-size: 20px;"></i></td>
                        <td><?= !empty($term['dwcField']) ? '<code>'.$term['dwcField'].'</code>' : 'Sin equivalencia' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
 
        <?php if (!empty($sqlContent)): ?> 
            <h2 id="anexo-2" id="anexo-2">Anexo 2</h2>
            <p style="color:black;"><?php echo htmlspecialchars($dic['metadata']['anexo2'] ?? ''); ?> </p>
            <pre class="language-sql"><code><?php echo htmlspecialchars($sqlContent, ENT_QUOTES, 'UTF-8'); ?></code></pre>
        <?php endif; ?>

        <div id="anexo-3">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2>Anexo 3</h2>
                <a href="?download_anexo3=1" class="boton-descarga-anexo">Descargar anexo <i class="fa fa-download"></i></a>
            </div>
            <p style="margin-bottom: 20px;"> <?= preg_replace('!(https?://[^\s<]+)!', '<a href="$1" target="_blank" style="color: #0030b6; text-decoration: underline;">$1</a>', nl2br(htmlspecialchars($dic['metadata']['anexo3']))) ?></p>
            
            <table class="download-table">
                <thead><tr><th>clasesusvseries</th><th>usvseries</th></tr></thead>
                <tbody id="tabla-anexo3-body">
                    <?php while($f = mysqli_fetch_assoc($resPuma)): ?>
                        <tr><td><?= htmlspecialchars($f['despecov']) ?></td><td><?= htmlspecialchars($f['despveg']) ?></td></tr>
                    <?php endwhile; ?>
                </tbody>
            </table>

           <div class="pag-contenedor">
                <a href="#" class="pag-link btn-paginador" data-page="1"><i class="fa fa-angle-double-left"></i></a>
                <?php if($p > 3): ?>
                    <a href="#" class="pag-link btn-paginador" data-page="1">1</a>
                    <span style="padding: 10px; color: #666;">...</span>
                <?php endif; ?>
                <?php 
                $rango = 2; 
                $inicio = max(1, $p - $rango);
                $fin = min($paginasPuma, $p + $rango);
                for($i = $inicio; $i <= $fin; $i++): ?>
                    <a href="#" class="pag-link btn-paginador <?= ($i == $p) ? 'active' : '' ?>" data-page="<?= $i ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if($p < $paginasPuma - $rango): ?>
                    <span style="padding: 10px; color: #666;">...</span>
                    <a href="#" class="pag-link btn-paginador" data-page="<?= $paginasPuma ?>"><?= $paginasPuma ?></a>
                <?php endif; ?>
                <a href="#" class="pag-link btn-paginador" data-page="<?= $paginasPuma ?>">
                    <i class="fa fa-angle-double-right"></i>
                </a>
            </div>
        </div>
    </div>
    <a href="#indice-terminos" id="scroll-to-index-btn" title="Ir al Índice"><i class="fas fa-arrow-up"></i></a>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="../public/js/app.js?v=<?= time() ?>"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-sql.min.js"></script>
    <script>
   $(document).on('click', '.btn-paginador', function(e) {
    e.preventDefault();
    var page = $(this).data('page');
    var url = window.location.pathname + '?p=' + page + '&ajax=1';

    $.get(url, function(respuesta) {
        var partes = respuesta.split('---SPLIT---');
        $('#tabla-anexo3-body').html(partes[0]);
        $('.pag-contenedor').html(partes[1]);
        $('html, body').animate({ scrollTop: $("#anexo-3").offset().top - 20 }, 100);
    });
});
    </script>
</body>
</html>