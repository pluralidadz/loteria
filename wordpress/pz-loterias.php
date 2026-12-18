<?php
/**
 * Plugin Name: Pluralidad Z · Resultados de loterías
 * Description: Trae resultados.json de GitHub, escribe los resultados en la página de loterías para que Google los lea, marca la página como actualizada cuando hay resultados nuevos y publica la nota de resultados de cada noche.
 * Version: 1.1.1
 * Author: Pluralidad Z
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
	exit;
}

define('PZL_URL', 'https://raw.githubusercontent.com/pluralidadz/loteria/main/resultados.json');
define('PZL_PAGE', 99538);           // pluralidadz.com/loteria/
define('PZL_PAGE_URL', 'https://pluralidadz.com/loteria/');
define('PZL_CAT', 2103);             // Tendencias
define('PZL_AUTHOR', 130);           // Redacción Tendencias Pluralidad Z
define('PZL_TTL', 600);
define('PZL_PLANTILLA', 3);          // súbelo al cambiar el texto de las notas              // segundos entre descargas

/* ───────────── fechas en español ───────────── */

function pzl_tz() {
	return new DateTimeZone('America/Bogota');
}
function pzl_dia_semana($ymd) {
	$d = new DateTime($ymd, pzl_tz());
	return ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'][(int) $d->format('N') - 1];
}
function pzl_mes($n) {
	return ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'][$n - 1];
}
/** "lunes 14 de diciembre de 2026" */
function pzl_fecha_larga($ymd) {
	$d = new DateTime($ymd, pzl_tz());
	return pzl_dia_semana($ymd) . ' ' . (int) $d->format('j') . ' de ' . pzl_mes((int) $d->format('n')) . ' de ' . $d->format('Y');
}
/** "lun 14 dic" */
function pzl_fecha_corta($ymd) {
	$d = new DateTime($ymd, pzl_tz());
	$dc = ['lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'][(int) $d->format('N') - 1];
	return $dc . ' ' . (int) $d->format('j') . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int) $d->format('n') - 1];
}
function pzl_hoy() {
	return (new DateTime('now', pzl_tz()))->format('Y-m-d');
}
/** "10:30 p. m." (con ~ si la hora no está confirmada) */
function pzl_hora($hhmm, $confirmada = true) {
	$p = explode(':', $hhmm);
	$h = (int) $p[0];
	return ($confirmada ? '' : '~') . (($h % 12) ?: 12) . ':' . $p[1] . ($h < 12 ? ' a. m.' : ' p. m.');
}
function pzl_cop($v) {
	return $v >= 1000000 ? '$' . number_format($v / 1000000, 0, ',', '.') . ' millones' : '$' . number_format($v, 0, ',', '.');
}
function pzl_corto($nombre) {
	return preg_replace('/^Lotería (de la |del |de )?/u', '', $nombre);
}
function pzl_art($nombre) {
	return (strpos($nombre, 'Lotería') === 0 ? 'la ' : 'el ') . $nombre;
}
function pzl_lista($items) {
	if (count($items) < 2) {
		return implode('', $items);
	}
	$ult = array_pop($items);
	return implode(', ', $items) . ' y ' . $ult;
}

/* ───────────── datos ───────────── */

function pzl_data() {
	$o = get_option('pzl_data');
	return (is_array($o) && isset($o['d'])) ? $o['d'] : null;
}
function pzl_stamp($d) {
	return $d ? $d['meta']['actualizado'] . ' ' . ($d['meta']['hora'] ?? '00:00') : '';
}

/**
 * Descarga resultados.json si la copia guardada tiene más de PZL_TTL segundos (o si $force).
 * Si los datos cambiaron, marca la página como actualizada, limpia cachés y publica o actualiza la nota.
 */
function pzl_fetch($force = false) {
	$o = get_option('pzl_data');
	$old = (is_array($o) && isset($o['d'])) ? $o['d'] : null;
	if (!$force && $old && isset($o['t']) && time() - $o['t'] < PZL_TTL) {
		return $old;
	}
	if (get_transient('pzl_lock')) {
		return $old;
	}
	set_transient('pzl_lock', 1, 120);

	$r = wp_remote_get(PZL_URL . '?t=' . floor(time() / 60), ['timeout' => 8]);
	$d = null;
	if (!is_wp_error($r) && (int) wp_remote_retrieve_response_code($r) === 200) {
		$j = json_decode(wp_remote_retrieve_body($r), true);
		if (is_array($j) && isset($j['meta']['actualizado'], $j['loterias'], $j['sorteos']) && empty($j['meta']['muestra'])) {
			$d = $j;
		}
	}
	if (!$d) {
		$msg = is_wp_error($r) ? $r->get_error_message() : ('HTTP ' . wp_remote_retrieve_response_code($r) . ' o archivo inválido');
		update_option('pzl_error', current_time('mysql') . ' · ' . $msg, false);
		if ($old) { // reintenta en 5 minutos
			update_option('pzl_data', ['d' => $old, 't' => time() - PZL_TTL + 300], false);
		}
		delete_transient('pzl_lock');
		return $old;
	}
	// GitHub puede servir unos minutos una copia vieja: nunca retroceder.
	if ($old && strcmp(pzl_stamp($d), pzl_stamp($old)) < 0) {
		$d = $old;
	}
	update_option('pzl_data', ['d' => $d, 't' => time()], false);
	delete_option('pzl_error');
	if (pzl_stamp($d) !== pzl_stamp($old)) {
		pzl_cambio($d);
	}
	pzl_cambio_de_dia();
	delete_transient('pzl_lock');
	return $d;
}

