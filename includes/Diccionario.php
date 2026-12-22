<?php
class Diccionario
{
    function mostrarDatos($ruta)
    {
        $xml = @simplexml_load_file($ruta);
        if (!$xml) return [];
        $diccionario = [
            'metadata' => [
                'titulo' => (string)$xml->metadata->titulo,
                'version' => (string)$xml->metadata->version,
                'ultimaFechaActualizacion' => (string)$xml->metadata->ultimaFechaActualizacion,
                'abstracto' => (string)$xml->metadata->abstracto,
                'licenciaUso' => (string)$xml->metadata->licenciaUso,
                'formaDeCitar' => (string)$xml->metadata->formaDeCitar,
                'anexo1' => (string)$xml->metadata->anexo1,
                'anexo2' => (string)$xml->metadata->anexo2,
                'anexo3' => (string)$xml->metadata->anexo3,
            ],
            'terms'  => [],
        ];
        $map = [];
        foreach ($xml->snibTerm as $item) {
            $map[(string)$item->fieldid] = $item;
        }
        $orderedKeys = [];
        $visited = [];
        foreach ($map as $id => $item) {
            $prev = (string)$item->orden->prev;
            if (empty($prev) || !isset($map[$prev])) {
                $current = $item;
                while ($current) {
                    $currId = (string)$current->fieldid;
                    if (isset($visited[$currId])) break;
                    $visited[$currId] = true;
                    $orderedKeys[] = $currId;
                    $nextId = (string)$current->orden->next;
                    $current = $map[$nextId] ?? null;
                }
            }
        }
        foreach ($map as $id => $item) {
            if (!isset($visited[$id])) {
                $orderedKeys[] = $id;
                $visited[$id] = true;
            }
        }
        foreach ($orderedKeys as $id) {
            $item = $map[$id];
            $cat = (string)$item->category;
            $sub = (string)$item->subcategory;
            $arregloDataRules = [];
            if ($item->dataRules->rule) {
                foreach ($item->dataRules->rule as $r) {
                    $arregloDataRules[] = preg_replace('/^<rule[^>]*>(.*)<\/rule>$/s', '$1', $r->asXML());
                }
            }
            $arregloSyntaxRules = [];
            if ($item->syntaxRules->rule) {
                foreach ($item->syntaxRules->rule as $r) {
                    $arregloSyntaxRules[] = preg_replace('/^<rule[^>]*>(.*)<\/rule>$/s', '$1', $r->asXML());
                }
            }
            $arregloInfoRules = [];
            if ($item->infoRules->rule) {
                foreach ($item->infoRules->rule as $r) {
                    $arregloInfoRules[] = preg_replace('/^<rule[^>]*>(.*)<\/rule>$/s', '$1', $r->asXML());
                }
            }
            $arregloNotas = [];
            if ($item->notes->note) {
                foreach ($item->notes->note as $note) {
                    $arregloNotas[] = (string)$note;
                }
            }
            $arregloEjemplares = [];
            if ($item->ejemplar->key) {
                foreach ($item->ejemplar->key as $k) {
                    $arregloEjemplares[] = (string)$k;
                }
            }
            $arregloCampos = [];
            if ($item->campos->campo) {
                foreach ($item->campos->campo as $c) {
                    $arregloCampos[] = (string)$c;
                }
            }
            $diccionario['terms'][$cat][$sub][] = [
                'id'           => $id,
                'dwcField'     => (string)$item->dwcField,
                'nombre'       => (string)$item->fieldName,
                'descripcion'  => (string)$item->description,
                'datatype'     => (string)$item->datatype,
                'dataRules'    => $arregloDataRules,
                'syntaxRules'  => $arregloSyntaxRules,
                'infoRules'    => $arregloInfoRules,
                'notes_list'   => $arregloNotas,
                'ejemplar_arr' => $arregloEjemplares,
                'campos_arr'   => $arregloCampos
            ];
        }
        return $diccionario;
    }

