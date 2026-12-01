<?php
/**
 * Content file parsing and token replacement.
 *
 * Each content file starts with a JSON header inside an HTML comment, followed
 * by block markup:  <!-- {"title": "...", "slug": "..."} -->
 */

declare(strict_types=1);

final class SG_Seed_Content {

	/**
	 * Parse every *.html file in a directory, sorted by filename.
	 *
	 * @return list<array{file:string, meta:array<string, mixed>, body:string}>
	 */
	public static function load_dir( string $dir ): array {
		$files = glob( rtrim( $dir, '/' ) . '/*.html' );
		if ( false === $files ) {
			return array();
		}
		sort( $files, SORT_STRING );
		$items = array();
		foreach ( $files as $file ) {
			$parsed = self::parse_file( $file );
			if ( null !== $parsed ) {
				$items[] = $parsed;
			}
		}
		return $items;
	}

	/** @return array{file:string, meta:array<string, mixed>, body:string}|null */
	public static function parse_file( string $file ): ?array {
		$raw = (string) file_get_contents( $file );
		if ( ! preg_match( '/^\s*<!--\s*(\{.*?\})\s*-->\s*/s', $raw, $m ) ) {
			WP_CLI::warning( 'Skipping ' . basename( $file ) . ': missing JSON header comment.' );
			return null;
		}
		$meta = json_decode( $m[1], true );
		if ( ! is_array( $meta ) || empty( $meta['title'] ) || empty( $meta['slug'] ) ) {
			WP_CLI::warning( 'Skipping ' . basename( $file ) . ': invalid JSON header (' . json_last_error_msg() . ').' );
			return null;
		}
		return array(
			'file' => basename( $file ),
			'meta' => $meta,
			'body' => trim( substr( $raw, strlen( $m[0] ) ) ) . "\n",
		);
	}

	/**
	 * Replace {{tokens}}. Unknown tokens are reported and replaced with an empty
	 * string (or 0 for numeric id tokens) so block JSON stays valid.
	 *
	 * @param array<string, string> $map token (without braces) => value
	 */
	public static function replace_tokens( string $content, array $map, string $context ): string {
		$pairs = array();
		foreach ( $map as $key => $value ) {
			$pairs[ '{{' . $key . '}}' ] = (string) $value;
		}
		$content = strtr( $content, $pairs );

		return (string) preg_replace_callback(
			'/\{\{([a-z_]+)(?::([^}]*))?\}\}/',
			static function ( array $m ) use ( $context ): string {
				WP_CLI::warning( "Unresolved token {$m[0]} in {$context}" );
				return 'img_id' === $m[1] ? '0' : '';
			},
			$content
		);
	}

	/**
	 * Resolve a header date: absolute local "Y-m-d H:i:s", or relative like "+2 days".
	 *
	 * @return array{0:string, 1:string} [local, gmt]
	 */
	public static function resolve_date( string $date ): array {
		if ( '' === $date ) {
			$date = 'now';
		}
		if ( preg_match( '/^[+-]|^now$/', $date ) ) {
			$ts    = strtotime( $date );
			$ts    = false === $ts ? time() : $ts;
			$local = wp_date( 'Y-m-d H:i:s', $ts );
		} else {
			$local = $date;
		}
		return array( $local, get_gmt_from_date( $local ) );
	}

	/** Gallery block markup for a list of attachment IDs. */
	public static function gallery_block( array $ids, string $size = 'medium', int $columns = 4 ): string {
		$inner = array();
		foreach ( $ids as $id ) {
			$url = wp_get_attachment_image_url( (int) $id, $size );
			if ( ! $url ) {
				continue;
			}
			$alt     = esc_attr( get_the_title( (int) $id ) );
			$attrs   = wp_json_encode(
				array(
					'id'              => (int) $id,
					'sizeSlug'        => $size,
					'linkDestination' => 'media',
				)
			);
			$full    = esc_url( (string) wp_get_attachment_url( (int) $id ) );
			$inner[] = "<!-- wp:image {$attrs} -->\n"
				. '<figure class="wp-block-image size-' . esc_attr( $size ) . '"><a href="' . $full . '"><img src="' . esc_url( $url ) . '" alt="' . $alt . '" class="wp-image-' . (int) $id . '"/></a></figure>'
				. "\n<!-- /wp:image -->";
		}
		$attrs = wp_json_encode(
			array(
				'columns' => $columns,
				'linkTo'  => 'media',
				'sizeSlug' => $size,
			)
		);
		return "<!-- wp:gallery {$attrs} -->\n"
			. '<figure class="wp-block-gallery has-nested-images columns-' . $columns . ' is-cropped">'
			. implode( "\n\n", $inner )
			. "</figure>\n<!-- /wp:gallery -->";
	}
}