/** Hay resultados nuevos: fecha de modificación de la página y cachés. La nota la hace pzl_trabajo(). */
function pzl_cambio($d) {
	pzl_tocar_pagina();
	update_option('pzl_ultimo_cambio', current_time('mysql'), false);
	if (!wp_next_scheduled('pzl_trabajo')) {
		wp_schedule_single_event(time(), 'pzl_trabajo');
	}
}

/** Revisión completa (cron o botón): descarga y crea o actualiza las notas que falten. */
function pzl_trabajo() {
	$d = pzl_fetch(true);
	if ($d) {
		pzl_notas($d);
	}
	return $d;
}
add_action('pzl_trabajo', 'pzl_trabajo');

/** Cambia la fecha de modificación de la página sin volver a guardar su contenido. */
function pzl_tocar_pagina() {
	global $wpdb;
	$wpdb->update(
		$wpdb->posts,
		['post_modified' => current_time('mysql'), 'post_modified_gmt' => current_time('mysql', 1)],
		['ID' => PZL_PAGE]
	);
	pzl_purgar(PZL_PAGE);
	update_option('pzl_dia_purgado', pzl_hoy(), false);
}

/** Al cambiar el día, el título con la fecha de hoy debe renovarse aunque no haya sorteos. */
function pzl_cambio_de_dia() {
	if (get_option('pzl_dia_purgado') !== pzl_hoy()) {
		pzl_tocar_pagina();
	}
}

function pzl_purgar($id) {
	clean_post_cache($id);
	if (function_exists('rocket_clean_post')) {
		rocket_clean_post($id); // AccelerateWP / WP Rocket
	}
	do_action('litespeed_purge_post', $id);
	// Mapa del sitio de Rank Math: se borra su copia de ese tipo (página o entrada) y del índice.
	if (is_callable(['\RankMath\Sitemap\Cache', 'invalidate_storage'])) {
		\RankMath\Sitemap\Cache::invalidate_storage(get_post_type($id));
		\RankMath\Sitemap\Cache::invalidate_storage('1');
	}
	$p = get_post($id);
	if ($p) {
		do_action('edit_post', $id, $p); // complemento de Cloudflare y otros
	}
}

/* ───────────── cron ───────────── */

add_filter('cron_schedules', function ($s) {
	$s['pzl10'] = ['interval' => 600, 'display' => 'Cada 10 minutos (loterías)'];
	return $s;
});
add_action('pzl_cron', 'pzl_trabajo');

/*
 * Respaldo por si el cron de WordPress no corre: cualquier solicitud que llegue a PHP
 * (redacción en wp-admin, buscadores, visitas sin caché) revisa como máximo cada 10 minutos,
 * después de entregar la respuesta, sin hacer esperar a nadie.
 */
add_action('init', function () {
	if (wp_doing_cron() || get_transient('pzl_intento')) {
		return;
	}
	set_transient('pzl_intento', 1, PZL_TTL);
	add_action('shutdown', function () {
		if (function_exists('fastcgi_finish_request')) {
			fastcgi_finish_request();
		} elseif (function_exists('litespeed_finish_request')) {
			litespeed_finish_request();
		} else {
			return; // sin forma de liberar al visitante: se deja para la próxima
		}
		ignore_user_abort(true);
		pzl_trabajo();
	}, 1000);
});

/*
 * Aviso de las tareas que actualizan resultados.json: GET /wp-json/pzl/v1/ping
 * Solo hace que el sitio vuelva a leer el archivo público de GitHub (máximo una vez cada 30 s).
 */
