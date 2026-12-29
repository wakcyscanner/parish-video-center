<?php
/**
 * Server-rendered JSON-LD: VideoObject on single videos, ItemList on the archive.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SVC_Structured_Data {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output' ) );
	}

	public static function output() {
		if ( is_singular( SVC_Post_Type::POST_TYPE ) ) {
			self::video_object();
		} elseif ( is_post_type_archive( SVC_Post_Type::POST_TYPE ) || is_tax( SVC_Topics::TAXONOMY ) ) {
			self::item_list();
		}
	}

	private static function video_object() {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$embed_url = SVC_Video::embed_url( $post->ID );
		if ( ! $embed_url ) {
			return;
		}

		$settings = svc_get_settings();

		$data = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'VideoObject',
			'name'            => get_the_title( $post ),
			'description'     => wp_strip_all_tags( $post->post_content ),
			'uploadDate'      => get_post_time( 'c', true, $post ),
			// Identical to the iframe src so every signal names one URL.
			'embedUrl'        => $embed_url,
			'url'             => get_permalink( $post ),
			// Declares this a watch page: the video IS the page's main content.
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => get_permalink( $post ),
			),
			'publisher'       => array(
				'@type' => 'Organization',
				'name'  => $settings['publisher'],
			),
			'potentialAction' => array(
				'@type'  => 'WatchAction',
				'target' => array( get_permalink( $post ) ),
			),
		);

		// Direct .mp4 link when the provider offers one — Google's
		// preferred video fetch target, stronger than embedUrl alone.
		$file_url = SVC_Video::file_url( $post->ID );
		if ( $file_url ) {
			$data['contentUrl'] = $file_url;
		}

		$thumbnail = get_the_post_thumbnail_url( $post, 'full' );
		if ( $thumbnail ) {
			$data['thumbnailUrl'] = array( $thumbnail );
		}

		$duration = svc_format_duration( SVC_Video::duration( $post->ID ) );
		if ( $duration ) {
			$data['duration'] = $duration;
		}

		list( $width, $height ) = SVC_Video::dimensions( $post->ID );
		$data['width']          = $width;
		$data['height']         = $height;

		self::print_jsonld( $data );
	}

	private static function item_list() {
		global $wp_query;

		$items    = array();
		$position = 1;

		foreach ( $wp_query->posts as $item_post ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position++,
				'url'      => get_permalink( $item_post ),
			);
		}

		if ( ! $items ) {
			return;
		}

		self::print_jsonld(
			array(
				'@context'        => 'https://schema.org',
				'@type'           => 'ItemList',
				'itemListElement' => $items,
			)
		);
	}

	private static function print_jsonld( $data ) {
		// JSON_HEX_TAG: a title holding "</script>" must not end the script early.
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . "</script>\n";
	}
}
