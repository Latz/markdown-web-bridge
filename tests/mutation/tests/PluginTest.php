<?php
/**
 * Tests für WPMD_Request, WPMD_Cache, WPMD_Builder, WPMD_Responder und WPMD_Frontend mit der WordPress-Testbibliothek (echte DB, Hooks, Transients).
 */

final class PluginTest extends PHPUnit\Framework\TestCase {

	private int $cat;
	private int $a;
	private int $b;
	private int $pw;
	private int $draft;
	private int $c1;
	private int $c2;

	private static ?WP_UnitTest_Factory $factory = null;

	/** WP-Factory ohne WP_UnitTestCase (dessen Annotations-Parser gibt es nur bis PHPUnit 9). */
	private static function factory(): WP_UnitTest_Factory {
		return self::$factory ??= new WP_UnitTest_Factory();
	}

	/** Jeder Test läuft in einer Transaktion, die am Ende zurückgerollt wird (Posts, Kommentare, Transients). */
	protected function setUp(): void {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		WPMD_Request::$suffix = false;
		unset( $_GET['format'], $_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_IF_NONE_MATCH'] );
		$_SERVER['REQUEST_URI'] = '/';
		$this->cat              = self::factory()->category->create( array( 'name' => 'Test-Kat', 'description' => 'Beschreibung der Kategorie' ) );
		$user                   = self::factory()->user->create( array( 'display_name' => 'Autorin' ) );
		$base                   = array(
			'post_status'   => 'publish',
			'post_author'   => $user,
			'post_category' => array( $this->cat ),
			'post_content'  => '<p>Text <a href="/rel">rel</a></p><table><tr><th>A</th></tr><tr><td>1</td></tr></table>',
		);
		$this->a     = self::factory()->post->create( $base + array( 'post_title' => 'Post A &amp; Co', 'post_date' => '2026-01-03 10:00:00', 'post_excerpt' => "Kurz\n  und   knapp" ) );
		$this->b     = self::factory()->post->create( $base + array( 'post_title' => 'Post B', 'post_date' => '2026-01-02 10:00:00' ) );
		$this->pw    = self::factory()->post->create( $base + array( 'post_title' => 'Geheim', 'post_password' => 'x', 'post_date' => '2026-01-01 10:00:00' ) );
		$this->draft = self::factory()->post->create( array( 'post_title' => 'Entwurf', 'post_status' => 'draft' ) );
		wp_set_post_tags( $this->a, array( 'wpmd-tag' ) );
		$this->c1 = self::factory()->comment->create( array( 'comment_post_ID' => $this->a, 'comment_author' => 'Tester', 'comment_content' => "Hallo <b>Welt</b>\nZeile 2", 'comment_approved' => 1, 'comment_date' => '2026-02-03 12:00:00' ) );
		$this->c2 = self::factory()->comment->create( array( 'comment_post_ID' => $this->a, 'comment_author' => 'Spam', 'comment_content' => 'versteckt', 'comment_approved' => 0 ) );
		delete_transient( WPMD_Cache::cache_key( $this->a ) );
		delete_transient( WPMD_Cache::cache_key( $this->b ) );
		$this->query( array( 'p' => $this->a ) ); // Hauptabfrage gesetzt, sonst meldet WP bei is_singular() einen Fehler.
	}

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		wp_cache_flush();
		unset( $GLOBALS['wp_query'], $GLOBALS['wp_the_query'], $GLOBALS['post'] );
		remove_all_filters( 'wpmd_exit' );
		remove_all_filters( 'wpmd_show_bon_link' );
		remove_filter( 'redirect_canonical', '__return_false' );
	}

	/** Setzt die Hauptabfrage wie nach WP::main(). */
	private function query( array $args ): WP_Query {
		$q                       = new WP_Query( $args );
		$GLOBALS['wp_query']     = $q;
		$GLOBALS['wp_the_query'] = $q;
		return $q;
	}

	/** Ruft serve() mit abgeschaltetem exit auf und liefert die Ausgabe. */
	private function serve(): string {
		add_filter( 'wpmd_exit', '__return_false' );
		ob_start();
		WPMD_Responder::serve();
		$out = ob_get_clean();
		remove_filter( 'wpmd_exit', '__return_false' );
		return $out;
	}

	public function test_hooks_are_registered(): void {
		$expected = array(
			'plugins_loaded'            => array( 'WPMD_Request::strip_suffix', 10 ),
			'template_redirect'         => array( 'WPMD_Responder::serve', 0 ),
			'save_post'                 => array( 'WPMD_Cache::flush', 10 ),
			'deleted_post'              => array( 'WPMD_Cache::flush', 10 ),
			'comment_post'              => array( 'WPMD_Cache::flush_comment', 10 ),
			'edit_comment'              => array( 'WPMD_Cache::flush_comment', 10 ),
			'deleted_comment'           => array( 'WPMD_Cache::flush_comment', 10 ),
			'transition_comment_status' => array( 'WPMD_Cache::flush_comment', 10 ),
			'edited_term'               => array( 'WPMD_Cache::flush_all', 10 ),
			'delete_term'               => array( 'WPMD_Cache::flush_all', 10 ),
			'profile_update'            => array( 'WPMD_Cache::flush_all', 10 ),
			'update_option_permalink_structure' => array( 'WPMD_Cache::flush_all', 10 ),
			'update_option_home'        => array( 'WPMD_Cache::flush_all', 10 ),
			'update_option_siteurl'     => array( 'WPMD_Cache::flush_all', 10 ),
			'update_option_blogname'    => array( 'WPMD_Cache::flush_all', 10 ),
			'update_option_blogdescription' => array( 'WPMD_Cache::flush_all', 10 ),
			'init'                      => array( 'WPMD_Responder::llms_txt', 10 ),
			'wp_head'                   => array( 'WPMD_Frontend::head_link', 10 ),
			'the_content'               => array( 'WPMD_Frontend::bon_link', 10 ),
		);
		foreach ( $expected as $hook => [ $callback, $prio ] ) {
			$this->assertSame( $prio, has_filter( $hook, explode( '::', $callback ) ), $hook );
		}
	}