add_action('rest_api_init', function () {
	register_rest_route('pzl/v1', '/ping', [
		'methods' => 'GET',
		'permission_callback' => '__return_true',
		'callback' => function () {
			if (!get_transient('pzl_ping')) {
				set_transient('pzl_ping', 1, 30);
				delete_transient('pzl_lock');
				pzl_trabajo();
			}
			$d = pzl_data();
			$res = new WP_REST_Response(['ok' => true, 'datos' => pzl_stamp($d), 'notas' => count((array) get_option('pzl_notas', []))]);
			$res->header('Cache-Control', 'no-store');
			return $res;
		},
	]);
});
add_action('init', function () {
	if (!wp_next_scheduled('pzl_cron')) {
		wp_schedule_event(time() + 60, 'pzl10', 'pzl_cron');
	}
});
register_activation_hook(__FILE__, function () {
	// Las notas empiezan con los sorteos de ayer en adelante: nada de publicar semanas viejas.
	if (!get_option('pzl_notas_desde')) {
		update_option('pzl_notas_desde', (new DateTime('yesterday', pzl_tz()))->format('Y-m-d'), false);
	}
	if (!wp_next_scheduled('pzl_cron')) {
		wp_schedule_event(time() + 60, 'pzl10', 'pzl_cron');
	}
});
register_deactivation_hook(__FILE__, function () {
	wp_clear_scheduled_hook('pzl_cron');
});

/* ───────────── utilidades sobre los datos ───────────── */

function pzl_lot($d, $id) {
	foreach ($d['loterias'] as $l) {
		if ($l['id'] === $id) {
			return $l;
		}
	}
	return null;
}
function pzl_ultimos($d) {
	$u = [];
	foreach ($d['sorteos'] as $s) {
		if (!isset($u[$s['l']]) || $s['f'] > $u[$s['l']]['f']) {
			$u[$s['l']] = $s;
		}
	}
	$u = array_values($u);
	usort($u, function ($a, $b) {
		return strcmp($b['f'], $a['f']);
	});
	return $u;
}
/** Próxima fecha de sorteo después de $f (usa prox si el archivo la trae). */
function pzl_proximo($l, $f) {
	if (!empty($l['prox']) && $l['prox'] > $f) {
		return $l['prox'];
	}
	if (!isset($l['dia']) || $l['dia'] === null) {
		return null;
	}
	$d = new DateTime($f, pzl_tz());
	for ($i = 0; $i < 8; $i++) {
		$d->modify('+1 day');
		if ((int) $d->format('N') - 1 === (int) $l['dia']) {
			return $d->format('Y-m-d');
		}
	}
	return null;
}
function pzl_premio($c) {
	if (!empty($c['v'])) {
		return pzl_cop($c['v']) . (!empty($c['nom']) ? ' (' . $c['nom'] . ')' : '');
	}
	return $c['nom'] ?? 'Premio';
}

/* ───────────── página: resultados escritos en el HTML ───────────── */

add_action('template_redirect', function () {
	if (is_admin() || !is_page(PZL_PAGE)) {
		return;
	}
	foreach (array_keys($_GET) as $k) { // no tocar el editor de TagDiv
		if (strpos((string) $k, 'td') === 0) {
			return;
		}
	}
	pzl_fetch(); // antes del búfer: dentro de él solo se lee
	ob_start('pzl_filtrar_html');
});

function pzl_tarjeta($s, $l) {
	$h = '<div class="card"><div class="top"><h2 style="font-size:15px;font-weight:700;line-height:1.25;margin:0;color:#111">'
		. esc_html($l['n']) . '</h2><span class="fe">' . esc_html(pzl_fecha_corta($s['f'])) . '</span></div>';
	$h .= '<div class="meta">' . (!empty($s['sorteo']) ? 'Sorteo ' . (int) $s['sorteo'] . ' · ' : '')
		. (($l['dia'] ?? null) === null ? 'sorteo extraordinario' : esc_html(pzl_dia_semana($s['f']) . ' ' . pzl_hora($l['hora'], !empty($l['hc'])))) . '</div>';
	$h .= '<div class="nb" aria-label="' . esc_attr('Número ganador ' . $s['n'] . ', serie ' . $s['s']) . '">';
	foreach (str_split($s['n']) as $c) {
		$h .= '<span class="dg">' . esc_html($c) . '</span>';
	}
	$h .= '<span class="sr"> Serie <b>' . esc_html($s['s']) . '</b></span></div>';
	if (!empty($s['m'])) {
		$h .= '<div class="mayor">Premio mayor: <b>' . esc_html(pzl_cop($s['m'])) . '</b></div>';
	}
	if (!empty($s['nota'])) {
		$h .= '<div class="meta">' . esc_html($s['nota']) . '</div>';
	}
	if (!empty($s['pend'])) {
		$h .= '<div class="warn">Secos pendientes: aún no confirmamos la lista oficial.</div>';
	} elseif (!empty($s['secos'])) {
		$h .= '<details><summary>Ver ' . count($s['secos']) . ' premios secos</summary><table class="sc">';
		foreach ($s['secos'] as $c) {
			$h .= '<tr><td><b>' . esc_html($c['n']) . '</b></td><td>' . (!empty($c['ss']) ? 'cualquier serie' : 'serie ' . esc_html($c['s'])) . '</td><td>' . esc_html(!empty($c['v']) ? pzl_cop($c['v']) : ($c['nom'] ?? '')) . '</td></tr>';
		}
		$h .= '</table></details>';
	}
	$p = pzl_proximo($l, $s['f']);
	$h .= '<div class="meta" style="margin-top:6px">Próximo: ' . esc_html($p ? pzl_fecha_corta($p) : 'por confirmar') . '</div>';
	return $h . '</div>';
}

