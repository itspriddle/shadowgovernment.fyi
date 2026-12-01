<?php
/**
 * Image generation (labeled placeholders, redacted dossiers) and media import.
 *
 * Drawing is described as a list of engine-neutral operations, then rendered
 * with Imagick when available (hosted runtime) or GD (typical local PHP).
 */

declare(strict_types=1);

final class SG_Seed_Images {

	private string $tmp_dir;
	private ?string $engine;
	private ?string $font;
	private bool $text_ok = true;

	/** Monospace TTF candidates; the first readable one is used. */
	private const FONT_CANDIDATES = array(
		'/System/Library/Fonts/Supplemental/Courier New Bold.ttf',
		'/System/Library/Fonts/Supplemental/Courier New.ttf',
		'/usr/share/fonts/truetype/dejavu/DejaVuSansMono-Bold.ttf',
		'/usr/share/fonts/dejavu/DejaVuSansMono-Bold.ttf',
		'/usr/share/fonts/TTF/DejaVuSansMono-Bold.ttf',
		'/usr/share/fonts/truetype/liberation/LiberationMono-Bold.ttf',
		'/usr/share/fonts/liberation/LiberationMono-Bold.ttf',
		'/usr/share/fonts/liberation-mono/LiberationMono-Bold.ttf',
	);

	private const WORDS = array(
		'the', 'unit', 'shadow', 'burrow', 'subject', 'phil', 'acorn', 'relay', 'committee', 'february',
		'handler', 'firmware', 'toggle', 'winter', 'report', 'observed', 'at', 'dawn', 'no', 'heat',
		'signature', 'top', 'hat', 'confirmed', 'deny', 'all', 'weather', 'seeding', 'grid', 'post',
		'14-b', 'listening', 'asset', 'marmot', 'ceremony', 'wind', 'key', 'servo', 'polyester', 'clover',
		'sighting', 'field', 'agent', 'woodchuck', 'cords', 'zero', 'spring', 'override', 'protocol', 'per',
		'memo', '77-b', 'see', 'annex', 'c', 'and', 'was', 'not', 'is', 'of', 'to', 'in', 'by', 'under',
	);

	private const STAMPS = array( 'CLASSIFIED', 'DOES NOT EXIST', 'DENY EVERYTHING', 'EYES ONLY', 'NOFUR', 'TOP SECRET' );

	public function __construct() {
		$this->tmp_dir = trailingslashit( get_temp_dir() ) . 'sg-seed-' . getmypid() . '-' . wp_generate_password( 6, false );
		wp_mkdir_p( $this->tmp_dir );
		$this->engine = self::detect_engine();
		$this->font   = null;
		foreach ( self::FONT_CANDIDATES as $candidate ) {
			if ( @is_readable( $candidate ) ) {
				$this->font = $candidate;
				break;
			}
		}
	}

	public static function detect_engine(): ?string {
		if ( class_exists( 'Imagick' ) ) {
			try {
				if ( array() !== Imagick::queryFormats( 'JPEG' ) ) {
					return 'imagick';
				}
			} catch ( Throwable $e ) {
				// Fall through to GD.
			}
		}
		if ( function_exists( 'imagecreatetruecolor' ) ) {
			return 'gd';
		}
		return null;
	}

	public function engine(): ?string {
		return $this->engine;
	}

	public function font(): ?string {
		return $this->font;
	}

	public function tmp_path( string $name ): string {
		return $this->tmp_dir . '/' . $name;
	}

	public function cleanup(): void {
		self::rrm( $this->tmp_dir );
	}

	/** Recursively remove a path without following symlinks. Returns files removed. */
	public static function rrm( string $path ): int {
		if ( is_link( $path ) || ( file_exists( $path ) && ! is_dir( $path ) ) ) {
			return @unlink( $path ) ? 1 : 0;
		}
		if ( ! is_dir( $path ) ) {
			return 0;
		}
		$removed = 0;
		foreach ( (array) @scandir( $path ) as $entry ) {
			if ( '.' === $entry || '..' === $entry || '' === $entry ) {
				continue;
			}
			$removed += self::rrm( $path . '/' . $entry );
		}
		@rmdir( $path );
		return $removed;
	}

