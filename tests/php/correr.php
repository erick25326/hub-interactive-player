<?php
// Pruebas de las funciones PURAS de mod/ivplayer/lib.php, con PHP de verdad y sin
// Moodle: la firma de Bunny (HS256), la regla de "¿esta actividad usa Bunny?" que
// comparten player.php y firma.php, la lectura de lo que pega el docente, la
// normalización de los subtítulos a UTF-8 y los subtítulos para la TV (la firma del enlace
// de subtitulos.php y el paso a WebVTT estricto, con vectores-subtitulos.json, que
// comparte con la prueba de Node). Antes, la sintaxis de TODOS los .php del
// plugin (php -l): los que necesitan Moodle no los ejecuta ninguna prueba.
//
//   php tests/php/correr.php          (desde cualquier carpeta)
//
// Sale con 0 si todo da bien, 1 si algo falla y 2 si falta algo para correr.
//
// Las funciones NO se copian: se leen de lib.php cada vez, desde "function nombre(" hasta
// la primera "}" en la columna 0, y se cargan con eval. Así la prueba siempre mira el
// código que se instala. Para eso tienen que seguir siendo puras (sin get_config, $DB,
// archivos): si alguna empieza a usar Moodle, esto lo avisa antes de probarla.
//
// De Moodle se reemplaza lo mínimo: coding_exception y core_text::convert.
// Los vectores de la firma están en vectores-bunny.json (los comparte con la prueba en
// Node del espejo, tests/unit/bunny-espejo.test.mjs, que corre sin PHP).

error_reporting(E_ALL);
// Avisos y deprecaciones a la vista en el log de CI (no hacen fallar la prueba). Los
// silenciados con @ (iconv en core_text) no pasan por acá.
set_error_handler(function ($nivel, $mensaje, $archivo, $linea) {
    if (!(error_reporting() & $nivel)) {
        return false;
    }
    echo "AVISO PHP: $mensaje (línea $linea)" . PHP_EOL;
    return true;
});

foreach (['mbstring', 'iconv', 'json', 'hash'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "Falta la extensión '$extension' de PHP (Moodle también la exige)." . PHP_EOL);
        exit(2);
    }
}

if (!class_exists('coding_exception')) {
    // En Moodle es la excepción de "error de programación": acá alcanza con una propia.
    class coding_exception extends Exception {
    }
}

if (!class_exists('core_text')) {
    // Lo que hace core_text::convert de Moodle 4.x/5.x: iconv con //TRANSLIT, y false si
    // iconv no puede (un byte que no existe en la codificación de origen, UTF-16 cortado).
    class core_text {
        public static function convert($text, $fromcs, $tocs = 'utf-8') {
            $text = (string) $text;
            if ($text === '') {
                return '';
            }
            return @iconv(strtolower($fromcs), strtolower($tocs) . '//TRANSLIT', $text);
        }
    }
}

$funciones = [
    'ivplayer_bunny_normalizar_guid',
    'ivplayer_bunny_analizar',
    'ivplayer_bunny_normalizar_host',
    'ivplayer_bunny_error_de_entrada',
    'ivplayer_bunny_validar',
    'ivplayer_bunny_token',
    'ivplayer_bunny_firmar',
    'ivplayer_bunny_urls',
    'ivplayer_bunny_expires',
    'ivplayer_bunny_video',
    'ivplayer_reproductor_soporta_bunny',
    'ivplayer_subtitulos_normalizar',
    'ivplayer_app_cast_publicada',
    'ivplayer_bunny_configurador',
    'ivplayer_configurador_fuente_html',
    'ivplayer_respaldo_vimeo',
    'ivplayer_respaldo_forzar',
    'ivplayer_respaldo_datos',
    'ivplayer_modo_etiquetas',
    'ivplayer_config_base',
    'ivplayer_subtitulos_tv_firma',
    'ivplayer_subtitulos_tv_parametros',
    'ivplayer_subtitulos_tv_valida',
    'ivplayer_subtitulos_tv_tope',
    'ivplayer_subtitulos_cues',
    'ivplayer_subtitulos_a_vtt',
    'ivplayer_vistas_dia',
    'ivplayer_vistas_leer',
    'ivplayer_vistas_combinar',
    'ivplayer_pulso_opciones',
    'ivplayer_pulso_leer',
    'ivplayer_comentario_limpio',
    'ivplayer_comentario_textos',
    'ivplayer_respuesta_a_guardar',
    'ivplayer_toques_contables',
    'ivplayer_toque_a_guardar',
    'ivplayer_toques_resumen',
];

$rutalib = dirname(__DIR__, 2) . '/mod/ivplayer/lib.php';
$src = @file_get_contents($rutalib);
if ($src === false) {
    fwrite(STDERR, "No pude leer $rutalib" . PHP_EOL);
    exit(2);
}
// Con CRLF (checkout en Windows) o LF, igual.
$src = str_replace("\r\n", "\n", $src);

$codigo = '';
foreach ($funciones as $nombre) {
    $m = [];
    if (!preg_match('/^function ' . preg_quote($nombre, '/') . '\(/m', $src, $m, PREG_OFFSET_CAPTURE)) {
        fwrite(STDERR, "No encontré la función $nombre en lib.php (¿se renombró?)." . PHP_EOL);
        exit(1);
    }
    $desde = $m[0][1];
    $hasta = strpos($src, "\n}", $desde);
    if ($hasta === false) {
        fwrite(STDERR, "No encontré dónde termina $nombre en lib.php." . PHP_EOL);
        exit(1);
    }
    $cuerpo = substr($src, $desde, $hasta + 2 - $desde);
    // 🔴 Si una de estas empieza a usar Moodle ya no es pura: no se puede probar acá y,
    // peor, un cálculo podría tocar la base o la configuración.
    $moodle = [];
    if (preg_match('/\bget_config\b|\bget_file_storage\b|\$DB\b|\$CFG\b|\$USER\b|\bmoodle_exception\b|\brequire(_once)?\b/', $cuerpo, $moodle)) {
        fwrite(STDERR, "$nombre usa Moodle ({$moodle[0]}): sacalo a otra función o dejá de probarla acá." . PHP_EOL);
        exit(1);
    }
    $codigo .= $cuerpo . "\n";
}
// Las constantes que usan esas funciones, con el valor de lib.php (no copiado).
foreach (['IVPLAYER_BUNNY_TTL_CONFIGURADOR', 'IVPLAYER_SUBTITULOS_TV_SECRETO_MIN', 'IVPLAYER_SUBTITULOS_TV_MARGEN'] as $constante) {
    $m = [];
    if (!preg_match("/^define\\('" . $constante . "', (\\d+)\\);/m", $src, $m)) {
        fwrite(STDERR, "No encontré la constante $constante en lib.php." . PHP_EOL);
        exit(1);
    }
    if (!defined($constante)) {
        define($constante, (int) $m[1]);
    }
}
try {
    eval($codigo);
} catch (ParseError $e) {
    fwrite(STDERR, 'Las funciones leídas de lib.php no compilan: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$vectores = json_decode((string) file_get_contents(__DIR__ . '/vectores-bunny.json'), true);
if (!is_array($vectores)) {
    fwrite(STDERR, 'No pude leer vectores-bunny.json' . PHP_EOL);
    exit(2);
}

$ok = 0;
$mal = 0;
$okantes = 0;
$malantes = 0;

function chequear(string $nombre, $obtenido, $esperado): void {
    global $ok, $mal;
    if ($obtenido === $esperado) {
        $ok++;
        return;
    }
    $mal++;
    echo 'MAL  ' . $nombre . PHP_EOL;
    echo '     obtenido: ' . var_export($obtenido, true) . PHP_EOL;
    echo '     esperado: ' . var_export($esperado, true) . PHP_EOL;
}

// Cierra una sección: cuántas dieron bien y mal desde la anterior.
function seccion(string $titulo): void {
    global $ok, $mal, $okantes, $malantes;
    echo sprintf('%5d ok %3d mal  ', $ok - $okantes, $mal - $malantes) . $titulo . PHP_EOL;
    $okantes = $ok;
    $malantes = $mal;
}

// Lo que importa de los subtítulos: UTF-8 válido (json_encode no falla) o null. Con un
// solo byte inválido, json_encode del PLAYER_CONFIG da false y el reproductor queda sin
// config. $sinbom: además, que no empiece con el BOM de UTF-8.
function utf8_seguro($r, bool $sinbom = true): bool {
    if ($r === null) {
        return true;
    }
    return is_string($r) && $r !== '' && mb_check_encoding($r, 'UTF-8') && json_encode($r) !== false
        && (!$sinbom || strncmp($r, "\xEF\xBB\xBF", 3) !== 0);
}

echo 'PHP ' . PHP_VERSION . ' · ' . count($funciones) . ' funciones leídas de mod/ivplayer/lib.php' . PHP_EOL . PHP_EOL;

// ─── Sintaxis de todo el plugin ──────────────────────────────────────────────
// 🔴 player.php, firma.php y el resto necesitan Moodle para correr: ninguna prueba los
// ejecuta. Sin esto, un error de sintaxis llegaba al campus sin que nada lo frenara (con
// player.php roto, TODAS las lecciones dan error; con firma.php roto, el reproductor lo
// toma como "sin red" y termina en un cartel de conexión que no es cierto). php -l
// compila sin ejecutar. Si exec() no está habilitado, el analizador de PHP
// (token_get_all con TOKEN_PARSE) ve los errores de sintaxis, no todos los de compilación.
$raizplugin = dirname(__DIR__, 2) . '/mod/ivplayer';
$archivosphp = [];
$recorrido = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raizplugin, FilesystemIterator::SKIP_DOTS));
foreach ($recorrido as $archivo) {
    if ($archivo->isFile() && strtolower($archivo->getExtension()) === 'php') {
        $archivosphp[] = $archivo->getPathname();
    }
}
sort($archivosphp);
$conexec = function_exists('exec');
foreach ($archivosphp as $ruta) {
    $nombre = str_replace('\\', '/', substr($ruta, strlen($raizplugin) + 1));
    if ($conexec) {
        $salida = [];
        $estadolint = 1;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($ruta) . ' 2>&1', $salida, $estadolint);
        $resultado = $estadolint === 0 ? 'sin errores' : trim(implode(PHP_EOL, $salida));
    } else {
        try {
            token_get_all((string) file_get_contents($ruta), TOKEN_PARSE);
            $resultado = 'sin errores';
        } catch (ParseError $e) {
            $resultado = $e->getMessage() . ' (línea ' . $e->getLine() . ')';
        }
    }
    chequear('sintaxis de ' . $nombre, $resultado, 'sin errores');
}
chequear('se revisó la sintaxis de player.php y firma.php',
    in_array('player.php', array_map('basename', $archivosphp), true) && in_array('firma.php', array_map('basename', $archivosphp), true), true);
seccion('sintaxis de cada .php de mod/ivplayer (' . count($archivosphp) . ' archivos, ' . ($conexec ? 'php -l' : 'token_get_all') . ')');

// ─── Firma de Bunny ───────────────────────────────────────────────────────────
foreach ($vectores['token'] as $t) {
    chequear('token ' . $t['ruta'] . ' (' . $t['fuente'] . ')',
        ivplayer_bunny_token($t['clave'], $t['ruta'], $t['expires']), $t['esperado']);
}
seccion('token contra los vectores oficiales de Bunny');

