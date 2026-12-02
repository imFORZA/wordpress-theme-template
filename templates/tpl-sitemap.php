<?php
/**
 * Siteamp Template
 *
 * @package client-template-theme
 */

/*
* Template Name: Sitemap
* Description: This template is used to create an HTML Sitemap.
*/

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) { exit; }

// Every listing below is capped so one request cannot load the whole catalog.
$sitemap_limit = 20;

// Without this, wp_list_authors() reads every registered user before skipping those with no posts.
$sitemap_authors_args = static function ( $query_args ) {
	$query_args['has_published_posts'] = true;
	return $query_args;
};

get_header(); ?>


<?php get_footer(); ?>


<h2 id="authors"><?php esc_html_e( 'Authors', '%%TEXTDOMAIN%%' ); ?></h2>
<ul>
<?php
add_filter( 'wp_list_authors_args', $sitemap_authors_args );
wp_list_authors(
	array(
		'exclude_admin' => false,
		'number'        => $sitemap_limit,
	)
);
remove_filter( 'wp_list_authors_args', $sitemap_authors_args );
?>
</ul>

<h2 id="pages"><?php esc_html_e( 'Pages', '%%TEXTDOMAIN%%' ); ?></h2>
<ul>
<?php
// Add pages you'd like to exclude in the exclude here.
wp_list_pages(
	array(
		'exclude'  => '',
		'title_li' => '',
		'number'   => $sitemap_limit,
	)
);
?>
</ul>

<h2 id="posts"><?php esc_html_e( 'Posts', '%%TEXTDOMAIN%%' ); ?></h2>
<ul>
<?php
$sitemap_posts = new WP_Query(
	array(
		'post_type'              => 'post',
		'post_status'            => 'publish',
		'posts_per_page'         => $sitemap_limit,
		'ignore_sticky_posts'    => true,
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
	)
);

// Group under each post's first category so a post is only listed once.
$sitemap_groups = array();
foreach ( $sitemap_posts->posts as $sitemap_post ) {
	$category       = get_the_category( $sitemap_post->ID );
	$sitemap_cat_id = $category ? $category[0]->cat_ID : 0;
	if ( ! isset( $sitemap_groups[ $sitemap_cat_id ] ) ) {
		$sitemap_groups[ $sitemap_cat_id ] = array(
			'name'  => $category ? $category[0]->cat_name : __( 'Uncategorized', '%%TEXTDOMAIN%%' ),
			'posts' => array(),
		);
	}
	$sitemap_groups[ $sitemap_cat_id ]['posts'][] = $sitemap_post;
}

foreach ( $sitemap_groups as $sitemap_group ) {
	echo '<li><h3>' . esc_attr( $sitemap_group['name'] ) . '</h3>';
	echo '<ul>';
	foreach ( $sitemap_group['posts'] as $sitemap_post ) {
		echo '<li><a href="' . esc_url( get_permalink( $sitemap_post ) ) . '">' . get_the_title( $sitemap_post ) . '</a></li>';
	}
	echo '</ul>';
	echo '</li>';
}
?>
</ul>


<?php

foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
	if ( in_array( $post_type, array( 'post', 'page', 'attachment' ), true ) ) {
		continue; }

	$pt = get_post_type_object( $post_type );

	echo '<h2>' . esc_attr( $pt->labels->name ) . '</h2>';
	echo '<ul>';

	$sitemap_items = new WP_Query(
		array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => $sitemap_limit,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	foreach ( $sitemap_items->posts as $sitemap_item ) {
		echo '<li><a href="' . esc_url( get_permalink( $sitemap_item ) ) . '">' . get_the_title( $sitemap_item ) . '</a></li>';
	}

	echo '</ul>';
}

?>