    function obtenerDatosDinamicos($conn, $claves, $campos, $tabla, $colId)
    {
        if (!$conn || empty($claves) || empty($campos)) return null;
        try {
            $placeholders = implode(',', array_fill(0, count($claves), '?'));
            $camposSQL = "`" . implode("`, `", $campos) . "`";
            $sql = "SELECT `$colId`, $camposSQL FROM `$tabla` WHERE `$colId` IN ($placeholders)";
            $stmt = mysqli_prepare($conn, $sql);
            $tipos = str_repeat('s', count($claves));
            mysqli_stmt_bind_param($stmt, $tipos, ...$claves);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $data = [];
            while ($row = mysqli_fetch_assoc($res)) {
                $data[$row[$colId]] = $row;
            }
            return $data;
        } catch (Exception $e) {
            return null;
        }
    }

    public function crearTermino($ruta, $d)
    {
        $xml = simplexml_load_file($ruta);
        if (!$xml) return false;

        $id = preg_replace('/[^a-zA-Z0-9_]/', '', trim($d['id'] ?? ''));
        if ($id === '' || $this->buscarTerm($xml, $id)) return false;

        $dic   = $this->mostrarDatos($ruta);
        $lista = $dic['terms'][$d['categoria']][$d['subcategoria']] ?? [];
        $pos   = $d['position'] ?? 'al_final';
        $prev  = '';
        $next  = '';

        if ($pos === 'al_principio' && !empty($lista)) {
            $primero = $this->buscarTerm($xml, $lista[0]['id']);
            $prevOld = (string)$primero->orden->prev;
            $next    = (string)$primero->fieldid;
            $p       = $prevOld ? $this->buscarTerm($xml, $prevOld) : null;
            if ($p && (string)$p->orden->next === $next) {
                $prev = $prevOld;
                $p->orden->next = $id;
            }
            $primero->orden->prev = $id;
        } else {
            $ultimoId = !empty($lista) ? end($lista)['id'] : '';
            $refId = ($pos === 'despues_de') ? ($d['relative_id'] ?? '') : $ultimoId;
            if ($refId && ($ref = $this->buscarTerm($xml, $refId))) {
                $prev = $refId;
                $next = (string)$ref->orden->next;
                $ref->orden->next = $id;
                if ($next && ($n = $this->buscarTerm($xml, $next))) $n->orden->prev = $id;
            }
        }

        $nuevo = $xml->addChild('snibTerm');
        $nuevo->addChild('fieldid', $id);
        $orden = $nuevo->addChild('orden');
        $orden->addChild('prev', $prev);
        $orden->addChild('next', $next);

        if (($d['downloadGeoportal'] ?? '') === 'true' || ($d['downloadSnib'] ?? '') === 'true') {
            $usados = [];
            foreach ($xml->snibTerm as $t) $usados[] = (string)$t->ordenTabla->after;
            foreach ($xml->snibTerm as $t) {
                $tid = (string)$t->fieldid;
                if ($tid !== $id && ((string)$t->downloadGeoportal === 'true' || (string)$t->downloadSnib === 'true') && !in_array($tid, $usados)) {
                    $nuevo->addChild('ordenTabla')->addChild('after', $tid);
                    break;
                }
            }
        }

        $this->llenarDatos($nuevo, $d);
        return $xml->asXML($ruta);
    }

    public function editarTermino($ruta, $d)
    {
        $xml = simplexml_load_file($ruta);
        if (!$xml) return false;

        $term = $this->buscarTerm($xml, $d['id']);
        if ($term) $this->llenarDatos($term, $d);

        return $xml->asXML($ruta);
    }

