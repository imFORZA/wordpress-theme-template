<?php
/**
 * Spec tests for the HTML sitemap template.
 *
 * These assertions describe the safe behavior. They fail while
 * templates/tpl-sitemap.php loads every published post (and every page, and
 * every other public post type) with posts_per_page=-1. They pass once each
 * of those listings is a single bounded query that does not grow with the
 * catalog or with the number of categories.
 *
 * The request path is the one WordPress uses for a public page:
 * wp-blog-header.php calls wp() and then includes wp-includes/template-loader.php.
 *
 * Run from the theme root:
 *   php tests/sitemap-unbounded-query-test.php
 *
 * WordPress 7.1.5 is downloaded to /tmp/wordpress when it is not already there.
 * A local MariaDB database is created for the run. Nothing here is the product
 * database.
 */

declare(strict_types=1);

const SITEMAP_WP_VERSION = '7.1.5';
const SITEMAP_MAX_POSTS  = 20;
const SITEMAP_CATALOGS   = 40;
const SITEMAP_CATEGORIES = 6;
const SITEMAP_CONTENT    = 8192;
const SITEMAP_CPT        = 'catalog_item';

$failures = array();

function sitemap_fail( string $name, string $message ): void {
	global $failures;
	$failures[] = $name . ': ' . $message;
	fwrite( STDERR, "FAIL {$name}: {$message}\n" );
}

function sitemap_pass( string $name, string $message ): void {
	fwrite( STDOUT, "PASS {$name}: {$message}\n" );
}

function sitemap_wp_root(): string {
	$root = getenv( 'WP_ROOT' );
	if ( is_string( $root ) && $root !== '' ) {
		return rtrim( $root, '/' );
	}
	return '/tmp/wordpress';
}

function sitemap_ensure_wordpress(): string {
	$root = sitemap_wp_root();
	$version_file = $root . '/wp-includes/version.php';
	if ( is_file( $version_file ) ) {
		return $root;
	}

	$zip = '/tmp/wordpress-' . SITEMAP_WP_VERSION . '-no-content.zip';
	$url = 'https://downloads.wordpress.org/release/wordpress-' . SITEMAP_WP_VERSION . '-no-content.zip';
	$bytes = file_put_contents( $zip, fopen( $url, 'r' ) );
	if ( ! is_int( $bytes ) || $bytes < 1000 ) {
		fwrite( STDERR, "Could not download WordPress " . SITEMAP_WP_VERSION . " from {$url}\n" );
		exit( 2 );
	}
	$unzip = shell_exec( 'unzip -qo ' . escapeshellarg( $zip ) . ' -d /tmp' );
	unset( $unzip );
	if ( ! is_file( $version_file ) ) {
		fwrite( STDERR, "WordPress archive did not contain {$version_file}\n" );
		exit( 2 );
	}
	return $root;
}

function sitemap_db_password_file(): string {
	return '/tmp/sitemap-wp-db-password';
}

function sitemap_ensure_database(): void {
	$password_file = sitemap_db_password_file();
	if ( ! is_file( $password_file ) ) {
		$password = bin2hex( random_bytes( 16 ) );
		file_put_contents( $password_file, $password );
		chmod( $password_file, 0600 );
	}
	$password = trim( (string) file_get_contents( $password_file ) );
	$sql      = "CREATE DATABASE IF NOT EXISTS wp_sitemap_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
		. "CREATE USER IF NOT EXISTS 'wp_sitemap'@'localhost' IDENTIFIED BY '" . $password . "';"
		. "ALTER USER 'wp_sitemap'@'localhost' IDENTIFIED BY '" . $password . "';"
		. "GRANT ALL PRIVILEGES ON wp_sitemap_test.* TO 'wp_sitemap'@'localhost';"
		. "FLUSH PRIVILEGES;";
	$cmd = 'sudo mysql -e ' . escapeshellarg( $sql );
	exec( $cmd, $output, $code );
	if ( 0 !== $code ) {
		fwrite( STDERR, "Could not provision the local MariaDB database (exit {$code}).\n" );
		exit( 2 );
	}
}

function sitemap_db_password(): string {
	return trim( (string) file_get_contents( sitemap_db_password_file() ) );
}

