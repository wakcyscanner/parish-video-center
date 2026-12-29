<?php
/**
 * Plugin Name: Parish Video Center
 * Description: Syncs a Vimeo showcase into WordPress video posts with a gallery archive, single video pages, and VideoObject structured data. Post labels and URL slug are configurable (Homilies, Sermons, Messages, …).
 * Version: 1.14.0-beta.3
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: St. Paul the Apostle Catholic Church
 * License: GPL-2.0-or-later
 * Text Domain: parish-video-center
 * Update URI: https://github.com/wakcyscanner/parish-video-center
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SVC_VERSION', '1.14.0-beta.3' );
define( 'SVC_PLUGIN_FILE', __FILE__ );
define( 'SVC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SVC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SVC_PLUGIN_DIR . 'includes/class-post-type.php';
require_once SVC_PLUGIN_DIR . 'includes/class-topics.php';
require_once SVC_PLUGIN_DIR . 'includes/class-video.php';
require_once SVC_PLUGIN_DIR . 'includes/class-vimeo-api.php';
require_once SVC_PLUGIN_DIR . 'includes/class-bunny-api.php';
require_once SVC_PLUGIN_DIR . 'includes/class-sync.php';
require_once SVC_PLUGIN_DIR . 'includes/class-settings.php';
require_once SVC_PLUGIN_DIR . 'includes/class-bunny-library.php';
require_once SVC_PLUGIN_DIR . 'includes/class-migrator.php';
require_once SVC_PLUGIN_DIR . 'includes/class-structured-data.php';
require_once SVC_PLUGIN_DIR . 'includes/class-redirects.php';
require_once SVC_PLUGIN_DIR . 'includes/class-cache.php';
require_once SVC_PLUGIN_DIR . 'includes/class-updates.php';
require_once SVC_PLUGIN_DIR . 'includes/class-social-meta.php';
require_once SVC_PLUGIN_DIR . 'includes/class-sitemap.php';
require_once SVC_PLUGIN_DIR . 'includes/class-embeds.php';
require_once SVC_PLUGIN_DIR . 'includes/class-video-embed.php';
require_once SVC_PLUGIN_DIR . 'includes/class-live.php';
require_once SVC_PLUGIN_DIR . 'includes/class-email-share.php';
require_once SVC_PLUGIN_DIR . 'includes/class-rest.php';

SVC_Post_Type::init();
SVC_Topics::init();
SVC_Sync::init();
SVC_Settings::init();
SVC_Bunny_Library::init();
SVC_Migrator::init();
SVC_Structured_Data::init();
SVC_Redirects::init();
SVC_Cache::init();
SVC_Updates::init();
SVC_Social_Meta::init();
SVC_Sitemap::init();
SVC_Embeds::init();
SVC_Video_Embed::init();
SVC_Live::init();
SVC_Email_Share::init();
SVC_Rest::init();

/**
 * Get plugin settings merged with defaults.
 *
 * Label/slug defaults are deliberately untranslated plain strings: this runs
 * before init on activation, where loading translations is too early.
 */
function svc_get_settings() {
	$defaults = array(
		'vimeo_token'    => '',
		'showcase_id'    => '',
		'bunny_library_id' => '',
		'bunny_api_key'    => '',
		'bunny_cdn_host'   => '',
		'live_host'        => '',
		'singular'       => 'Video',
		'plural'         => 'Videos',
		'slug'           => 'videos',
		'publisher'      => get_bloginfo( 'name' ),
		'per_page'       => 12,
		'related_count'  => 4,
		'sync_frequency' => 'hourly',
		'update_channel' => 'stable',
	);

	$settings = get_option( 'svc_settings', array() );

	return wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
}

/**
 * Vimeo API token. A VIMEO_TOKEN constant in wp-config.php overrides the stored option.
 */
function svc_get_token() {
	if ( defined( 'VIMEO_TOKEN' ) && VIMEO_TOKEN ) {
		return VIMEO_TOKEN;
	}

	$settings = svc_get_settings();

	return $settings['vimeo_token'];
}