foreach ($vectores['firmar'] as $f) {
    chequear('firmar ' . $f['nombre'], ivplayer_bunny_firmar($f['host'], $f['guid'], $f['clave'], $f['expires']), [
        'playlist' => $f['playlist'],
        'poster' => $f['poster'],
        'query' => $f['query'],
        'expires' => $f['expires'],
    ]);
    chequear('urls con clave ' . $f['nombre'], ivplayer_bunny_urls($f['host'], $f['guid'], $f['clave'], $f['expires']), [
        'playlist' => $f['playlist'],
        'poster' => $f['poster'],
        'firmada' => true,
        'expires' => $f['expires'],
    ]);
}
$u = $vectores['urlsSinClave'];
chequear('urls sin clave', ivplayer_bunny_urls($u['host'], $u['guid'], '', 0), $u['esperado']);
seccion('firmar y urls contra el SDK oficial de Bunny');

foreach ($vectores['rechazos'] as $r) {
    $lanzo = false;
    try {
        call_user_func_array('ivplayer_bunny_' . $r['funcion'], $r['args']);
    } catch (coding_exception $e) {
        $lanzo = true;
    } catch (Throwable $e) {
        $lanzo = 'otra excepción: ' . get_class($e) . ': ' . $e->getMessage();
    }
    chequear('rechaza: ' . $r['nombre'], $lanzo, true);
}
seccion('nunca se firma algo que no sea /<guid>/ de un host válido');

foreach ($vectores['expires'] as $e) {
    chequear('expires(' . $e[0] . ', ' . $e[1] . ')', ivplayer_bunny_expires($e[0], $e[1]), $e[2]);
}
seccion('vencimiento: hora en punto siguiente + TTL');

// La regla que comparten player.php (al armar la lección) y firma.php (al volver a
// firmarla con la lección abierta): si divergieran, firma.php podría firmar un video que
// la lección no reproduce, o negarse a renovar uno que sí.
foreach ($vectores['video'] as $v) {
    $r = ivplayer_bunny_video($v['guardado'], $v['host'], $v['clave'], $v['ttl'], $v['ahora'], $v['reproductor']);
    chequear('video ' . $v['nombre'], $r, $v['esperado']);
    // 🔴 Sale al navegador (PLAYER_CONFIG y la respuesta de firma.php): nunca la clave.
    // Serializado como lo serializa firma.php (sin escapar "/": con json_encode a secas,
    // una clave con "/" saldría escapada y strpos no la encontraría) y, además, campo por
    // campo, crudo.
    $sale = $v['clave'] !== '' && strpos((string) json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $v['clave']) !== false;
    foreach ((array) $r as $campo) {
        if ($v['clave'] !== '' && is_string($campo) && strpos($campo, $v['clave']) !== false) {
            $sale = true;
        }
    }
    chequear('video ' . $v['nombre'] . ': la clave no sale', $sale, false);
}
seccion('video de una actividad: la misma regla para player.php y firma.php');

// ─── Lo que pega el docente en el formulario ─────────────────────────────────
foreach ($vectores['normalizarGuid'] as $c) {
    chequear('normalizar_guid ' . var_export($c[0], true), ivplayer_bunny_normalizar_guid($c[0]), $c[1]);
}
seccion('normalizar_guid');
foreach ($vectores['normalizarHost'] as $c) {
    chequear('normalizar_host ' . var_export($c[0], true), ivplayer_bunny_normalizar_host($c[0]), $c[1]);
}
seccion('normalizar_host');
foreach ($vectores['analizar'] as $c) {
    chequear('analizar ' . var_export($c[0], true), ivplayer_bunny_analizar($c[0]), $c[1]);
}
seccion('analizar: GUID + host o biblioteca de origen');
foreach ($vectores['errorDeEntrada'] as $c) {
    chequear('error_de_entrada ' . var_export([$c[0], $c[1], $c[2], $c[3]], true),
        ivplayer_bunny_error_de_entrada($c[0], $c[1], $c[2], $c[3]), $c[4]);
}
seccion('error_de_entrada: otro host, otra biblioteca, sitio sin Bunny');
foreach ($vectores['soportaBunny'] as $c) {
    chequear('soporta_bunny ' . var_export($c[0], true), ivplayer_reproductor_soporta_bunny($c[0]), $c[1]);
}
seccion('reproductor instalado que soporta Bunny (marca loadSource)');

// ─── Subtítulos a UTF-8 ──────────────────────────────────────────────────────
$vtt = "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nAcci\u{F3}n y \u{F1}and\u{FA}\n";
$srt = "1\r\n00:00:01,000 --> 00:00:02,000\r\nC\u{E1}mara y \u{D3}ptica\r\n";
$bom8 = "\xEF\xBB\xBF";

chequear('UTF-8 válido queda igual', ivplayer_subtitulos_normalizar($vtt), $vtt);
chequear('el BOM de UTF-8 (exporte de Premiere) se saca', ivplayer_subtitulos_normalizar($bom8 . $vtt), $vtt);
chequear('UTF-16LE con BOM se pasa a UTF-8',
    ivplayer_subtitulos_normalizar("\xFF\xFE" . mb_convert_encoding($srt, 'UTF-16LE', 'UTF-8')), $srt);
chequear('UTF-16BE con BOM se pasa a UTF-8',
    ivplayer_subtitulos_normalizar("\xFE\xFF" . mb_convert_encoding($srt, 'UTF-16BE', 'UTF-8')), $srt);
chequear('Windows-1252 (SRT viejo) se pasa a UTF-8, comillas tipográficas y euro incluidos',
    ivplayer_subtitulos_normalizar("1\n00:00:01,000 --> 00:00:02,000\nCampa\xF1a \x93ok\x94 \x80\n"),
    "1\n00:00:01,000 --> 00:00:02,000\nCampa\u{F1}a \u{201C}ok\u{201D} \u{20AC}\n");

// UTF-8 con UN byte suelto (una línea editada en un editor ANSI): se limpia ese byte
// y el resto queda como estaba. Antes se convertía todo como Windows-1252 ("AcciÃ³n").
$roto = ivplayer_subtitulos_normalizar("Acci\u{F3}n \xFF y \u{F1}and\u{FA}\n");
chequear('UTF-8 con un byte roto: sale UTF-8 válido', utf8_seguro($roto) && $roto !== null, true);
chequear('UTF-8 con un byte roto: las letras buenas quedan intactas (sin "AcciÃ³n")',
    is_string($roto) && strpos($roto, "Acci\u{F3}n ") === 0 && strpos($roto, "\u{F1}and\u{FA}") !== false, true);

chequear('vacío: sin subtítulos', ivplayer_subtitulos_normalizar(''), null);
chequear('sólo espacios: sin subtítulos', ivplayer_subtitulos_normalizar(" \r\n\t "), null);
chequear('sólo el BOM: sin subtítulos', ivplayer_subtitulos_normalizar($bom8), null);
chequear('UTF-16LE vacío: sin subtítulos', ivplayer_subtitulos_normalizar("\xFF\xFE"), null);

// Entradas raras: el resultado exacto depende de iconv, pero NUNCA UTF-8 inválido.
$raras = [
    'Windows-1252 con un byte indefinido (0x81)' => "1\n00:00:01,000 --> 00:00:02,000\nCampa\x81a\n",
    'UTF-16LE con un byte de más al final' => "\xFF\xFE" . mb_convert_encoding($srt, 'UTF-16LE', 'UTF-8') . "\x00",
    'UTF-16LE sin BOM' => mb_convert_encoding($srt, 'UTF-16LE', 'UTF-8'),
    'BOM de UTF-8 seguido de Windows-1252' => $bom8 . "Campa\xF1a\n",
];
foreach ($raras as $nombre => $texto) {
    chequear('nunca UTF-8 inválido: ' . $nombre, utf8_seguro(ivplayer_subtitulos_normalizar($texto)), true);
}
// Bytes al azar con y sin BOM. Acá no se exige "sin BOM": un UTF-16 al azar puede traer
// un U+FEFF de verdad como primera letra, y eso es inofensivo; lo que rompe es el UTF-8 inválido.
mt_srand(2026);
$prefijos = ['', $bom8, "\xFF\xFE", "\xFE\xFF"];
$malos = 0;
for ($i = 0; $i < 500; $i++) {
    $bytes = $prefijos[$i % 4];
    $largo = mt_rand(0, 80);
    for ($k = 0; $k < $largo; $k++) {
        $bytes .= chr(mt_rand(0, 255));
    }
    if (!utf8_seguro(ivplayer_subtitulos_normalizar($bytes), false)) {
        $malos++;
        echo 'MAL  bytes al azar #' . $i . ': ' . bin2hex($bytes) . PHP_EOL;
    }
}
chequear('500 entradas de bytes al azar: siempre UTF-8 válido o null', $malos, 0);
seccion('subtítulos: BOM, UTF-16, Windows-1252, bytes rotos, vacío');

// ─── Subtítulos en la TV (1.4.0): la firma del enlace de subtitulos.php ─────────
// La TV baja el VTT sin la cookie del campus: la firma de la URL es el permiso. Los
// vectores (vectores-subtitulos.json) los calculó el HMAC de Node (tests/unit/
// subtitulos-tv.test.mjs los vuelve a calcular): dos implementaciones que dan lo mismo.
$vsubs = json_decode((string) file_get_contents(__DIR__ . '/vectores-subtitulos.json'), true);
if (!is_array($vsubs) || empty($vsubs['firma']) || empty($vsubs['casos'])) {
    fwrite(STDERR, 'No pude leer vectores-subtitulos.json' . PHP_EOL);
    exit(2);
}
foreach ($vsubs['firma'] as $f) {
    chequear("firma de cmid {$f['cmid']}, e {$f['e']} (contra el HMAC de Node)",
        ivplayer_subtitulos_tv_firma($f['cmid'], $f['e'], $f['secreto']), $f['esperada']);
    chequear("parámetros de cmid {$f['cmid']}", ivplayer_subtitulos_tv_parametros($f['cmid'], $f['e'], $f['secreto']),
        ['id' => $f['cmid'], 'e' => $f['e'], 's' => $f['esperada']]);
}
$sec = $vsubs['firma'][0]['secreto'];
$e0 = 1767225600;
$s0 = ivplayer_subtitulos_tv_firma(42, $e0, $sec);
$tope = ivplayer_subtitulos_tv_tope(21600);
chequear('el tope: la duración del token + la hora del redondeo + 5 min', [$tope, ivplayer_subtitulos_tv_tope(3600), ivplayer_subtitulos_tv_tope(-5)],
    [21600 + 3600 + 300, 3600 + 3600 + 300, 3600 + 300]);
chequear('base64url sin "=" ni "+" ni "/" (va tal cual en la query, PARAM_ALPHANUMEXT)', preg_match('/^[A-Za-z0-9_-]{43}$/D', (string) $s0), 1);
chequear('buena y vigente: pasa', ivplayer_subtitulos_tv_valida(42, $e0, $s0, $sec, $e0 - 3600, $tope), true);
chequear('vencida (justo en e, y después): 403', [ivplayer_subtitulos_tv_valida(42, $e0, $s0, $sec, $e0, $tope),
    ivplayer_subtitulos_tv_valida(42, $e0, $s0, $sec, $e0 + 1, $tope)], [false, false]);
