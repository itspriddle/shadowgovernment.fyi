<?php
/**
 * Builds the Evidence Locker's _elementor_data (classic section/column layout).
 *
 * The data is stored as wp_json_encode() output with default flags, so URLs are
 * escaped as https:\/\/..., which is what Elementor itself stores.
 */

declare(strict_types=1);

final class SG_Seed_Elementor {

	private int $counter = 0;

	/**
	 * @param array<string, array{id:int, url:string, title?:string}> $images slug => attachment
	 * @param string                                              $home   home URL without trailing slash
	 * @return list<array<string, mixed>>
	 */
	public function build( array $images, string $home, string $archive_url ): array {
		$img = fn ( string $slug, string $caption = '' ) => isset( $images[ $slug ] ) ? $this->image( $images[ $slug ], $caption ) : null;

		$intro = $this->section(
			array(
				$this->column(
					100,
					array_filter(
						array(
							$this->heading( 'Evidence Locker', 'h1' ),
							$this->text(
								'<p>Everything we can legally show you, and several things we probably cannot. '
								. 'Exhibits are catalogued below. The full paper trail lives in the '
								. '<a href="' . esc_url( $archive_url ) . '">Redacted Archive</a>. 🦫👁️</p>'
							),
							$img( 'hero-burrow-surveillance', 'Listening grid, 03:14:07' ),
						)
					)
				),
			)
		);

		$exhibits = $this->section(
			array(
				$this->column( 33, array_filter( array( $this->heading( 'Exhibit A', 'h3' ), $img( 'phil-animatronic-xray', 'Unit 7 of 12' ) ) ) ),
				$this->column( 33, array_filter( array( $this->heading( 'Exhibit B', 'h3' ), $img( 'redacted-memo', 'Memo 77-B' ) ) ) ),
				$this->column( 33, array_filter( array( $this->heading( 'Exhibit C', 'h3' ), $img( 'shadow-probability-chart', 'Too perfect' ) ) ) ),
			)
		);

		$variants = array( $this->heading( 'Format variants', 'h2' ) );
		foreach ( array( 'phil-thermal-webp', 'phil-thermal-avif', 'phil-thermal-heic' ) as $slug ) {
			$widget = $img( $slug, strtoupper( substr( $slug, -4 ) ) . ' variant' );
			if ( null !== $widget ) {
				$variants[] = $widget;
			}
		}
		$closing = $this->section(
			array(
				$this->column( 50, array_values( array_filter( $variants ) ) ),
				$this->column(
					50,
					array_values(
						array_filter(
							array(
								$img( 'dossier-cover', 'File closed. File reopened.' ),
								$img( 'fur-sample-evidence', 'Sample #4417' ),
								$this->button( 'Back to headquarters', $home ),
							)
						)
					)
				),
			)
		);

		return array( $intro, $exhibits, $closing );
	}

	private function id(): string {
		return substr( md5( 'sg-elementor-' . ( ++$this->counter ) ), 0, 7 );
	}

	/** @param list<array<string, mixed>> $columns */
	private function section( array $columns ): array {
		return array(
			'id'       => $this->id(),
			'elType'   => 'section',
			'settings' => array(),
			'elements' => $columns,
			'isInner'  => false,
		);
	}

	/** @param list<array<string, mixed>> $widgets */
	private function column( int $size, array $widgets ): array {
		return array(
			'id'       => $this->id(),
			'elType'   => 'column',
			'settings' => array( '_column_size' => $size ),
			'elements' => array_values( $widgets ),
			'isInner'  => false,
		);
	}

	private function widget( string $type, array $settings ): array {
		return array(
			'id'         => $this->id(),
			'elType'     => 'widget',
			'settings'   => $settings,
			'elements'   => array(),
			'widgetType' => $type,
		);
	}

	private function heading( string $title, string $tag ): array {
		return $this->widget(
			'heading',
			array(
				'title'       => $title,
				'header_size' => $tag,
			)
		);
	}

	private function text( string $html ): array {
		return $this->widget( 'text-editor', array( 'editor' => $html ) );
	}

	/** @param array{id:int, url:string, title?:string} $att */
	private function image( array $att, string $caption ): array {
		return $this->widget(
			'image',
			array(
				'image'          => array(
					'url'    => $att['url'],
					'id'     => $att['id'],
					'size'   => '',
					'alt'    => $att['title'] ?? '',
					'source' => 'library',
				),
				'image_size'     => 'large',
				'caption_source' => '' === $caption ? 'none' : 'custom',
				'caption'        => $caption,
				'link_to'        => 'file',
			)
		);
	}

	private function button( string $text, string $url ): array {
		return $this->widget(
			'button',
			array(
				'text' => $text,
				'link' => array(
					'url'               => $url,
					'is_external'       => '',
					'nofollow'          => '',
					'custom_attributes' => '',
				),
			)
		);
	}
}