    public function eliminarTermino($ruta, $id)
    {
        $xml = simplexml_load_file($ruta);
        if (!$xml) return false;

        $i = 0;
        foreach ($xml->snibTerm as $t) {
            if ((string)$t->fieldid == $id) {
                foreach ($xml->snibTerm as $otro) {
                    if ((string)$otro->orden->prev == $id)       $otro->orden->prev       = (string)$t->orden->prev;
                    if ((string)$otro->orden->next == $id)       $otro->orden->next       = (string)$t->orden->next;
                    if ((string)$otro->ordenTabla->after == $id) $otro->ordenTabla->after = (string)$t->ordenTabla->after;
                }
                unset($xml->snibTerm[$i]);
                break;
            }
            $i++;
        }
        return $xml->asXML($ruta);
    }

    private function buscarTerm($xml, $id)
    {
        foreach ($xml->snibTerm as $t) {
            if ((string)$t->fieldid == $id) return $t;
        }
        return null;
    }

    private function llenarDatos($t, $d)
    {
        $t->fieldName   = $d['nombre'] ?? '';
        $t->category    = $d['categoria'] ?? '';
        $t->subcategory = $d['subcategoria'] ?? '';
        $t->dwcField    = $d['dwcField'] ?? '';
        $t->description = $d['descripcion'] ?? '';
        $t->datatype    = $d['datatype'] ?? '';
        if (isset($d['downloadGeoportal'])) $t->downloadGeoportal = $d['downloadGeoportal'];
        if (isset($d['downloadSnib']))      $t->downloadSnib      = $d['downloadSnib'];

        foreach (['dataRules', 'syntaxRules', 'infoRules'] as $tipo) {
            unset($t->$tipo);
            if (empty($d[$tipo])) continue;
            $nodo = $t->addChild($tipo);
            foreach ($d[$tipo] as $r) {
                $txt  = trim($r['text'] ?? '');
                $subs = array_filter(array_map('trim', $r['subrules'] ?? []));
                if ($txt === '' && !$subs) continue;

                $rule = $nodo->addChild('rule', htmlspecialchars($txt, ENT_XML1, 'UTF-8'));
                foreach ($subs as $s) $rule->addChild('subregla', htmlspecialchars($s, ENT_XML1, 'UTF-8'));
            }
            if (!$nodo->count()) unset($t->$tipo);
        }

        $notas = is_array($d['notes'] ?? '') ? $d['notes'] : explode("\n", $d['notes'] ?? '');
        $listas = [
            'notes'    => ['note',  $notas],
            'ejemplar' => ['key',   array_unique(array_filter(array_map('trim', $d['ejemplar'] ?? []), fn($k) => strlen($k) === 32))],
            'campos'   => ['campo', $d['campos'] ?? []],
        ];

        foreach ($listas as $padre => [$hijo, $items]) {
            unset($t->$padre);
            $items = array_filter(array_map('trim', $items));
            if ($items) {
                $nodo = $t->addChild($padre);
                foreach ($items as $val) $nodo->addChild($hijo, htmlspecialchars($val, ENT_XML1, 'UTF-8'));
            }
        }
    }


    public function guardarOrdenTabla($ruta, $ordenIds)
    {
        $xml = simplexml_load_file($ruta);
        if (!$xml) return false;

        foreach ($ordenIds as $i => $id) {
            $term = $this->buscarTerm($xml, $id);
            if (!$term) continue;

            unset($term->ordenTabla);
            $ot = $term->addChild('ordenTabla');
            if ($i === 0) {
                $ot->addChild('first');
            } else {
                $ot->addChild('after', $ordenIds[$i - 1]);
            }
        }
        return $xml->asXML($ruta);
    }


    public function editarMetadatos($ruta, $d)
    {
        $xml = simplexml_load_file($ruta);
        if (!$xml) return false;

        if (!isset($xml->metadata)) {
            $xml->addChild('metadata');
        }

        $campos = [
            'titulo',
            'ultimaFechaActualizacion',
            'version',
            'abstracto',
            'licenciaUso',
            'formaDeCitar',
            'anexo1',
            'anexo2',
            'anexo3',
        ];

        foreach ($campos as $campo) {
            if (isset($d[$campo])) {
                $xml->metadata->$campo = trim($d[$campo]);
            }
        }

        return $xml->asXML($ruta);
    }
}