function pzl_filtrar_html($html) {
	if (strpos($html, 'id="pzl"') === false) {
		return $html;
	}
	$d = pzl_data();
	if (!$d) {
		return $html;
	}
	// 1. datos frescos para el script de la página
	$a = strpos($html, 'var D=');
	$b = $a === false ? false : strpos($html, ", SRC='", $a);
	if ($a !== false && $b !== false) {
		$json = str_replace('</', '<\\/', wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		$html = substr($html, 0, $a) . 'var D=' . $json . substr($html, $b);
	}
	// 2. fecha de actualización visible
	$m = explode('-', $d['meta']['actualizado']);
	$upd = 'Actualizado al ' . (int) $m[2] . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int) $m[1] - 1] . ' ' . $m[0]
		. (!empty($d['meta']['hora']) ? ', ' . pzl_hora($d['meta']['hora']) : '');
	$html = preg_replace('~(<span class="upd" id="pzl-upd">)[^<]*(</span>)~u', '${1}' . $upd . '${2}', $html, 1);
	// 3. fuera el aviso de muestra y título principal como H1
	$html = preg_replace('~<div class="demo hide" id="pzl-demo">.*?</div>~su', '<div class="demo hide" id="pzl-demo"></div>', $html, 1);
	$html = str_replace(
		'<h2>Resultados de las loterías de Colombia hoy</h2>',
		'<h1 style="font-size:24px;font-weight:700;line-height:1.2;margin:0 0 .4rem;color:#111">Resultados de las loterías de Colombia hoy</h1>',
		$html
	);
	// 4. tarjetas escritas en el HTML (el script las reemplaza al cargar)
	$cards = [];
	foreach (pzl_ultimos($d) as $s) {
		$l = pzl_lot($d, $s['l']);
		if ($l) {
			$cards[] = pzl_tarjeta($s, $l);
		}
	}
	$mid = (int) ceil(count($cards) / 2);
	$html = str_replace('<div class="grid" id="pzl-grid"></div>', '<div class="grid" id="pzl-grid">' . implode('', array_slice($cards, 0, $mid)) . '</div>', $html);
	$html = str_replace('<div class="grid" id="pzl-grid2"></div>', '<div class="grid" id="pzl-grid2">' . implode('', array_slice($cards, $mid)) . '</div>', $html);
	return $html;
}

/* ───────────── título, descripción y datos estructurados ───────────── */

function pzl_resumen_noche($d, $max = 155) {
	$u = pzl_ultimos($d);
	if (!$u) {
		return '';
	}
	$f = $u[0]['f'];
	$partes = [];
	foreach ($u as $s) {
		if ($s['f'] !== $f) {
			continue;
		}
		$l = pzl_lot($d, $s['l']);
		$partes[] = pzl_corto($l ? $l['n'] : $s['l']) . ' ' . $s['n'] . ' serie ' . $s['s'];
	}
	$t = 'Resultados del ' . pzl_fecha_larga($f) . ': ' . pzl_lista($partes) . '.';
	$t2 = $t . ' Revisa tu billete en las 15 loterías.';
	return mb_strlen($t2) <= $max ? $t2 : (mb_strlen($t) <= $max ? $t : mb_substr($t, 0, $max - 1) . '…');
}

add_filter('rank_math/frontend/title', function ($t) {
	if (is_page(PZL_PAGE)) {
		return 'Resultados de las loterías de hoy, ' . pzl_fecha_larga(pzl_hoy());
	}
	return $t;
}, 99);
add_filter('rank_math/frontend/description', function ($t) {
	if (is_page(PZL_PAGE) && ($d = pzl_data())) {
		return pzl_resumen_noche($d);
	}
	return $t;
}, 99);
add_action('wp_head', function () {
	if (!is_page(PZL_PAGE) || !($d = pzl_data())) {
		return;
	}
	$mod = $d['meta']['actualizado'] . 'T' . ($d['meta']['hora'] ?? '00:00') . ':00-05:00';
	$ld = [
		'@context' => 'https://schema.org',
		'@type' => 'WebPage',
		'@id' => PZL_PAGE_URL . '#resultados',
		'url' => PZL_PAGE_URL,
		'name' => 'Resultados de las loterías de Colombia hoy',
		'description' => pzl_resumen_noche($d, 300),
		'dateModified' => $mod,
		'inLanguage' => 'es-CO',
		'isPartOf' => ['@type' => 'WebSite', 'name' => 'Pluralidad Z', 'url' => 'https://pluralidadz.com/'],
	];
	echo '<script type="application/ld+json">' . wp_json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}, 99);