	/**
	 * Sideload a file into the media library. The source is copied first so it is
	 * never moved out of the repository.
	 *
	 * @param array<string, mixed> $post_data
	 */
	public function import( string $source, string $filename, int $parent = 0, array $post_data = array(), bool $copy = true ): int|WP_Error {
		$tmp = $source;
		if ( $copy ) {
			$tmp = $this->tmp_path( 'import-' . wp_generate_password( 8, false ) . '-' . $filename );
			if ( ! @copy( $source, $tmp ) ) {
				return new WP_Error( 'sg_copy_failed', "Could not copy {$source} to a temp file" );
			}
		}
		try {
			$id = media_handle_sideload(
				array(
					'name'     => $filename,
					'tmp_name' => $tmp,
				),
				$parent,
				null,
				wp_slash( $post_data )
			);
		} catch ( Throwable $e ) {
			$id = new WP_Error( 'sg_sideload_exception', $e->getMessage() );
		}
		if ( file_exists( $tmp ) ) {
			@unlink( $tmp );
		}
		return $id;
	}

	/** Labeled placeholder for an image that has not been generated yet. */
	public function placeholder( string $title, string $slug, int $w, int $h, string $dest, string $note = '' ): bool {
		$ops   = array();
		$ops[] = array( 'fill', '#141414' );
		$step  = max( 32, intdiv( $w, 30 ) );
		for ( $x = -$h; $x < $w; $x += $step ) {
			$ops[] = array( 'line', $x, 0, $x + $h, $h, '#23231d', 2 );
		}
		$inset = max( 12, intdiv( min( $w, $h ), 40 ) );
		$ops[] = array( 'rect', $inset, $inset, $w - $inset, $h - $inset, '#e9dcb5', false, max( 3, intdiv( $w, 300 ) ) );
		$ops[] = array( 'line', intdiv( $w, 2 ) - 40, intdiv( $h, 2 ), intdiv( $w, 2 ) + 40, intdiv( $h, 2 ), '#7a2020', 2 );
		$ops[] = array( 'line', intdiv( $w, 2 ), intdiv( $h, 2 ) - 40, intdiv( $w, 2 ), intdiv( $h, 2 ) + 40, '#7a2020', 2 );

		$cx    = intdiv( $w, 2 );
		$small = $this->fit_px( 'SHADOW GOVERNMENT // EVIDENCE PLACEHOLDER', $w, 22 );
		$ops[] = array( 'text', $cx, $inset * 2, $small, '#e9dcb5', 'SHADOW GOVERNMENT // EVIDENCE PLACEHOLDER', 'center', 0 );

		$title_px = $this->fit_px( $title, $w, max( 28, intdiv( $w, 22 ) ) );
		$ops[]    = array( 'text', $cx, intdiv( $h, 2 ) - $title_px - 50, $title_px, '#f2ead3', $title, 'center', 0 );
		$sub      = sprintf( '%s  |  %d x %d', $slug, $w, $h );
		$sub_px   = $this->fit_px( $sub, $w, max( 18, intdiv( $w, 60 ) ) );
		$ops[]    = array( 'text', $cx, intdiv( $h, 2 ) + 50, $sub_px, '#c9b98f', $sub, 'center', 0 );
		if ( '' !== $note ) {
			$note_px = $this->fit_px( $note, $w, max( 14, intdiv( $w, 80 ) ) );
			$ops[]   = array( 'text', $cx, $h - $inset * 2 - $note_px - 10, $note_px, '#8f8468', $note, 'center', 0 );
		}
		$stamp_px = $this->fit_px( 'PLACEHOLDER', intdiv( $w, 2 ), max( 30, intdiv( $w, 14 ) ) );
		$ops[]    = array( 'text', $cx, intdiv( $h * 3, 4 ), $stamp_px, '#c0262d', 'PLACEHOLDER', 'center', -8 );

		return $this->render( $ops, $w, $h, $dest );
	}

