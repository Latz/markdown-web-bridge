<?php
/**
 * Integrationstest mit geladenem WordPress, mit Zeilenabdeckung (pcov).
 *
 * Aufruf (Testdaten werden angelegt und wieder gelöscht):
 *   php -d pcov.enabled=1 -d pcov.directory=<plugin-ordner> $(which wp) eval-file tests/integration.php --path=<wp-pfad>
 *
 * Nicht abgedeckt: Pfade, die mit exit() enden (Auslieferung in WPMD_Responder::serve(), WPMD_Responder::llms_txt()); dafür gibt es tests/e2e.
 */

require __DIR__ . '/coverage.php';

// wp eval-file bindet das Skript in einer Funktion ein, daher $GLOBALS statt lokaler Variablen.
$GLOBALS['wpmd_fails']  = 0;
$GLOBALS['wpmd_checks'] = 0;

/**
 * Prüft eine Bedingung und zählt Fehler.
 *
 * @param bool   $ok   Ergebnis.
 * @param string $name Beschreibung.
 */
function wpmd_t( $ok, $name ) {
	++$GLOBALS['wpmd_checks'];
	if ( ! $ok ) {
		++$GLOBALS['wpmd_fails'];
		echo "FAIL: $name\n";
	}
}

/**
 * Setzt die globale Hauptabfrage (wie nach WP::main()).
 *
 * @param array $args WP_Query-Argumente.
 * @return WP_Query
 */
function wpmd_query( array $args ) {
	$q                     = new WP_Query( $args );
	$GLOBALS['wp_query']     = $q;
	$GLOBALS['wp_the_query'] = $q;
	return $q;
}

$ids  = array();
$term = null;
\pcov\start(); // No-op, wenn per auto_prepend_file schon gestartet.