/* ───────────── nota de resultados de cada noche ───────────── */

/** Imagen destacada de las notas: la que la redacción elija en Herramientas › Loterías (ID de Medios). */
function pzl_imagen() {
	$id = (int) get_option('pzl_img');
	return ($id && wp_attachment_is_image($id)) ? $id : 0;
}

function pzl_nota_html($f, $lista, $d) {
	$nombres = [];
	foreach ($lista as $s) {
		$l = pzl_lot($d, $s['l']);
		$nombres[] = ($l ? $l['n'] : $s['l']) . (!empty($s['sorteo']) ? ' (sorteo ' . (int) $s['sorteo'] . ')' : '');
	}
	$h = '<p>Estos son los números ganadores de los sorteos del ' . esc_html(pzl_fecha_larga($f)) . ': ' . esc_html(pzl_lista($nombres)) . '.</p>';
	$h .= '<p>¿Compraste billete? En la página de <a href="' . esc_url(PZL_PAGE_URL) . '">resultados de las loterías de Colombia</a> de Pluralidad Z puedes escribir tu número y revisarlo contra el premio mayor y los premios secos de las 15 loterías del país.</p>';
	if ($img = pzl_imagen()) { // la imagen de portada también va después del segundo párrafo
		$h .= '<figure class="wp-block-image size-large">' . wp_get_attachment_image($img, 'large', false, ['class' => 'wp-image-' . $img]) . '</figure>';
	}
	foreach ($lista as $s) {
		$l = pzl_lot($d, $s['l']);
		$n = $l ? $l['n'] : $s['l'];
		$h .= '<h2>' . esc_html($n) . (!empty($s['sorteo']) ? ': resultado del sorteo ' . (int) $s['sorteo'] : '') . '</h2>';
		$h .= '<p>El número ganador del premio mayor' . (!empty($s['m']) ? ', de ' . esc_html(pzl_cop($s['m'])) . ',' : '') . ' fue el <strong>' . esc_html($s['n']) . '</strong>, serie <strong>' . esc_html($s['s']) . '</strong>.</p>';
		if (!empty($s['nota'])) {
			$h .= '<p>' . esc_html($s['nota']) . '</p>';
		}
		if (!empty($s['secos']) && empty($s['pend'])) {
			$h .= '<h3>Premios secos de ' . esc_html(pzl_art($n)) . '</h3>';
			$h .= '<table><thead><tr><th>Premio</th><th>Número</th><th>Serie</th></tr></thead><tbody>';
			foreach ($s['secos'] as $c) {
				$h .= '<tr><td>' . esc_html(pzl_premio($c)) . '</td><td>' . esc_html($c['n']) . '</td><td>' . (!empty($c['ss']) ? 'Cualquier serie' : esc_html($c['s'])) . '</td></tr>';
			}
			$h .= '</tbody></table>';
		} else {
			$h .= '<p>La lista oficial de premios secos todavía no está publicada en texto. La agregaremos a esta nota apenas se confirme.</p>';
		}
		if ($l && ($p = pzl_proximo($l, $s['f']))) {
			$h .= '<p>El próximo sorteo de ' . esc_html(pzl_art($n)) . ' es el ' . esc_html(pzl_fecha_larga($p)) . '.</p>';
		}
	}
	$h .= '<p>Juega con responsabilidad. La venta de lotería está prohibida a menores de 18 años.</p>';
	return $h;
}

function pzl_nota_titulo($f, $lista, $d) {
	$n = [];
	foreach ($lista as $s) {
		$l = pzl_lot($d, $s['l']);
		$n[] = pzl_corto($l ? $l['n'] : $s['l']);
	}
	return 'Resultados de las loterías del ' . pzl_fecha_larga($f) . ': ' . pzl_lista($n);
}

function pzl_nota_desc($f, $lista, $d) {
	$p = [];
	foreach ($lista as $s) {
		$l = pzl_lot($d, $s['l']);
		$p[] = pzl_corto($l ? $l['n'] : $s['l']) . ' ' . $s['n'] . ' serie ' . $s['s'];
	}
	$t = 'Números ganadores de las loterías del ' . pzl_fecha_larga($f) . ': ' . pzl_lista($p) . '. Revisa tu billete y los secos.';
	return mb_strlen($t) <= 160 ? $t : mb_substr($t, 0, 159) . '…';
}