	/** A deterministic "REDACTED DOSSIER #NNN" page (A4 at 150 dpi: six files per import once WordPress adds its sizes). */
	public function dossier( int $n, string $dest, int $w = 1240, int $h = 1754 ): bool {
		mt_srand( 7919 * $n + 13 );
		$papers = array( '#e9dcb5', '#efe4c4', '#e3d3a6', '#ece1bf' );
		$ink    = '#1f1c17';
		$ops    = array( array( 'fill', $papers[ mt_rand( 0, count( $papers ) - 1 ) ] ) );

		$stains = mt_rand( 0, 2 );
		for ( $i = 0; $i < $stains; $i++ ) {
			$r     = mt_rand( 80, 170 );
			$ops[] = array( 'ellipse', mt_rand( 100, $w - 100 ), mt_rand( 200, $h - 200 ), $r * 2, (int) ( $r * 1.8 ), '#7a5020', 0.12 );
		}

		$cx    = intdiv( $w, 2 );
		$ops[] = array( 'text', $cx, 60, 22, '#4a4234', 'BUREAU OF SEASONAL AFFAIRS // BURROW DIVISION', 'center', 0 );
		$ops[] = array( 'line', 80, 105, $w - 80, 105, $ink, 3 );
		$title = sprintf( 'REDACTED DOSSIER #%03d', $n );
		$ops[] = array( 'text', $cx, 125, $this->fit_px( $title, $w, 56 ), $ink, $title, 'center', 0 );
		$meta  = sprintf( 'CLASSIFICATION: TOP SECRET // NOFUR    FILE MM-%04d-%02d', mt_rand( 1000, 9999 ), mt_rand( 1, 99 ) );
		$ops[] = array( 'text', $cx, 205, $this->fit_px( $meta, $w - 160, 22 ), '#3a3326', $meta, 'center', 0 );
		$ops[] = array( 'line', 80, 245, $w - 80, 245, $ink, 2 );

		$px     = 24;
		$charw  = $this->char_width( $px );
		$left   = 90;
		$max_ch = (int) floor( ( $w - 2 * $left ) / $charw );
		$y      = 290;
		while ( $y < $h - 230 ) {
			if ( 0 === mt_rand( 0, 7 ) ) {
				$y += 38; // Paragraph break.
				continue;
			}
			$line = $this->typed_line( min( $max_ch, mt_rand( (int) ( $max_ch * 0.55 ), $max_ch ) ) );
			$ops[] = array( 'text', $left, $y, $px, '#2b2720', $line, 'left', 0 );
			$len   = strlen( $line );
			$roll  = mt_rand( 0, 99 );
			if ( $roll < 10 ) {
				$ops[] = array( 'rect', $left - 4, $y - 4, (int) ( $left + $len * $charw + 4 ), $y + $px + 6, '#0b0b0b', true, 0 );
			} elseif ( $roll < 55 ) {
				$start = mt_rand( 0, max( 0, $len - 8 ) );
				$span  = mt_rand( 5, max( 6, $len - $start ) );
				$ops[] = array( 'rect', (int) ( $left + $start * $charw - 3 ), $y - 4, (int) ( $left + ( $start + $span ) * $charw + 3 ), $y + $px + 6, '#0b0b0b', true, 0 );
			}
			$y += 38;
		}

		$stamp = self::STAMPS[ mt_rand( 0, count( self::STAMPS ) - 1 ) ];
		$ops[] = array( 'text', mt_rand( 380, $w - 380 ), mt_rand( (int) ( $h * 0.45 ), (int) ( $h * 0.75 ) ), $this->fit_px( $stamp, (int) ( $w * 0.7 ), 84 ), '#b3121b', $stamp, 'center', mt_rand( -14, 14 ) );

		$ops[] = array( 'line', 80, $h - 150, $w - 80, $h - 150, $ink, 2 );
		$foot  = sprintf( 'PAGE 1 OF 1  -  DESTROY AFTER READING (PLEASE DON\'T)  -  SG-ARCHIVE %03d', $n );
		$ops[] = array( 'text', $cx, $h - 120, $this->fit_px( $foot, $w - 160, 18 ), '#4a4234', $foot, 'center', 0 );

		return $this->render( $ops, $w, $h, $dest );
	}

	private function typed_line( int $max_chars ): string {
		$prefixes = array( 'SUBJECT: ', 'RE: ', 'NOTE: ', '- ', '', '', '', '' );
		$line     = $prefixes[ mt_rand( 0, count( $prefixes ) - 1 ) ];
		while ( true ) {
			$word = self::WORDS[ mt_rand( 0, count( self::WORDS ) - 1 ) ];
			if ( strlen( $line ) + strlen( $word ) + 1 > $max_chars ) {
				break;
			}
			$line .= ( '' === $line || str_ends_with( $line, ' ' ) ? '' : ' ' ) . $word;
		}
		$line = rtrim( $line );
		return 0 === mt_rand( 0, 3 ) ? strtoupper( $line ) : ucfirst( $line ) . '.';
	}