function sitemap_ensure_config( string $root ): void {
	$config = $root . '/wp-config.php';
	if ( is_file( $config ) ) {
		return;
	}
	$password = sitemap_db_password();
	$keys     = '';
	for ( $i = 0; $i < 8; $i++ ) {
		$keys .= bin2hex( random_bytes( 32 ) );
	}
	$contents = "<?php\n"
		. "define( 'DB_NAME', 'wp_sitemap_test' );\n"
		. "define( 'DB_USER', 'wp_sitemap' );\n"
		. "define( 'DB_PASSWORD', " . var_export( $password, true ) . " );\n"
		. "define( 'DB_HOST', 'localhost:/run/mysqld/mysqld.sock' );\n"
		. "define( 'DB_CHARSET', 'utf8mb4' );\n"
		. "define( 'DB_COLLATE', '' );\n"
		. "define( 'AUTH_KEY', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'SECURE_AUTH_KEY', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'LOGGED_IN_KEY', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'NONCE_KEY', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'AUTH_SALT', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'SECURE_AUTH_SALT', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'LOGGED_IN_SALT', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'NONCE_SALT', " . var_export( bin2hex( random_bytes( 32 ) ), true ) . " );\n"
		. "define( 'WP_DEBUG', false );\n"
		. "define( 'WP_DEBUG_DISPLAY', false );\n"
		. "define( 'DISABLE_WP_CRON', true );\n"
		. "define( 'WP_HOME', 'http://localhost' );\n"
		. "define( 'WP_SITEURL', 'http://localhost' );\n"
		. "\$table_prefix = 'wp_';\n"
		. "if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }\n"
		. "require_once ABSPATH . 'wp-settings.php';\n";
	unset( $keys );
	file_put_contents( $config, $contents );
	chmod( $config, 0600 );
}

function sitemap_link_theme( string $root ): void {
	foreach ( array( 'themes', 'plugins', 'uploads' ) as $directory ) {
		$path = $root . '/wp-content/' . $directory;
		if ( ! is_dir( $path ) && ! mkdir( $path, 0777, true ) && ! is_dir( $path ) ) {
			fwrite( STDERR, "Could not create {$path}.\n" );
			exit( 2 );
		}
	}
	$theme_dir = $root . '/wp-content/themes/wordpress-theme-template';
	$source    = dirname( __DIR__ );
	if ( is_link( $theme_dir ) ) {
		$target = readlink( $theme_dir );
		if ( $target === $source ) {
			return;
		}
		unlink( $theme_dir );
	}
	if ( is_dir( $theme_dir ) ) {
		fwrite( STDERR, "Theme directory {$theme_dir} already exists and is not the theme under test.\n" );
		exit( 2 );
	}
	if ( ! symlink( $source, $theme_dir ) ) {
		fwrite( STDERR, "Could not link {$source} to {$theme_dir}.\n" );
		exit( 2 );
	}
}

/**
 * @param array<int,array<string,mixed>> $records
 * @return array<int,array<string,mixed>>
 */
function sitemap_listings_for( array $records, string $post_type ): array {
	$matched = array();
	foreach ( $records as $record ) {
		if ( $record['post_type_sql'] !== $post_type ) {
			continue;
		}
		if ( ! empty( $record['single_id'] ) ) {
			continue;
		}
		$matched[] = $record;
	}
	return $matched;
}

function sitemap_sql_post_type( string $sql ): string {
	if ( preg_match( "/post_type\\s*=\\s*'([a-z0-9_]+)'/i", $sql, $matches ) ) {
		return $matches[1];
	}
	if ( preg_match( '/post_type\s+IN\s*\(\s*\'([a-z0-9_]+)\'\s*\)/i', $sql, $matches ) ) {
		return $matches[1];
	}
	return '';
}

function sitemap_sql_limit( string $sql ): ?int {
	if ( preg_match( '/LIMIT\s+(?:\d+\s*,\s*)?(\d+)\s*$/i', $sql, $matches ) ) {
		return (int) $matches[1];
	}
	return null;
}

function sitemap_sql_single_id( string $sql ): bool {
	return (bool) preg_match( '/\bID\s*=\s*\'?\d+\'?/i', $sql )
		&& ! preg_match( '/\bID\s+IN\s*\(/i', $sql );
}