/**
 * Bunny Stream connection details. Constants in wp-config.php override the
 * stored options: BUNNY_STREAM_LIBRARY_ID, BUNNY_STREAM_API_KEY,
 * BUNNY_STREAM_CDN_HOST.
 *
 * @return array{library_id: string, api_key: string, cdn_host: string}
 */
function svc_bunny_config() {
	$settings = svc_get_settings();

	return array(
		'library_id' => preg_replace( '/\D/', '', defined( 'BUNNY_STREAM_LIBRARY_ID' ) && BUNNY_STREAM_LIBRARY_ID ? (string) BUNNY_STREAM_LIBRARY_ID : (string) $settings['bunny_library_id'] ),
		'api_key'    => defined( 'BUNNY_STREAM_API_KEY' ) && BUNNY_STREAM_API_KEY ? (string) BUNNY_STREAM_API_KEY : (string) $settings['bunny_api_key'],
		'cdn_host'   => svc_sanitize_hostname( defined( 'BUNNY_STREAM_CDN_HOST' ) && BUNNY_STREAM_CDN_HOST ? BUNNY_STREAM_CDN_HOST : $settings['bunny_cdn_host'] ),
	);
}

/**
 * Whether Bunny Stream has the credentials it needs to be used at all.
 */
function svc_bunny_configured() {
	$config = svc_bunny_config();

	return '' !== $config['library_id'] && '' !== $config['api_key'];
}

/**
 * Reduce input like "https://vz-abc.b-cdn.net/" to a bare hostname ('' if invalid).
 */
function svc_sanitize_hostname( $value ) {
	$value = strtolower( trim( (string) $value ) );
	$value = preg_replace( '#^[a-z]+://#', '', $value );
	$value = preg_replace( '#[/?\#].*$#', '', $value );

	return preg_match( '/^[a-z0-9.-]+$/', $value ) ? $value : '';
}

/**
 * Format a duration in seconds as ISO 8601 (PT1H5M30S) for VideoObject schema.
 */
function svc_format_duration( $seconds ) {
	$seconds = (int) $seconds;
	if ( $seconds <= 0 ) {
		return '';
	}

	$hours   = floor( $seconds / 3600 );
	$minutes = floor( ( $seconds % 3600 ) / 60 );
	$secs    = $seconds % 60;

	$duration = 'PT';
	if ( $hours > 0 ) {
		$duration .= $hours . 'H';
	}
	if ( $minutes > 0 ) {
		$duration .= $minutes . 'M';
	}
	if ( $secs > 0 ) {
		$duration .= $secs . 'S';
	}

	return $duration;
}

/**
 * Render the video player.
 *
 * 'facade' (default): poster image + play button; assets/player.js swaps in
 * the provider's iframe on click. Fast, no third-party requests — used on list
 * pages and embeds.
 *
 * 'embed': the real player iframe, rendered immediately. Used on single video
 * pages so search engines see an actual player and classify them as watch
 * pages — a facade renders as div+img+button, i.e. no video at all to a
 * crawler that doesn't click.
 */