	/** Approximate monospace advance width for a given pixel size. */
	private function char_width( int $px ): float {
		if ( 'gd' === $this->engine && ( null === $this->font || ! function_exists( 'imagettftext' ) ) ) {
			return 9.0 * max( 1, (int) round( $px / 15 ) );
		}
		return 0.6 * $px;
	}

	/** Largest pixel size <= $px that fits $text inside 90% of $width. */
	private function fit_px( string $text, int $width, int $px ): int {
		$len = max( 1, strlen( self::ascii( $text ) ) );
		while ( $px > 10 && $this->char_width( $px ) * $len > $width * 0.9 ) {
			--$px;
		}
		return $px;
	}

	private static function ascii( string $text ): string {
		$text = remove_accents( $text );
		return (string) preg_replace( '/[^\x20-\x7E]/', '?', $text );
	}

	/** @param list<array<int, mixed>> $ops */
	private function render( array $ops, int $w, int $h, string $dest ): bool {
		$ext = strtolower( pathinfo( $dest, PATHINFO_EXTENSION ) );
		try {
			if ( 'imagick' === $this->engine ) {
				return $this->render_imagick( $ops, $w, $h, $dest, $ext );
			}
			if ( 'gd' === $this->engine ) {
				return $this->render_gd( $ops, $w, $h, $dest, $ext );
			}
		} catch ( Throwable $e ) {
			WP_CLI::warning( "Image render failed for {$dest}: " . $e->getMessage() );
			return false;
		}
		WP_CLI::warning( 'No image engine (Imagick or GD) available; cannot generate images.' );
		return false;
	}

	/** @param list<array<int, mixed>> $ops */
	private function render_imagick( array $ops, int $w, int $h, string $dest, string $ext ): bool {
		$fill = '#000000';
		if ( isset( $ops[0][0] ) && 'fill' === $ops[0][0] ) {
			$fill = (string) $ops[0][1];
		}
		$im = new Imagick();
		$im->newImage( $w, $h, new ImagickPixel( $fill ) );

		// Ops are drawn in order so redaction bars cover the text beneath them.
		$drawn = false;
		if ( $this->text_ok ) {
			try {
				$im->drawImage( $this->imagick_draw( $ops, true ) );
				$drawn = true;
			} catch ( Throwable $e ) {
				$this->text_ok = false;
				WP_CLI::warning( 'Imagick cannot render text (' . $e->getMessage() . '); drawing greeked text blocks instead. Install a TTF font (e.g. DejaVu) for labels.' );
			}
		}
		if ( ! $drawn ) {
			$im->drawImage( $this->imagick_draw( $ops, false ) );
		}

		$format = 'jpg' === $ext ? 'jpeg' : $ext;
		$im->setImageFormat( $format );
		if ( 'jpeg' === $format ) {
			$im->setImageCompressionQuality( 78 );
		}
		$ok = false !== file_put_contents( $dest, $im->getImageBlob() );
		$im->clear();
		return $ok;
	}