/**
 * Navigation fallback looks up children of the current page with a fixed LIMIT.
 * That query is not the sitemap listing.
 */
function sitemap_is_child_lookup( string $sql ): bool {
	return (bool) preg_match( '/post_parent\s*=\s*\d+/i', $sql );
}

/**
 * @param array<int,array<string,mixed>> $queries
 */
function sitemap_assert_bounded( string $name, array $queries, int $max_queries ): void {
	if ( count( $queries ) > $max_queries ) {
		sitemap_fail(
			$name,
			'issued ' . count( $queries ) . " listing queries; expected at most {$max_queries} so the query count does not grow with categories"
		);
	}

	foreach ( $queries as $index => $query ) {
		$posts_per_page = (int) $query['posts_per_page'];
		$limit          = $query['limit'];
		$rows           = $query['row_count'];
		$bytes          = (int) $query['content_bytes'];
		$problems       = array();

		if ( ! empty( $query['nopaging'] ) || $posts_per_page < 1 || $posts_per_page > SITEMAP_MAX_POSTS ) {
			$problems[] = 'posts_per_page=' . $posts_per_page . ' nopaging=' . ( ! empty( $query['nopaging'] ) ? '1' : '0' );
		}
		if ( null === $limit || $limit < 1 || $limit > SITEMAP_MAX_POSTS ) {
			$problems[] = 'LIMIT=' . ( null === $limit ? 'none' : (string) $limit );
		}
		if ( null !== $rows && $rows > SITEMAP_MAX_POSTS ) {
			$problems[] = 'rows=' . $rows;
		}
		if ( $bytes > SITEMAP_MAX_POSTS * SITEMAP_CONTENT ) {
			$problems[] = 'post_content_bytes=' . $bytes;
		}
		if ( $problems ) {
			sitemap_fail(
				$name,
				'query ' . $index . ' is unbounded (' . implode( ', ', $problems ) . ')'
			);
		}
	}

	if ( array() === $GLOBALS['failures'] || ! sitemap_name_failed( $name ) ) {
		sitemap_pass(
			$name,
			count( $queries ) . ' listing quer' . ( 1 === count( $queries ) ? 'y' : 'ies' ) . ', each limited to at most ' . SITEMAP_MAX_POSTS . ' rows'
		);
	}
}

function sitemap_name_failed( string $name ): bool {
	global $failures;
	foreach ( $failures as $failure ) {
		if ( str_starts_with( $failure, $name . ':' ) ) {
			return true;
		}
	}
	return false;
}

$theme_root = dirname( __DIR__ );
chdir( $theme_root );

sitemap_ensure_database();
$wp_root = sitemap_ensure_wordpress();
sitemap_link_theme( $wp_root );
sitemap_ensure_config( $wp_root );

define( 'WP_USE_THEMES', true );

mysqli_report( MYSQLI_REPORT_OFF );
$preflight = new mysqli( 'localhost', 'wp_sitemap', sitemap_db_password(), 'wp_sitemap_test', 3306, '/run/mysqld/mysqld.sock' );
if ( $preflight->connect_error ) {
	fwrite( STDERR, "Database preflight failed: " . $preflight->connect_error . "\n" );
	exit( 2 );
}
$installed = false;
$table     = $preflight->query( "SHOW TABLES LIKE 'wp_options'" );
if ( $table instanceof mysqli_result && $table->num_rows > 0 ) {
	$installed = true;
	$table->free();
}
$preflight->close();

if ( ! $installed ) {
	define( 'WP_INSTALLING', true );
}

require $wp_root . '/wp-load.php';

global $wp_version;
if ( SITEMAP_WP_VERSION !== $wp_version ) {
	fwrite( STDERR, "Expected WordPress " . SITEMAP_WP_VERSION . " but loaded {$wp_version}.\n" );
	exit( 2 );
}

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

if ( ! is_blog_installed() ) {
	wp_install(
		'Sitemap Query Test',
		'admin',
		'admin@example.com',
		true,
		'',
		bin2hex( random_bytes( 16 ) )
	);
	switch_theme( 'wordpress-theme-template' );
	/*
	 * Theme functions.php is included from wp-settings.php only when the
	 * theme is already active. Re-exec so this request boots that way.
	 */
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ), $reexec );
	exit( (int) $reexec );
}

