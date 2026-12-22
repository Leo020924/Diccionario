<?php
require '../includes/Diccionario.php';
require '../config/conn.php';
$insDicc = new Diccionario();
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['crear_termino'])) {
        $idLimpio = preg_replace('/[^a-zA-Z0-9_]/', '', trim($_POST['id'] ?? ''));
        if ($insDicc->crearTermino($url, $_POST)) {
            header('Location: ' . $_SERVER['PHP_SELF'] . '#term-' . urlencode($idLimpio));
            exit;
        }
        $errorCrear = "El ID ya existe o no es válido.";
    }
    if (isset($_POST['guardar_edicion'])) {
        $insDicc->editarTermino($url, $_POST);
        header('Location: ' . $_SERVER['PHP_SELF'] . '#term-' . urlencode($_POST['id'] ?? ''));
        exit;
    }
    if (isset($_POST['eliminar_termino'])) {
        $insDicc->eliminarTermino($url, $_POST['id']);
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    if (isset($_POST['guardar_orden_tabla'])) {
        $orden = array_filter(explode(',', $_POST['orden_tabla'] ?? ''));
        $insDicc->guardarOrdenTabla($url, $orden);
        header('Location: ' . $_SERVER['PHP_SELF'] . '#anexo-1');
        exit;
    }
    if (isset($_POST['guardar_metadatos'])) {
        if (method_exists($insDicc, 'editarMetadatos')) {
            $insDicc->editarMetadatos($url, $_POST);
        }
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}
$dic = $insDicc->mostrarDatos($url);
$databaseFields = [];
$resCols = mysqli_query($conn, "SHOW COLUMNS FROM `" . DB_TABLE_NAME . "`");
if ($resCols) {
    while ($col = mysqli_fetch_assoc($resCols)) {
        if ($col['Field'] !== 'idejemplar') $databaseFields[] = $col['Field'];
    }
}

$tabla_usv = 'limpiezasig.id_CatalogoUsv_INEGI_agrupado'; 
$p = isset($_GET['p']) ? (int)$_GET['p'] : 1;
$limit = 10;
$offset = ($p - 1) * $limit;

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

$resPuma = mysqli_query($conn, "SELECT despecov, despveg FROM $tabla_usv ORDER BY despecov ASC LIMIT $limit OFFSET $offset");
$totalPuma = mysqli_query($conn, "SELECT COUNT(*) FROM $tabla_usv")->fetch_column();
$paginasPuma = ceil($totalPuma / $limit);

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
$mapaCategorias = [];
foreach ($dic['terms'] as $cat => $subs) {
    foreach ($subs as $sub => $lista) {
        foreach ($lista as $item) {
            $mapaCategorias[$cat][$sub][] = ['id' => $item['id'], 'nombre' => $item['nombre']];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Diccionario SNIB</title>
    <link rel="stylesheet" href="../public/css/style.css?v=<?= time() ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-okaidia.min.css">
</head>
<body>
    <div class="header-banner">
        <h1>SNIB</h1>
        <div>Sistema Nacional de Información sobre Biodiversidad</div>
    </div>
     
    <div class="container">
        <section class="metadata-container">
            <div class="metadata-card">
                <div class="metadata-card-header">
                    <h2 style="margin:0;">Metadatos de este diccionario</h2>
                    <button type="button" id="btn-editar-metadatos" class="btn-oro">Editar</button>
                </div>
                <?php
                $metaFields = [
                    'Título' => 'titulo',
                    'Última fecha de actualización' => 'ultimaFechaActualizacion',
                    'Versión' => 'version',
                    'Abstracto' => 'abstracto',
                    'Licencia de uso' => 'licenciaUso',
                    'Forma de citar' => 'formaDeCitar',
                    'Anexo 1' => 'anexo1',
                    'Anexo 2' => 'anexo2',
                    'Anexo 3' => 'anexo3'
                ];
                ?>
                <div class="metadata-card-body" id="metadata-view">
                    <?php foreach($metaFields as $label => $key): ?>
                    <div class="metadata-item">
                        <span class="metadata-label"><?= $label ?></span>
                        <div class="metadata-value">
                            <?php 
                                $texto = htmlspecialchars($dic['metadata'][$key] ?? '');
                                $texto = preg_replace('!(https?://[^\s<]+)!', '<a href="$1" target="_blank" style="color: #0030b6; text-decoration: underline;">$1</a>', $texto);
                                if ($key === 'abstracto' || strpos($key, 'anexo') === 0) $texto = nl2br($texto);
                                echo $texto;
                            ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <form method="POST" class="metadata-card-body" id="form-editar-metadatos" style="display:none;">
                    <?php foreach($metaFields as $label => $key): 
                        $rows = ($key === 'abstracto' || $key === 'anexo3') ? 4 : 2;
                    ?>
                    <div class="metadata-item">
                        <span class="metadata-label"><?= $label ?></span>
                        <div class="metadata-value">
                            <textarea name="<?= $key ?>" rows="<?= $rows ?>"><?= htmlspecialchars($dic['metadata'][$key] ?? '') ?></textarea>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <div class="nuevo-footer" style="border-top:none; padding-top:10px; margin-top:10px;">
                        <button type="submit" name="guardar_metadatos" class="btn-verde" style="padding:8px 16px; font-size:13px;">Guardar metadatos</button>
                        <button type="button" id="btn-cancelar-metadatos" class="btn-gris">Cancelar</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="index-container" id="indice-terminos">
            <div class="index-card">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
                    <h2 class="index-main-title" style="margin:0;">Índice de términos</h2>
                    <button type="button" id="btn-nuevo-termino" class="btn-oro">Agregar Término</button>
                </div>

                <?php foreach ($dic['terms'] as $catName => $subcategorias): ?>
                <div class="category-group">
                    <div class="category-header category-toggle"><span class="chevron"></span><?= htmlspecialchars($catName) ?></div>
                    <div class="category-body">
                        <?php foreach ($subcategorias as $subName => $terminos): ?>
                            <div class="<?= !empty($subName) ? 'subcategory-group' : '' ?>">
                                <?php if(!empty($subName)): ?>
                                    <div class="subcategory-header category-toggle"><span class="chevron"></span><?= htmlspecialchars($subName) ?></div>
                                <?php endif; ?>
                                <div class="<?= !empty($subName) ? 'subcategory-body' : '' ?>">
                                    <div class="pill-container <?= empty($subName) ? 'direct' : '' ?>">
                                        <?php foreach ($terminos as $t): ?>
                                            <a href="#term-<?= $t['id'] ?>" class="term-pill"><?= $t['nombre'] ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="category-group">
                    <div class="category-header category-toggle"><span class="chevron"></span>Anexos</div>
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
            <?php if (!empty($errorCrear)): ?>
                <p style="background:#fdd; color:#900; padding:10px; border-radius:4px;"><?= $errorCrear ?></p>
            <?php endif; ?>
            <div id="form-nuevo-termino" class="form-nuevo-card" style="display:none;">
                <form method="POST" class="form-nuevo">
                    <div class="nuevo-group">
                        <label class="nuevo-label">Nombre del término:</label>
                        <input type="text" name="nombre" required>
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">ID:</label>
                        <input type="text" name="id" required pattern="[A-Za-z0-9_]+" title="Solo letras, números y guion bajo">
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Categoría:</label>
                        <select name="categoria" id="new-category" data-mapa="<?= htmlspecialchars(json_encode($mapaCategorias, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>" required>
                            <option value="" disabled selected>Seleccione una categoría</option>
                            <?php foreach (array_keys($dic['terms']) as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Subcategoría:</label>
                        <select name="subcategoria" id="new-subcategory">
                            <option value="">Seleccione una sub categoría</option>
                        </select>
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Posición del Término:</label>
                        <div class="nuevo-radio-stack">
                            <label><input type="radio" name="position" value="al_principio"> Al inicio</label>
                            <label><input type="radio" name="position" value="despues_de"> Después de:</label>
                            <label><input type="radio" name="position" value="al_final" checked> Al final</label>
                        </div>
                        <select name="relative_id" id="new-after" style="display:none; margin-top:8px;"></select>
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Equivalente DwC:</label>
                        <input type="text" name="dwcField">
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Descripción:</label>
                        <textarea name="descripcion" rows="4"></textarea>
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Tipo de dato:</label>
                        <input type="text" name="datatype" placeholder="varchar (150)">
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Se incluye en la tabla de descargas de geoportal</label>
                        <div class="nuevo-radio-stack">
                            <label><input type="radio" name="downloadGeoportal" value="true"> Si</label>
                            <label><input type="radio" name="downloadGeoportal" value="false" checked> No</label>
                        </div>
                    </div>

                    <div class="nuevo-group">
                        <label class="nuevo-label">Se incluye en la tabla de descargas del snib.mx</label>
                        <div class="nuevo-radio-stack">
                            <label><input type="radio" name="downloadSnib" value="true"> Si</label>
                            <label><input type="radio" name="downloadSnib" value="false" checked> No</label>
                        </div>
                    </div>

                    <div class="nuevo-sections-box">
                        <?php foreach ($secciones as $campo => $label): ?>
                            <div class="nuevo-section-item">
                                <span class="nuevo-section-title"><?= rtrim($label, ':') ?></span>
                                <div class="lista-reglas"></div>
                                <button type="button" class="btn-verde btn-agregar-regla" data-campo="<?= $campo ?>">+ Agregar Regla Principal</button>
                            </div>
                        <?php endforeach; ?>

                        <div class="nuevo-ejemplares-box">
                            <div class="nuevo-ejemplares-title">Ejemplares</div>
                            <div class="lista-ejemplares"></div>
                            <button type="button" class="btn-oro btn-agregar-ejemplar">+ Agregar Ejemplar (Key)</button>
                        </div>

                        <div class="nuevo-group">
                            <span class="nuevo-section-title">Campos</span>
                            <select multiple class="enhanced-multi-select" name="campos[]" data-placeholder="Selecciona o busca campo" style="width:100%;">
                                <?php foreach ($databaseFields as $f): ?>
                                    <option value="<?= htmlspecialchars($f) ?>"><?= htmlspecialchars($f) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="nuevo-group" style="margin-bottom:0;">
                            <span class="nuevo-section-title">Notas</span>
                            <div class="lista-notas"></div>
                            <input type="hidden" name="notes" id="nuevo-notes-hidden">
                            <button type="button" class="btn-verde btn-agregar-nota">+ Agregar nota</button>
                        </div>
                    </div>

                    <div class="nuevo-footer">
                        <button type="submit" name="crear_termino" class="btn-verde" style="padding:8px 16px; font-size:13px;">Crear término</button>
                        <button type="button" id="btn-cancelar-nuevo" class="btn-gris">Cancelar</button>
                    </div>
                </form>
            </div>

            <?php foreach ($dic['terms'] as $categoria => $subcategorias): ?>
                <h2 class="detail-category-title"><?= htmlspecialchars($categoria) ?></h2>
                <?php foreach ($subcategorias as $sub => $terminos): ?>
                    <?php if (!empty($sub)): ?><h3 class="detail-subcategory-title"><?= htmlspecialchars($sub) ?></h3><?php endif; ?>
                    <?php foreach ($terminos as $t): ?>
                        <div class="term-block" id="term-<?= $t['id'] ?>">
                            <div class="term-title-wrapper" style="display:flex; justify-content:space-between; align-items:center;">
                                <h2><?= htmlspecialchars($t['nombre']) ?></h2>
                                <div style="display:flex; gap:8px;">
                                    <button type="button" class="btn-oro btn-editar-termino">Editar</button>
                                    <form method="POST" style="margin:0;" onsubmit="return confirm('¿Seguro que deseas eliminar este término?');">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($t['id']) ?>">
                                        <button type="submit" name="eliminar_termino" class="btn-rojo">Eliminar</button>
                                    </form>
                                </div>
                            </div>

                            <div class="term-details">
                                <p><strong>ID:</strong> <span><code><?= htmlspecialchars($t['id']) ?></code></span></p>
                                <p><strong>Equivalente DwC:</strong> <span><code><?= htmlspecialchars($t['dwcField'] ?: 'Sin equivalencia') ?></code></span></p>
                                <div>
                                    <strong>Descripción:</strong>
                                    <div><?= html_entity_decode($t['descripcion']) ?></div>
                                </div>
                                <p><strong>Tipo de dato:</strong> <span><code><?= htmlspecialchars($t['datatype'] ?? 'varchar (150)') ?></code></span></p>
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
                                                        <?php foreach($t['ejemplar_arr'] as $idXml): 
                                                            if (isset($ejemplos[$idXml])): 
                                                                $fila = $ejemplos[$idXml]; ?>
                                                        <tr>
                                                            <td><span class="id-box"><?= $idXml ?></span></td>
                                                            <?php foreach($t['campos_arr'] as $c): ?> 
                                                                <td><?= htmlspecialchars($fila[$c] ?? 'NULL') ?></td> 
                                                            <?php endforeach; ?>
                                                        </tr>
                                                        <?php endif; endforeach; ?>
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
                                                $texto_nota = preg_replace('/<p[^>]*>[\s|&nbsp;]*<\/p>/', '', $texto_nota);
                                            ?>
                                                <br><li><?= $texto_nota ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <form method="POST" class="form-editar-termino" style="display:none;">
                                <div class="nuevo-group">
                                    <label class="nuevo-label">ID:</label>
                                    <input type="text" name="id" value="<?= htmlspecialchars($t['id']) ?>" readonly style="background:#eee;">
                                </div>

                                <div class="nuevo-group">
                                    <label class="nuevo-label">Nombre:</label>
                                    <input type="text" name="nombre" value="<?= htmlspecialchars($t['nombre']) ?>" required>
                                </div>

                                <div class="nuevo-group">
                                    <label class="nuevo-label">Categoría:</label>
                                    <input type="text" name="categoria" value="<?= htmlspecialchars($categoria) ?>">
                                </div>

                                <div class="nuevo-group">
                                    <label class="nuevo-label">Subcategoría:</label>
                                    <input type="text" name="subcategoria" value="<?= htmlspecialchars($sub) ?>">
                                </div>

                                <div class="nuevo-group">
                                    <label class="nuevo-label">Equivalente DwC:</label>
                                    <input type="text" name="dwcField" value="<?= htmlspecialchars($t['dwcField']) ?>">
                                </div>

                                <div class="nuevo-group">
                                    <label class="nuevo-label">Descripción:</label>
                                    <textarea name="descripcion" rows="4"><?= htmlspecialchars($t['descripcion']) ?></textarea>
                                </div>

                                <div class="nuevo-group">
                                    <label class="nuevo-label">Tipo de dato:</label>
                                    <input type="text" name="datatype" value="<?= htmlspecialchars($t['datatype'] ?? 'varchar (150)') ?>">
                                </div>

                                <?php if (isset($t['downloadGeoportal']) || isset($t['downloadSnib'])): ?>
                                <div class="nuevo-group">
                                    <label class="nuevo-label">Descarga Geoportal:</label>
                                    <div class="nuevo-radio-stack">
                                        <label><input type="radio" name="downloadGeoportal" value="true" <?= (($t['downloadGeoportal'] ?? '') === 'true') ? 'checked' : '' ?>> Sí</label>
                                        <label><input type="radio" name="downloadGeoportal" value="false" <?= (($t['downloadGeoportal'] ?? '') !== 'true') ? 'checked' : '' ?>> No</label>
                                    </div>
                                </div>
                                <div class="nuevo-group">
                                    <label class="nuevo-label">Descarga SNIB:</label>
                                    <div class="nuevo-radio-stack">
                                        <label><input type="radio" name="downloadSnib" value="true" <?= (($t['downloadSnib'] ?? '') === 'true') ? 'checked' : '' ?>> Sí</label>
                                        <label><input type="radio" name="downloadSnib" value="false" <?= (($t['downloadSnib'] ?? '') !== 'true') ? 'checked' : '' ?>> No</label>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <div class="nuevo-sections-box">
                                    <?php foreach ($secciones as $campo => $label): ?>
                                        <div class="nuevo-section-item">
                                            <span class="nuevo-section-title"><?= rtrim($label, ':') ?></span>
                                            <div class="lista-reglas">
                                                <?php foreach ($t[$campo] as $idx => $regla):
                                                    preg_match_all('/<subregla>(.*?)<\/subregla>/is', $regla, $m);
                                                    $texto = trim(preg_replace('/<subregla>.*?<\/subregla>/is', '', $regla));
                                                ?>
                                                    <div class="fila-regla regla-card">
                                                        <div class="fila-flex" style="margin-bottom:0;">
                                                            <textarea name="<?= $campo ?>[<?= $idx ?>][text]" rows="2"><?= htmlspecialchars($texto) ?></textarea>
                                                            <div class="fila-acciones-col">
                                                                <button type="button" class="btn-azul btn-agregar-subregla" data-campo="<?= $campo ?>" data-idx="<?= $idx ?>" title="Agregar subregla"><i class="fas fa-plus"></i></button>
                                                                <button type="button" class="btn-basura btn-quitar" title="Eliminar"><i class="fas fa-trash"></i></button>
                                                            </div>
                                                        </div>
                                                        <div class="sub-rules-container" style="margin-top:8px;">
                                                            <?php foreach ($m[1] as $subTxt): ?>
                                                                <div class="fila-flex subfila">
                                                                    <textarea name="<?= $campo ?>[<?= $idx ?>][subrules][]" rows="1"><?= htmlspecialchars($subTxt) ?></textarea>
                                                                    <button type="button" class="btn-basura btn-quitar" title="Eliminar"><i class="fas fa-trash"></i></button>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <button type="button" class="btn-verde btn-agregar-regla" data-campo="<?= $campo ?>">+ Agregar Regla</button>
                                        </div>
                                    <?php endforeach; ?>

                                    <div class="nuevo-ejemplares-box">
                                        <div class="nuevo-ejemplares-title">Ejemplares</div>
                                        <div class="lista-ejemplares">
                                            <?php foreach ($t['ejemplar_arr'] as $ejKey): ?>
                                                <div class="fila-flex ejemplar-card" style="align-items:center;">
                                                    <input type="text" name="ejemplar[]" maxlength="32" pattern="[A-Za-z0-9]{32}" title="Debe tener 32 letras o números" value="<?= htmlspecialchars($ejKey) ?>">
                                                    <button type="button" class="btn-basura btn-quitar" title="Eliminar"><i class="fas fa-trash"></i></button>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <button type="button" class="btn-oro btn-agregar-ejemplar">+ Agregar Ejemplar (Key)</button>
                                    </div>

                                    <div class="nuevo-group">
                                        <span class="nuevo-section-title">Campos Aplicables</span>
                                        <select multiple class="enhanced-multi-select" name="campos[]" data-placeholder="Selecciona o busca campo" style="width:100%;">
                                            <?php foreach ($databaseFields as $f): ?>
                                                <option value="<?= htmlspecialchars($f) ?>" <?= in_array($f, $t['campos_arr']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($f) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="nuevo-group" style="margin-bottom:0;">
                                        <span class="nuevo-section-title">Notas</span>
                                        <div class="lista-notas">
                                            <?php foreach ($t['notes_list'] as $nota): ?>
                                                <div class="fila-flex nota-card">
                                                    <textarea name="notes[]" class="nota-item" rows="2"><?= htmlspecialchars(html_entity_decode(str_replace(["\r", "\n"], ' ', $nota))) ?></textarea>
                                                    <button type="button" class="btn-basura btn-quitar" title="Eliminar"><i class="fas fa-trash"></i></button>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <input type="hidden" name="notes" class="notes-hidden">
                                        <button type="button" class="btn-verde btn-agregar-nota">+ Agregar Nota</button>
                                    </div>
                                </div>

                                <div class="nuevo-footer">
                                    <button type="submit" name="guardar_edicion" class="btn-verde" style="padding:8px 16px; font-size:13px;">Guardar cambios</button>
                                    <button type="button" class="btn-gris btn-cancelar-edicion">Cancelar</button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </section>

        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h2 id="anexo-1">Anexo 1</h2>
            <div>
                <button type="button" id="btn-editar-orden" class="btn-oro">Editar</button>
                <form method="POST" id="form-orden-tabla" style="display:none; gap:8px;">
                    <input type="hidden" name="orden_tabla" id="input-orden-tabla">
                    <button type="button" id="btn-cancelar-orden" style="padding:6px 12px; cursor:pointer;">Cancelar</button>
                    <button type="submit" name="guardar_orden_tabla" class="btn-guinda">Guardar orden</button>
                </form>
            </div>
        </div>
        <p><?= htmlspecialchars($dic['metadata']['anexo1'] ?? '') ?></p>
        <table class="download-table">
            <thead><tr><th>Nombre de campo</th><th>Tipo de dato</th><th>Descarga geoportal</th><th>Descarga SNIB</th><th>Equivalencia DwC</th></tr></thead>
            <tbody id="tabla-anexo1-body">
                <?php foreach ($terminosDescargables as $term): ?>
                <tr data-id="<?= htmlspecialchars($term['id']) ?>">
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
            <h2 id="anexo-2">Anexo 2</h2>
            <p style="color:black;"><?= htmlspecialchars($dic['metadata']['anexo2'] ?? '') ?></p>
            <pre class="language-sql"><code><?= htmlspecialchars($sqlContent, ENT_QUOTES, 'UTF-8') ?></code></pre>
        <?php endif; ?>

        <div id="anexo-3">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2>Anexo 3</h2>
                <a href="?download_anexo3=1" class="boton-descarga-anexo">Descargar anexo <i class="fa fa-download"></i></a>
            </div>
            <p style="margin-bottom: 20px;"><?= preg_replace('!(https?://[^\s<]+)!', '<a href="$1" target="_blank" style="color: #0030b6; text-decoration: underline;">$1</a>', nl2br(htmlspecialchars($dic['metadata']['anexo3']))) ?></p>
            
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
                <a href="#" class="pag-link btn-paginador" data-page="<?= max(1, $p - 1) ?>"><i class="fa fa-chevron-left" style="font-size: 0.8em;"></i></a>
                <?php if($p > 3): ?>
                    <a href="#" class="pag-link btn-paginador" data-page="1">1</a>
                    <span style="padding: 10px; color: #666;">...</span>
                <?php endif; ?>
                <?php 
                $rango = 2; 
                $inicio = max(1, $p - $rango);
                $fin = min($paginasPuma, $p + $rango);
                for($i = $inicio; $i <= $fin; $i++): ?>
                    <a href="#" class="pag-link btn-paginador <?= ($i == $p) ? 'active' : '' ?>" data-page="<?= $i ?>"><?= $i ?></a>
                <?php endfor; ?>
                <?php if($p < $paginasPuma - $rango): ?>
                    <a href="#" class="pag-link btn-paginador" data-page="<?= $paginasPuma ?>"><?= $paginasPuma ?></a>
                <?php endif; ?>
                <a href="#" class="pag-link btn-paginador" data-page="<?= min($p + 1, $paginasPuma) ?>"><i class="fa fa-chevron-right" style="font-size: 0.8em;"></i></a>
                <a href="#" class="pag-link btn-paginador" data-page="<?= $paginasPuma ?>"><i class="fa fa-angle-double-right"></i></a>
            </div>
        </div>
    </div>

    <a href="#indice-terminos" id="scroll-to-index-btn" title="Ir al Índice"><i class="fas fa-arrow-up"></i></a>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
    <script src="../public/js/app.js?v=<?= time() ?>"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-sql.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.6/tinymce.min.js" referrerpolicy="origin"></script>
</body>
</html>