try {
	// --- Testdaten ---------------------------------------------------------
	$term = wp_insert_term( 'WPMD-Test-Kategorie', 'category', array( 'description' => 'Beschreibung der Kategorie' ) );
	$cat  = $term['term_id'];
	$tag  = wp_insert_term( 'wpmd-tag', 'post_tag' )['term_id'];
	$mk   = function ( $title, $extra = array() ) use ( &$ids, $cat ) {
		$id    = wp_insert_post( array_merge( array( 'post_title' => $title, 'post_status' => 'publish', 'post_category' => array( $cat ), 'post_content' => "<p>Text <a href=\"/rel\">rel</a></p>\n<table><tr><th>A</th></tr><tr><td>1</td></tr></table>" ), $extra ) );
		$ids[] = $id;
		return $id;
	};
	// Feste Reihenfolge (neu → alt: A, B, Passwort), damit die Paginierung deterministisch ist.
	$a  = $mk( 'WPMD A', array( 'post_date' => '2026-01-03 10:00:00' ) );
	$b  = $mk( 'WPMD B', array( 'post_date' => '2026-01-02 10:00:00' ) );
	$pw = $mk( 'WPMD Passwort', array( 'post_password' => 'geheim', 'post_date' => '2026-01-01 10:00:00' ) );
	$dr = $mk( 'WPMD Entwurf', array( 'post_status' => 'draft' ) );
	wp_set_post_tags( $a, array( 'wpmd-tag' ) );
	$c1 = wp_insert_comment( array( 'comment_post_ID' => $a, 'comment_author' => 'Tester', 'comment_content' => "Hallo <b>Welt</b>\nZeile 2", 'comment_approved' => 1 ) );
	$c2 = wp_insert_comment( array( 'comment_post_ID' => $a, 'comment_author' => 'Spam', 'comment_content' => 'versteckt', 'comment_approved' => 0 ) );
	$_SERVER['REQUEST_URI'] = '/';

	// --- Hook-Registrierung -------------------------------------------------------------
	foreach ( array(
		array( 'plugins_loaded', array( 'WPMD_Request', 'strip_suffix' ) ),
		array( 'template_redirect', array( 'WPMD_Responder', 'serve' ) ),
		array( 'save_post', array( 'WPMD_Cache', 'flush' ) ),
		array( 'deleted_post', array( 'WPMD_Cache', 'flush' ) ),
		array( 'comment_post', array( 'WPMD_Cache', 'flush_comment' ) ),
		array( 'edit_comment', array( 'WPMD_Cache', 'flush_comment' ) ),
		array( 'deleted_comment', array( 'WPMD_Cache', 'flush_comment' ) ),
		array( 'transition_comment_status', array( 'WPMD_Cache', 'flush_comment' ) ),
		array( 'init', array( 'WPMD_Responder', 'llms_txt' ) ),
		array( 'wp_head', array( 'WPMD_Frontend', 'head_link' ) ),
	) as [ $hook, $fn ] ) {
		wpmd_t( false !== has_action( $hook, $fn ), "Hook $hook → $fn[1]" );
	}
	wpmd_t( false !== has_filter( 'the_content', array( 'WPMD_Frontend', 'bon_link' ) ), 'Filter the_content → wpmd_bon_link' );

	// --- Anfrage-Erkennung ----------------------------------------------------
	$_SERVER['REQUEST_URI'] = '/blog/post.md?x=1';
	WPMD_Request::strip_suffix();
	wpmd_t( '/blog/post?x=1' === $_SERVER['REQUEST_URI'] && WPMD_Request::$suffix, '.md-Suffix wird entfernt, Query bleibt' );
	wpmd_t( WPMD_Request::wants_markdown(), 'Suffix → Markdown' );
	WPMD_Request::$suffix = false;
	$_SERVER['REQUEST_URI'] = '/blog/post/';
	WPMD_Request::strip_suffix();
	wpmd_t( ! WPMD_Request::$suffix, 'ohne .md kein Suffix' );
	wpmd_t( ! WPMD_Request::wants_markdown(), 'ohne Hinweis kein Markdown' );
	$_SERVER['REQUEST_URI'] = '/'; // Sonst baut get_pagenum_link() unten falsche URLs.
	$_GET['format'] = 'markdown';
	wpmd_t( WPMD_Request::wants_markdown(), '?format=markdown' );
	unset( $_GET['format'] );
	$_SERVER['HTTP_ACCEPT'] = 'text/markdown, text/x-opml';
	wpmd_t( WPMD_Request::wants_markdown(), 'Accept: text/markdown' );
	$_SERVER['HTTP_ACCEPT'] = 'text/html';
	wpmd_t( ! WPMD_Request::wants_markdown(), 'Accept: text/html' );
	unset( $_SERVER['HTTP_ACCEPT'] );

	// --- URL-Auflösung ----------------------------------------------------------
	wpmd_t( 'http://h.de:8080/a/b/?q=1' === WPMD_Url::absolute( '?q=1', 'http://h.de:8080/a/b/' ), 'WPMD_Url::absolute: Query-only' );
	wpmd_t( 'http://h.de:8080/x' === WPMD_Url::absolute( '/x', 'http://h.de:8080/a/b/' ), 'WPMD_Url::absolute: Port bleibt' );
	wpmd_t( 'http://c.de/i' === WPMD_Url::absolute( '//c.de/i', 'http://h.de:8080/a/b/' ), 'WPMD_Url::absolute: protokollrelativ' );
	wpmd_t( 'http://h.de:8080/a/c' === WPMD_Url::absolute( '../c', 'http://h.de:8080/a/b/' ), 'WPMD_Url::absolute: ../' );
	wpmd_t( 'http://h.de:8080/a/b/d' === WPMD_Url::absolute( './d', 'http://h.de:8080/a/b/' ), 'WPMD_Url::absolute: ./' );
	wpmd_t( 'http://h.de/x' === WPMD_Url::absolute( 'x', 'http://h.de' ), 'WPMD_Url::absolute: Basis ohne Pfad' );

	// --- Konverter-Fälle ---------------------------------------------------------------
	[ $cases, $rel ] = require __DIR__ . '/cases.php';
	foreach ( $cases as $html => $expected ) {
		wpmd_t( wpmd_html_to_md( $html ) === $expected, 'Konverter: ' . $html );
	}
	foreach ( $rel as $html => $expected ) {
		wpmd_t( wpmd_html_to_md( $html, 'https://s.de/blog/post/' ) === $expected, 'Konverter (relativ): ' . $html );
	}

	// --- Einzelpost ---------------------------------------------------------------
	delete_transient( WPMD_Cache::cache_key( $a ) );
	$md = WPMD_Builder::build( get_post( $a ) );
	wpmd_t( str_starts_with( $md, "---\ntitle: \"WPMD A\"\n" ), 'Front Matter: title' );
	wpmd_t( str_contains( $md, "\n---\n\n# WPMD A\n\n" ), 'Titel als H1 nach dem Front Matter' );
	wpmd_t( str_contains( $md, 'categories: ["WPMD-Test-Kategorie"]' ), 'Front Matter: categories' );
	wpmd_t( str_contains( $md, 'tags: ["wpmd-tag"]' ), 'Front Matter: tags' );
	wpmd_t( ! str_contains( $md, 'image:' ), 'leeres image entfällt' );
	wpmd_t( str_contains( $md, '[rel](' . wp_parse_url( get_permalink( $a ), PHP_URL_SCHEME ) . '://' . wp_parse_url( get_permalink( $a ), PHP_URL_HOST ) . '/rel)' ), 'relativer Link wird host-absolut (auch bei Unterverzeichnis-Installation)' );
	wpmd_t( str_contains( $md, "| A |\n| --- |\n| 1 |" ), 'Tabelle' );
	wpmd_t( str_contains( $md, "## Comments\n\n**Tester**" ) && str_contains( $md, "> Hallo Welt\n> Zeile 2" ), 'freigegebener Kommentar' );
	wpmd_t( ! str_contains( $md, 'versteckt' ), 'unfreigegebener Kommentar fehlt' );
	wpmd_t( $md === get_transient( WPMD_Cache::cache_key( $a ) ), 'Transient gesetzt' );
	wpmd_t( $md === WPMD_Builder::build( get_post( $a ) ), 'zweiter Aufruf aus Cache' );
	wpmd_t( ! str_contains( WPMD_Builder::build( get_post( $b ) ), '## Comments' ), 'ohne Kommentare kein Abschnitt' );
	wpmd_t( array() === WPMD_Builder::term_names( get_post( $a ), 'gibt-es-nicht' ), 'unbekannte Taxonomie → []' );

	// --- Cache-Invalidierung ---------------------------------------------------------
	WPMD_Cache::flush( $a );
	wpmd_t( false === get_transient( WPMD_Cache::cache_key( $a ) ), 'wpmd_flush' );
	WPMD_Builder::build( get_post( $a ) );
	wp_set_comment_status( $c2, 'approve' );
	wpmd_t( false === get_transient( WPMD_Cache::cache_key( $a ) ), 'Kommentar freigegeben → Cache leer' );
	wpmd_t( str_contains( WPMD_Builder::build( get_post( $a ) ), 'versteckt' ), 'neuer Kommentar im Markdown' );
	wp_update_comment( array( 'comment_ID' => $c1, 'comment_content' => 'geändert' ) );
	wpmd_t( false === get_transient( WPMD_Cache::cache_key( $a ) ), 'Kommentar bearbeitet → Cache leer' );
	WPMD_Builder::build( get_post( $a ) );
	WPMD_Cache::flush_comment( 999999 );
	wpmd_t( is_string( get_transient( WPMD_Cache::cache_key( $a ) ) ), 'unbekannter Kommentar lässt Cache in Ruhe' );
	wp_delete_comment( $c2, true );
	wpmd_t( false === get_transient( WPMD_Cache::cache_key( $a ) ), 'Kommentar gelöscht → Cache leer' );

	// --- Liste (Kategorie-Archiv, 1 Post pro Seite) ----------------------------------
	wpmd_query( array( 'cat' => $cat, 'posts_per_page' => 1, 'paged' => 2 ) );
	$list = WPMD_Builder::build_list();
	wpmd_t( str_contains( $list, 'description: "Beschreibung der Kategorie"' ) && str_contains( $list, "\n\nBeschreibung der Kategorie\n" ), 'Archivbeschreibung' );
	wpmd_t( str_contains( $list, '[← Newer](' ) && str_contains( $list, 'Older →](' ), 'Blätterlinks' );
	wpmd_t( 1 === preg_match_all( '/^- \[/m', $list ), 'ein Eintrag pro Seite' );
	wpmd_query( array( 'cat' => $cat, 'posts_per_page' => 10 ) );
	$list = WPMD_Builder::build_list();
	wpmd_t( ! str_contains( $list, 'WPMD Passwort' ) && ! str_contains( $list, 'WPMD Entwurf' ), 'Passwort/Entwurf nicht in Liste' );
	wpmd_t( str_contains( $list, 'WPMD A' ) && str_contains( $list, 'WPMD B' ), 'öffentliche Posts in Liste' );
	wpmd_t( ! str_contains( $list, 'Newer' ) && ! str_contains( $list, 'Older' ), 'eine Seite → keine Blätterlinks' );
	wpmd_query( array( 's' => 'wpmd' ) );
	wpmd_t( ! str_contains( WPMD_Builder::build_list(), 'description:' ), 'Suche ohne Beschreibung' );

	// --- wpmd_serve: Abbruch-Zweige (kein exit) ------------------------------------------
	wpmd_query( array( 'p' => $a ) );
	WPMD_Responder::serve(); // Kein Markdown angefordert → Rückkehr.
	$_GET['format'] = 'markdown';
	wpmd_query( array( 'p' => $pw, 'post_status' => 'any' ) );
	wpmd_t( ob_start() && null === WPMD_Responder::serve() && '' === ob_get_clean(), 'Passwort-Post wird nicht ausgeliefert' );
	wpmd_query( array( 'p' => $dr, 'post_status' => 'any' ) );
	wpmd_t( ob_start() && null === WPMD_Responder::serve() && '' === ob_get_clean(), 'Entwurf wird nicht ausgeliefert' );
	wpmd_query( array( 'p' => 999999 ) );
	wpmd_t( ob_start() && null === WPMD_Responder::serve() && '' === ob_get_clean(), '404 wird nicht ausgeliefert' );
	// --- wpmd_serve / wpmd_llms_txt: Auslieferung (exit per Filter abgeschaltet) ------------------
	add_filter( 'wpmd_exit', '__return_false' );
	wpmd_query( array( 'p' => $a ) );
	ob_start();
	WPMD_Responder::serve();
	$served = ob_get_clean();
	wpmd_t( str_starts_with( $served, "---\ntitle: \"WPMD A\"" ), 'Einzelpost wird ausgeliefert' );
	$_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"' . md5( $served ) . '-gzip"';
	ob_start();
	WPMD_Responder::serve();
	wpmd_t( '' === ob_get_clean(), 'If-None-Match (weak, -gzip) → leere 304-Antwort' );
	$_SERVER['HTTP_IF_NONE_MATCH'] = '"anderer-hash"';
	ob_start();
	WPMD_Responder::serve();
	wpmd_t( $served === ob_get_clean(), 'abweichender ETag → volle Antwort' );
	unset( $_SERVER['HTTP_IF_NONE_MATCH'] );
	wpmd_query( array( 'cat' => $cat ) );
	ob_start();
	WPMD_Responder::serve();
	wpmd_t( str_contains( ob_get_clean(), '# WPMD-Test-Kategorie' ), 'Archiv wird als Liste ausgeliefert' );
	$_SERVER['REQUEST_URI'] = '/anderer-pfad/';
	ob_start();
	WPMD_Responder::llms_txt();
	wpmd_t( '' === ob_get_clean(), 'llms.txt: fremder Pfad wird ignoriert' );
	$_SERVER['REQUEST_URI'] = wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) . '?x=1';
	ob_start();
	WPMD_Responder::llms_txt();
	$llms = ob_get_clean();
	wpmd_t( str_contains( $llms, '## Posts' ) && str_contains( $llms, 'WPMD A' ) && ! str_contains( $llms, 'WPMD Passwort' ), 'llms.txt: öffentliche Posts, keine Passwort-Posts' );
	$_SERVER['REQUEST_URI'] = '/';
	remove_filter( 'wpmd_exit', '__return_false' );
	unset( $_GET['format'] );

	// --- Head-Link und bon://-Link -------------------------------------------------------------
	$q = wpmd_query( array( 'p' => $a ) );
	ob_start();
	WPMD_Frontend::head_link();
	$head = ob_get_clean();
	wpmd_t( str_contains( $head, 'rel="alternate" type="text/markdown"' ) && str_contains( $head, 'format=markdown' ), 'Head-Link' );
	$q->the_post();
	$out = WPMD_Frontend::bon_link( '<p>x</p>' );
	wpmd_t( str_contains( $out, 'href="bon://' ) && ! str_contains( $out, 'bon://http' ), 'bon://-Link ohne Schema' );
	add_filter( 'wpmd_show_bon_link', '__return_false' );
	wpmd_t( '<p>x</p>' === WPMD_Frontend::bon_link( '<p>x</p>' ), 'Filter schaltet bon://-Link ab' );
	remove_filter( 'wpmd_show_bon_link', '__return_false' );
	wp_reset_postdata();
	wpmd_query( array( 's' => 'wpmd' ) );
	wpmd_t( '<p>x</p>' === WPMD_Frontend::bon_link( '<p>x</p>' ), 'kein bon://-Link außerhalb von Einzelposts' );
	ob_start();
	WPMD_Frontend::head_link();
	wpmd_t( '' === ob_get_clean(), 'kein Head-Link außerhalb von Einzelposts' );

	// --- Robustheit: nutzergesteuerte Texte, Kommentar-Limit, Revisionen, Build-Lock ----------------
	global $wpdb;
	$evil = $mk( 'Ti]tle [x](javascript:1) *b*', array( 'post_date' => '2026-01-04 10:00:00' ) );
	wp_insert_comment( array( 'comment_post_ID' => $evil, 'comment_author' => '*Ev* [a](javascript:2)', 'comment_content' => "[klick](javascript:alert(1))\n# Überschrift\n- punkt", 'comment_approved' => 1 ) );
	$md = WPMD_Builder::build( get_post( $evil ) );
	wpmd_t( ! preg_match( '/(?<!\\\\)\]\(\s*javascript:/i', substr( $md, strpos( $md, "\n---\n\n" ) ) ), 'kein javascript:-Link aus Titel, Autor oder Kommentar' );
	wpmd_t( str_contains( $md, "\n# Ti\\]tle \\[x\\](javascript:1) \\*b\\*\n\n" ), 'Titel in der H1 escaped' );
	wpmd_t( str_contains( $md, '**\\*Ev\\* \\[a\\](javascript:2)** (' ), 'Kommentarautor escaped' );
	wpmd_t( str_contains( $md, "> \\[klick\\](javascript:alert(1))\n> \\# Überschrift\n> \\- punkt" ), 'Kommentartext escaped (Link, Überschrift, Liste)' );
	wpmd_query( array( 'post__in' => array( $evil ) ) );
	wpmd_t( str_contains( WPMD_Builder::build_list(), '- [Ti\\]tle \\[x\\](javascript:1) \\*b\\*](' ), 'Listentitel escaped' );
	wpmd_query( array( 's' => '<b>x</b>' ) );
	wpmd_t( str_contains( WPMD_Builder::build_list(), '\\<b>x\\</b>' ), 'Suchbegriff in der Listenüberschrift escaped' );

	for ( $i = 0; $i < 101; $i++ ) {
		wp_insert_comment( array( 'comment_post_ID' => $b, 'comment_author' => 'Bulk', 'comment_content' => 'x', 'comment_approved' => 1 ) );
	}
	wpmd_t( 100 === substr_count( WPMD_Builder::comments( get_post( $b ) ), '**Bulk**' ), 'höchstens 100 Kommentare' );

	$rev = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $a, 'post_title' => 'r', 'post_name' => $a . '-revision-v1' ) );
	$ids[] = $rev;
	set_transient( WPMD_Cache::cache_key( $rev ), 'x', 60 );
	WPMD_Cache::flush( $rev );
	wpmd_t( 'x' === get_transient( WPMD_Cache::cache_key( $rev ) ), 'Revision-Flush lässt Cache in Ruhe' );
	delete_transient( WPMD_Cache::cache_key( $rev ) );

	$lock = WPMD_Cache::lock( 'wpmd_test_lock' );
	wpmd_t( $wpdb->get_var( 'SELECT CONNECTION_ID()' ) === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK( %s )', $lock ) ), 'Build-Lock gehalten' );
	WPMD_Cache::unlock( $lock );
	WPMD_Cache::unlock( '' );
	wpmd_t( '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK( %s )', $lock ) ), 'Build-Lock freigegeben' );
	delete_transient( WPMD_Cache::cache_key( $b ) );
	WPMD_Builder::build( get_post( $b ) );
	wpmd_t( '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK( %s )', md5( $wpdb->prefix . WPMD_Cache::cache_key( $b ) ) ) ), 'build() gibt den Lock frei' );
	wpmd_t( DAY_IN_SECONDS === WPMD_Cache::ttl() && 0 === (int) apply_filters( 'wpmd_cache_ttl', 0 ), 'TTL-Standard: ein Tag' );
	add_filter( 'wpmd_cache_ttl', '__return_zero' );
	delete_transient( WPMD_Cache::cache_key( $b ) );
	WPMD_Builder::build( get_post( $b ) );
	wpmd_t( false === get_transient( WPMD_Cache::cache_key( $b ) ), 'TTL 0: nichts gecacht' );
	remove_filter( 'wpmd_cache_ttl', '__return_zero' );
} finally {
	\pcov\stop();
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	if ( is_array( $term ) ) {
		wp_delete_term( $term['term_id'], 'category' );
	}
	$t = get_term_by( 'name', 'wpmd-tag', 'post_tag' );
	if ( $t ) {
		wp_delete_term( $t->term_id, 'post_tag' );
	}
}

$fails  = $GLOBALS['wpmd_fails'];
$checks = $GLOBALS['wpmd_checks'];
echo $fails ? "$fails von $checks Prüfungen fehlgeschlagen\n" : "OK ($checks Prüfungen)\n";
$pct = wpmd_coverage_report( \pcov\collect( \pcov\inclusive, wpmd_coverage_files() ) );
// Mindestabdeckung per Umgebungsvariable (z. B. WPMD_MIN_COVERAGE=95).
exit( $fails || $pct < (float) getenv( 'WPMD_MIN_COVERAGE' ) ? 1 : 0 );