if ( 'wordpress-theme-template' !== get_stylesheet() ) {
	switch_theme( 'wordpress-theme-template' );
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ), $reexec );
	exit( (int) $reexec );
}

register_post_type(
	SITEMAP_CPT,
	array(
		'labels' => array(
			'name' => 'Catalog Items',
		),
		'public' => true,
		'show_ui' => true,
	)
);

$editor_password = bin2hex( random_bytes( 16 ) );
$editor          = get_user_by( 'login', 'sitemap_editor' );
if ( ! $editor ) {
	$editor_id = wp_insert_user(
		array(
			'user_login' => 'sitemap_editor',
			'user_pass'  => $editor_password,
			'user_email' => 'sitemap-editor@example.com',
			'role'       => 'editor',
		)
	);
	if ( is_wp_error( $editor_id ) ) {
		fwrite( STDERR, 'Could not create editor: ' . $editor_id->get_error_message() . "\n" );
		exit( 2 );
	}
} else {
	$editor_id = (int) $editor->ID;
}
unset( $editor_password );

wp_set_current_user( $editor_id );
remove_action( 'save_post', 'wp_tpl_auto_featured_image' );
remove_action( 'draft_to_publish', 'wp_tpl_auto_featured_image' );
remove_action( 'new_to_publish', 'wp_tpl_auto_featured_image' );
remove_action( 'pending_to_publish', 'wp_tpl_auto_featured_image' );
remove_action( 'future_to_publish', 'wp_tpl_auto_featured_image' );

$category_ids = array();
for ( $i = 1; $i <= SITEMAP_CATEGORIES; $i++ ) {
	$name = 'Sitemap Catalog ' . $i;
	$term = get_term_by( 'name', $name, 'category' );
	if ( $term ) {
		$category_ids[] = (int) $term->term_id;
		continue;
	}
	$created = wp_insert_term( $name, 'category' );
	if ( is_wp_error( $created ) ) {
		fwrite( STDERR, 'Could not create category: ' . $created->get_error_message() . "\n" );
		exit( 2 );
	}
	$category_ids[] = (int) $created['term_id'];
}

$content = str_repeat( 'C', SITEMAP_CONTENT );

if ( ! get_page_by_path( 'catalog-post-1', OBJECT, 'post' ) ) {
	for ( $i = 1; $i <= SITEMAP_CATALOGS; $i++ ) {
		$post_id = wp_insert_post(
			array(
				'post_title'    => 'Catalog post ' . $i,
				'post_name'     => 'catalog-post-' . $i,
				'post_content'  => $content,
				'post_status'   => 'publish',
				'post_type'     => 'post',
				'post_category' => $category_ids,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			fwrite( STDERR, 'Could not create post: ' . $post_id->get_error_message() . "\n" );
			exit( 2 );
		}
	}
}

if ( ! get_page_by_path( 'catalog-item-1', OBJECT, SITEMAP_CPT ) ) {
	for ( $i = 1; $i <= SITEMAP_CATALOGS; $i++ ) {
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Catalog item ' . $i,
				'post_name'    => 'catalog-item-' . $i,
				'post_content' => $content,
				'post_status'  => 'publish',
				'post_type'    => SITEMAP_CPT,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			fwrite( STDERR, 'Could not create catalog item: ' . $post_id->get_error_message() . "\n" );
			exit( 2 );
		}
	}
}

if ( ! get_page_by_path( 'catalog-page-1', OBJECT, 'page' ) ) {
	for ( $i = 1; $i <= SITEMAP_CATALOGS; $i++ ) {
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Catalog page ' . $i,
				'post_name'    => 'catalog-page-' . $i,
				'post_content' => $content,
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			fwrite( STDERR, 'Could not create page: ' . $post_id->get_error_message() . "\n" );
			exit( 2 );
		}
	}
}