function svc_render_player( $post_id, $mode = 'facade' ) {
	$embed_url = SVC_Video::embed_url( $post_id );
	if ( ! $embed_url ) {
		return;
	}

	$provider   = SVC_Video::provider( $post_id );
	$title      = get_the_title( $post_id );
	$dimensions = SVC_Video::dimensions( $post_id );

	if ( 'embed' === $mode ) {
		// width/height give the crawler's renderer the video's intrinsic size
		// before CSS applies (instead of the 300×150 iframe default), and
		// loading=eager + skip-lazy + data-no-lazy keep optimization plugins
		// (WP Rocket/AccelerateWP, Jetpack, …) from rewriting src to a
		// data-lazy-src placeholder — which would leave crawlers no player
		// and fail Google's watch-page determination.
		?>
		<div<?php echo SVC_Video::box_attributes( $dimensions, 'svc-player svc-playing' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in box_attributes(). ?>>
			<?php // data-autoplay-src: what player.js swaps in for visitors arriving from a "play on arrival" link (?play=1). ?>
			<iframe src="<?php echo esc_url( $embed_url ); ?>"
				data-autoplay-src="<?php echo esc_url( SVC_Video::embed_url( $post_id, true, true ) ); ?>"
				title="<?php echo esc_attr( $title ); ?>"
				width="<?php echo (int) $dimensions[0]; ?>" height="<?php echo (int) $dimensions[1]; ?>" loading="eager" class="skip-lazy" data-no-lazy="1"
				allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen></iframe>
		</div>
		<?php
		return;
	}

	$poster = get_the_post_thumbnail_url( $post_id, 'large' );
	?>
	<div<?php echo SVC_Video::box_attributes( $dimensions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in box_attributes(). ?> data-provider="<?php echo esc_attr( $provider ); ?>" data-embed-src="<?php echo esc_url( SVC_Video::embed_url( $post_id, true ) ); ?>" data-title="<?php echo esc_attr( $title ); ?>">
		<?php if ( $poster ) : ?>
			<img class="svc-poster" src="<?php echo esc_url( $poster ); ?>" alt="<?php echo esc_attr( $title ); ?>">
		<?php endif; ?>
		<button type="button" class="svc-play" aria-label="<?php echo esc_attr( sprintf( __( 'Play %s', 'parish-video-center' ), $title ) ); ?>">
			<svg width="68" height="68" viewBox="0 0 68 68" fill="none" aria-hidden="true" focusable="false">
				<circle cx="34" cy="34" r="34" fill="rgba(0,0,0,0.7)"/>
				<path d="M45 34L28 44V24L45 34Z" fill="white"/>
			</svg>
		</button>
	</div>
	<?php
}

/**
 * Format plain-text description content: provider descriptions are plain text,
 * so escape, linkify URLs, and convert line breaks to paragraphs.
 */
function svc_format_description_text( $text ) {
	if ( '' === trim( (string) $text ) ) {
		return '';
	}

	return wp_kses_post( wpautop( make_clickable( esc_html( $text ) ) ) );
}

/**
 * Render a video's full description.
 */
function svc_render_description( $post ) {
	return svc_format_description_text( is_object( $post ) ? $post->post_content : '' );
}

/**
 * Split a description into its first non-empty line and the remainder.
 * Single video pages render only the first line server-side (the rest is
 * fetched on "Read more"), so descriptions should open with a line that
 * works as an excerpt.
 *
 * @return array{0: string, 1: string} First line, remainder ('' when none).
 */
function svc_description_split( $post ) {
	$text = is_object( $post ) ? trim( (string) $post->post_content ) : '';
	if ( '' === $text ) {
		return array( '', '' );
	}

	$lines = preg_split( '/\r?\n/', $text );
	$first = '';
	$index = 0;

	foreach ( $lines as $i => $line ) {
		if ( '' !== trim( $line ) ) {
			$first = trim( $line );
			$index = $i;
			break;
		}
	}

	$rest = trim( implode( "\n", array_slice( $lines, $index + 1 ) ) );

	return array( $first, $rest );
}

/**
 * Human-readable duration for display, e.g. "32 min" or "1 hr 5 min".
 */
function svc_human_duration( $seconds ) {
	$seconds = (int) $seconds;
	if ( $seconds <= 0 ) {
		return '';
	}

	$hours   = (int) floor( $seconds / 3600 );
	$minutes = (int) round( ( $seconds % 3600 ) / 60 );
	if ( 60 === $minutes ) {
		$hours++;
		$minutes = 0;
	}

	if ( $hours > 0 ) {
		if ( $minutes > 0 ) {
			/* translators: 1: hours, 2: minutes */
			return sprintf( __( '%1$d hr %2$d min', 'parish-video-center' ), $hours, $minutes );
		}
		/* translators: %d: number of hours */
		return sprintf( __( '%d hr', 'parish-video-center' ), $hours );
	}

	/* translators: %d: number of minutes */
	return sprintf( __( '%d min', 'parish-video-center' ), max( 1, $minutes ) );
}

/**
 * Render one thumbnail tile: poster, duration chip, title overlay.
 * Shared by the archive grid and the recirculation module.
 */
function svc_render_tile( $tile_post ) {
	$duration = svc_human_duration( SVC_Video::duration( $tile_post->ID ) );

	// A tall poster is shown whole, on a dark tile, rather than cropped to
	// its middle strip.
	$image = wp_get_attachment_metadata( get_post_thumbnail_id( $tile_post ) );
	$tall  = is_array( $image ) && ! empty( $image['width'] ) && ! empty( $image['height'] ) && $image['height'] > $image['width'];
	?>
	<a href="<?php echo esc_url( get_permalink( $tile_post ) ); ?>" class="svc-thumbnail<?php echo $tall ? ' svc-thumbnail--tall' : ''; ?>">
		<?php if ( has_post_thumbnail( $tile_post ) ) : ?>
			<?php echo get_the_post_thumbnail( $tile_post, 'medium_large', array( 'class' => 'svc-thumb-img', 'loading' => 'lazy' ) ); ?>
		<?php endif; ?>
		<?php if ( $duration ) : ?>
			<span class="svc-thumb-duration"><?php echo esc_html( $duration ); ?></span>
		<?php endif; ?>
		<div class="svc-thumb-title"><?php echo esc_html( get_the_title( $tile_post ) ); ?></div>
	</a>
	<?php
}

/**
 * Render the topic tab bar shown above the browse grid: the current topic
 * plus every other topic as links to their landing pages. Rendered only when
 * there is somewhere else to go.
 *
 * @param int $current_id Term ID of the topic being viewed; 0 on /video/.
 */
function svc_render_topic_tabs( $current_id = 0 ) {
	$topics = array_filter(
		SVC_Topics::all_topics(),
		function ( $topic ) use ( $current_id ) {
			return $topic->count > 0 || (int) $topic->term_id === (int) $current_id;
		}
	);

	if ( count( $topics ) < 2 ) {
		return;
	}

	?>
	<nav class="svc-tabs" aria-label="<?php esc_attr_e( 'Video topics', 'parish-video-center' ); ?>">
		<?php foreach ( $topics as $tab_topic ) : ?>
			<?php $svc_tab_current = (int) $tab_topic->term_id === (int) $current_id; ?>
			<a class="svc-tab<?php echo $svc_tab_current ? ' svc-tab-current' : ''; ?>"
				href="<?php echo esc_url( get_term_link( $tab_topic ) ); ?>"
				<?php echo $svc_tab_current ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $tab_topic->name ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php
}

/**
 * Render the recirculation module: a grid of other recent videos with
 * thumbnail tiles, shown at the bottom of single video pages. The count
 * comes from the "Related Videos" setting unless passed explicitly, and is
 * filterable via 'svc_related_count'; 0 disables the module.
 */
function svc_render_related( $post_id, $count = null ) {
	$settings = svc_get_settings();

	if ( null === $count ) {
		$count = (int) $settings['related_count'];
	}

	$count = (int) apply_filters( 'svc_related_count', $count, $post_id );
	if ( $count < 1 ) {
		return;
	}

	// Scope to the video's first topic so the rail stays on-subject; the
	// heading and "view all" link follow it.
	$topic       = null;
	$post_topics = get_the_terms( $post_id, SVC_Topics::TAXONOMY );
	if ( $post_topics && ! is_wp_error( $post_topics ) ) {
		$topic = $post_topics[0];
	}

	$query_args = array(
		'post_type'      => SVC_Post_Type::POST_TYPE,
		'post_status'    => 'publish',
		'posts_per_page' => $count,
		'post__not_in'   => array( (int) $post_id ),
		'no_found_rows'  => true,
	);
	if ( $topic ) {
		$query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			array(
				'taxonomy' => SVC_Topics::TAXONOMY,
				'terms'    => (int) $topic->term_id,
			),
		);
	}

	$related = get_posts( $query_args );

	if ( ! $related ) {
		return;
	}

	$plural = '' !== trim( $settings['plural'] ) ? $settings['plural'] : 'Videos';
	$label  = $topic ? $topic->name : $plural;
	/* translators: %s: topic name or plural video label */
	$heading = sprintf( __( 'More %s', 'parish-video-center' ), $label );
	$all_url = $topic ? get_term_link( $topic ) : get_post_type_archive_link( SVC_Post_Type::POST_TYPE );
	?>
	<aside class="svc-related" aria-label="<?php echo esc_attr( $heading ); ?>">
		<h2 class="svc-related-title"><?php echo esc_html( $heading ); ?></h2>
		<div class="svc-gallery">
			<?php foreach ( $related as $related_post ) : ?>
				<?php svc_render_tile( $related_post ); ?>
			<?php endforeach; ?>
		</div>
		<p class="svc-related-all">
			<a href="<?php echo esc_url( $all_url ); ?>"><?php
				/* translators: %s: topic name or plural video label */
				echo esc_html( sprintf( __( 'View all %s', 'parish-video-center' ), $label ) );
			?> &rarr;</a>
		</p>
	</aside>
	<?php
}

/**
 * Open the page chrome. Classic themes get get_header(); block themes have no
 * header.php, so render the document shell and the header template part directly.
 */
function svc_get_header() {
	if ( ! wp_is_block_theme() ) {
		get_header();
		return;
	}
	?><!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
	</head>
	<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
	<div class="wp-site-blocks">
	<?php block_template_part( 'header' ); ?>
	<?php
}

/**
 * Close the page chrome opened by svc_get_header().
 */
function svc_get_footer() {
	if ( ! wp_is_block_theme() ) {
		get_footer();
		return;
	}
	block_template_part( 'footer' );
	?>
	</div>
	<?php wp_footer(); ?>
	</body>
	</html>
	<?php
}

/**
 * Whether the theme's page-title banner should be suppressed on this view.
 * Default: suppressed on single video pages — there the banner renders the
 * video's own poster as a hero above the player, which makes search engines
 * classify the video as supplementary content rather than the page's main
 * content (Google "watch page" determination).
 */
function svc_suppress_theme_banner() {
	return (bool) apply_filters( 'svc_suppress_theme_banner', is_singular( SVC_Post_Type::POST_TYPE ) );
}

/**
 * Render the theme's page-header partial when it provides one. Diocesan themes
 * (Celine et al.) put the page-title banner there — and it also closes the
 * .site-content div that their header.php opens, so on those themes skipping it
 * breaks the document structure. Returns true when the banner is visible so
 * templates can skip their own <h1> (the banner already shows the title).
 *
 * When suppressed (see svc_suppress_theme_banner()), the partial still renders
 * — its structural side effects must happen — but with a blanked title and
 * hidden via the svc-no-banner body class, and this returns false so the
 * template renders its own <h1>.
 */
function svc_theme_page_header() {
	if ( ! locate_template( 'template-parts/headers/page-header.php' ) ) {
		return false;
	}

	if ( svc_suppress_theme_banner() ) {
		add_filter( 'the_title', '__return_empty_string', 100 );
		add_filter( 'single_post_title', '__return_empty_string', 100 );
		get_template_part( 'template-parts/headers/page-header' );
		remove_filter( 'the_title', '__return_empty_string', 100 );
		remove_filter( 'single_post_title', '__return_empty_string', 100 );
		return false;
	}

	get_template_part( 'template-parts/headers/page-header' );
	return true;
}

// Body class that hides the (structurally required) banner markup via CSS.
add_filter( 'body_class', function ( $classes ) {
	if ( is_singular( SVC_Post_Type::POST_TYPE ) && svc_suppress_theme_banner() ) {
		$classes[] = 'svc-no-banner';
	}
	return $classes;
} );

register_activation_hook( __FILE__, function () {
	SVC_Post_Type::register();
	flush_rewrite_rules();
	// The embed, sitemap and topic addresses are added on init, which has
	// already run: flush again on the next request, once they're all there.
	update_option( 'svc_flush_rewrite', 1 );
	SVC_Sync::schedule();
} );

register_deactivation_hook( __FILE__, function () {
	SVC_Sync::unschedule();
	flush_rewrite_rules();
} );

// Settings shortcut on the Plugins screen.
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( SVC_Settings::url() ) . '">' . esc_html__( 'Settings', 'parish-video-center' ) . '</a>'
	);
	return $links;
} );

