<?php
/**
 * Qué etiquetas y notas abren los alumnos (1.6.0): por cada video, cada etiqueta y nota con
 * cuántos alumnos la abrieron sobre cuántos llegaron a ese momento del video.
 *
 * "Abrieron" sale de ivplayer_toques (toque.php). "Llegaron" sale de los tramos vistos
 * (ivplayer_vistas.tramos): el alumno reprodujo algún tramo de 5 s mientras la etiqueta
 * estaba a la vista (para una nota, el tramo en que frena). La cuenta la hace
 * ivplayer_toques_resumen (lib.php, pura: la prueba tests/php/correr.php).
 *
 * Por defecto deja afuera a los administradores del sitio y a quien puede editar el curso
 * (docentes que miran la lección para probarla): --todos los incluye.
 *
 * Uso (en el servidor, desde la carpeta de Moodle):
 *   php mod/ivplayer/cli/toques.php                 todos los videos
 *   php mod/ivplayer/cli/toques.php --curso=12      los videos de un curso
 *   php mod/ivplayer/cli/toques.php --cmid=267      un video (el id de view.php?id=…)
 *   php mod/ivplayer/cli/toques.php --csv > t.csv   para abrir en una planilla
 *   php mod/ivplayer/cli/toques.php --desde=20261201 sólo lo visto desde ese día (AAAAMMDD)
 *
 * Sólo lee: no escribe nada en la base.
 *
 * @package    mod_ivplayer
 * @copyright  Hub Education
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/../lib.php');

[$opciones, $sueltas] = cli_get_params(
    ['curso' => 0, 'cmid' => 0, 'csv' => false, 'todos' => false, 'desde' => 0, 'help' => false],
    ['h' => 'help']
);
if ($sueltas) {
    cli_error('No conozco: ' . implode(' ', $sueltas) . '. Probá con --help.');
}
if ($opciones['help']) {
    echo "Qué etiquetas y notas abren los alumnos, por video.

Opciones:
  --curso=ID   sólo los videos de ese curso
  --cmid=ID    sólo ese video (el número de view.php?id=…)
  --csv        en CSV (para una planilla) en vez de texto
  --desde=AAAAMMDD  sólo los tramos vistos desde ese día (el de instalar la 1.6.0: antes
               no se guardaban los toques y el porcentaje saldría más bajo)
  --todos      incluir a los admins y a quien edita el curso (por defecto, afuera)
  -h, --help   esta ayuda
";
    exit(0);
}

$dbman = $DB->get_manager();
if (!$dbman->table_exists('ivplayer_toques')) {
    cli_error('Falta la tabla ivplayer_toques: corré antes php admin/cli/upgrade.php --non-interactive.');
}

$sql = "SELECT cm.id AS cmid, iv.id, iv.name, iv.interactions, c.id AS courseid, c.shortname
          FROM {ivplayer} iv
          JOIN {course} c ON c.id = iv.course
          JOIN {modules} m ON m.name = 'ivplayer'
          JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = iv.id
         WHERE 1 = 1";
$params = [];
if ((int) $opciones['curso'] > 0) {
    $sql .= ' AND c.id = :curso';
    $params['curso'] = (int) $opciones['curso'];
}
if ((int) $opciones['cmid'] > 0) {
    $sql .= ' AND cm.id = :cmid';
    $params['cmid'] = (int) $opciones['cmid'];
}
$sql .= ' ORDER BY c.shortname, cm.section, cm.id';
$videos = $DB->get_records_sql($sql, $params);
if (!$videos) {
    cli_error('No encontré videos con esos filtros.');
}

$desde = (int) $opciones['desde'];
if ($desde && !preg_match('/^20\d{6}$/D', (string) $desde)) {
    cli_error('--desde va como AAAAMMDD, por ejemplo --desde=20261201.');
}

$admins = array_map('intval', array_keys(get_admins()));
$csv = (bool) $opciones['csv'];
if ($csv) {
    $salida = fopen('php://output', 'w');
    fputcsv($salida, ['curso', 'cmid', 'video', 'segundo', 'tipo', 'interaccion', 'titulo', 'abrieron', 'llegaron', 'porcentaje', 'veces']);
}

$mmss = fn(float $s) => sprintf('%d:%02d', intdiv((int) floor($s), 60), (int) floor($s) % 60);

foreach ($videos as $v) {
    $contables = ivplayer_toques_contables($v->interactions);
    if (!$contables) {
        continue;
    }
    // A quién se deja afuera: admins y quien edita el curso (salvo --todos).
    $afuera = [];
    if (!$opciones['todos']) {
        $afuera = array_flip($admins);
        $editores = get_users_by_capability(context_course::instance($v->courseid), 'moodle/course:manageactivities', 'u.id');
        foreach (array_keys($editores) as $uid) {
            $afuera[(int) $uid] = true;
        }
    }

    $tramos = [];
    $rs = $DB->get_recordset_select('ivplayer_vistas', 'ivplayerid = :iv AND dia >= :desde', ['iv' => $v->id, 'desde' => $desde], '', 'id, userid, tramos');
    foreach ($rs as $f) {
        if (!isset($afuera[(int) $f->userid])) {
            $tramos[(int) $f->userid][] = (string) $f->tramos;
        }
    }
    $rs->close();

    $toques = [];
    foreach ($DB->get_records('ivplayer_toques', ['ivplayerid' => $v->id], '', 'id, userid, interactionid, veces') as $f) {
        if (!isset($afuera[(int) $f->userid])) {
            $toques[$f->interactionid][(int) $f->userid] = (int) $f->veces;
        }
    }

    $filas = ivplayer_toques_resumen($contables, $tramos, $toques);
    if ($csv) {
        foreach ($filas as $f) {
            fputcsv($salida, [$v->shortname, $v->cmid, $v->name, (int) floor($f['tiempo']), $f['tipo'] === 'label' ? 'etiqueta' : 'nota',
                $f['id'], $f['titulo'], $f['abrieron'], $f['llegaron'],
                $f['llegaron'] ? round(100 * $f['abrieron'] / $f['llegaron']) : '', $f['veces']]);
        }
        continue;
    }
    echo PHP_EOL . "{$v->shortname} · {$v->name} (cmid {$v->cmid})" . PHP_EOL;
    echo '  ' . str_pad('min', 7) . str_pad('tipo', 10) . str_pad('abrieron', 18) . str_pad('veces', 7) . 'título' . PHP_EOL;
    foreach ($filas as $f) {
        $proporcion = $f['abrieron'] . ' de ' . $f['llegaron'];
        if ($f['llegaron']) {
            $proporcion .= ' (' . round(100 * $f['abrieron'] / $f['llegaron']) . '%)';
        }
        echo '  ' . str_pad($mmss($f['tiempo']), 7) . str_pad($f['tipo'] === 'label' ? 'etiqueta' : 'nota', 10)
            . str_pad($proporcion, 18) . str_pad((string) $f['veces'], 7) . core_text::substr($f['titulo'], 0, 60) . PHP_EOL;
    }
}
if ($csv) {
    fclose($salida);
}
exit(0);