chequear('un vencimiento más allá del tope no pasa aunque la firma sea buena (y justo en el tope, sí)',
    [ivplayer_subtitulos_tv_valida(42, $e0, $s0, $sec, $e0 - $tope - 1, $tope), ivplayer_subtitulos_tv_valida(42, $e0, $s0, $sec, $e0 - $tope, $tope)], [false, true]);
chequear('cmid alterado (la misma firma para otra actividad): 403', ivplayer_subtitulos_tv_valida(43, $e0, $s0, $sec, $e0 - 60, $tope), false);
chequear('e alterado (estirar el vencimiento): 403', ivplayer_subtitulos_tv_valida(42, $e0 + 3600, $s0, $sec, $e0 - 60, $tope), false);
$s0mal = substr($s0, 0, -1) . (substr($s0, -1) === 'A' ? 'B' : 'A');
chequear('firma con un carácter cambiado, recortada o de otro secreto: 403', [
    ivplayer_subtitulos_tv_valida(42, $e0, $s0mal, $sec, $e0 - 60, $tope),
    ivplayer_subtitulos_tv_valida(42, $e0, substr($s0, 0, 20), $sec, $e0 - 60, $tope),
    ivplayer_subtitulos_tv_valida(42, $e0, ivplayer_subtitulos_tv_firma(42, $e0, $sec . 'x'), $sec, $e0 - 60, $tope),
], [false, false, false]);
chequear('sin secreto o con uno corto (menos de 32): ni firma ni verificación', [
    ivplayer_subtitulos_tv_firma(42, $e0, ''), ivplayer_subtitulos_tv_firma(42, $e0, str_repeat('x', 31)),
    ivplayer_subtitulos_tv_parametros(42, $e0, ''), ivplayer_subtitulos_tv_valida(42, $e0, $s0, '', $e0 - 60, $tope),
    is_string(ivplayer_subtitulos_tv_firma(42, $e0, str_repeat('x', 32))),
], [null, null, null, false, true]);
chequear('cmid o vencimiento no positivos: sin firma', [ivplayer_subtitulos_tv_firma(0, $e0, $sec), ivplayer_subtitulos_tv_firma(-1, $e0, $sec),
    ivplayer_subtitulos_tv_firma(42, 0, $sec)], [null, null, null]);
chequear('lo que llega mal tipado (texto, arreglo, vacío) no pasa', [
    ivplayer_subtitulos_tv_valida('42', $e0, $s0, $sec, $e0 - 60, $tope), ivplayer_subtitulos_tv_valida(42, (string) $e0, $s0, $sec, $e0 - 60, $tope),
    ivplayer_subtitulos_tv_valida(42, $e0, [$s0], $sec, $e0 - 60, $tope), ivplayer_subtitulos_tv_valida(42, $e0, '', $sec, $e0 - 60, $tope),
    ivplayer_subtitulos_tv_valida(0, $e0, $s0, $sec, $e0 - 60, $tope),
], [false, false, false, false, false]);
// Los enlaces de verdad salen con el vencimiento de la firma del video
// (ivplayer_bunny_expires): tienen que pasar SIEMPRE, con cualquier duración del ajuste y
// a cualquier hora (también un segundo antes y justo en la hora en punto).
$malos = [];
foreach ([3600, 21600, 604800] as $ttl) {
    foreach ([1767225600, 1767225601, 1767229199, 1767227000] as $ahora) {
        $e = ivplayer_bunny_expires($ahora, $ttl);
        $p = ivplayer_subtitulos_tv_parametros(42, $e, $sec);
        if (!ivplayer_subtitulos_tv_valida($p['id'], $p['e'], $p['s'], $sec, $ahora, ivplayer_subtitulos_tv_tope($ttl))) {
            $malos[] = "$ttl@$ahora";
        }
    }
}
chequear('un enlace con el vencimiento del video (ivplayer_bunny_expires) pasa con cualquier duración y hora', $malos, []);
chequear('el secreto no sale en los parámetros (van a PLAYER_CONFIG y a la TV)',
    strpos((string) json_encode(ivplayer_subtitulos_tv_parametros(42, $e0, $sec), JSON_UNESCAPED_SLASHES), $sec), false);
seccion('subtítulos en la TV: firma y verificación del enlace (vencido, tope, cmid o e alterados)');

// El VTT que baja la TV: los MISMOS cues que dibuja el celular (parseVTT de
// src/subtitulos.js, que la prueba de Node pasa por los mismos vectores), en WebVTT
// estricto. Un SRT pasa a WebVTT.
foreach ($vsubs['casos'] as $c) {
    chequear('cues: ' . $c['nombre'], ivplayer_subtitulos_cues($c['entrada']), $c['cues']);
    chequear('WebVTT: ' . $c['nombre'], ivplayer_subtitulos_a_vtt($c['entrada']), $c['vtt']);
    if ($c['vtt'] !== null) {
        // Pasar dos veces no cambia nada: lo que se sirve ya es la forma final.
        chequear('WebVTT dos veces = una: ' . $c['nombre'], ivplayer_subtitulos_a_vtt($c['vtt']), $c['vtt']);
    }
}
// Con la normalización de antes (lo que hace subtitulos.php: ivplayer_subtitulos_texto y
// después esto): un SRT viejo en UTF-16 o Windows-1252 también llega a la TV.
$srt16 = "\xFF\xFE" . mb_convert_encoding("1\r\n00:00:01,000 --> 00:00:02,000\r\nCámara\r\n", 'UTF-16LE', 'UTF-8');
chequear('SRT en UTF-16 con BOM → WebVTT en UTF-8', ivplayer_subtitulos_a_vtt((string) ivplayer_subtitulos_normalizar($srt16)),
    "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nCámara\n");
chequear('SRT en Windows-1252 → WebVTT en UTF-8', ivplayer_subtitulos_a_vtt((string) ivplayer_subtitulos_normalizar("1\n00:00:01,000 --> 00:00:02,000\nCampa\xF1a\n")),
    "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nCampaña\n");
// Entradas al azar: lo que sale es null o WebVTT con los tiempos en su forma estricta.
mt_srand(1904);
$malos = 0;
$piezas = ["\n", "\r\n", ' --> ', '00:00:0', '1,5', '2.000', '<i>', '</i>', '&amp;', '&#65;', 'á', ' ', '1', 'texto', 'WEBVTT'];
for ($i = 0; $i < 400; $i++) {
    $x = '';
    for ($k = mt_rand(0, 40); $k > 0; $k--) {
        $x .= $piezas[mt_rand(0, count($piezas) - 1)];
    }
    $r = ivplayer_subtitulos_a_vtt($x);
    if ($r === null) {
        continue;
    }
    $bien = strncmp($r, "WEBVTT\n\n", 8) === 0 && mb_check_encoding($r, 'UTF-8');
    foreach (explode("\n\n", substr($r, 8, -1)) as $bloque) {
        $l = explode("\n", $bloque);
        $bien = $bien && count($l) >= 2 && preg_match('/^\d{2}:\d{2}:\d{2}\.\d{3} --> \d{2}:\d{2}:\d{2}\.\d{3}$/D', $l[0])
            && strpos($bloque, '<') === false && strpos(implode("\n", array_slice($l, 1)), '-->') === false;
    }
    if (!$bien) {
        $malos++;
        echo 'MAL  WebVTT al azar #' . $i . ': ' . json_encode($x) . PHP_EOL;
    }
}
chequear('400 entradas armadas al azar: null o WebVTT estricto', $malos, 0);
seccion('subtítulos en la TV: SRT y VTT flojo → WebVTT estricto, con los cues del celular');

// ─── La casilla "La app con Chromecast ya está publicada" (1.4.0) ────────────
// player.php pone ivplayer_app_cast_publicada(get_config(...)) en MOODLE_CONTEXT
// (tests/unit/lib-php.test.mjs mira que siga ahí). get_config da false con el ajuste sin
// guardar (recién instalado): tiene que quedar apagada, y el reproductor no dice
// "actualizá la app" hasta que Erick la prenda.
chequear('sin el ajuste guardado (get_config da false): apagada', ivplayer_app_cast_publicada(false), false);
chequear('guardado apagado ("0"): apagada', ivplayer_app_cast_publicada('0'), false);
chequear('guardado prendido ("1"): prendida', ivplayer_app_cast_publicada('1'), true);
chequear('vacío: apagada', ivplayer_app_cast_publicada(''), false);
chequear('null: apagada', ivplayer_app_cast_publicada(null), false);
chequear('cualquier otro texto: apagada', ivplayer_app_cast_publicada('si'), false);
chequear('un arreglo no la prende', ivplayer_app_cast_publicada(['1']), false);
chequear('en el contexto del reproductor sale como booleano JSON',
    json_encode(['appCastPublicada' => ivplayer_app_cast_publicada(false)]), '{"appCastPublicada":false}');
seccion('casilla appcastpublicada: booleano, apagada sin guardar');

// ─── Configurador de interacciones con el video de Bunny (plan 0.3) ──────────
// mod_form.php firma, para quien puede editar la actividad, un enlace de vida corta al
// playlist (ivplayer_bunny_configurador) y lo deja en un bloque JSON que su script lee y
// saca de la página (ivplayer_configurador_fuente_html). Lo que hace el script, el nivel
// navegador (escenarios/configurador-bunny.mjs).
$fc = $vectores['firmar'][0];
$ahorac = 1700000123;
$expc = ivplayer_bunny_expires($ahorac, IVPLAYER_BUNNY_TTL_CONFIGURADOR);
$rc = ivplayer_bunny_configurador($fc['guid'], $fc['host'], $fc['clave'], $ahorac, true);
chequear('firmado como la lección, con la vida del configurador', $rc, [
    'playlist' => ivplayer_bunny_urls($fc['host'], $fc['guid'], $fc['clave'], $expc)['playlist'],
    'expires' => $expc,
    'ahora' => $ahorac,
    'guid' => $fc['guid'],
]);
chequear('vida corta: entre 2 y 3 h (hora en punto siguiente + 2 h)',
    is_array($rc) && $rc['expires'] - $ahorac > 7200 && $rc['expires'] - $ahorac <= 10800, true);
chequear('vida mínima del configurador: 2 h, menos que la de la lección por defecto',
    [IVPLAYER_BUNNY_TTL_CONFIGURADOR, IVPLAYER_BUNNY_TTL_CONFIGURADOR < 21600], [7200, true]);
chequear('sólo el playlist: ni la miniatura ni el token suelto (query)', array_keys((array) $rc), ['playlist', 'expires', 'ahora', 'guid']);
chequear('la clave no sale', strpos((string) json_encode($rc, JSON_UNESCAPED_SLASHES), $fc['clave']), false);
chequear('el GUID guardado a mano en mayúsculas sale normalizado (lo compara el formulario)',
    ivplayer_bunny_configurador(' ' . strtoupper($fc['guid']) . ' ', $fc['host'], $fc['clave'], $ahorac, true)['guid'] ?? null, $fc['guid']);