function pzl_notas($d) {
	$desde = get_option('pzl_notas_desde');
	if (!$desde) {
		return;
	}
	$min = (new DateTime('-2 days', pzl_tz()))->format('Y-m-d');
	$por_fecha = [];
	foreach ($d['sorteos'] as $s) {
		$por_fecha[$s['f']][] = $s;
	}
	$hechas = get_option('pzl_notas', []);
	if (!is_array($hechas)) {
		$hechas = [];
	}
	foreach ($por_fecha as $f => $lista) {
		if ($f < $desde || $f < $min) {
			continue;
		}
		usort($lista, function ($a, $b) {
			return strcmp($a['l'], $b['l']);
		});
		$hash = md5(PZL_PLANTILLA . wp_json_encode($lista));
		if (isset($hechas[$f]) && $hechas[$f]['h'] === $hash) {
			continue;
		}
		$titulo = pzl_nota_titulo($f, $lista, $d);
		$cont = pzl_nota_html($f, $lista, $d);
		$desc = pzl_nota_desc($f, $lista, $d);

		$pid = isset($hechas[$f]['id']) ? (int) $hechas[$f]['id'] : 0;
		if ($pid && !get_post_status($pid)) {
			continue; // la redacción la borró del todo: no se vuelve a crear
		}
		if (!$pid) { // protección contra duplicados
			$ya = get_posts(['post_type' => 'post', 'post_status' => 'any', 'meta_key' => '_pzl_fecha', 'meta_value' => $f, 'numberposts' => 1, 'fields' => 'ids']);
			$pid = $ya ? (int) $ya[0] : 0;
		}
		$estado = $pid ? get_post_status($pid) : false;
		if ($estado && $estado !== 'publish') {
			// La redacción la pasó a borrador, la programó o la borró: no se toca más.
			$hechas[$f] = ['id' => $pid, 'h' => $hash];
			continue;
		}
		if ($estado) {
			wp_update_post(['ID' => $pid, 'post_title' => $titulo, 'post_content' => $cont, 'post_excerpt' => $desc]);
		} else {
			$dt = new DateTime($f, pzl_tz());
			$pid = wp_insert_post([
				'post_type' => 'post',
				'post_status' => 'publish',
				'post_title' => $titulo,
				'post_name' => 'resultados-loterias-' . (int) $dt->format('j') . '-' . pzl_mes((int) $dt->format('n')) . '-' . $dt->format('Y'),
				'post_content' => $cont,
				'post_excerpt' => $desc,
				'post_author' => PZL_AUTHOR,
				'post_category' => [PZL_CAT],
				'comment_status' => 'closed',
				'ping_status' => 'closed',
			], true);
			if (is_wp_error($pid)) {
				update_option('pzl_error', current_time('mysql') . ' · nota ' . $f . ': ' . $pid->get_error_message(), false);
				continue;
			}
			update_post_meta($pid, '_pzl_fecha', $f);
			if ($img = pzl_imagen()) {
				set_post_thumbnail($pid, $img);
			}
		}
		$dt = new DateTime($f, pzl_tz());
		update_post_meta($pid, 'rank_math_focus_keyword', 'resultados loterías ' . (int) $dt->format('j') . ' de ' . pzl_mes((int) $dt->format('n')) . ' ' . $dt->format('Y'));
		update_post_meta($pid, 'rank_math_description', $desc);
		pzl_purgar($pid);
		$hechas[$f] = ['id' => $pid, 'h' => $hash];
	}
	// solo se guardan las últimas 30 noches
	krsort($hechas);
	update_option('pzl_notas', array_slice($hechas, 0, 30, true), false);
}

/* ───────────── Herramientas › Loterías ───────────── */

