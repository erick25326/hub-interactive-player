<?php
/**
 * AJAX endpoint: el alumno abrió una etiqueta o se le mostró una nota (1.6.0). El reproductor
 * lo manda una vez por apertura: tocar el pin de una etiqueta (o expandir el término en el
 * glosario de la TV), o una nota que frena el video. Suma 1 a `veces` en la fila del alumno,
 * video e interacción (ivplayer_toques), que la consulta cli/toques.php compara con los
 * tramos vistos. Los mismos chequeos que answer.php: sesskey, sesión, acceso a la actividad y
 * permiso de verla. La interacción tiene que ser una etiqueta o una nota de ESTA actividad
 * (ivplayer_toques_contables). No toca la nota ni la finalización.
 *
 * @package    mod_ivplayer
 * @copyright  Hub Education
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$cmid = required_param('cmid', PARAM_INT);
$interactionid = required_param('interactionid', PARAM_ALPHANUMEXT);

require_sesskey();

$cm = get_coursemodule_from_id('ivplayer', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$ivplayer = $DB->get_record('ivplayer', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ivplayer:view', $context);

header('Content-Type: application/json; charset=utf-8');

$contables = ivplayer_toques_contables($ivplayer->interactions);
if (!isset($contables[$interactionid])) {
    echo json_encode(['success' => false, 'error' => 'Unknown label or note']);
    exit;
}

// Un rechazo (success false) la cola del reproductor lo reintenta hasta 8 veces, espaciado,
// y lo descarta: nunca en bucle. Pasa si la tabla todavía no existe (upgrade sin correr) o si
// dos toques de la misma etiqueta chocan en la clave única al crear la fila (el reintento la
// encuentra y suma).
$clave = ['ivplayerid' => $ivplayer->id, 'userid' => $USER->id, 'interactionid' => $interactionid];
try {
    $record = $DB->get_record('ivplayer_toques', $clave);
    $fila = ivplayer_toque_a_guardar($record ?: null, time());
    if ($record) {
        // Sumar en la base, no lo leído: dos toques al mismo tiempo cuentan los dos.
        $DB->execute('UPDATE {ivplayer_toques} SET veces = veces + 1, timemodified = ? WHERE id = ?',
            [$fila->timemodified, $record->id]);
    } else {
        $DB->insert_record('ivplayer_toques', (object) ($clave + (array) $fila));
    }
} catch (\dml_exception $e) {
    echo json_encode(['success' => false, 'error' => 'Not stored']);
    exit;
}

echo json_encode(['success' => true]);