// Serve plugin templates for the video post type unless the theme provides its own.
add_filter( 'template_include', function ( $template ) {
	if ( is_singular( SVC_Post_Type::POST_TYPE ) ) {
		$theme_template = locate_template( 'single-' . SVC_Post_Type::POST_TYPE . '.php' );
		return $theme_template ? $theme_template : SVC_PLUGIN_DIR . 'templates/single-video.php';
	}

	if ( is_post_type_archive( SVC_Post_Type::POST_TYPE ) ) {
		$theme_template = locate_template( 'archive-' . SVC_Post_Type::POST_TYPE . '.php' );
		return $theme_template ? $theme_template : SVC_PLUGIN_DIR . 'templates/archive-video.php';
	}

	// Topic landing pages share the archive layout (scoped by the main query).
	if ( is_tax( SVC_Topics::TAXONOMY ) ) {
		$theme_template = locate_template( 'taxonomy-' . SVC_Topics::TAXONOMY . '.php' );
		return $theme_template ? $theme_template : SVC_PLUGIN_DIR . 'templates/archive-video.php';
	}

	return $template;
} );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( SVC_Post_Type::POST_TYPE )
		&& ! is_post_type_archive( SVC_Post_Type::POST_TYPE )
		&& ! is_tax( SVC_Topics::TAXONOMY ) ) {
		return;
	}

	wp_enqueue_style( 'svc-video-center', SVC_PLUGIN_URL . 'assets/video-center.css', array(), SVC_VERSION );
	wp_enqueue_script( 'svc-player', SVC_PLUGIN_URL . 'assets/player.js', array(), SVC_VERSION, true );
} );