add_action('admin_menu', function () {
	add_management_page('Loterías', 'Loterías', 'manage_options', 'pz-loterias', 'pzl_admin');
});
function pzl_admin() {
	if (!current_user_can('manage_options')) {
		return;
	}
	if (isset($_POST['pzl_img_guardar']) && check_admin_referer('pzl_img')) {
		$id = (int) ($_POST['pzl_img'] ?? 0);
		if ($id && !wp_attachment_is_image($id)) {
			echo '<div class="notice notice-error"><p>Ese ID no es una imagen de Medios.</p></div>';
		} else {
			update_option('pzl_img', $id, false);
			echo '<div class="notice notice-success"><p>' . ($id ? 'Imagen guardada para las próximas notas.' : 'Las próximas notas saldrán sin imagen destacada.') . '</p></div>';
		}
	}
	if (isset($_POST['pzl_ahora']) && check_admin_referer('pzl_ahora')) {
		delete_transient('pzl_lock');
		pzl_trabajo();
		pzl_tocar_pagina();
		foreach ((array) get_option('pzl_notas', []) as $n) {
			pzl_purgar((int) $n['id']);
		}
		echo '<div class="notice notice-success"><p>Resultados descargados y notas revisadas.</p></div>';
	}
	$o = get_option('pzl_data');
	$d = pzl_data();
	echo '<div class="wrap"><h1>Resultados de loterías</h1>';
	echo '<p>Archivo: <code>' . esc_html(PZL_URL) . '</code></p>';
	echo '<p>Datos al: <b>' . esc_html($d ? pzl_stamp($d) : 'sin datos') . '</b> · descargado ' . esc_html(isset($o['t']) ? wp_date('Y-m-d H:i:s', $o['t']) : 'nunca') . '</p>';
	echo '<p>Último cambio: ' . esc_html(get_option('pzl_ultimo_cambio', '—')) . ' · Próxima revisión: ' . esc_html(($n = wp_next_scheduled('pzl_cron')) ? wp_date('Y-m-d H:i:s', $n) : 'no programada') . '</p>';
	if ($e = get_option('pzl_error')) {
		echo '<p style="color:#b32d2e">Último error: ' . esc_html($e) . '</p>';
	}
	echo '<p>Notas desde: ' . esc_html(get_option('pzl_notas_desde', '—')) . '</p><ul>';
	foreach ((array) get_option('pzl_notas', []) as $f => $n) {
		echo '<li>' . esc_html($f) . ': <a href="' . esc_url(get_permalink($n['id'])) . '">' . esc_html(get_the_title($n['id'])) . '</a></li>';
	}
	echo '</ul>';
	$img = pzl_imagen();
	echo '<h2>Imagen destacada de las notas</h2><form method="post">';
	wp_nonce_field('pzl_img');
	echo '<p>Sube la imagen en Medios y escribe aquí su ID (aparece en la dirección al abrirla: <code>item=123</code>). Vacío o 0: sin imagen.</p>';
	echo '<p><input type="number" min="0" name="pzl_img" value="' . esc_attr($img ?: '') . '"> <button class="button" name="pzl_img_guardar" value="1">Guardar</button></p>';
	if ($img) {
		echo wp_get_attachment_image($img, 'medium');
	}
	echo '</form><form method="post">';
	wp_nonce_field('pzl_ahora');
	echo '<p><button class="button button-primary" name="pzl_ahora" value="1">Actualizar ahora</button></p></form></div>';
}

/* ───────────── Mapas del sitio de Rank Math al día ───────────── */

/*
 * Rank Math solo borra la copia de sus mapas (entradas y Google News) cuando la nota se guarda
 * desde wp-admin o el cron. Las que entran por la API o el importador quedaban fuera. Aquí se
 * borra la copia completa cada vez que se publica, actualiza o despublica una entrada pública,
 * venga de donde venga; Rank Math la vuelve a generar en la siguiente visita al mapa.
 */
function pzl_limpiar_mapas() {
	if (is_callable(['\RankMath\Sitemap\Cache', 'invalidate_storage'])) {
		\RankMath\Sitemap\Cache::invalidate_storage();
		return true;
	}
	return false;
}
add_action('transition_post_status', function ($nuevo, $viejo, $post) {
	if (($nuevo === 'publish' || $viejo === 'publish') && !wp_is_post_revision($post) && is_post_type_viewable($post->post_type)) {
		if (!has_action('shutdown', 'pzl_limpiar_mapas')) {
			add_action('shutdown', 'pzl_limpiar_mapas', 5);
		}
	}
}, 10, 3);

/* ───────────── Herramientas › Cron (diagnóstico) ───────────── */

add_action('admin_menu', function () {
	add_management_page('Diagnóstico del cron', 'Cron (diagnóstico)', 'manage_options', 'pz-cron', 'pzl_cron_admin');
});

/** Corre un solo evento atrasado y guarda lo que pase, incluso un error fatal. */
function pzl_cron_correr($hook, $ts, $sig) {
	$crons = _get_cron_array();
	if (empty($crons[$ts][$hook][$sig])) {
		return 'Ese evento ya no está en la cola.';
	}
	$ev = $crons[$ts][$hook][$sig];
	update_option('pzl_cron_prueba', ['hook' => $hook, 'inicio' => microtime(true), 'fin' => null], false);
	register_shutdown_function(function () use ($hook) {
		$p = get_option('pzl_cron_prueba');
		if (is_array($p) && $p['hook'] === $hook && $p['fin'] === null) {
			$e = error_get_last();
			$p['fatal'] = $e ? ($e['message'] . ' en ' . $e['file'] . ':' . $e['line']) : 'se detuvo sin mensaje (¿tiempo o memoria?)';
			$p['fin'] = microtime(true);
			update_option('pzl_cron_prueba', $p, false);
		}
	});
	$t0 = microtime(true);
	try {
		do_action_ref_array($hook, $ev['args']);
		$res = 'Terminó bien en ' . round(microtime(true) - $t0, 2) . ' s.';
	} catch (Throwable $e) {
		$res = 'Error: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine();
	}
	update_option('pzl_cron_prueba', ['hook' => $hook, 'inicio' => $t0, 'fin' => microtime(true), 'res' => $res], false);
	return $res;
}