$page = get_page_by_path( 'html-sitemap', OBJECT, 'page' );
if ( ! $page ) {
	$page_id = wp_insert_post(
		array(
			'post_title'    => 'HTML Sitemap',
			'post_name'     => 'html-sitemap',
			'post_status'   => 'publish',
			'post_type'     => 'page',
			'post_content'  => '',
			'post_author'   => $editor_id,
			'page_template' => 'templates/tpl-sitemap.php',
		),
		true
	);
	if ( is_wp_error( $page_id ) ) {
		fwrite( STDERR, 'Editor could not publish the sitemap page: ' . $page_id->get_error_message() . "\n" );
		exit( 2 );
	}
} else {
	$page_id = (int) $page->ID;
	update_post_meta( $page_id, '_wp_page_template', 'templates/tpl-sitemap.php' );
}

$assigned = get_page_template_slug( $page_id );
if ( 'templates/tpl-sitemap.php' !== $assigned ) {
	fwrite( STDERR, "Sitemap template was not stored on the page (got " . var_export( $assigned, true ) . ").\n" );
	exit( 2 );
}

wp_set_current_user( 0 );

$records          = array();
$included_template = '';

add_filter(
	'template_include',
	static function ( $template ) use ( &$records, &$included_template ) {
		$included_template = (string) $template;
		add_filter(
			'posts_request',
			static function ( $sql, $query ) use ( &$records ) {
				$id = spl_object_id( $query );
				$records[ $id ] = array(
					'sql'             => (string) $sql,
					'posts_per_page'  => (int) $query->get( 'posts_per_page' ),
					'nopaging'        => (bool) $query->get( 'nopaging' ),
					'fields'          => (string) $query->get( 'fields' ),
					'post_type_sql'   => sitemap_sql_post_type( (string) $sql ),
					'limit'           => sitemap_sql_limit( (string) $sql ),
					'single_id'       => sitemap_sql_single_id( (string) $sql ),
					'row_count'       => null,
					'content_bytes'   => 0,
				);
				return $sql;
			},
			10,
			2
		);
		add_filter(
			'posts_results',
			static function ( $posts, $query ) use ( &$records ) {
				$id    = spl_object_id( $query );
				$bytes = 0;
				if ( is_array( $posts ) ) {
					foreach ( $posts as $post ) {
						if ( is_object( $post ) && isset( $post->post_content ) ) {
							$bytes += strlen( (string) $post->post_content );
						}
					}
				}
				if ( isset( $records[ $id ] ) ) {
					$records[ $id ]['row_count']     = is_array( $posts ) ? count( $posts ) : 0;
					$records[ $id ]['content_bytes'] = $bytes;
				}
				return $posts;
			},
			10,
			2
		);
		return $template;
	},
	1
);

$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['SERVER_NAME']    = 'localhost';
$_SERVER['SERVER_PORT']    = '80';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/?page_id=' . $page_id;
$_SERVER['QUERY_STRING']   = 'page_id=' . $page_id;
$_SERVER['PHP_SELF']       = '/index.php';
$_GET['page_id']           = (string) $page_id;
$_POST                     = array();

ob_start();
wp();
require ABSPATH . WPINC . '/template-loader.php';
$html = (string) ob_get_clean();

$test = 'test_anonymous_sitemap_request_loads_template';
if ( 0 !== get_current_user_id() ) {
	sitemap_fail( $test, 'request ran as user ' . get_current_user_id() . ' instead of an anonymous visitor' );
} elseif ( ! str_contains( $included_template, 'templates/tpl-sitemap.php' ) ) {
	sitemap_fail( $test, 'template loader included ' . var_export( $included_template, true ) );
} elseif ( ! str_contains( $html, 'id="posts"' ) ) {
	sitemap_fail( $test, 'sitemap markup was not rendered' );
} else {
	sitemap_pass( $test, 'anonymous GET of the published sitemap page included templates/tpl-sitemap.php' );
}

$post_queries = array_values(
	array_filter(
		sitemap_listings_for( $records, 'post' ),
		static function ( $query ) {
			return ! sitemap_is_child_lookup( $query['sql'] );
		}
	)
);
$test = 'test_post_listing_queries_are_bounded_and_not_per_category';
if ( array() === $post_queries ) {
	sitemap_fail( $test, 'the sitemap did not query posts, so the category loop was not exercised' );
} else {
	sitemap_assert_bounded( $test, $post_queries, 1 );
}