	public function test_strip_suffix(): void {
		$_SERVER['REQUEST_URI'] = '/blog/post.md?x=1';
		WPMD_Request::strip_suffix();
		$this->assertSame( '/blog/post?x=1', $_SERVER['REQUEST_URI'] );
		$this->assertTrue( WPMD_Request::$suffix );
		$this->assertSame( 10, has_filter( 'redirect_canonical', '__return_false' ) );
		remove_filter( 'redirect_canonical', '__return_false' );
	}

	public function test_strip_suffix_ignores_other_paths(): void {
		foreach ( array( '/blog/post/', '/blog/md', '/a.md/b', '/a?x=.md' ) as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			WPMD_Request::strip_suffix();
			$this->assertSame( $uri, $_SERVER['REQUEST_URI'] );
			$this->assertFalse( WPMD_Request::$suffix, $uri );
		}
		$this->assertFalse( has_filter( 'redirect_canonical', '__return_false' ) );
	}

	public function test_strip_suffix_without_request_uri(): void {
		unset( $_SERVER['REQUEST_URI'] );
		WPMD_Request::strip_suffix();
		$this->assertFalse( WPMD_Request::$suffix );
	}

	public function test_wants_markdown(): void {
		$this->assertFalse( WPMD_Request::wants_markdown() );
		WPMD_Request::$suffix = true;
		$this->assertTrue( WPMD_Request::wants_markdown() );
		WPMD_Request::$suffix = false;
		$_GET['format']      = 'markdown';
		$this->assertTrue( WPMD_Request::wants_markdown() );
		$_GET['format'] = 'html';
		$this->assertFalse( WPMD_Request::wants_markdown() );
		unset( $_GET['format'] );
		$_SERVER['HTTP_ACCEPT'] = 'text/markdown, text/x-opml';
		$this->assertTrue( WPMD_Request::wants_markdown() );
		$_SERVER['HTTP_ACCEPT'] = 'TEXT/MARKDOWN';
		$this->assertTrue( WPMD_Request::wants_markdown() );
		$_SERVER['HTTP_ACCEPT'] = 'text/html';
		$this->assertFalse( WPMD_Request::wants_markdown() );
	}