	/**
	 * Build one ImagickDraw for all ops. Without text support, text becomes
	 * word-shaped blocks ("greeking") so documents still read as documents.
	 *
	 * @param list<array<int, mixed>> $ops
	 */
	private function imagick_draw( array $ops, bool $with_text ): ImagickDraw {
		$d = new ImagickDraw();
		if ( $with_text && null !== $this->font ) {
			$d->setFont( $this->font );
		}
		foreach ( $ops as $op ) {
			switch ( $op[0] ) {
				case 'line':
					$d->setFillColor( new ImagickPixel( 'none' ) );
					$d->setStrokeColor( new ImagickPixel( $op[5] ) );
					$d->setStrokeWidth( (float) $op[6] );
					$d->line( $op[1], $op[2], $op[3], $op[4] );
					break;
				case 'rect':
					if ( $op[6] ) {
						$d->setStrokeColor( new ImagickPixel( 'none' ) );
						$d->setFillColor( new ImagickPixel( $op[5] ) );
					} else {
						$d->setFillColor( new ImagickPixel( 'none' ) );
						$d->setStrokeColor( new ImagickPixel( $op[5] ) );
						$d->setStrokeWidth( (float) $op[7] );
					}
					$d->rectangle( $op[1], $op[2], $op[3], $op[4] );
					break;
				case 'ellipse':
					[ $r, $g, $b ] = self::rgb( $op[5] );
					$d->setStrokeColor( new ImagickPixel( 'none' ) );
					$d->setFillColor( new ImagickPixel( sprintf( 'rgba(%d,%d,%d,%.2f)', $r, $g, $b, $op[6] ) ) );
					$d->ellipse( $op[1], $op[2], $op[3] / 2, $op[4] / 2, 0, 360 );
					break;
				case 'text':
					[ , $x, $y, $px, $color, $text, $align, $angle ] = $op;
					$text = self::ascii( (string) $text );
					$d->setStrokeColor( new ImagickPixel( 'none' ) );
					$d->setFillColor( new ImagickPixel( $color ) );
					if ( ! $with_text ) {
						$this->greek( $d, $text, (float) $x, (float) $y, (int) $px, (string) $align, (int) $angle, (string) $color );
						break;
					}
					$d->setFontSize( (float) $px );
					$d->setTextAlignment( 'center' === $align || 0 !== (int) $angle ? Imagick::ALIGN_CENTER : Imagick::ALIGN_LEFT );
					if ( 0 !== (int) $angle ) {
						$d->push();
						$d->translate( (float) $x, (float) $y );
						$d->rotate( (float) -$angle );
						$d->annotation( 0, $px * 0.35, $text );
						$d->pop();
					} else {
						$d->annotation( (float) $x, $y + $px * 0.8, $text );
					}
					break;
			}
		}
		return $d;
	}

	/** Word-shaped blocks standing in for text. */
	private function greek( ImagickDraw $d, string $text, float $x, float $y, int $px, string $align, int $angle, string $color ): void {
		$cw    = 0.6 * $px;
		$width = strlen( $text ) * $cw;
		if ( 0 !== $angle ) {
			$d->push();
			$d->translate( $x, $y );
			$d->rotate( (float) -$angle );
			$d->setFillColor( new ImagickPixel( 'none' ) );
			$d->setStrokeColor( new ImagickPixel( $color ) );
			$d->setStrokeWidth( max( 3.0, $px / 10 ) );
			$d->rectangle( -$width / 2, -$px * 0.6, $width / 2, $px * 0.6 );
			$d->pop();
			$d->setStrokeColor( new ImagickPixel( 'none' ) );
			$d->setFillColor( new ImagickPixel( $color ) );
			return;
		}
		$left = 'center' === $align ? $x - $width / 2 : $x;
		$pos  = 0;
		foreach ( explode( ' ', $text ) as $word ) {
			if ( '' !== $word ) {
				$d->rectangle( $left + $pos * $cw, $y + $px * 0.25, $left + ( $pos + strlen( $word ) ) * $cw - 2, $y + $px * 0.85 );
			}
			$pos += strlen( $word ) + 1;
		}
	}

	/** @param list<array<int, mixed>> $ops */
	private function render_gd( array $ops, int $w, int $h, string $dest, string $ext ): bool {
		$im = imagecreatetruecolor( $w, $h );
		imagealphablending( $im, true );
		foreach ( $ops as $op ) {
			switch ( $op[0] ) {
				case 'fill':
					imagefilledrectangle( $im, 0, 0, $w, $h, self::gd_color( $im, $op[1] ) );
					break;
				case 'line':
					imagesetthickness( $im, (int) $op[6] );
					imageline( $im, (int) $op[1], (int) $op[2], (int) $op[3], (int) $op[4], self::gd_color( $im, $op[5] ) );
					break;
				case 'rect':
					if ( $op[6] ) {
						imagefilledrectangle( $im, (int) $op[1], (int) $op[2], (int) $op[3], (int) $op[4], self::gd_color( $im, $op[5] ) );
					} else {
						imagesetthickness( $im, (int) $op[7] );
						imagerectangle( $im, (int) $op[1], (int) $op[2], (int) $op[3], (int) $op[4], self::gd_color( $im, $op[5] ) );
					}
					break;
				case 'ellipse':
					imagefilledellipse( $im, (int) $op[1], (int) $op[2], (int) $op[3], (int) $op[4], self::gd_color( $im, $op[5], (float) $op[6] ) );
					break;
				case 'text':
					$this->gd_text( $im, $op );
					break;
			}
		}
		imagesetthickness( $im, 1 );

		$ok = match ( $ext ) {
			'png'  => imagepng( $im, $dest, 6 ),
			'webp' => function_exists( 'imagewebp' ) && imagewebp( $im, $dest, 80 ),
			default => imagejpeg( $im, $dest, 78 ),
		};
		imagedestroy( $im );
		return (bool) $ok;
	}