$planac = ivplayer_bunny_configurador($fc['guid'], $fc['host'], '', $ahorac, true);
chequear('sitio sin clave: el enlace plano, sin vencimiento', $planac, [
    'playlist' => 'https://' . $fc['host'] . '/' . $fc['guid'] . '/playlist.m3u8',
    'expires' => null,
    'ahora' => $ahorac,
    'guid' => $fc['guid'],
]);
// LA regla de la lección: el configurador muestra el video que ve el alumno.
foreach ($vectores['video'] as $v) {
    $c = ivplayer_bunny_configurador($v['guardado'], $v['host'], $v['clave'], $v['ahora'], $v['reproductor']);
    $l = ivplayer_bunny_video($v['guardado'], $v['host'], $v['clave'], $v['ttl'], $v['ahora'], $v['reproductor']);
    chequear('misma regla que la lección: ' . $v['nombre'], $c === null, $l === null);
}
seccion('configurador: enlace de Bunny de vida corta, con la regla de la lección');

chequear('bloque: sin fuente, nada', ivplayer_configurador_fuente_html(null), '');
$bc = ivplayer_configurador_fuente_html($rc);
$abre = '<script type="application/json" id="ivplayer-video-firmado">';
chequear('bloque: un <script type="application/json"> con id fijo', [strpos($bc, $abre), substr($bc, -9)], [0, '</script>']);
$jsonc = substr($bc, strlen($abre), -9);
chequear('bloque: el JSON se lee igual (como JSON.parse del script)', json_decode($jsonc, true), $rc);
$malc = ['playlist' => "https://x/</script><script>alert(1)</script><!--&'\"", 'expires' => 1, 'ahora' => 1, 'guid' => 'g'];
$bmc = ivplayer_configurador_fuente_html($malc);
chequear('bloque: un "</script>" adentro no lo cierra antes de tiempo', substr_count(strtolower($bmc), '</script'), 1);
chequear('bloque: ni "<" ni "<!--" crudos adentro', preg_match('/<|>/', substr($bmc, strlen($abre), -9)), 0);
chequear('bloque: y se lee igual', json_decode(substr($bmc, strlen($abre), -9), true), $malc);
seccion('configurador: bloque JSON en el formulario (no es un campo)');