function pzl_cron_admin() {
	if (!current_user_can('manage_options')) {
		return;
	}
	echo '<div class="wrap"><h1>Diagnóstico del cron</h1>';
	if (isset($_POST['pzl_correr']) && check_admin_referer('pzl_cron')) {
		list($hook, $ts, $sig) = explode('|', sanitize_text_field(wp_unslash($_POST['pzl_correr'])));
		echo '<div class="notice notice-info"><p><b>' . esc_html($hook) . '</b>: ' . esc_html(pzl_cron_correr($hook, (int) $ts, $sig)) . '</p></div>';
	}
	if (isset($_POST['pzl_mapas']) && check_admin_referer('pzl_cron')) {
		echo '<div class="notice notice-success"><p>' . (pzl_limpiar_mapas() ? 'Copia de los mapas del sitio borrada: Rank Math los genera de nuevo.' : 'Rank Math no está disponible.') . '</p></div>';
	}
	if (isset($_POST['pzl_quitar_bloqueo']) && check_admin_referer('pzl_cron')) {
		delete_transient('doing_cron');
		echo '<div class="notice notice-success"><p>Bloqueo del cron quitado.</p></div>';
	}
	$p = get_option('pzl_cron_prueba');
	if (is_array($p)) {
		echo '<p>Última prueba: <code>' . esc_html($p['hook']) . '</code> → ' . esc_html($p['res'] ?? ($p['fatal'] ?? 'sin terminar')) . '</p>';
	}
	$lock = get_transient('doing_cron');
	echo '<p id="pzl-cron-estado">DISABLE_WP_CRON: <b>' . (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'sí' : 'no') . '</b> · ALTERNATE_WP_CRON: <b>' . (defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON ? 'sí' : 'no') . '</b> · bloqueo doing_cron: <b>' . ($lock ? esc_html(wp_date('Y-m-d H:i:s', (int) $lock)) : 'ninguno') . '</b> · ahora: ' . esc_html(wp_date('Y-m-d H:i:s')) . ' · max_execution_time: ' . esc_html(ini_get('max_execution_time')) . ' · memoria: ' . esc_html(ini_get('memory_limit')) . '</p>';
	$crons = _get_cron_array() ?: [];
	$now = time();
	$filas = [];
	foreach ($crons as $ts => $hooks) {
		foreach ($hooks as $hook => $evs) {
			foreach ($evs as $sig => $ev) {
				$filas[] = [$ts, $hook, $sig, $ev['schedule'] ?: 'una vez', has_action($hook) ? 'sí' : 'NO'];
			}
		}
	}
	$atrasados = array_filter($filas, function ($f) use ($now) { return $f[0] < $now; });
	echo '<p id="pzl-cron-resumen">Eventos en cola: <b>' . count($filas) . '</b> · atrasados: <b>' . count($atrasados) . '</b></p>';
	echo '<form method="post">';
	wp_nonce_field('pzl_cron');
	echo '<p><button class="button" name="pzl_quitar_bloqueo" value="1">Quitar bloqueo del cron</button> <button class="button" name="pzl_mapas" value="1">Limpiar mapas del sitio</button></p>';
	echo '<table class="widefat striped" id="pzl-cron-tabla"><thead><tr><th>Debía correr</th><th>Atraso</th><th>Evento</th><th>Frecuencia</th><th>¿Tiene función?</th><th></th></tr></thead><tbody>';
	foreach (array_slice($filas, 0, 80) as $f) {
		$atraso = $now - $f[0];
		echo '<tr><td>' . esc_html(wp_date('Y-m-d H:i', $f[0])) . '</td><td>' . ($atraso > 0 ? esc_html(human_time_diff($f[0], $now)) : '—') . '</td><td><code>' . esc_html($f[1]) . '</code></td><td>' . esc_html($f[3]) . '</td><td>' . esc_html($f[4]) . '</td><td>'
			. ($atraso > 0 ? '<button class="button button-small" name="pzl_correr" value="' . esc_attr($f[1] . '|' . $f[0] . '|' . $f[2]) . '">Correr</button>' : '') . '</td></tr>';
	}
	echo '</tbody></table></form></div>';
}