	public function test_accepts_markdown_uses_quality_values(): void {
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/markdown' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/markdown, text/html;q=0.5' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/html;q=0.5, text/markdown' ) );
		$this->assertFalse( WPMD_Request::accepts_markdown( 'text/markdown;q=0' ) );
		$this->assertFalse( WPMD_Request::accepts_markdown( 'text/markdown;q=0.5, text/html' ) );
		$this->assertFalse( WPMD_Request::accepts_markdown( 'text/html,application/xhtml+xml,*/*;q=0.8' ) );
		$this->assertFalse( WPMD_Request::accepts_markdown( '' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/markdown;q=0.9' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/plain, text/markdown' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/markdown;q=1, text/html;q=0.5' ) );
		$this->assertFalse( WPMD_Request::accepts_markdown( 'text/markdown;q=0.25, text/html;q=0.5' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/markdown;q=0.5, text/html;q=0.5' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/markdown;level=1;q=0.3, text/html;q=0.2' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( 'text/markdown;q=0.2, text/markdown;q=0.9, text/html;q=0.5' ) );
		$this->assertTrue( WPMD_Request::accepts_markdown( ' TEXT/Markdown ; q=0.7 , text/html;q=0.6' ) );
	}

	public function test_term_names(): void {
		$this->assertSame( array( 'wpmd-tag' ), WPMD_Builder::term_names( get_post( $this->a ), 'post_tag' ) );
		$this->assertSame( array(), WPMD_Builder::term_names( get_post( $this->b ), 'post_tag' ) );
		$this->assertSame( array(), WPMD_Builder::term_names( get_post( $this->a ), 'gibt-es-nicht' ) );
	}

	public function test_term_names_are_list(): void {
		self::factory()->category->create( array( 'name' => 'Zweite' ) );
		wp_set_post_categories( $this->b, array( $this->cat, get_cat_ID( 'Zweite' ) ) );
		$names = WPMD_Builder::term_names( get_post( $this->b ), 'category' );
		$this->assertSame( array( 0, 1 ), array_keys( $names ) );
	}

	public function test_comments_section(): void {
		$out = WPMD_Builder::comments( get_post( $this->a ) );
		$this->assertSame( "\n## Comments\n\n**Tester** (2026-02-03):\n> Hallo Welt\n> Zeile 2\n", $out );
		$this->assertSame( '', WPMD_Builder::comments( get_post( $this->b ) ) );
	}

	public function test_comments_ascending_and_separated(): void {
		self::factory()->comment->create( array( 'comment_post_ID' => $this->a, 'comment_author' => 'Zweiter', 'comment_content' => 'später', 'comment_approved' => 1, 'comment_date' => '2026-02-04 12:00:00' ) );
		self::factory()->comment->create( array( 'comment_post_ID' => $this->a, 'comment_author' => 'Erster', 'comment_content' => 'früher', 'comment_approved' => 1, 'comment_date' => '2026-02-01 12:00:00' ) );
		$out = WPMD_Builder::comments( get_post( $this->a ) );
		$this->assertSame( "\n## Comments\n\n**Erster** (2026-02-01):\n> früher\n\n**Tester** (2026-02-03):\n> Hallo Welt\n> Zeile 2\n\n**Zweiter** (2026-02-04):\n> später\n", $out );
	}

	public function test_build_front_matter_and_body(): void {
		$md   = WPMD_Builder::build( get_post( $this->a ) );
		$link = get_permalink( $this->a );
		$host = wp_parse_url( $link, PHP_URL_SCHEME ) . '://' . wp_parse_url( $link, PHP_URL_HOST );
		$exp  = "---\n"
			. "title: \"Post A & Co\"\n"
			. "author: \"Autorin\"\n"
			. 'pubDate: ' . wp_json_encode( get_post_time( 'c', true, $this->a ) ) . "\n"
			. "description: \"Kurz und knapp\"\n"
			. 'link: ' . wp_json_encode( $link, JSON_UNESCAPED_SLASHES ) . "\n"
			. "categories: [\"Test-Kat\"]\n"
			. "tags: [\"wpmd-tag\"]\n"
			. "---\n\n# Post A & Co\n\n"
			. 'Text [rel](' . $host . "/rel)\n\n| A |\n| --- |\n| 1 |\n"
			. "\n## Comments\n\n**Tester** (2026-02-03):\n> Hallo Welt\n> Zeile 2\n";
		$this->assertSame( $exp, $md );
	}

	public function test_build_without_optional_fields(): void {
		$p  = self::factory()->post->create( array( 'post_title' => 'Nackt', 'post_excerpt' => '', 'post_status' => 'publish', 'post_content' => '<p></p>', 'post_category' => array( 0 ) ) );
		wp_set_post_categories( $p, array() );
		$this->query( array( 'p' => $p ) );
		setup_postdata( get_post( $p ) ); // Wie in template_redirect: Post-Globals (u. a. $pages) sind gesetzt, aber nicht in der Loop.
		$md = WPMD_Builder::build( get_post( $p ) );
		$this->assertStringNotContainsString( 'tags:', $md );
		$this->assertStringNotContainsString( 'image:', $md );
		$this->assertStringNotContainsString( 'description:', $md );
		$this->assertStringNotContainsString( '## Comments', $md );
		$this->assertStringEndsWith( "---\n\n# Nackt\n\n\n", $md );
	}

	public function test_build_image(): void {
		$this->query( array( 'p' => $this->b ) );
		$att = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $this->b );
		if ( ! $att ) {
			$this->markTestSkipped( 'Testbild nicht verfügbar' );
		}
		set_post_thumbnail( $this->b, $att );
		$this->assertStringContainsString( "\nimage: " . wp_json_encode( wp_get_attachment_url( $att ), JSON_UNESCAPED_SLASHES ) . "\n", WPMD_Builder::build( get_post( $this->b ) ) );
	}

	public function test_build_truncates_description(): void {
		$long = str_repeat( 'ä', 250 );
		wp_update_post( array( 'ID' => $this->b, 'post_excerpt' => $long ) );
		$md = WPMD_Builder::build( get_post( $this->b ) );
		$this->assertStringContainsString( 'description: "' . str_repeat( 'ä', 199 ) . "…\"\n", $md );
	}

	public function test_build_description_exactly_200_is_kept(): void {
		wp_update_post( array( 'ID' => $this->b, 'post_excerpt' => str_repeat( 'x', 200 ) ) );
		$this->assertStringContainsString( 'description: "' . str_repeat( 'x', 200 ) . "\"\n", WPMD_Builder::build( get_post( $this->b ) ) );
	}

	public function test_build_uses_and_sets_transient(): void {
		$md = WPMD_Builder::build( get_post( $this->a ) );
		$this->assertSame( $md, get_transient( WPMD_Cache::cache_key( $this->a ) ) );
		$this->assertGreaterThan( time() + DAY_IN_SECONDS - 60, (int) get_option( '_transient_timeout_' . WPMD_Cache::cache_key( $this->a ) ) );
		set_transient( WPMD_Cache::cache_key( $this->a ), 'aus dem Cache', 60 );
		$this->assertSame( 'aus dem Cache', WPMD_Builder::build( get_post( $this->a ) ) );
	}

	public function test_build_ignores_non_string_cache(): void {
		set_transient( WPMD_Cache::cache_key( $this->a ), array( 1 ), 60 );
		$this->assertStringStartsWith( '---', WPMD_Builder::build( get_post( $this->a ) ) );
	}

	public function test_flush_post_hooks(): void {
		WPMD_Builder::build( get_post( $this->a ) );
		WPMD_Cache::flush( $this->a );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ) );
		WPMD_Builder::build( get_post( $this->a ) );
		wp_update_post( array( 'ID' => $this->a, 'post_title' => 'Neu' ) );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ) );
		$this->assertStringContainsString( 'title: "Neu"', WPMD_Builder::build( get_post( $this->a ) ) );
		wp_delete_post( $this->a, true );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ) );
	}

	public function test_flush_on_comment_changes(): void {
		$state = function () {
			WPMD_Builder::build( get_post( $this->a ) );
		};
		$state();
		wp_set_comment_status( $this->c2, 'approve' );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ), 'Freigabe' );
		$this->assertStringContainsString( 'versteckt', WPMD_Builder::build( get_post( $this->a ) ) );
		wp_update_comment( array( 'comment_ID' => $this->c1, 'comment_content' => 'geändert' ) );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ), 'edit_comment' );
		$state();
		wp_new_comment( array( 'comment_post_ID' => $this->a, 'comment_author' => 'N', 'comment_author_email' => 'n@example.org', 'comment_author_url' => '', 'comment_content' => 'neu', 'comment_type' => 'comment' ) );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ), 'comment_post' );
		$state();
		wp_delete_comment( $this->c2, true );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ), 'deleted_comment' );
	}

	public function test_flush_comment_unknown_leaves_cache(): void {
		WPMD_Builder::build( get_post( $this->a ) );
		WPMD_Cache::flush_comment( 999999 );
		$this->assertIsString( get_transient( WPMD_Cache::cache_key( $this->a ) ) );
	}

	public function test_flush_comment_accepts_object_and_id(): void {
		WPMD_Builder::build( get_post( $this->a ) );
		WPMD_Cache::flush_comment( 'approved', 'hold', get_comment( $this->c1 ) );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ) );
		WPMD_Builder::build( get_post( $this->a ) );
		WPMD_Cache::flush_comment( $this->c1 );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ) );
	}

	public function test_build_list_archive(): void {
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 10 ) );
		$list = WPMD_Builder::build_list();
		$a    = get_permalink( $this->a );
		$b    = get_permalink( $this->b );
		$this->assertStringContainsString( "\ndescription: \"Beschreibung der Kategorie\"\n---\n\n# ", $list );
		$this->assertStringContainsString( "\n\nBeschreibung der Kategorie\n\n- [Post A & Co](" . $a . ') – 2026-01-03' . "\n- [Post B](" . $b . ') – 2026-01-02' . "\n", $list );
		$this->assertStringNotContainsString( 'Geheim', $list );
		$this->assertStringNotContainsString( 'Entwurf', $list );
		$this->assertStringNotContainsString( 'Newer', $list );
		$this->assertStringNotContainsString( 'Older', $list );
		$this->assertStringEndsWith( "2026-01-02\n", $list );
	}

	public function test_build_list_pagination(): void {
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 1, 'paged' => 2 ) );
		set_query_var( 'paged', 2 );
		$list = WPMD_Builder::build_list();
		$this->assertSame( 1, preg_match_all( '/^- \[/m', $list ) );
		$this->assertMatchesRegularExpression( '/\n\[← Newer\]\([^)]*\) · \[Older →\]\([^)]*\)\n$/', $list );
		$this->assertStringContainsString( '](' . get_pagenum_link( 1 ) . ')', $list );
		$this->assertStringContainsString( '](' . get_pagenum_link( 3 ) . ')', $list );
	}

	public function test_build_list_first_and_last_page(): void {
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 1 ) );
		$list = WPMD_Builder::build_list();
		$this->assertStringContainsString( 'Older →', $list );
		$this->assertStringNotContainsString( 'Newer', $list );
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 2, 'paged' => 2 ) );
		set_query_var( 'paged', 2 );
		$list = WPMD_Builder::build_list();
		$this->assertStringContainsString( 'Newer', $list );
		$this->assertStringNotContainsString( 'Older', $list );
	}

	public function test_build_list_search_has_no_description(): void {
		$this->query( array( 's' => 'Text' ) );
		$list = WPMD_Builder::build_list();
		$this->assertStringNotContainsString( 'description:', $list );
		$this->assertStringStartsWith( "---\ntitle: \"", $list );
		$this->assertStringContainsString( "\n---\n\n# ", $list );
	}

	public function test_serve_ignores_without_markdown_request(): void {
		$this->query( array( 'p' => $this->a ) );
		$this->assertSame( '', $this->serve() );
	}

	public function test_serve_skips_protected_missing_and_special(): void {
		$_GET['format'] = 'markdown';
		foreach ( array( $this->pw, $this->draft ) as $id ) {
			$this->query( array( 'p' => $id, 'post_status' => 'any' ) );
			$this->assertSame( '', $this->serve(), (string) $id );
		}
		$this->query( array( 'p' => 999999 ) );
		$this->assertSame( '', $this->serve() );
	}

	public function test_serve_post_and_etag(): void {
		$_GET['format'] = 'markdown';
		$this->query( array( 'p' => $this->a ) );
		$out = $this->serve();
		$this->assertSame( WPMD_Builder::build( get_post( $this->a ) ), $out );
		$_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"' . md5( $out ) . '-gzip"';
		$this->assertSame( '', $this->serve() );
		$_SERVER['HTTP_IF_NONE_MATCH'] = '"anderer"';
		$this->assertSame( $out, $this->serve() );
	}

	public function test_serve_exits_unless_filtered(): void {
		$_GET['format'] = 'markdown';
		$this->query( array( 'p' => $this->a ) );
		$calls = 0;
		add_filter( 'wpmd_exit', function ( $exit ) use ( &$calls ) {
			++$calls;
			$this->assertTrue( $exit );
			return false;
		} );
		ob_start();
		WPMD_Responder::serve();
		ob_end_clean();
		$this->assertSame( 1, $calls );
		$_SERVER['HTTP_IF_NONE_MATCH'] = '"' . md5( WPMD_Builder::build( get_post( $this->a ) ) ) . '"';
		ob_start();
		WPMD_Responder::serve();
		ob_end_clean();
		$this->assertSame( 2, $calls );
	}

	public function test_serve_list(): void {
		$_GET['format'] = 'markdown';
		$this->query( array( 'cat' => $this->cat ) );
		$this->assertStringContainsString( '# ', $this->serve() );
	}

	public function test_serve_skips_feed(): void {
		$_GET['format'] = 'markdown';
		$q              = $this->query( array( 'p' => $this->a ) );
		$q->is_feed     = true;
		$this->assertSame( '', $this->serve() );
	}

	public function test_llms_txt(): void {
		add_filter( 'wpmd_exit', '__return_false' );
		$_SERVER['REQUEST_URI'] = '/anderer-pfad/';
		ob_start();
		WPMD_Responder::llms_txt();
		$this->assertSame( '', ob_get_clean() );
		$_SERVER['REQUEST_URI'] = '/llms.txt.php';
		ob_start();
		WPMD_Responder::llms_txt();
		$this->assertSame( '', ob_get_clean() );
		$_SERVER['REQUEST_URI'] = '/fremd/llms.txt';
		ob_start();
		WPMD_Responder::llms_txt();
		$this->assertSame( '', ob_get_clean() );
		$_SERVER['REQUEST_URI'] = wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) . '?x=1';
		ob_start();
		WPMD_Responder::llms_txt();
		$out = ob_get_clean();
		$this->assertStringStartsWith( '# ' . get_bloginfo( 'name' ) . "\n\n> " . get_bloginfo( 'description' ) . "\n\n## Posts\n\n", $out );
		$this->assertStringContainsString( '- [Post A & Co](' . WPMD_Frontend::markdown_url( get_post( $this->a ) ) . ")\n", $out );
		$this->assertStringNotContainsString( 'Geheim', $out );
		$this->assertStringNotContainsString( 'Entwurf', $out );
		remove_filter( 'wpmd_exit', '__return_false' );
	}

	public function test_head_link(): void {
		$this->query( array( 'p' => $this->a ) )->the_post();
		ob_start();
		WPMD_Frontend::head_link();
		$this->assertSame( '<link rel="alternate" type="text/markdown" href="' . esc_url( add_query_arg( 'format', 'markdown', get_permalink( $this->a ) ) ) . "\">\n", ob_get_clean() );
		$this->query( array( 's' => 'Text' ) );
		ob_start();
		WPMD_Frontend::head_link();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_bon_link(): void {
		$q = $this->query( array( 'p' => $this->a ) );
		$q->the_post();
		$expected = '<p>x</p><p class="wpmd-bon"><a href="bon://' . preg_replace( '#^https?://#', '', get_permalink( $this->a ) ) . '">Open in bonBon</a></p>';
		$this->assertSame( $expected, WPMD_Frontend::bon_link( '<p>x</p>' ) );
		add_filter( 'wpmd_show_bon_link', '__return_false' );
		$this->assertSame( '<p>x</p>', WPMD_Frontend::bon_link( '<p>x</p>' ) );
		remove_filter( 'wpmd_show_bon_link', '__return_false' );
		wp_reset_postdata();
	}

	public function test_bon_link_only_in_loop_of_singular(): void {
		$this->query( array( 's' => 'Text' ) );
		$this->assertSame( '<p>x</p>', WPMD_Frontend::bon_link( '<p>x</p>' ) );
		$this->query( array( 'p' => $this->a ) );
		$this->assertSame( '<p>x</p>', WPMD_Frontend::bon_link( '<p>x</p>' ), 'außerhalb der Loop' );
	}

	public function test_exit_is_filterable(): void {
		$seen = array();
		add_filter( 'wpmd_exit', function ( $exit ) use ( &$seen ) {
			$seen[] = $exit;
			return false;
		} );
		WPMD_Responder::exit();
		$this->assertSame( array( true ), $seen );
	}

	public function test_comments_are_trimmed(): void {
		wp_update_comment( array( 'comment_ID' => $this->c1, 'comment_content' => "  \n  gepolstert \n  " ) );
		$this->assertStringContainsString( "):\n> gepolstert\n", WPMD_Builder::comments( get_post( $this->a ) ) );
	}

	public function test_description_is_trimmed(): void {
		wp_update_comment( array( 'comment_ID' => $this->c1, 'comment_content' => 'x' ) );
		$this->assertStringContainsString( "\ndescription: \"Kurz und knapp\"\n", WPMD_Builder::build( get_post( $this->a ) ) );
	}

	public function test_serve_skips_robots_and_404_independently(): void {
		$_GET['format'] = 'markdown';
		foreach ( array( 'is_robots', 'is_404' ) as $flag ) {
			$q          = $this->query( array( 'p' => $this->a ) );
			$q->$flag   = true;
			$q->is_single = true;
			$this->assertSame( '', $this->serve(), $flag );
		}
	}

	public function test_build_list_front_matter_is_exact(): void {
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 10 ) );
		$title = html_entity_decode( wp_get_document_title(), ENT_QUOTES, 'UTF-8' );
		$link  = get_pagenum_link( 1 );
		$list  = WPMD_Builder::build_list();
		$this->assertStringStartsWith( "---\ntitle: " . wp_json_encode( $title, JSON_UNESCAPED_UNICODE ) . "\nlink: " . wp_json_encode( $link, JSON_UNESCAPED_SLASHES ) . "\ndescription: \"Beschreibung der Kategorie\"\n---\n\n# " . $title . "\n\nBeschreibung der Kategorie\n\n- [", $list );
	}

	public function test_build_list_link_follows_page(): void {
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 1, 'paged' => 2 ) );
		set_query_var( 'paged', 2 );
		$this->assertStringContainsString( "\nlink: " . wp_json_encode( get_pagenum_link( 2 ), JSON_UNESCAPED_SLASHES ) . "\n", WPMD_Builder::build_list() );
	}

	public function test_build_list_middle_page_links_neighbours(): void {
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 1, 'paged' => 2 ) );
		set_query_var( 'paged', 2 );
		$list = WPMD_Builder::build_list();
		$this->assertStringEndsWith( "\n\n[← Newer](" . get_pagenum_link( 1 ) . ') · [Older →](' . get_pagenum_link( 3 ) . ")\n", $list );
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 1, 'paged' => 3 ) );
		set_query_var( 'paged', 3 );
		$this->assertStringEndsWith( "\n\n[← Newer](" . get_pagenum_link( 2 ) . ")\n", WPMD_Builder::build_list() );
	}

	public function test_build_list_skips_protected_post_but_keeps_later_ones(): void {
		wp_update_post( array( 'ID' => $this->pw, 'post_date' => '2026-01-04 10:00:00', 'post_date_gmt' => '2026-01-04 10:00:00' ) );
		$this->query( array( 'cat' => $this->cat, 'posts_per_page' => 10 ) );
		$list = WPMD_Builder::build_list();
		$this->assertStringNotContainsString( 'Geheim', $list );
		$this->assertStringContainsString( 'Post A', $list );
		$this->assertStringContainsString( 'Post B', $list );
	}

	public function test_llms_txt_header_and_limit(): void {
		update_option( 'blogdescription', 'Meine Beschreibung' );
		self::factory()->post->create_many( 51, array( 'post_status' => 'publish', 'post_title' => 'Massenpost' ) );
		$calls = 0;
		add_filter( 'wpmd_exit', function () use ( &$calls ) {
			++$calls;
			return false;
		} );
		$_SERVER['REQUEST_URI'] = wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
		ob_start();
		WPMD_Responder::llms_txt();
		$out = ob_get_clean();
		$this->assertSame( 1, $calls );
		$this->assertStringStartsWith( '# ' . get_bloginfo( 'name' ) . "\n\n> Meine Beschreibung\n\n## Posts\n\n- [", $out );
		$this->assertSame( 50, preg_match_all( '/^- \[/m', $out ) );
	}

	public function test_markdown_url(): void {
		// Plain permalinks: query parameter.
		$this->assertSame( add_query_arg( 'format', 'markdown', get_permalink( $this->a ) ), WPMD_Frontend::markdown_url( get_post( $this->a ) ) );
		// Pretty permalinks: ".md" suffix instead of the trailing slash.
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		$this->assertSame( untrailingslashit( get_permalink( $this->a ) ) . '.md', WPMD_Frontend::markdown_url( get_post( $this->a ) ) );
		$this->assertStringEndsNotWith( '/.md', WPMD_Frontend::markdown_url( get_post( $this->a ) ) );
		$wp_rewrite->set_permalink_structure( '' );
	}

	public function test_last_modified_uses_newest_post(): void {
		$this->assertSame( '', WPMD_Builder::last_modified( array() ) );
		$old = self::factory()->post->create_and_get( array( 'post_date' => '2020-01-01 00:00:00' ) );
		$new = self::factory()->post->create_and_get( array( 'post_date' => '2026-02-03 10:00:00' ) );
		$old->post_modified_gmt = '2020-01-01 00:00:00';
		$new->post_modified_gmt = '2026-02-03 10:00:00';
		$this->assertSame( 'Wed, 01 Jan 2020 00:00:00 GMT', WPMD_Builder::last_modified( array( $old ) ) );
		$this->assertSame( 'Tue, 03 Feb 2026 10:00:00 GMT', WPMD_Builder::last_modified( array( $old, $new ) ) );
		$this->assertSame( 'Tue, 03 Feb 2026 10:00:00 GMT', WPMD_Builder::last_modified( array( $new, $old ) ) );
	}

	/** Sperre: Name, Halten und Freigeben (MySQL-Named-Lock). */
	public function test_lock_is_taken_and_released(): void {
		global $wpdb;
		$name = WPMD_Cache::lock( 'k' );
		$this->assertSame( md5( $wpdb->prefix . 'k' ), $name );
		$this->assertNotNull( $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK( %s )', $name ) ) );
		WPMD_Cache::unlock( $name );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK( %s )', $name ) ) );
		WPMD_Cache::unlock( '' );
	}

	/** build() hält die Sperre nur beim Rendern und nur mit Cache (TTL > 0); danach ist sie frei. */
	public function test_build_holds_lock_while_rendering_only_with_cache(): void {
		global $wpdb;
		$lock_name = md5( $wpdb->prefix . WPMD_Cache::cache_key( $this->a ) );
		$held      = array();
		add_filter( 'wpmd_html', function ( $html ) use ( &$held, $wpdb, $lock_name ) {
			$held[] = null !== $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK( %s )', $lock_name ) );
			return $html;
		} );
		WPMD_Builder::build( get_post( $this->a ) );
		$this->assertSame( array( true ), $held );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK( %s )', $lock_name ) ) );
		delete_transient( WPMD_Cache::cache_key( $this->a ) );
		add_filter( 'wpmd_cache_ttl', fn() => 0 );
		WPMD_Builder::build( get_post( $this->a ) );
		$this->assertSame( array( true, false ), $held );
		remove_all_filters( 'wpmd_html' );
		remove_all_filters( 'wpmd_cache_ttl' );
	}

	/** Zweiter Aufruf kommt aus dem Cache und rendert nicht erneut. */
	public function test_build_uses_cache_without_rendering(): void {
		$renders = 0;
		add_filter( 'wpmd_html', function ( $html ) use ( &$renders ) {
			++$renders;
			return $html;
		} );
		$first = WPMD_Builder::build( get_post( $this->a ) );
		$this->assertSame( $first, WPMD_Builder::build( get_post( $this->a ) ) );
		$this->assertSame( 1, $renders );
		remove_all_filters( 'wpmd_html' );
	}

	/** Kommentarzeilen werden als Blockanfang maskiert; es werden höchstens 100 Kommentare ausgegeben. */
	public function test_comments_escape_block_syntax_and_limit(): void {
		self::factory()->comment->create( array( 'comment_post_ID' => $this->b, 'comment_author' => 'E', 'comment_content' => "# x\n1. y", 'comment_approved' => 1, 'comment_date' => '2026-02-03 12:00:00' ) );
		$this->assertStringContainsString( "> \\# x\n> 1\\. y\n", WPMD_Builder::comments( get_post( $this->b ) ) );
		for ( $i = 0; $i < 100; $i++ ) {
			self::factory()->comment->create( array( 'comment_post_ID' => $this->b, 'comment_author' => 'N', 'comment_content' => 'c' . $i, 'comment_approved' => 1, 'comment_date' => '2026-02-04 12:00:00' ) );
		}
		$this->assertSame( 100, substr_count( WPMD_Builder::comments( get_post( $this->b ) ), '** (' ) );
	}

	/** Überschrift nur bei nichtleerem String-Titel. */
	public function test_no_heading_without_string_title(): void {
		foreach ( array( '', 5 ) as $title ) {
			add_filter( 'wpmd_front_matter', function ( $fields ) use ( $title ) {
				$fields['title'] = $title;
				return $fields;
			} );
			delete_transient( WPMD_Cache::cache_key( $this->a ) );
			$this->assertStringNotContainsString( "\n# ", WPMD_Builder::build( get_post( $this->a ) ) );
			remove_all_filters( 'wpmd_front_matter' );
		}
	}

	/** Das Änderungsdatum ist UTC, unabhängig von der PHP-Zeitzone. */
	public function test_last_modified_ignores_php_timezone(): void {
		$post                   = self::factory()->post->create_and_get();
		$post->post_modified_gmt = '2026-02-03 10:00:00';
		date_default_timezone_set( 'Asia/Tokyo' );
		try {
			$this->assertSame( 'Tue, 03 Feb 2026 10:00:00 GMT', WPMD_Builder::last_modified( array( $post ) ) );
		} finally {
			date_default_timezone_set( 'UTC' );
		}
	}

	public function test_llms_txt_pages_and_filters(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Seite Eins', 'post_status' => 'publish' ) );
		add_filter( 'wpmd_exit', '__return_false' );
		$_SERVER['REQUEST_URI'] = wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
		// Default: posts and pages in separate sections.
		ob_start();
		WPMD_Responder::llms_txt();
		$out = ob_get_clean();
		$this->assertStringContainsString( "\n## Posts\n\n- [", $out );
		$this->assertStringContainsString( "\n\n## Pages\n\n- [Seite Eins](" . WPMD_Frontend::markdown_url( get_post( $page ) ) . ")\n", $out );
		// Filters: pages only, one entry per type.
		add_filter( 'wpmd_llms_post_types', fn() => array( 'page' => 'Seiten' ) );
		add_filter( 'wpmd_llms_limit', fn() => 1 );
		ob_start();
		WPMD_Responder::llms_txt();
		$out = ob_get_clean();
		$this->assertStringContainsString( "## Seiten\n\n- [Seite Eins](", $out );
		$this->assertStringNotContainsString( '## Posts', $out );
		$this->assertSame( 1, preg_match_all( '/^- \[/m', $out ) );
		remove_all_filters( 'wpmd_llms_post_types' );
		remove_all_filters( 'wpmd_llms_limit' );
		remove_filter( 'wpmd_exit', '__return_false' );
	}

	public function test_flush_all_bumps_cache_version(): void {
		$old_key = WPMD_Cache::cache_key( $this->a );
		$this->assertSame( 'wpmd_1_' . $this->a, $old_key );
		WPMD_Builder::build( get_post( $this->a ) );
		$this->assertIsString( get_transient( $old_key ) );
		WPMD_Cache::flush_all();
		$new_key = WPMD_Cache::cache_key( $this->a );
		$this->assertSame( 'wpmd_2_' . $this->a, $new_key );
		// The new key starts empty, so the next build() regenerates the Markdown.
		$this->assertFalse( get_transient( $new_key ) );
		WPMD_Builder::build( get_post( $this->a ) );
		$this->assertIsString( get_transient( $new_key ) );
	}

	public function test_term_rename_invalidates_cached_markdown(): void {
		$term = self::factory()->category->create_and_get( array( 'name' => 'Alt' ) );
		wp_set_post_categories( $this->a, array( $term->term_id ) );
		$this->assertStringContainsString( '"Alt"', WPMD_Builder::build( get_post( $this->a ) ) );
		wp_update_term( $term->term_id, 'category', array( 'name' => 'Neu' ) );
		$md = WPMD_Builder::build( get_post( $this->a ) );
		$this->assertStringContainsString( '"Neu"', $md );
		$this->assertStringNotContainsString( '"Alt"', $md );
	}

	/** Transient-Key der gecachten Liste (Präfix wpmd_l_) oder null. */
	private function list_transient_key(): ?string {
		global $wpdb;
		$name = $wpdb->get_var( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wpmd\\_l\\_%' LIMIT 1" ); // phpcs:ignore
		return $name ? substr( $name, strlen( '_transient_' ) ) : null;
	}

	public function test_build_list_is_not_cached_and_follows_edits(): void {
		$args = array( 'cat' => $this->cat, 'posts_per_page' => 10 );
		$this->query( $args );
		$first = WPMD_Builder::build_list();
		// Lists are rendered on every request: no transient (search terms would create unbounded ones).
		$this->assertNull( $this->list_transient_key() );
		$this->assertStringContainsString( '[Post A & Co](', $first );
		// An edit shows up immediately.
		wp_update_post( array( 'ID' => $this->a, 'post_title' => 'Neuer Titel' ) );
		$this->query( $args );
		$this->assertStringContainsString( '[Neuer Titel](', WPMD_Builder::build_list() );
		$this->assertNull( $this->list_transient_key() );
	}

	public function test_cache_ttl_filter(): void {
		$seen = array();
		add_filter( 'wpmd_cache_ttl', function ( $ttl, $post ) use ( &$seen ) {
			$seen[] = array( $ttl, $post instanceof WP_Post );
			return 0;
		}, 10, 2 );
		WPMD_Builder::build( get_post( $this->a ) );
		$this->assertFalse( get_transient( WPMD_Cache::cache_key( $this->a ) ), 'TTL 0 disables caching' );
		// Default TTL is one day; build() asks for the lock decision and for storing. Lists never ask.
		$this->assertSame( array( array( DAY_IN_SECONDS, true ), array( DAY_IN_SECONDS, true ) ), $seen );
		$this->query( array( 'cat' => $this->cat ) );
		WPMD_Builder::build_list();
		$this->assertCount( 2, $seen );
		remove_all_filters( 'wpmd_cache_ttl' );
		add_filter( 'wpmd_cache_ttl', fn() => 600 );
		WPMD_Builder::build( get_post( $this->a ) );
		$this->assertLessThanOrEqual( time() + 600, (int) get_option( '_transient_timeout_' . WPMD_Cache::cache_key( $this->a ) ) );
		remove_all_filters( 'wpmd_cache_ttl' );
	}

	public function test_front_matter_and_html_filters(): void {
		add_filter( 'wpmd_front_matter', function ( $fields, $post ) {
			$this->assertInstanceOf( WP_Post::class, $post );
			unset( $fields['author'] );
			$fields['lang'] = 'de';
			return $fields;
		}, 10, 2 );
		add_filter( 'wpmd_html', fn( $html, $post ) => $html . '<p>Zusatz ' . $post->ID . '</p>', 10, 2 );
		$md = WPMD_Builder::build( get_post( $this->a ) );
		$this->assertStringContainsString( "\nlang: \"de\"\n", $md );
		$this->assertStringNotContainsString( "\nauthor:", $md );
		$this->assertStringContainsString( 'Zusatz ' . $this->a, $md );
		remove_all_filters( 'wpmd_front_matter' );
		remove_all_filters( 'wpmd_html' );
	}

	public function test_post_types_filter_restricts_serving(): void {
		$_GET['format'] = 'markdown';
		$this->query( array( 'p' => $this->a ) );
		// Default (null) serves every type.
		$this->assertNotSame( '', $this->serve() );
		add_filter( 'wpmd_post_types', fn() => array( 'page' ) );
		$this->query( array( 'p' => $this->a ) );
		$this->assertSame( '', $this->serve() );
		remove_all_filters( 'wpmd_post_types' );
		add_filter( 'wpmd_post_types', fn() => array( 'post', 'page' ) );
		$this->query( array( 'p' => $this->a ) );
		$this->assertNotSame( '', $this->serve() );
		remove_all_filters( 'wpmd_post_types' );
	}
}