$cpt_queries = array_values(
	array_filter(
		sitemap_listings_for( $records, SITEMAP_CPT ),
		static function ( $query ) {
			return ! sitemap_is_child_lookup( $query['sql'] );
		}
	)
);
$test = 'test_public_post_type_listings_are_bounded';
if ( array() === $cpt_queries ) {
	sitemap_fail( $test, 'the sitemap did not query the public ' . SITEMAP_CPT . ' post type' );
} else {
	sitemap_assert_bounded( $test, $cpt_queries, 1 );
}

$page_queries = array_values(
	array_filter(
		sitemap_listings_for( $records, 'page' ),
		static function ( $query ) {
			return ! sitemap_is_child_lookup( $query['sql'] );
		}
	)
);
$test = 'test_page_listing_query_is_bounded';
if ( array() === $page_queries ) {
	sitemap_fail( $test, 'wp_list_pages did not query pages' );
} else {
	sitemap_assert_bounded( $test, $page_queries, 1 );
}

$test = 'test_listing_queries_do_not_materialize_full_catalog_content';
$content_queries = array_merge( $post_queries, $cpt_queries, $page_queries );
$total_bytes     = 0;
$total_rows      = 0;
foreach ( $content_queries as $query ) {
	$total_bytes += (int) $query['content_bytes'];
	if ( null !== $query['row_count'] ) {
		$total_rows += (int) $query['row_count'];
	}
}
$byte_cap = 3 * SITEMAP_MAX_POSTS * SITEMAP_CONTENT;
$row_cap  = 3 * SITEMAP_MAX_POSTS;
if ( $total_bytes > $byte_cap || $total_rows > $row_cap ) {
	sitemap_fail(
		$test,
		"materialized {$total_rows} rows and {$total_bytes} bytes of post_content (caps are {$row_cap} rows and {$byte_cap} bytes) from a catalog of "
		. SITEMAP_CATALOGS . ' posts, ' . SITEMAP_CATALOGS . ' ' . SITEMAP_CPT . ' items, and ' . SITEMAP_CATALOGS . ' pages across ' . SITEMAP_CATEGORIES . ' categories'
	);
} elseif ( sitemap_name_failed( 'test_post_listing_queries_are_bounded_and_not_per_category' )
	|| sitemap_name_failed( 'test_public_post_type_listings_are_bounded' )
	|| sitemap_name_failed( 'test_page_listing_query_is_bounded' ) ) {
	sitemap_fail( $test, 'listing queries were not bounded' );
} else {
	sitemap_pass( $test, "materialized {$total_rows} rows and {$total_bytes} bytes of post_content" );
}

$test = 'test_main_query_remains_the_requested_page';
$queried_id = (int) get_queried_object_id();
if ( $queried_id !== (int) $page_id ) {
	sitemap_fail(
		$test,
		"after rendering, the main query object is {$queried_id}, not the requested sitemap page {$page_id}"
	);
} else {
	sitemap_pass( $test, "main query still points at sitemap page {$page_id}" );
}

fwrite( STDOUT, "\nRecorded listing queries:\n" );
foreach ( array_merge( $post_queries, $cpt_queries, $page_queries ) as $query ) {
	fwrite(
		STDOUT,
		sprintf(
			"  type=%s posts_per_page=%d nopaging=%d limit=%s rows=%s content_bytes=%d fields=%s\n  SQL %s\n",
			$query['post_type_sql'],
			$query['posts_per_page'],
			! empty( $query['nopaging'] ) ? 1 : 0,
			null === $query['limit'] ? 'none' : (string) $query['limit'],
			null === $query['row_count'] ? 'n/a' : (string) $query['row_count'],
			$query['content_bytes'],
			$query['fields'],
			substr( preg_replace( '/\s+/', ' ', $query['sql'] ), 0, 180 )
		)
	);
}

if ( $failures ) {
	fwrite( STDERR, "\n" . count( $failures ) . " assertion(s) failed.\n" );
	exit( 1 );
}

fwrite( STDOUT, "\nAll sitemap bounds held.\n" );
exit( 0 );