// ─── Evento de vista: view.php → ivplayer_view() ─────────────────────────────
// Sin Moodle no hay log: se prueba el CABLEADO con lo mínimo de \core\event y de
// completion_info. Qué evento sale, con qué datos (los que valida el de core: objectid,
// objecttable y un contexto de módulo), una sola vez, y la finalización DESPUÉS, como
// page_view() de core. Que la vista llegue al log lo confirma sólo el campus (README,
// "Vistas en el log del campus").
// ivplayer_view no es pura (usa completion_info y la clase del evento): se lee aparte,
// sin pasar por el control de arriba, y corre sólo contra estos reemplazos.
if (!defined('MOODLE_INTERNAL')) {
    define('MOODLE_INTERNAL', true);
}
eval('namespace core\event;
abstract class course_module_viewed {
    public static $registro = [];
    protected $data = [];
    protected $context = null;
    public $snapshots = [];
    private $disparado = false;
    final public static function create(?array $data = null) {
        $evento = new static();
        $evento->init();
        $evento->data["objectid"] = $data["objectid"] ?? null;
        $evento->context = $data["context"] ?? null;
        // Lo que exige validate_data() de core para un "módulo visto" (70 = CONTEXT_MODULE).
        if (empty($evento->data["objectid"])) { throw new \coding_exception("falta objectid"); }
        if (empty($evento->data["objecttable"])) { throw new \coding_exception("falta objecttable (va en init)"); }
        if (!is_object($evento->context) || ($evento->context->contextlevel ?? null) !== 70) { throw new \coding_exception("el contexto tiene que ser del módulo"); }
        return $evento;
    }
    protected function init() {
        $this->data["crud"] = "r";
        $this->data["edulevel"] = 2;
    }
    public function add_record_snapshot($tabla, $registro) {
        if ($this->disparado) { throw new \coding_exception("snapshot después de trigger()"); }
        $this->snapshots[$tabla] = $registro;
    }
    public function trigger() {
        if ($this->disparado) { throw new \coding_exception("trigger() dos veces"); }
        $this->disparado = true;
        self::$registro[] = ["evento", get_class($this), $this->data, $this->context, $this->snapshots];
    }
}');
if (!class_exists('completion_info')) {
    class completion_info {
        private $curso;
        public function __construct($curso) {
            $this->curso = $curso;
        }
        public function set_module_viewed($cm, $userid = 0) {
            \core\event\course_module_viewed::$registro[] = ['visto', $cm, $this->curso];
        }
    }
}
$mview = [];
if (!preg_match('/^function ivplayer_view\(.*?^\}/ms', $src, $mview)) {
    chequear('ivplayer_view está en lib.php', false, true);
} else {
    eval($mview[0]);
    $curso = (object) ['id' => 5];
    $cmprueba = (object) ['id' => 393, 'course' => 5, 'instance' => 42, 'modname' => 'ivplayer'];
    $ivprueba = (object) ['id' => 42, 'course' => 5, 'name' => 'Lección de prueba'];
    $contexto = (object) ['id' => 900, 'contextlevel' => 70, 'instanceid' => 393];

    // Antes del upgrade la clase no está en el mapa de clases (acá, sin autoloader, todavía
    // no se cargó): no rompe y la finalización se marca igual.
    \core\event\course_module_viewed::$registro = [];
    $error = null;
    try {
        ivplayer_view($ivprueba, $curso, $cmprueba, $contexto);
    } catch (Throwable $e) {
        $error = get_class($e) . ': ' . $e->getMessage();
    }
    chequear('sin la clase del evento (antes del upgrade): view.php no rompe', $error, null);
    chequear('sin la clase del evento: igual marca el "visto" de la finalización',
        \core\event\course_module_viewed::$registro, [['visto', $cmprueba, $curso]]);

    require $raizplugin . '/classes/event/course_module_viewed.php';
    chequear('el evento propio es un "módulo visto" de core',
        is_subclass_of('mod_ivplayer\event\course_module_viewed', 'core\event\course_module_viewed'), true);
    chequear('al restaurar un respaldo, el objectid sigue el mapeo de la instancia',
        \mod_ivplayer\event\course_module_viewed::get_objectid_mapping(), ['db' => 'ivplayer', 'restore' => 'ivplayer']);

    \core\event\course_module_viewed::$registro = [];
    $error = null;
    try {
        ivplayer_view($ivprueba, $curso, $cmprueba, $contexto);
    } catch (Throwable $e) {
        $error = get_class($e) . ': ' . $e->getMessage();
    }
    $reg = \core\event\course_module_viewed::$registro;
    chequear('con la clase: no rompe', $error, null);
    chequear('un evento y un "visto", en ese orden (como page_view() de core)', array_column($reg, 0), ['evento', 'visto']);
    $ev = $reg[0] ?? [null, null, [], null, []];
    chequear('el evento es mod_ivplayer\event\course_module_viewed', $ev[1], 'mod_ivplayer\event\course_module_viewed');
    chequear('objecttable ivplayer y objectid = la instancia (no el cmid)',
        [$ev[2]['objecttable'] ?? null, $ev[2]['objectid'] ?? null], ['ivplayer', 42]);
    chequear('lectura y nivel "participación" (los pone el de core: cuenta en los informes)',
        [$ev[2]['crud'] ?? null, $ev[2]['edulevel'] ?? null], ['r', 2]);
    chequear('en el contexto del módulo', $ev[3] === $contexto, true);
    chequear('con las fotos del módulo, el curso y la instancia',
        [($ev[4]['course_modules'] ?? null) === $cmprueba, ($ev[4]['course'] ?? null) === $curso, ($ev[4]['ivplayer'] ?? null) === $ivprueba],
        [true, true, true]);
    chequear('el "visto" de la finalización es de este módulo y este curso', $reg[1] ?? null, ['visto', $cmprueba, $curso]);
}
seccion('evento de vista: ivplayer_view() (sin la clase y con ella)');

// ─── Red de seguridad: Vimeo si el CDN de Bunny falla (plan Bunny 0.4) ───────
// player.php respeta ?origen=vimeo (y ofrece la red, respaldoUrl, en una carga de Bunny)
// sólo con el ajuste respaldovimeo prendido y la actividad con ID de Vimeo; respaldo.php
// usa la misma regla para no registrar un salto que la lección después ignora. get_config
// da false con el ajuste sin guardar (recién instalado): apagada.
chequear('red: sin el ajuste guardado (false), apagada', ivplayer_respaldo_vimeo(false, '111111111'), false);
chequear('red: ajuste apagado ("0"), apagada', ivplayer_respaldo_vimeo('0', '111111111'), false);
chequear('red: ajuste prendido y con ID de Vimeo, prendida', ivplayer_respaldo_vimeo('1', '111111111'), true);
chequear('red: ajuste prendido con el ID como número', ivplayer_respaldo_vimeo('1', 111111111), true);
chequear('red: ajuste prendido sin ID de Vimeo (vacío), apagada', ivplayer_respaldo_vimeo('1', ''), false);
chequear('red: ajuste prendido sin ID de Vimeo (espacios), apagada', ivplayer_respaldo_vimeo('1', "  \t"), false);
chequear('red: ajuste prendido sin ID de Vimeo (NULL de la base), apagada', ivplayer_respaldo_vimeo('1', null), false);
chequear('red: un arreglo como ID no cuenta', ivplayer_respaldo_vimeo('1', ['111111111']), false);
chequear('red: cualquier otro valor del ajuste, apagada',
    [ivplayer_respaldo_vimeo('si', '1'), ivplayer_respaldo_vimeo(1.5, '1'), ivplayer_respaldo_vimeo(['1'], '1'), ivplayer_respaldo_vimeo(null, '1')],
    [false, false, false, false]);
chequear('player.php fuerza Vimeo: origen=vimeo + ajuste + ID', ivplayer_respaldo_forzar('1', '111111111', 'vimeo'), true);
chequear('player.php ignora origen=vimeo con el ajuste apagado', ivplayer_respaldo_forzar('0', '111111111', 'vimeo'), false);
chequear('player.php ignora origen=vimeo sin el ajuste guardado', ivplayer_respaldo_forzar(false, '111111111', 'vimeo'), false);
chequear('player.php ignora origen=vimeo en una actividad sin ID de Vimeo', ivplayer_respaldo_forzar('1', '', 'vimeo'), false);
chequear('player.php sin origen (la carga de siempre): no fuerza', ivplayer_respaldo_forzar('1', '111111111', ''), false);
chequear('player.php con otro origen: no fuerza',
    [ivplayer_respaldo_forzar('1', '111111111', 'bunny'), ivplayer_respaldo_forzar('1', '111111111', 'Vimeo'), ivplayer_respaldo_forzar('1', '111111111', null)],
    [false, false, false]);
seccion('red de seguridad: la regla de player.php (ajuste + ID de Vimeo + origen=vimeo)');

// respaldo.php sólo registra (y el reproductor sólo salta con su ok) las fallas del CDN.
chequear('causa: 404', ivplayer_respaldo_datos('http-404', 404, 'manifestLoadError'), ['causa' => 'http-404', 'codigo' => 404, 'detalle' => 'manifestLoadError']);
chequear('causa: 503 (el código sale de la causa)', ivplayer_respaldo_datos('http-503', '503', 'fragLoadError'), ['causa' => 'http-503', 'codigo' => 503, 'detalle' => 'fragLoadError']);
chequear('causa: un código que contradice la causa HTTP se corrige', ivplayer_respaldo_datos('http-502', 0, ''), ['causa' => 'http-502', 'codigo' => 502, 'detalle' => '']);
chequear('causa: red sin código', ivplayer_respaldo_datos('red', 0, 'manifestLoadError'), ['causa' => 'red', 'codigo' => 0, 'detalle' => 'manifestLoadError']);
chequear('causa: medio', ivplayer_respaldo_datos('medio', '', '')['causa'] ?? null, 'medio');
chequear('causa: el detalle del HLS nativo (nativo-segmento) pasa entero',
    ivplayer_respaldo_datos('http-404', 404, 'nativo-segmento'), ['causa' => 'http-404', 'codigo' => 404, 'detalle' => 'nativo-segmento']);
// 'otro' (cualquier otro fatal de hls.js) no está en la lista del plan: ni salta ni se registra.
foreach (['otro', 'http-401', 'http-403', 'http-410', 'http-400', 'http-200', 'http-5000', 'sesion', 'permiso', 'acceso', '', 'RED', ' red', "red\n", 'http-404x'] as $mala) {
    chequear('causa rechazada: ' . json_encode($mala), ivplayer_respaldo_datos($mala, 0, ''), null);
}
chequear('causa rechazada: no es texto', [ivplayer_respaldo_datos(null, 0, ''), ivplayer_respaldo_datos(['red'], 0, ''), ivplayer_respaldo_datos(404, 404, '')], [null, null, null]);
chequear('nunca por la firma, aunque venga con otra causa: 401/403/410',
    [ivplayer_respaldo_datos('red', 403, ''), ivplayer_respaldo_datos('medio', '401', ''), ivplayer_respaldo_datos('http-404', 410, '')], [null, null, null]);
chequear('código fuera de rango o raro: 0',
    [ivplayer_respaldo_datos('red', 9999, '')['codigo'], ivplayer_respaldo_datos('red', -5, '')['codigo'], ivplayer_respaldo_datos('red', 'x', '')['codigo']], [0, 0, 0]);
$dmal = ivplayer_respaldo_datos('medio', 0, "PIPELINE_ERROR_DECODE: <script>alert('x')</script>\n" . str_repeat('a', 200));
chequear('detalle: sólo letras, números y _.:- (va al log)', preg_match('/^[A-Za-z0-9_.:-]*$/D', $dmal['detalle']), 1);
chequear('detalle: corto (64)', strlen($dmal['detalle']) <= 64, true);
chequear('detalle: lo útil queda', strpos($dmal['detalle'], 'PIPELINE_ERROR_DECODE:') === 0, true);
chequear('detalle: si no es texto, vacío', ivplayer_respaldo_datos('red', 0, ['x'])['detalle'], '');
seccion('red de seguridad: las causas que acepta respaldo.php (sólo fallas del CDN)');

// El registro del salto (ivplayer_respaldo_registrar, que llama respaldo.php): sin Moodle
// no hay log, se prueba el CABLEADO con lo mínimo de \core\event\base, como el evento de
// vista. Que llegue al log lo confirma el campus (README, "Red de seguridad").
if (!defined('CONTEXT_MODULE')) {
    define('CONTEXT_MODULE', 70);
}
eval('namespace core\event;
abstract class base {
    const LEVEL_TEACHING = 1;
    const LEVEL_PARTICIPATING = 2;
    const LEVEL_OTHER = 0;
    public static $registro = [];
    protected $data = [];
    public $snapshots = [];
    private $disparado = false;
    abstract protected function init();
    final public static function create(?array $data = null) {
        $evento = new static();
        $evento->init();
        $contexto = $data["context"] ?? null;
        $evento->data["objectid"] = $data["objectid"] ?? null;
        $evento->data["other"] = $data["other"] ?? null;
        $evento->data["contextlevel"] = is_object($contexto) ? ($contexto->contextlevel ?? null) : null;
        $evento->data["contextinstanceid"] = is_object($contexto) ? ($contexto->instanceid ?? null) : null;
        $evento->data["userid"] = 3;
        $evento->data["contexto"] = $contexto;
        $evento->validate_data();
        return $evento;
    }
    protected function validate_data() {
        // Lo de core para un evento con objectid: objecttable puesto en init().
        if (!empty($this->data["objectid"]) && empty($this->data["objecttable"])) { throw new \coding_exception("falta objecttable (va en init)"); }
    }
    // Como core: sin __isset, empty($this->other["causa"]) daría "vacío" aunque esté.
    public function __get($nombre) { return $this->data[$nombre] ?? null; }
    public function __isset($nombre) { return isset($this->data[$nombre]); }
    public function add_record_snapshot($tabla, $registro) {
        if ($this->disparado) { throw new \coding_exception("snapshot después de trigger()"); }
        $this->snapshots[$tabla] = $registro;
    }
    public function trigger() {
        if ($this->disparado) { throw new \coding_exception("trigger() dos veces"); }
        $this->disparado = true;
        self::$registro[] = [get_class($this), $this->data, $this->snapshots];
    }
}');
$mreg = [];
if (!preg_match('/^function ivplayer_respaldo_registrar\(.*?^\}/ms', $src, $mreg)) {
    chequear('ivplayer_respaldo_registrar está en lib.php', false, true);
} else {
    eval($mreg[0]);
    $curso = (object) ['id' => 5];
    $cmprueba = (object) ['id' => 393, 'course' => 5, 'instance' => 42, 'modname' => 'ivplayer'];
    $ivprueba = (object) ['id' => 42, 'course' => 5, 'name' => 'Lección de prueba', 'vimeoid' => '111111111'];
    $contexto = (object) ['id' => 900, 'contextlevel' => 70, 'instanceid' => 393];
    $datosr = ivplayer_respaldo_datos('http-404', 404, 'manifestLoadError');

    // Antes del upgrade la clase no está (acá todavía no se cargó): no rompe ni registra.
    \core\event\base::$registro = [];
    $error = null;
    $r = null;
    try {
        $r = ivplayer_respaldo_registrar($ivprueba, $curso, $cmprueba, $contexto, $datosr);
    } catch (Throwable $e) {
        $error = get_class($e) . ': ' . $e->getMessage();
    }
    chequear('registro sin la clase (antes del upgrade): no rompe y dice que no registró', [$error, $r, \core\event\base::$registro], [null, false, []]);

    require $raizplugin . '/classes/event/respaldo_vimeo_usado.php';
    chequear('el evento propio es un evento de core', is_subclass_of('mod_ivplayer\event\respaldo_vimeo_usado', 'core\event\base'), true);
    \core\event\base::$registro = [];
    $error = null;
    try {
        $r = ivplayer_respaldo_registrar($ivprueba, $curso, $cmprueba, $contexto, $datosr);
    } catch (Throwable $e) {
        $error = get_class($e) . ': ' . $e->getMessage();
    }
    $reg = \core\event\base::$registro;
    chequear('registro con la clase: no rompe, registró, una fila', [$error, $r, count($reg)], [null, true, 1]);
    $ev = $reg[0] ?? [null, [], []];
    chequear('el evento es mod_ivplayer\event\respaldo_vimeo_usado', $ev[0], 'mod_ivplayer\event\respaldo_vimeo_usado');
    chequear('objecttable ivplayer y objectid = la instancia (no el cmid)', [$ev[1]['objecttable'] ?? null, $ev[1]['objectid'] ?? null], ['ivplayer', 42]);
    chequear('lectura y nivel "otro" (no cuenta como participación)', [$ev[1]['crud'] ?? null, $ev[1]['edulevel'] ?? null], ['r', 0]);
    chequear('la causa, el código y el detalle van en other (es lo que se cuenta)', $ev[1]['other'] ?? null, ['causa' => 'http-404', 'codigo' => 404, 'detalle' => 'manifestLoadError']);
    chequear('en el contexto del módulo', ($ev[1]['contexto'] ?? null) === $contexto, true);
    chequear('con las fotos del módulo, el curso y la instancia',
        [($ev[2]['course_modules'] ?? null) === $cmprueba, ($ev[2]['course'] ?? null) === $curso, ($ev[2]['ivplayer'] ?? null) === $ivprueba], [true, true, true]);
    $error = null;
    try {
        \mod_ivplayer\event\respaldo_vimeo_usado::create(['objectid' => 42, 'context' => $contexto, 'other' => []]);
    } catch (Throwable $e) {
        $error = get_class($e);
    }
    chequear('sin la causa no se puede crear (validate_data)', $error, 'coding_exception');
    $error = null;
    try {
        \mod_ivplayer\event\respaldo_vimeo_usado::create(['objectid' => 42, 'context' => (object) ['contextlevel' => 50, 'instanceid' => 5], 'other' => $datosr]);
    } catch (Throwable $e) {
        $error = get_class($e);
    }
    chequear('fuera del contexto de un módulo no se puede crear', $error, 'coding_exception');
    chequear('al restaurar: objectid por el mapeo de la instancia, other sin ids',
        [\mod_ivplayer\event\respaldo_vimeo_usado::get_objectid_mapping(), \mod_ivplayer\event\respaldo_vimeo_usado::get_other_mapping()],
        [['db' => 'ivplayer', 'restore' => 'ivplayer'], false]);
    $desc = \mod_ivplayer\event\respaldo_vimeo_usado::create(['objectid' => 42, 'context' => $contexto, 'other' => $datosr])->get_description();
    chequear('la descripción nombra la causa, el código, el detalle y el módulo',
        [strpos($desc, "'http-404'") !== false, strpos($desc, 'HTTP code 404') !== false, strpos($desc, "'manifestLoadError'") !== false, strpos($desc, "'393'") !== false],
        [true, true, true, true]);
}
seccion('red de seguridad: registro del salto (ivplayer_respaldo_registrar, sin la clase y con ella)');

// ─── Etiquetas: glosario interactivo o en pantalla (1.4.0) ──────────────────
// player.php pasa el modo de la actividad en PLAYER_CONFIG.etiquetas (ivplayer_config_base).
// Lo guardado en la columna: sólo 'pantalla' vuelve a los pines; NULL (el upgrade sin
// correr, un backup viejo), vacío o cualquier otra cosa es el glosario, el de por defecto.
chequear('etiquetas: "pantalla" vuelve a los pines', ivplayer_modo_etiquetas('pantalla'), 'pantalla');
chequear('etiquetas: "glosario"', ivplayer_modo_etiquetas('glosario'), 'glosario');
chequear('etiquetas: con espacios alrededor, igual', ivplayer_modo_etiquetas(" pantalla\n"), 'pantalla');
chequear('etiquetas: NULL, vacío, otra cosa, otra mayúscula o no texto → el glosario',
    [ivplayer_modo_etiquetas(null), ivplayer_modo_etiquetas(''), ivplayer_modo_etiquetas('pines'), ivplayer_modo_etiquetas('Pantalla'),
        ivplayer_modo_etiquetas(['pantalla']), ivplayer_modo_etiquetas(1), ivplayer_modo_etiquetas(false)],
    ['glosario', 'glosario', 'glosario', 'glosario', 'glosario', 'glosario', 'glosario']);

$videobunny = ['vimeoId' => '', 'vimeoHash' => null, 'videoUrl' => 'https://vz-ejemplo.b-cdn.net/11111111-2222-4333-8444-555555555555/playlist.m3u8', 'poster' => null];
$ivetq = (object) ['name' => 'Lección de prueba', 'videoloop' => '0', 'etiquetas' => 'pantalla',
    'interactions' => '[{"id":"e2","type":"label","time":2,"data":{"text":"Data Link","definition":"Def."}}]'];
$cfg = ivplayer_config_base($ivetq, $videobunny);
chequear('config: el modo de la actividad va en PLAYER_CONFIG.etiquetas', $cfg['etiquetas'], 'pantalla');
chequear('config: las mismas claves de antes más etiquetas, en ese orden',
    array_keys($cfg), ['title', 'vimeoId', 'vimeoHash', 'videoUrl', 'poster', 'loop', 'interactions', 'etiquetas']);
chequear('config: título, bucle e interacciones como antes',
    [$cfg['title'], $cfg['loop'], $cfg['interactions'][0]['id'] ?? null], ['Lección de prueba', false, 'e2']);
$sincolumna = (object) ['name' => 'X', 'videoloop' => 1, 'interactions' => ''];
chequear('config: sin la columna (código nuevo, upgrade sin correr): el glosario, sin avisos de PHP',
    [ivplayer_config_base($sincolumna, ['vimeoId' => '111111111', 'vimeoHash' => null])['etiquetas'], ivplayer_config_base($sincolumna, [])['loop']], ['glosario', true]);
chequear('config: interacciones vacías o rotas → []',
    [ivplayer_config_base((object) ['name' => 'X', 'interactions' => null], [])['interactions'], ivplayer_config_base((object) ['name' => 'X', 'interactions' => '{roto'], [])['interactions']], [[], []]);
$jsonflags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
chequear('config: en el JSON de player.php sale "etiquetas":"pantalla"', strpos(json_encode($cfg, $jsonflags), '"etiquetas":"pantalla"') !== false, true);
// player.php la usa a ella para armar la config (y no arma la suya).
$srcplayer = str_replace("\r\n", "\n", (string) file_get_contents($raizplugin . '/player.php'));
chequear('player.php arma la config con ivplayer_config_base($ivplayer, $video), una vez',
    substr_count($srcplayer, '$base = ivplayer_config_base($ivplayer, $video);'), 1);
chequear('player.php no vuelve a armar la config a mano', preg_match("/'interactions' => json_decode/", $srcplayer), 0);
seccion('etiquetas: ivplayer_modo_etiquetas e ivplayer_config_base (lo que va en PLAYER_CONFIG)');


// ─── Tablero de aprendizaje (1.5.0): las funciones puras ───────────────────────────
// Los tramos vistos (ivplayer_vistas_*): lo que manda src/vistas.js con el avance es
// ABSOLUTO por sesión; el servidor suma sólo la diferencia con lo último de esa sesión.
$hoy = 20261115;
chequear('vistas_dia: el de hoy', ivplayer_vistas_dia(20261115, $hoy), 20261115);
chequear('vistas_dia: uno que esperó en la cola 14 días es de ese día', ivplayer_vistas_dia(20261101, $hoy), 20261101);
chequear('vistas_dia: 15 días antes, no (un reloj corrido): hoy', ivplayer_vistas_dia(20261031, $hoy), $hoy);
chequear('vistas_dia: mañana sí (zona horaria), pasado no', [ivplayer_vistas_dia(20261116, $hoy), ivplayer_vistas_dia(20261117, $hoy)], [20261116, $hoy]);
chequear('vistas_dia: una fecha que no existe o basura: hoy', [ivplayer_vistas_dia(20261131, $hoy), ivplayer_vistas_dia('x', $hoy),
    ivplayer_vistas_dia(null, $hoy), ivplayer_vistas_dia(1115, $hoy)], [$hoy, $hoy, $hoy, $hoy]);
chequear('vistas_dia: cruzando el mes', ivplayer_vistas_dia(20261117, 20261201), 20261117);

$e = fn($s, $d, $t, $g = 10, $dur = 60) => ['sesion' => $s, 'dia' => $d, 'tramos' => $t, 'segundos' => $g, 'duracion' => $dur];
chequear('vistas_leer: una entrada como la manda el reproductor',
    ivplayer_vistas_leer(json_encode([$e('abcd1234efgh5678', 20261115, '111100000000', 19.6, 59.8)]), $hoy),
    [['sesion' => 'abcd1234efgh5678', 'dia' => 20261115, 'tramos' => '111100000000', 'segundos' => 20, 'duracion' => 60]]);
chequear('vistas_leer: vacío, no JSON, un objeto en vez de lista o demasiado largo: nada', [ivplayer_vistas_leer('', $hoy),
    ivplayer_vistas_leer('{', $hoy), ivplayer_vistas_leer(json_encode(['a' => $e('abcd1234', $hoy, '1')]), $hoy),
    ivplayer_vistas_leer(str_repeat(' ', 40001), $hoy), ivplayer_vistas_leer(null, $hoy), ivplayer_vistas_leer('[]', $hoy)], [[], [], [], [], [], []]);
chequear('vistas_leer: se descarta la entrada con sesión rara, tramos con letras o sin nada visto',
    ivplayer_vistas_leer(json_encode([$e('corto', $hoy, '1'), $e('abcd1234', $hoy, '12a'), $e('abcd1234', $hoy, '0000'),
        $e('abc-1234', $hoy, '1'), $e('abcd1234', $hoy, '1' . str_repeat('0', 4320))]), $hoy), []);
chequear('vistas_leer: los tramos se cortan a los del video (22 s = 5 tramos)',
    ivplayer_vistas_leer(json_encode([$e('abcd1234', $hoy, '1111111111', 22, 22)]), $hoy)[0]['tramos'], '11111');
chequear('vistas_leer: de la misma sesión y día queda la última; como mucho 4 entradas, las últimas',
    array_map(fn($x) => $x['sesion'] . $x['tramos'], ivplayer_vistas_leer(json_encode([$e('aaaaaaaa', $hoy, '1'), $e('bbbbbbbb', $hoy, '1'),
        $e('cccccccc', $hoy, '1'), $e('cccccccc', $hoy, '11'), $e('dddddddd', $hoy, '1')]), $hoy)),
    ['bbbbbbbb1', 'cccccccc11', 'dddddddd1']);
chequear('vistas_leer: segundos y duración acotados', array_map(fn($x) => [$x['segundos'], $x['duracion']],
    ivplayer_vistas_leer(json_encode([$e('aaaaaaaa', $hoy, '1', -5, -1), $e('bbbbbbbb', $hoy, '1', 999999, 999999)]), $hoy)),
    [[0, 0], [86400, 86400]]);

$sinsesiones = fn(array $c) => [$c['tramos'], $c['segundos'], $c['duracion']];
$A1 = $e('sesionAAAA', $hoy, '1110', 15, 20);
$c1 = ivplayer_vistas_combinar(null, $A1);
chequear('vistas_combinar: la primera del día', $sinsesiones($c1), ['1110', 15, 20]);
chequear('vistas_combinar: recuerda lo sumado de esa sesión', json_decode($c1['sesiones'], true), ['ssesionAAAA' => ['t' => '111', 'g' => 15]]);
$c1b = ivplayer_vistas_combinar($c1, $A1);
chequear('vistas_combinar: el MISMO envío otra vez (beacon + cola) no suma nada', [$sinsesiones($c1b), $c1b['sesiones']], [$sinsesiones($c1), $c1['sesiones']]);
$c2 = ivplayer_vistas_combinar($c1, $e('sesionAAAA', $hoy, '1121', 22, 20));
chequear('vistas_combinar: la misma sesión siguió mirando: suma sólo lo nuevo', $sinsesiones($c2), ['1121', 22, 20]);
$c3 = ivplayer_vistas_combinar($c2, $e('sesionBBBB', $hoy, '0110', 8, 20));
chequear('vistas_combinar: otra carga de la lección suma entera', $sinsesiones($c3), ['1231', 30, 20]);
$c4 = ivplayer_vistas_combinar($c3, $A1);
chequear('vistas_combinar: un envío VIEJO de la sesión A que llega tarde no suma ni la hace olvidar lo último',
    [$sinsesiones($c4), json_decode($c4['sesiones'], true)['ssesionAAAA']], [['1231', 30, 20], ['t' => '1121', 'g' => 22]]);
$c5 = ivplayer_vistas_combinar($c4, $e('sesionAAAA', $hoy, '1121', 22, 20));
chequear('vistas_combinar: y el nuevo que se reenvía después, tampoco', $sinsesiones($c5), ['1231', 30, 20]);
chequear('vistas_combinar: tope 9 por tramo', ivplayer_vistas_combinar(['tramos' => '98', 'segundos' => 0, 'duracion' => 10, 'sesiones' => null],
    $e('sesionCCCC', $hoy, '55', 1, 10))['tramos'], '99');
chequear('vistas_combinar: sin duración en la entrada queda la de la fila; una entrada más larga agrega tramos',
    $sinsesiones(ivplayer_vistas_combinar(['tramos' => '1', 'segundos' => 3, 'duracion' => 7, 'sesiones' => '{}'], $e('sesionDDDD', $hoy, '011', 4, 0))),
    ['111', 7, 7]);
$fila = null;
foreach (['s1aaaaaa', 's2aaaaaa', 's3aaaaaa', 's4aaaaaa', 's5aaaaaa'] as $s) { $fila = ivplayer_vistas_combinar($fila, $e($s, $hoy, '1', 1, 5)); }
chequear('vistas_combinar: recuerda las últimas 4 sesiones (la más vieja se olvida)', array_keys(json_decode($fila['sesiones'], true)),
    ['ss2aaaaaa', 'ss3aaaaaa', 'ss4aaaaaa', 'ss5aaaaaa']);
chequear('vistas_combinar: un id de sólo cifras no convierte el registro en lista',
    substr(ivplayer_vistas_combinar(null, $e('1234567890123456', $hoy, '1', 1, 5))['sesiones'], 0, 1), '{');
chequear('vistas_combinar: una fila con basura en tramos o sesiones no rompe', $sinsesiones(ivplayer_vistas_combinar(
    ['tramos' => '1x', 'segundos' => '2', 'duracion' => '5', 'sesiones' => '[1,2'], $e('sesionEEEE', $hoy, '11', 1, 0))), ['21', 3, 5]);
seccion('tramos vistos (1.5.0): ivplayer_vistas_dia, ivplayer_vistas_leer e ivplayer_vistas_combinar');

chequear('pulso: las cinco, en dos grupos y en el orden en que se muestran', ivplayer_pulso_opciones(),
    ['dificultad' => ['bien', 'costo', 'perdi'], 'utilidad' => ['poco', 'nada']]);
chequear('pulso: una de cada grupo', ivplayer_pulso_leer('costo', 'poco'), ['dificultad' => 'costo', 'utilidad' => 'poco']);
chequear('pulso: una sola, o ninguna (se sacó lo marcado)', [ivplayer_pulso_leer('perdi', ''), ivplayer_pulso_leer('', 'nada'),
    ivplayer_pulso_leer('', ''), ivplayer_pulso_leer(null, null)], [['dificultad' => 'perdi', 'utilidad' => null],
    ['dificultad' => null, 'utilidad' => 'nada'], ['dificultad' => null, 'utilidad' => null], ['dificultad' => null, 'utilidad' => null]]);
chequear('pulso: una del otro grupo o desconocida rechaza todo', [ivplayer_pulso_leer('poco', ''), ivplayer_pulso_leer('', 'bien'),
    ivplayer_pulso_leer('BIEN', ''), ivplayer_pulso_leer('bien', 'x'), ivplayer_pulso_leer(['bien'], ''), ivplayer_pulso_leer('bien ', '')],
    [null, null, null, null, null, null]);
seccion('toque de fin de lección (1.5.0): ivplayer_pulso_opciones e ivplayer_pulso_leer');

chequear('comentario: sin espacios en las puntas', ivplayer_comentario_limpio("  ¿El downlink se corta?  \n"), '¿El downlink se corta?');
chequear('comentario: vacío o sólo espacios, nada', [ivplayer_comentario_limpio(''), ivplayer_comentario_limpio(" \n\t "), ivplayer_comentario_limpio(null),
    ivplayer_comentario_limpio(['x'])], [null, null, null, null]);
chequear('comentario: saltos de línea normalizados y como mucho uno en blanco; sin caracteres de control',
    ivplayer_comentario_limpio("uno\r\ndos\r\n\r\n\r\n\r\ntres\x07"), "uno\ndos\n\ntres");
chequear('comentario: hasta 1000 caracteres (letras con tilde cuentan una)', mb_strlen((string) ivplayer_comentario_limpio(str_repeat('á', 1200)), 'UTF-8'), 1000);
$t = ivplayer_comentario_textos(['alumno' => 'Ana Pérez', 'email' => 'ana@ejemplo.test', 'curso' => 'Introducción al vuelo',
    'leccion' => '2.1 Elementos de un drone', 'texto' => "¿El control llega\nsi se corta el video?", 'url' => 'https://campus.ejemplo.test/mod/ivplayer/view.php?id=267']);
chequear('comentario: el asunto nombra la lección y el curso', $t['asunto'], 'Duda o comentario en "2.1 Elementos de un drone" (Introducción al vuelo)');
chequear('comentario: el cuerpo trae quién, dónde, el texto tal cual, cómo responder y el enlace', [
    strpos($t['cuerpo'], 'Ana Pérez (ana@ejemplo.test) dejó una duda o comentario') === 0,
    strpos($t['cuerpo'], "¿El control llega\nsi se corta el video?") !== false,
    strpos($t['cuerpo'], 'respondé este mail: le llega a ana@ejemplo.test') !== false,
    strpos($t['cuerpo'], 'https://campus.ejemplo.test/mod/ivplayer/view.php?id=267') !== false], [true, true, true, true]);
chequear('comentario: el aviso corto', $t['corto'], 'Ana Pérez dejó una duda en "2.1 Elementos de un drone"');
seccion('dudas o comentarios (1.5.0): ivplayer_comentario_limpio e ivplayer_comentario_textos');

$r = ivplayer_respuesta_a_guardar(null, 'b', false, 1000);
chequear('respuesta: la primera guarda también el primer intento y un intento', (array) $r,
    ['answer' => 'b', 'correct' => 0, 'timemodified' => 1000, 'firstanswer' => 'b', 'firstcorrect' => 0, 'attempts' => 1, 'timefirst' => 1000]);
$previa = (object) ['id' => 7, 'answer' => 'b', 'correct' => 0, 'timemodified' => 1000, 'firstanswer' => 'b', 'firstcorrect' => 0, 'attempts' => '1', 'timefirst' => 1000];
chequear('respuesta: la segunda cambia la última y suma un intento; el primer intento no se toca',
    (array) ivplayer_respuesta_a_guardar($previa, 'a', true, 2000), ['id' => 7, 'answer' => 'a', 'correct' => 1, 'timemodified' => 2000, 'attempts' => 2]);
$vieja = (object) ['id' => 8, 'answer' => 'a', 'correct' => 1, 'timemodified' => 500, 'firstanswer' => null, 'firstcorrect' => null, 'attempts' => null, 'timefirst' => null];
chequear('respuesta: una de antes de la 1.5.0 (intentos desconocidos) sigue desconocida: no se inventa',
    (array) ivplayer_respuesta_a_guardar($vieja, 'b', false, 3000), ['id' => 8, 'answer' => 'b', 'correct' => 0, 'timemodified' => 3000, 'attempts' => null]);
seccion('primer intento (1.5.0): ivplayer_respuesta_a_guardar');

// Qué etiquetas y notas abre cada alumno (1.6.0).
$json = json_encode([
    ['id' => 'n8', 'type' => 'note', 'time' => 8, 'data' => ['title' => '  Nota   de los 8 s ', 'text' => 'x']],
    ['id' => 'tf25', 'type' => 'true-false', 'time' => 25, 'data' => ['statement' => 'x', 'correct' => true]],
    ['id' => 'data-link', 'type' => 'label', 'time' => 2, 'duration' => 6, 'data' => ['text' => 'Data Link', 'definition' => 'x']],
    ['id' => 'sin-duracion', 'type' => 'label', 'time' => 30, 'data' => ['text' => 'Frecuencia']],
    ['id' => 'hs', 'type' => 'hotspot', 'time' => 40, 'data' => ['spots' => []]],
    ['id' => 'con espacio', 'type' => 'label', 'time' => 50, 'data' => ['text' => 'x']],
    ['id' => 'data-link', 'type' => 'label', 'time' => 70, 'data' => ['text' => 'repetida']],
    ['type' => 'label', 'time' => 60, 'data' => ['text' => 'sin id']],
    'basura',
]);
$c = ivplayer_toques_contables($json);
chequear('toques: sólo etiquetas y notas, con id válido, la primera de un id repetido, en el orden del JSON', array_keys($c), ['n8', 'data-link', 'sin-duracion']);
chequear('toques: la nota (sin duración, el título limpio) y la etiqueta (su duración; sin ella, 5 s como el reproductor)', [$c['n8'], $c['data-link'], $c['sin-duracion']['duracion']],
    [['tipo' => 'note', 'tiempo' => 8.0, 'duracion' => 0.0, 'titulo' => 'Nota de los 8 s'], ['tipo' => 'label', 'tiempo' => 2.0, 'duracion' => 6.0, 'titulo' => 'Data Link'], 5.0]);
chequear('toques: un JSON roto, vacío o que no es lista no cuenta nada', [ivplayer_toques_contables('{'), ivplayer_toques_contables(''), ivplayer_toques_contables(null), ivplayer_toques_contables('"x"')], [[], [], [], []]);
chequear('toque: la primera apertura crea la fila con veces = 1', (array) ivplayer_toque_a_guardar(null, 1000), ['veces' => 1, 'timefirst' => 1000, 'timemodified' => 1000]);
chequear('toque: las siguientes suman 1 y no tocan la primera', (array) ivplayer_toque_a_guardar((object) ['id' => 4, 'veces' => '2', 'timefirst' => 1000, 'timemodified' => 1500], 2000),
    ['id' => 4, 'veces' => 3, 'timemodified' => 2000]);
// Tramos de 5 s: data-link (2 a 8 s) cae en los tramos 0 y 1; la nota de los 8, en el 1 (el
// segundo 7: frena un instante antes); sin-duracion (30 a 35), en el 5 al 7.
$tramos = [
    11 => ['11000000'],             // vio el principio: llegó a data-link y a la nota
    12 => ['00000000', '01000000'], // otro día, el tramo 1
    13 => ['00000011'],             // saltó al tramo 6 (sin-duracion)
    14 => ['10'],                   // sólo el tramo 0: data-link sí, la nota no
];
$toques = ['data-link' => [11 => 3, 14 => 1, 15 => 1], 'n8' => [11 => 1, 12 => 0], 'otra' => [11 => 9]];
chequear('resumen: por tiempo, abrieron (alumnos y aperturas) sobre llegaron; quien la abrió sin tramos cuenta como que llegó', ivplayer_toques_resumen($c, $tramos, $toques), [
    ['id' => 'data-link', 'tipo' => 'label', 'tiempo' => 2.0, 'titulo' => 'Data Link', 'abrieron' => 3, 'veces' => 5, 'llegaron' => 4],
    ['id' => 'n8', 'tipo' => 'note', 'tiempo' => 8.0, 'titulo' => 'Nota de los 8 s', 'abrieron' => 1, 'veces' => 1, 'llegaron' => 2],
    ['id' => 'sin-duracion', 'tipo' => 'label', 'tiempo' => 30.0, 'titulo' => 'Frecuencia', 'abrieron' => 0, 'veces' => 0, 'llegaron' => 1],
]);
chequear('resumen: sin tramos ni toques, todo en cero', array_column(ivplayer_toques_resumen($c, [], []), 'llegaron'), [0, 0, 0]);
seccion('qué etiquetas y notas abre (1.6.0): ivplayer_toques_contables, ivplayer_toque_a_guardar e ivplayer_toques_resumen');

// El paso del upgrade (db/upgrade.php) con lo mínimo de XMLDB, y que la columna sea la
// misma que la de una instalación nueva (install.xml) y viaje en el backup.
if (!defined('MOODLE_INTERNAL')) {
    define('MOODLE_INTERNAL', true);
}
foreach (['XMLDB_TYPE_INTEGER' => 'int', 'XMLDB_TYPE_CHAR' => 'char', 'XMLDB_TYPE_TEXT' => 'text', 'XMLDB_NOTNULL' => true,
        'XMLDB_SEQUENCE' => true, 'XMLDB_KEY_PRIMARY' => 'primary', 'XMLDB_KEY_FOREIGN' => 'foreign', 'XMLDB_KEY_UNIQUE' => 'unique'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}
eval('
class xmldb_table { public $name; public $campos = []; public function __construct($n) { $this->name = $n; } public function add_field(...$a) { $this->campos[] = $a; } public function add_key(...$a) {} }
class xmldb_field { public $datos; public function __construct(...$a) { $this->datos = $a; } }
class ivp_dbman_prueba {
    public $existen = []; public $agregados = []; public $tablas = ["ivplayer", "ivplayer_progress", "ivplayer_answers"]; public $creadas = [];
    public function field_exists($t, $f) { return in_array($t->name . "." . $f->datos[0], $this->existen, true); }
    public function add_field($t, $f) { $this->agregados[] = [$t->name, $f->datos]; $this->existen[] = $t->name . "." . $f->datos[0]; }
    public function table_exists($t) { return in_array($t->name, $this->tablas, true); }
    public function create_table($t) { $this->creadas[] = [$t->name, $t->campos]; $this->tablas[] = $t->name; }
}
function upgrade_mod_savepoint($ok, $version, $modulo) { $GLOBALS["ivp_savepoints"][] = [$ok, $version, $modulo]; }
function get_config($plugin, $nombre = null) { $c = $GLOBALS["ivp_config"][$plugin] ?? []; return array_key_exists((string) $nombre, $c) ? $c[$nombre] : false; }
function set_config($nombre, $valor, $plugin = null) { $GLOBALS["ivp_config"][$plugin ?? "core"][$nombre] = $valor; return true; }
');
$DB = new class {
    public $dbman;
    public function get_manager() {
        return $this->dbman;
    }
};
require $raizplugin . '/db/upgrade.php';
// La configuración del sitio de mentira (get_config/set_config de arriba): por defecto, con
// la lista de ajustes sensibles de core (la que trae un sitio instalado).
$LISTA_CORE = 'smtppass@@none, proxypassword@@none';
$upgrade = function (int $desde, array $existen = [], ?array $config = null, array $tablas = []) use ($DB, $LISTA_CORE) {
    $DB->dbman = new ivp_dbman_prueba();
    $DB->dbman->existen = $existen;
    $DB->dbman->tablas = array_merge($DB->dbman->tablas, $tablas);
    $GLOBALS['ivp_savepoints'] = [];
    $GLOBALS['ivp_config'] = $config ?? ['adminpresets' => ['sensiblesettings' => $LISTA_CORE]];
    $r = xmldb_ivplayer_upgrade($desde);
    return [$r, $DB->dbman->agregados, $GLOBALS['ivp_savepoints']];
};
$campo = ['etiquetas', 'char', '16', null, true, null, 'glosario', 'videoloop'];
// El paso de la 1.5.0 (2026111500) corre después de todos: las cuatro columnas del primer
// intento en ivplayer_answers (más abajo, su sección).
$campos15 = [
    ['ivplayer_answers', ['firstanswer', 'char', '255', null, null, null, null, 'timemodified']],
    ['ivplayer_answers', ['firstcorrect', 'int', '1', null, null, null, null, 'firstanswer']],
    ['ivplayer_answers', ['attempts', 'int', '10', null, null, null, null, 'firstcorrect']],
    ['ivplayer_answers', ['timefirst', 'int', '10', null, null, null, null, 'attempts']],
];
$paso15 = [true, 2026111500, 'ivplayer'];
// Y el de la 1.6.0 (2026113000): la tabla ivplayer_toques.
$paso16 = [true, 2026113000, 'ivplayer'];
$existen15 = ['ivplayer_answers.firstanswer', 'ivplayer_answers.firstcorrect', 'ivplayer_answers.attempts', 'ivplayer_answers.timefirst'];
chequear('upgrade desde 2026101902: agrega etiquetas (char 16, no nula, por defecto glosario, después de videoloop) y marca 2026101903 y 2026101904',
    $upgrade(2026101902, $existen15), [true, [['ivplayer', $campo]], [[true, 2026101903, 'ivplayer'], [true, 2026101904, 'ivplayer'], $paso15, $paso16]]);
chequear('upgrade con la columna ya creada (se cortó a la mitad): no la duplica y marca igual',
    $upgrade(2026101902, array_merge(['ivplayer.etiquetas'], $existen15)), [true, [], [[true, 2026101903, 'ivplayer'], [true, 2026101904, 'ivplayer'], $paso15, $paso16]]);
// Subtítulos en la TV: el paso 2026101904 crea el secreto de subtitulos.php (32 bytes al
// azar en base64url), si falta, y lo suma a la lista de ajustes sensibles.
chequear('upgrade desde 2026101903: sólo el paso del secreto (y los de la 1.5.0 y la 1.6.0)', $upgrade(2026101903, $existen15), [true, [], [[true, 2026101904, 'ivplayer'], $paso15, $paso16]]);
$secreto1 = $GLOBALS['ivp_config']['mod_ivplayer']['subtitulossecreto'] ?? null;
chequear('el secreto: 43 caracteres de base64url (32 bytes), sin "="', preg_match('/^[A-Za-z0-9_-]{43}$/D', (string) $secreto1), 1);
chequear('el secreto entra en la lista de ajustes sensibles, sin tocar las de core',
    $GLOBALS['ivp_config']['adminpresets']['sensiblesettings'], $LISTA_CORE . ', subtitulossecreto@@mod_ivplayer');
$upgrade(2026101903);
chequear('otro sitio, otro secreto (al azar, no fijo en el código)', ($GLOBALS['ivp_config']['mod_ivplayer']['subtitulossecreto'] ?? null) !== $secreto1, true);
$yaesta = str_repeat('k', 43);
$upgrade(2026101903, [], ['mod_ivplayer' => ['subtitulossecreto' => $yaesta], 'adminpresets' => ['sensiblesettings' => $LISTA_CORE . ', subtitulossecreto@@mod_ivplayer']]);
chequear('uno que ya existe no se cambia, y la lista no se duplica', [$GLOBALS['ivp_config']['mod_ivplayer']['subtitulossecreto'],
    $GLOBALS['ivp_config']['adminpresets']['sensiblesettings']], [$yaesta, $LISTA_CORE . ', subtitulossecreto@@mod_ivplayer']);
$upgrade(2026101903, [], ['mod_ivplayer' => ['subtitulossecreto' => 'corto'], 'adminpresets' => ['sensiblesettings' => $LISTA_CORE]]);
chequear('uno corto (cargado a mano) se reemplaza', strlen((string) $GLOBALS['ivp_config']['mod_ivplayer']['subtitulossecreto']), 43);
$upgrade(2026101903, [], []);
chequear('sin la lista de core (sitio a medio instalar): el secreto sí, la lista no se crea',
    [strlen((string) ($GLOBALS['ivp_config']['mod_ivplayer']['subtitulossecreto'] ?? '')), $GLOBALS['ivp_config']['adminpresets'] ?? null], [43, null]);
chequear('upgrade desde 2026101904: los pasos de la 1.5.0 y la 1.6.0', $upgrade(2026101904), [true, $campos15, [$paso15, $paso16]]);
chequear('upgrade desde 2026111500: sólo el de la 1.6.0 (crea ivplayer_toques)', [$upgrade(2026111500), array_column($DB->dbman->creadas, 0)], [[true, [], [$paso16]], ['ivplayer_toques']]);
chequear('upgrade desde 2026111500 con la tabla ya creada (se cortó): no la duplica y marca igual', [$upgrade(2026111500, [], null, ['ivplayer_toques']), $DB->dbman->creadas], [[true, [], [$paso16]], []]);
chequear('upgrade desde 2026113000: nada', $upgrade(2026113000), [true, [], []]);
// Una instalación nueva hace lo mismo (install.php): la clave de Bunny y el secreto.
require $raizplugin . '/db/install.php';
$GLOBALS['ivp_config'] = ['adminpresets' => ['sensiblesettings' => $LISTA_CORE]];
chequear('install.php: crea el secreto y marca sensibles la clave de Bunny y el secreto', [xmldb_ivplayer_install(),
    strlen((string) ($GLOBALS['ivp_config']['mod_ivplayer']['subtitulossecreto'] ?? '')), $GLOBALS['ivp_config']['adminpresets']['sensiblesettings']],
    [true, 43, $LISTA_CORE . ', bunnytokenkey@@mod_ivplayer, subtitulossecreto@@mod_ivplayer']);
$srcversion = (string) file_get_contents($raizplugin . '/version.php');
$mv = [];
preg_match('/\$plugin->version = (\d+);/', $srcversion, $mv);
preg_match_all('/upgrade_mod_savepoint\(true, (\d+), \'ivplayer\'\)/', (string) file_get_contents($raizplugin . '/db/upgrade.php'), $ms);
chequear('version.php es la del último paso del upgrade (2026113000) y la release es la 1.6.0',
    [(int) ($mv[1] ?? 0), max(array_map('intval', $ms[1])), preg_match("/\\\$plugin->release = '1\\.6\\.0';/", $srcversion)], [2026113000, 2026113000, 1]);
$xml = str_replace("\r\n", "\n", (string) file_get_contents($raizplugin . '/db/install.xml'));
chequear('install.xml crea la misma columna (instalación nueva = sitio actualizado)',
    preg_match('/<FIELD NAME="etiquetas" TYPE="char" LENGTH="16" NOTNULL="true" DEFAULT="glosario"[ \/]/', $xml), 1);
chequear('install.xml: etiquetas va después de videoloop, como en el upgrade',
    strpos($xml, 'NAME="etiquetas"') > strpos($xml, 'NAME="videoloop"') && strpos($xml, 'NAME="etiquetas"') < strpos($xml, 'NAME="interactions"'), true);
$bk = (string) file_get_contents($raizplugin . '/backup/moodle2/backup_ivplayer_stepslib.php');
chequear('el backup lleva etiquetas', preg_match("/'videoloop', 'etiquetas', 'interactions'/", $bk), 1);
$rs = (string) file_get_contents($raizplugin . '/backup/moodle2/restore_ivplayer_stepslib.php');
chequear('el restore lo normaliza con ivplayer_modo_etiquetas (y carga lib.php)',
    [preg_match('/\$data->etiquetas = ivplayer_modo_etiquetas\(\$data->etiquetas\);/', $rs), preg_match("/require_once\\(__DIR__ \\. '\\/\\.\\.\\/\\.\\.\\/lib\\.php'\\);/", $rs)], [1, 1]);
seccion('etiquetas y secreto de los subtítulos: los pasos del upgrade, install.php, install.xml, version.php y el backup');

// El paso de la 1.5.0: crea las dos tablas y agrega las columnas del primer intento, y una
// instalación nueva (install.xml) queda IGUAL que un sitio actualizado: cada columna con el
// mismo tipo, largo, nulidad y valor por defecto, en el mismo orden.
$r15 = $upgrade(2026101904);
$creadas = array_column($DB->dbman->creadas, 0);
chequear('upgrade desde 2026101904: crea ivplayer_vistas, ivplayer_pulso, ivplayer_comentarios (1.5.0) e ivplayer_toques (1.6.0)', $creadas, ['ivplayer_vistas', 'ivplayer_pulso', 'ivplayer_comentarios', 'ivplayer_toques']);
$upgrade(2026101904, $existen15, null, ['ivplayer_vistas', 'ivplayer_pulso', 'ivplayer_comentarios', 'ivplayer_toques']);
chequear('upgrade cortado a la mitad (tablas y columnas ya están): no duplica nada y marca igual',
    [$DB->dbman->creadas, $DB->dbman->agregados, $GLOBALS['ivp_savepoints']], [[], [], [$paso15, $paso16]]);
// [nombre, tipo, largo, no nula, por defecto] de un campo del upgrade y de install.xml.
$deupgrade = fn(array $a) => [$a[0], $a[1], $a[2] === null ? null : (string) $a[2], $a[4] === true, $a[6] === null ? null : (string) $a[6]];
$dexml = function (string $tabla) use ($xml): array {
    $m = [];
    preg_match('/<TABLE NAME="' . $tabla . '".*?<\/TABLE>/s', $xml, $m);
    preg_match_all('/<FIELD NAME="([a-z]+)" TYPE="([a-z]+)"(?: LENGTH="(\d+)")? NOTNULL="(true|false)"(?: SEQUENCE="true")?(?: DEFAULT="([^"]*)")?/',
        $m[0] ?? '', $f, PREG_SET_ORDER);
    return array_map(fn($x) => [$x[1], $x[2], ($x[3] ?? '') === '' ? null : $x[3], $x[4] === 'true', array_key_exists(5, $x) ? $x[5] : null], $f);
};
$upgrade(2026101904);
foreach ($DB->dbman->creadas as [$tabla, $campos]) {
    chequear("install.xml: $tabla con las mismas columnas que el upgrade", $dexml($tabla), array_map($deupgrade, $campos));
}
chequear('install.xml: las cuatro del primer intento, al final de ivplayer_answers y como en el upgrade',
    array_slice($dexml('ivplayer_answers'), -4), array_map(fn($x) => $deupgrade($x[1]), $campos15));
chequear('install.xml: las del primer intento son nulas (las respuestas de antes, desconocidas)',
    array_map(fn($x) => $x[3], array_slice($dexml('ivplayer_answers'), -4)), [false, false, false, false]);
chequear('install.xml: VERSION del día del paso', preg_match('/<XMLDB PATH="mod\/ivplayer\/db" VERSION="20261130"/', $xml), 1);
seccion('tablero (1.5.0): el paso del upgrade y install.xml');

echo PHP_EOL . "$ok ok, $mal mal" . PHP_EOL;
exit($mal ? 1 : 0);
