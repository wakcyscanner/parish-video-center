<?php
/**
 * Live player: the Mass that is on now, or the latest recording, via the
 * [parish_live] shortcode or the "Parish Live" block.
 *
 *   [parish_live title="Watch Mass" next="no"]
 *
 * The page itself holds nothing that changes, so it can be cached for as long
 * as anyone likes: the visitor's browser asks the parish's streaming system
 * what is on (assets/live.js), and is switched to live when Mass starts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVC_Live {

	const EMBED_QUERY_VAR = 'svc_live_embed';

	public static function init() {
		add_shortcode( 'parish_live', array( __CLASS__, 'shortcode' ) );
		// After SVC_Embeds has registered the shared stylesheet.
		add_action( 'init', array( __CLASS__, 'register_block' ), 11 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		// Priority 0: render and exit before redirect_canonical can 301 the URL.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_embed' ), 0 );
	}

	public static function query_vars( $vars ) {
		$vars[] = self::EMBED_QUERY_VAR;
		return $vars;
	}

	public static function register_block() {
		add_rewrite_rule( '^live-embed/?$', 'index.php?' . self::EMBED_QUERY_VAR . '=1', 'top' );

		wp_register_script( 'svc-live', SVC_PLUGIN_URL . 'assets/live.js', array(), SVC_VERSION, true );
		wp_register_script(
			'svc-live-editor',
			SVC_PLUGIN_URL . 'blocks/live/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			SVC_VERSION,
			true
		);

		register_block_type(
			SVC_PLUGIN_DIR . 'blocks/live',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'title' => '',
				'next'  => 'yes',
			),
			$atts,
			'parish_live'
		);

		return self::render( (string) $atts['title'], self::is_yes( $atts['next'] ) );
	}

	public static function render_block( $attributes ) {
		$html = self::render(
			isset( $attributes['title'] ) ? (string) $attributes['title'] : '',
			! isset( $attributes['showNext'] ) || $attributes['showNext']
		);

		return '' === $html ? '' : sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	private static function is_yes( $value ) {
		return ! in_array( strtolower( trim( (string) $value ) ), array( '0', 'no', 'false', 'off' ), true );
	}

	/**
	 * Standalone player at /live-embed/, with no theme chrome, for pages this
	 * plugin can't reach. The address never changes, so it can be put in an
	 * iframe once and left. Params: ?title=...&next=no
	 */
	public static function maybe_render_embed() {
		if ( ! get_query_var( self::EMBED_QUERY_VAR ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only endpoint.
		$title = isset( $_GET['title'] ) ? sanitize_text_field( wp_unslash( $_GET['title'] ) ) : '';
		$next  = ! isset( $_GET['next'] ) || self::is_yes( sanitize_key( wp_unslash( $_GET['next'] ) ) );
		// phpcs:enable

		$html = self::render( $title, $next );

		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		// The embed is a fragment of other pages; keep it out of search results.
		header( 'X-Robots-Tag: noindex' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( '' !== $title ? $title : __( 'Live', 'parish-video-center' ) ); ?></title>
	<base target="_top">
	<link rel="stylesheet" href="<?php echo esc_url( SVC_PLUGIN_URL . 'assets/video-center.css?ver=' . SVC_VERSION ); ?>">
	<style>body { margin: 0; background: transparent; font-family: system-ui, sans-serif; } .svc-live { margin: 0; }</style>
</head>
<body class="svc-embed">
<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in render(). ?>
<script src="<?php echo esc_url( SVC_PLUGIN_URL . 'assets/live.js?ver=' . SVC_VERSION ); ?>"></script>
<script>
(function () {
	function send() {
		window.parent.postMessage(
			{ type: 'svc-embed-height', height: document.documentElement.scrollHeight },
			'*'
		);
	}
	window.addEventListener('load', send);
	if (window.ResizeObserver) new ResizeObserver(send).observe(document.body);
	else window.addEventListener('resize', send);
})();
</script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Render the player, empty: the visitor's browser fills it in.
	 *
	 * @param string $title     Optional heading.
	 * @param bool   $show_next Whether to say what is next.
	 * @return string HTML, or '' when no streaming system is set (editors are told).
	 */
	private static function render( $title, $show_next ) {
		$settings  = svc_get_settings();
		$host      = svc_sanitize_hostname( $settings['live_host'] );
		$in_editor = is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		$title     = sanitize_text_field( $title );

		if ( '' === $host ) {
			return $in_editor && current_user_can( 'edit_posts' )
				? '<p class="svc-embed-missing">' . esc_html__( 'The live player has nowhere to look yet. Fill in "Live streaming" in the video settings.', 'parish-video-center' ) . '</p>'
				: '';
		}

		wp_enqueue_style( 'svc-video-center' );
		wp_enqueue_script( 'svc-live' );

		$text = array(
			'live'      => __( 'Live now', 'parish-video-center' ),
			'recording' => __( 'Latest recording', 'parish-video-center' ),
			/* translators: %s: the title of the Mass or event. */
			'play'      => __( 'Play %s', 'parish-video-center' ),
			'nowOn'     => __( 'A new stream is live now.', 'parish-video-center' ),
			'watchLive' => __( 'Watch live', 'parish-video-center' ),
			'nothing'   => __( 'Nothing is live right now.', 'parish-video-center' ),
			'ending'    => __( 'The recording will be posted here shortly.', 'parish-video-center' ),
			'trouble'   => __( 'The player can\'t tell what is on right now. It will keep trying.', 'parish-video-center' ),
			/* translators: %s: the title of the Mass or event. */
			'next'      => __( 'Next: %s', 'parish-video-center' ),
			'soon'      => __( 'Starting soon', 'parish-video-center' ),
			/* translators: %s: a length of time, like "1 hr 5 min". */
			'startsIn'  => __( 'Starts in %s', 'parish-video-center' ),
			'hours'     => __( 'hr', 'parish-video-center' ),
			'minutes'   => __( 'min', 'parish-video-center' ),
		);

		ob_start();
		?>
		<section class="svc-live" data-source="<?php echo esc_url( 'https://' . $host . '/api/v1/public/now' ); ?>" data-next="<?php echo $show_next ? '1' : '0'; ?>" data-text="<?php echo esc_attr( wp_json_encode( $text ) ); ?>" aria-label="<?php echo esc_attr( '' !== $title ? $title : __( 'Live player', 'parish-video-center' ) ); ?>">
			<?php if ( '' !== $title ) : ?>
				<h2 class="svc-section-title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>
			<div class="svc-live-stage">
				<p class="svc-live-card"><?php echo $in_editor ? esc_html__( 'The live player shows here on the page: the stream when one is on, the latest recording otherwise.', 'parish-video-center' ) : esc_html__( 'Loading…', 'parish-video-center' ); ?></p>
			</div>
			<noscript><p><?php esc_html_e( 'Turn on JavaScript to watch here.', 'parish-video-center' ); ?></p></noscript>
			<div class="svc-live-switch" role="status" hidden></div>
			<p class="svc-live-now" hidden><span class="svc-live-badge"></span> <span class="svc-live-title"></span></p>
			<p class="svc-live-next" hidden></p>
		</section>
		<?php
		return ob_get_clean();
	}
}