// If WP Rocket / AccelerateWP iframe lazy-loading is ever enabled, keep the
// watch-page player out of it: rewriting src to data-lazy-src leaves crawlers
// with no player, failing Google's watch-page determination.
add_filter( 'rocket_lazyload_iframe_excluded_patterns', function ( $patterns ) {
	$patterns   = is_array( $patterns ) ? $patterns : array();
	$patterns[] = 'data-no-lazy';
	$patterns[] = 'player.vimeo.com';
	$patterns[] = 'player.mediadelivery.net';
	return $patterns;
} );

// Single pages embed the player immediately — warm the connections early.
add_action( 'wp_head', function () {
	if ( ! is_singular( SVC_Post_Type::POST_TYPE ) ) {
		return;
	}
	foreach ( SVC_Video::origins( SVC_Video::provider( get_queried_object_id() ) ) as $svc_origin ) {
		printf( '<link rel="preconnect" href="%s" crossorigin>' . "\n", esc_url( $svc_origin ) );
	}
}, 3 );

// Apply the configured per-page count to the archive and topic landing pages.
add_action( 'pre_get_posts', function ( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}

	if ( $query->is_post_type_archive( SVC_Post_Type::POST_TYPE ) || $query->is_tax( SVC_Topics::TAXONOMY ) ) {
		$settings = svc_get_settings();
		$query->set( 'posts_per_page', max( 1, (int) $settings['per_page'] ) );
	}

	if ( $query->is_tax( SVC_Topics::TAXONOMY ) ) {
		$query->set( 'post_type', SVC_Post_Type::POST_TYPE );
	}
} );