	/** @param array<int, mixed> $op */
	private function gd_text( GdImage $im, array $op ): void {
		[ , $x, $y, $px, $color, $text, $align, $angle ] = $op;
		$text = self::ascii( (string) $text );
		$img  = $this->gd_text_image( $text, (int) $px, (string) $color );
		if ( 0 !== (int) $angle ) {
			$clear   = imagecolorallocatealpha( $img, 0, 0, 0, 127 );
			$rotated = imagerotate( $img, (float) $angle, $clear );
			imagedestroy( $img );
			$img = $rotated;
			imagesavealpha( $img, true );
			$dx = (int) $x - intdiv( imagesx( $img ), 2 );
			$dy = (int) $y - intdiv( imagesy( $img ), 2 );
		} else {
			$dx = 'center' === $align ? (int) $x - intdiv( imagesx( $img ), 2 ) : (int) $x;
			$dy = (int) $y;
		}
		imagealphablending( $im, true );
		imagecopy( $im, $img, $dx, $dy, 0, 0, imagesx( $img ), imagesy( $img ) );
		imagedestroy( $img );
	}

	/** Render text onto a tight transparent canvas (TTF if a font exists, else scaled bitmap font). */
	private function gd_text_image( string $text, int $px, string $color ): GdImage {
		[ $r, $g, $b ] = self::rgb( $color );
		if ( null !== $this->font && function_exists( 'imagettftext' ) ) {
			$pt  = $px * 0.75;
			$box = imagettfbbox( $pt, 0, $this->font, $text );
			if ( false !== $box ) {
				$tw  = max( 1, abs( $box[2] - $box[0] ) + 6 );
				$th  = (int) ceil( $px * 1.3 );
				$img = self::gd_transparent( $tw, $th );
				imagealphablending( $img, true );
				imagettftext( $img, $pt, 0, 3 - $box[0], (int) round( $px * 0.95 ), imagecolorallocate( $img, $r, $g, $b ), $this->font, $text );
				return $img;
			}
		}
		$scale = max( 1, (int) round( $px / 15 ) );
		$tw    = max( 1, strlen( $text ) * 9 );
		$small = self::gd_transparent( $tw, 15 );
		imagestring( $small, 5, 0, 0, $text, imagecolorallocate( $small, $r, $g, $b ) );
		if ( 1 === $scale ) {
			return $small;
		}
		$big = self::gd_transparent( $tw * $scale, 15 * $scale );
		imagecopyresized( $big, $small, 0, 0, 0, 0, $tw * $scale, 15 * $scale, $tw, 15 );
		imagedestroy( $small );
		return $big;
	}

	private static function gd_transparent( int $w, int $h ): GdImage {
		$img = imagecreatetruecolor( $w, $h );
		imagealphablending( $img, false );
		imagesavealpha( $img, true );
		imagefilledrectangle( $img, 0, 0, $w, $h, imagecolorallocatealpha( $img, 0, 0, 0, 127 ) );
		return $img;
	}

	private static function gd_color( GdImage $im, string $hex, float $alpha = 1.0 ): int {
		[ $r, $g, $b ] = self::rgb( $hex );
		return imagecolorallocatealpha( $im, $r, $g, $b, (int) round( 127 * ( 1 - $alpha ) ) );
	}

	/** @return array{int, int, int} */
	private static function rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );
		return array( (int) hexdec( substr( $hex, 0, 2 ) ), (int) hexdec( substr( $hex, 2, 2 ) ), (int) hexdec( substr( $hex, 4, 2 ) ) );
	}
}
