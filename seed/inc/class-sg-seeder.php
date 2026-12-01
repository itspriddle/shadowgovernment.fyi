<?php
/**
 * Idempotent site seeder: wipes content, then rebuilds users, terms, media,
 * posts, pages, menus, options and plugin data.
 */

declare(strict_types=1);

final class SG_Seeder {

	private const BLOGNAME    = 'Shadow Government';
	private const TAGLINE     = 'Groundhogs are not real. We have the documents.';
	private const PERMALINKS  = '/%year%/%monthnum%/%postname%/';
	private const TIMEZONE    = 'America/New_York';
	private const THEME       = 'shadowgov';
	private const REDIR_GROUP = 'Shadow Government';

	private const USERS = array(
		'agent_woodchuck' => array( 'Agent Woodchuck', 'agent.woodchuck@example.com', 'Field operations. Has not been within 30 meters of a top hat since 2019. 🦫' ),
		'deep_burrow'     => array( 'Deep Burrow', 'deep.burrow@example.com', 'Sources, documents and the mailbag. Reads every letter under a blacklight. 👁️' ),
		'marmot_x'        => array( 'Marmot X', 'marmot.x@example.com', 'International desk. Grüß Gott from an undisclosed Alpine hut. 🏔️' ),
	);

	private const CATEGORIES = array(
		'Punxsutawney Psyop'    => 'Everything about the annual ceremony and the unit known as "Phil".',
		'Weather Control'       => 'Cloud seeding, subscription winters and towers shaped like rodents.',
		'Rodent Disinformation' => 'Burrows, acorns, marmots and the international network.',
		'Leaked Docs'           => 'Memos, manuals and ledgers. Mostly redacted. 📁',
	);

	private string $dir;
	private SG_Seed_Images $images;
	private int $admin_id = 0;
	private string $home = '';
	private string $http_home = '';

	/** @var array<string, array{id:int, url:string, title:string}> */
	private array $img = array();
	/** @var array<string, int> */
	private array $users = array();
	/** @var array<string, int> */
	private array $cats = array();
	/** @var array<string, int> */
	private array $posts = array();
	/** @var array<string, int> */
	private array $pages = array();
	/** @var list<array{file:string, meta:array<string, mixed>, body:string, type:string, id:int}> */
	private array $items = array();
	/** @var list<int> */
	private array $dossiers = array();
	private string $cf7_shortcode = '';
	private int $menu_id = 0;

	public function __construct( string $dir ) {
		$this->dir = rtrim( $dir, '/' );
	}

	public function run(): void {
		$start = microtime( true );
		$this->step( 'Preparing', fn () => $this->prepare() );
		$this->images = new SG_Seed_Images();
		WP_CLI::log( '    image engine: ' . ( $this->images->engine() ?? 'none' ) . ', font: ' . ( $this->images->font() ?? 'built-in' ) );
		try {
			$this->step( 'Wiping existing content', fn () => $this->wipe() );
			$this->step( 'Site settings', fn () => $this->settings() );
			$this->step( 'Users and terms', fn () => $this->users_and_terms() );
			$this->step( 'Images (manifest, formats, logo)', fn () => $this->import_images() );
			$this->step( 'Posts and pages (skeleton)', fn () => $this->create_items() );
			$this->step( 'Redacted dossiers', fn () => $this->dossiers() );
			$this->step( 'Contact Form 7', fn () => $this->contact_form() );
			$this->step( 'Content and tokens', fn () => $this->fill_content() );
			$this->step( 'Comments', fn () => $this->comments() );
			$this->step( 'Reading settings and menus', fn () => $this->reading_and_menus() );
			$this->step( 'Options and theme mods', fn () => $this->options() );
			$this->step( 'Elementor page', fn () => $this->elementor() );
			$this->step( 'Redirection rules', fn () => $this->redirection() );
			$this->step( 'Burrow Watch sightings', fn () => $this->sightings() );
			flush_rewrite_rules( false );
		} finally {
			$this->images->cleanup();
		}
		WP_CLI::success( sprintf( 'Seed complete in %.1fs.', microtime( true ) - $start ) );
	}

	private function step( string $label, callable $fn ): void {
		$t = microtime( true );
		WP_CLI::log( "==> {$label}" );
		$fn();
		WP_CLI::log( sprintf( '    (%.1fs)', microtime( true ) - $t ) );
	}

	/* ------------------------------------------------------------------ */

	private function prepare(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . 'wp-admin/includes/post.php';

		$admins = get_users(
			array(
				'role'    => 'administrator',
				'orderby' => 'ID',
				'order'   => 'ASC',
				'number'  => 1,
				'fields'  => 'ID',
			)
		);
		if ( array() === $admins ) {
			WP_CLI::error( 'No administrator user found; install WordPress first.' );
		}
		$this->admin_id = (int) $admins[0];
		wp_set_current_user( $this->admin_id );
		WP_CLI::log( "    acting as user #{$this->admin_id}" );

		// Seeding writes trusted markup; skip kses, revisions, pings and enclosure lookups.
		kses_remove_filters();
		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		remove_action( 'publish_post', '_publish_post_hook', 5 );
		add_filter( 'pre_wp_mail', '__return_false' );

		$this->home      = untrailingslashit( home_url() );
		$this->http_home = untrailingslashit( set_url_scheme( $this->home, 'http' ) );
		WP_CLI::log( "    home: {$this->home}" );
	}

	/* ------------------------------------------------------------------ */

	private function wipe(): void {
		global $wpdb;

		$this->wipe_uploads();

		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta, $wpdb->term_relationships ) as $table ) {
			$this->truncate( $table );
		}

		// Terms: everything except the default category.
		$default_cat = (int) get_option( 'default_category' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_taxonomy} WHERE NOT (taxonomy = 'category' AND term_id = %d)", $default_cat ) );
		$wpdb->query( "DELETE t FROM {$wpdb->terms} t LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.term_id IS NULL" );
		$wpdb->query( "DELETE tm FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL" );
		$wpdb->query( "UPDATE {$wpdb->term_taxonomy} SET count = 0" );

		// Seeded users (never the admin we act as).
		$ids = get_users(
			array(
				'meta_key'   => 'sg_seeded',
				'meta_value' => '1',
				'fields'     => 'ID',
			)
		);
		foreach ( array_keys( self::USERS ) as $login ) {
			$user = get_user_by( 'login', $login );
			if ( $user ) {
				$ids[] = $user->ID;
			}
		}
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( $id !== $this->admin_id ) {
				wp_delete_user( $id );
			}
		}

		// Seeded options.
		foreach ( array( 'sg_settings', 'sg_evidence_json', 'widget_block', 'theme_mods_' . self::THEME, 'elementor_active_kit' ) as $option ) {
			delete_option( $option );
		}
		update_option( 'sticky_posts', array() );
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		update_option( 'page_for_posts', 0 );
		update_option( 'wp_page_for_privacy_policy', 0 );

		// Old Redirection group and items.
		$groups = $wpdb->prefix . 'redirection_groups';
		if ( $this->table_exists( $groups ) ) {
			$gids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$groups} WHERE name = %s", self::REDIR_GROUP ) );
			foreach ( $gids as $gid ) {
				$wpdb->delete( $wpdb->prefix . 'redirection_items', array( 'group_id' => (int) $gid ) );
				$wpdb->delete( $groups, array( 'id' => (int) $gid ) );
			}
		}

		wp_cache_flush();

		// Elementor syncs blogname etc. into its active kit; it needs a kit post to exist.
		if ( class_exists( '\Elementor\Core\Kits\Manager' ) ) {
			\Elementor\Core\Kits\Manager::create_default_kit();
		}
		WP_CLI::log( '    posts, comments, terms, seeded users and options cleared' );
	}

	private function wipe_uploads(): void {
		$uploads = wp_upload_dir( null, false );
		$basedir = untrailingslashit( (string) $uploads['basedir'] );
		$real    = realpath( $basedir );
		$check   = untrailingslashit( false !== $real ? $real : $basedir );
		$deny    = array_filter(
			array_map(
				static fn ( $p ) => untrailingslashit( (string) $p ),
				array( '/', ABSPATH, dirname( ABSPATH ), WP_CONTENT_DIR, (string) getenv( 'HOME' ) )
			)
		);
		if ( '' === $check || strlen( $check ) < 5 || in_array( $check, $deny, true ) ) {
			WP_CLI::warning( "Refusing to empty suspicious uploads path '{$basedir}'." );
			return;
		}
		if ( ! is_dir( $basedir ) ) {
			wp_mkdir_p( $basedir );
			return;
		}
		$removed = 0;
		foreach ( (array) @scandir( $basedir ) as $entry ) {
			if ( '.' === $entry || '..' === $entry || '' === $entry ) {
				continue;
			}
			$removed += SG_Seed_Images::rrm( $basedir . '/' . $entry );
		}
		WP_CLI::log( "    removed {$removed} files from {$basedir}" );
	}

	private function truncate( string $table ): void {
		global $wpdb;
		$wpdb->suppress_errors( true );
		$ok = $wpdb->query( "TRUNCATE TABLE `{$table}`" );
		$wpdb->suppress_errors( false );
		if ( false === $ok ) {
			$wpdb->query( "DELETE FROM `{$table}`" );
		}
	}

	private function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/* ------------------------------------------------------------------ */

	private function settings(): void {
		update_option( 'blogname', self::BLOGNAME );
		update_option( 'blogdescription', self::TAGLINE );
		update_option( 'timezone_string', self::TIMEZONE );
		update_option( 'gmt_offset', '' );
		update_option( 'default_comment_status', 'open' );
		update_option( 'comment_moderation', 0 );
		update_option( 'comment_previously_approved', 0 );
		update_option( 'thread_comments', 1 );
		update_option( 'thread_comments_depth', 5 );
		// A test site should never ping update services.
		update_option( 'ping_sites', '' );
		update_option( 'default_pingback_flag', 0 );

		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( self::PERMALINKS );
		WP_CLI::log( '    blogname, tagline, timezone, permalinks set' );
	}

	private function users_and_terms(): void {
		foreach ( self::USERS as $login => [ $name, $email, $bio ] ) {
			$id = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_pass'    => wp_generate_password( 32 ),
					'user_email'   => $email,
					'display_name' => $name,
					'nickname'     => $name,
					'description'  => $bio,
					'user_url'     => $this->home . '/about/',
					'role'         => 'author',
				)
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "User {$login}: " . $id->get_error_message() );
				continue;
			}
			update_user_meta( $id, 'sg_seeded', '1' );
			$this->users[ $login ] = (int) $id;
		}

		foreach ( self::CATEGORIES as $name => $description ) {
			$term = wp_insert_term( $name, 'category', array( 'description' => $description ) );
			if ( is_wp_error( $term ) ) {
				WP_CLI::warning( "Category {$name}: " . $term->get_error_message() );
				continue;
			}
			$this->cats[ $name ] = (int) $term['term_id'];
		}
		WP_CLI::log( sprintf( '    %d users, %d categories', count( $this->users ), count( $this->cats ) ) );
	}

	/* ------------------------------------------------------------------ */

	private function import_images(): void {
		$manifest_file = $this->dir . '/images/manifest.json';
		$manifest      = json_decode( (string) file_get_contents( $manifest_file ), true );
		if ( ! is_array( $manifest ) ) {
			WP_CLI::warning( "Could not read {$manifest_file}" );
			$manifest = array();
		}

		$real = 0;
		$fake = 0;
		foreach ( $manifest as $entry ) {
			$slug  = (string) $entry['slug'];
			$file  = (string) $entry['file'];
			$title = (string) ( $entry['title'] ?? $slug );
			$src   = $this->dir . '/images/' . $file;
			$data  = array(
				'post_title'   => $title,
				'post_excerpt' => (string) ( $entry['alt'] ?? '' ),
				'post_content' => 'Usage: ' . (string) ( $entry['usage'] ?? '' ),
			);
			if ( is_file( $src ) ) {
				$id = $this->images->import( $src, $file, 0, $data );
				++$real;
			} else {
				$tmp = $this->images->tmp_path( $file );
				if ( ! $this->images->placeholder( $title, $slug, (int) $entry['width'], (int) $entry['height'], $tmp, 'replace with seed/images/' . $file ) ) {
					WP_CLI::warning( "Could not generate placeholder for {$slug}" );
					continue;
				}
				$id = $this->images->import( $tmp, $file, 0, $data, false );
				++$fake;
			}
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "Image {$slug}: " . $id->get_error_message() );
				continue;
			}
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( (string) ( $entry['alt'] ?? $title ) ) );
			update_post_meta( $id, 'sg_image_slug', $slug );
			$this->remember_image( $slug, (int) $id, $title );
		}
		WP_CLI::log( "    manifest: {$real} real files, {$fake} placeholders" );

		$this->import_formats();
		$this->import_logo();
	}

	private function remember_image( string $slug, int $id, string $title ): void {
		$this->img[ $slug ] = array(
			'id'    => $id,
			'url'   => (string) wp_get_attachment_url( $id ),
			'title' => $title,
		);
	}

	/** HEIC/AVIF/WebP variants. Failures are an expected platform limit, never fatal. */
	private function import_formats(): void {
		$dir = $this->dir . '/images/formats';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$files = array_values(
			array_filter(
				(array) scandir( $dir ),
				static fn ( $f ) => in_array( strtolower( pathinfo( (string) $f, PATHINFO_EXTENSION ) ), array( 'webp', 'avif', 'heic', 'heif' ), true )
			)
		);
		sort( $files );
		foreach ( $files as $file ) {
			$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
			$slug = sanitize_title( pathinfo( $file, PATHINFO_FILENAME ) ) . '-' . $ext;
			try {
				$id = $this->images->import( $dir . '/' . $file, $file, 0, array( 'post_title' => "Format variant: {$file}" ) );
				if ( is_wp_error( $id ) ) {
					WP_CLI::warning( "Format variant {$file} not imported (expected platform limit): " . $id->get_error_message() );
					continue;
				}
				$meta  = wp_get_attachment_metadata( (int) $id );
				$sizes = is_array( $meta ) && isset( $meta['sizes'] ) ? count( $meta['sizes'] ) : 0;
				if ( ! is_array( $meta ) || empty( $meta['width'] ) ) {
					WP_CLI::warning( "Format variant {$file} imported as #{$id} but no image metadata (expected platform limit)." );
				} else {
					WP_CLI::log( "    format {$file} -> #{$id} ({$sizes} sizes, " . get_post_mime_type( (int) $id ) . ')' );
				}
				$this->remember_image( $slug, (int) $id, "Format variant: {$file}" );
			} catch ( Throwable $e ) {
				WP_CLI::warning( "Format variant {$file} failed (expected platform limit): " . $e->getMessage() );
			}
		}
	}

	private function import_logo(): void {
		$theme = wp_get_theme( self::THEME );
		$logo  = $theme->exists() ? $theme->get_stylesheet_directory() . '/assets/logo.png' : '';
		if ( '' !== $logo && is_file( $logo ) ) {
			$id = $this->images->import( $logo, 'shadowgov-logo.png', 0, array( 'post_title' => 'Shadow Government logo' ) );
		} else {
			$tmp = $this->images->tmp_path( 'shadowgov-logo.png' );
			$this->images->placeholder( 'SG LOGO', 'logo', 512, 512, $tmp );
			$id = $this->images->import( $tmp, 'shadowgov-logo.png', 0, array( 'post_title' => 'Shadow Government logo (placeholder)' ), false );
			WP_CLI::log( '    theme logo not found; using a placeholder' );
		}
		if ( is_wp_error( $id ) ) {
			WP_CLI::warning( 'Logo: ' . $id->get_error_message() );
			return;
		}
		update_post_meta( (int) $id, '_wp_attachment_image_alt', 'Shadow Government: eye-in-pyramid over a groundhog, stamped DOES NOT EXIST' );
		$this->remember_image( 'logo', (int) $id, 'Shadow Government logo' );
	}

	/* ------------------------------------------------------------------ */

	private function create_items(): void {
		foreach ( SG_Seed_Content::load_dir( $this->dir . '/content/pages' ) as $item ) {
			$meta = $item['meta'];
			$id   = wp_insert_post(
				wp_slash(
					array(
						'post_type'      => 'page',
						'post_title'     => $meta['title'],
						'post_name'      => $meta['slug'],
						'post_status'    => 'publish',
						'post_author'    => $this->admin_id,
						'menu_order'     => (int) ( $meta['order'] ?? 0 ),
						'comment_status' => 'closed',
						'ping_status'    => 'closed',
						'post_content'   => '',
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "Page {$meta['slug']}: " . $id->get_error_message() );
				continue;
			}
			$this->pages[ $meta['slug'] ] = (int) $id;
			$this->items[]                = $item + array(
				'type' => 'page',
				'id'   => (int) $id,
			);
		}

		foreach ( SG_Seed_Content::load_dir( $this->dir . '/content/posts' ) as $item ) {
			$meta            = $item['meta'];
			[ $local, $gmt ] = SG_Seed_Content::resolve_date( (string) ( $meta['date'] ?? 'now' ) );
			$author          = $this->users[ $meta['author'] ?? '' ] ?? $this->admin_id;
			$cats            = array();
			foreach ( (array) ( $meta['categories'] ?? array() ) as $name ) {
				if ( isset( $this->cats[ $name ] ) ) {
					$cats[] = $this->cats[ $name ];
				} else {
					WP_CLI::warning( "Unknown category '{$name}' in {$item['file']}" );
				}
			}
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'      => 'post',
						'post_title'     => $meta['title'],
						'post_name'      => $meta['slug'],
						'post_status'    => in_array( $meta['status'] ?? 'publish', array( 'publish', 'future', 'draft' ), true ) ? $meta['status'] : 'publish',
						'post_author'    => $author,
						'post_date'      => $local,
						'post_date_gmt'  => $gmt,
						'post_password'  => (string) ( $meta['password'] ?? '' ),
						'post_category'  => $cats,
						'tags_input'     => (array) ( $meta['tags'] ?? array() ),
						'comment_status' => 'open',
						'ping_status'    => 'closed',
						'post_content'   => '',
						'meta_input'     => array( 'sg_clearance' => (string) ( $meta['clearance'] ?? 'TOP SECRET' ) ),
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "Post {$meta['slug']}: " . $id->get_error_message() );
				continue;
			}
			if ( ! empty( $meta['sticky'] ) ) {
				stick_post( (int) $id );
			}
			$this->posts[ $meta['slug'] ] = (int) $id;
			$this->items[]                = $item + array(
				'type' => 'post',
				'id'   => (int) $id,
			);
		}
		WP_CLI::log( sprintf( '    %d pages, %d posts', count( $this->pages ), count( $this->posts ) ) );
	}

	private function dossiers(): void {
		$env    = getenv( 'SEED_DOSSIERS' );
		$count  = max( 0, false === $env || '' === $env ? 160 : (int) $env );
		$parent = $this->pages['redacted-archive'] ?? 0;
		$t      = microtime( true );
		for ( $n = 1; $n <= $count; $n++ ) {
			$file = sprintf( 'redacted-dossier-%03d.jpg', $n );
			$tmp  = $this->images->tmp_path( $file );
			if ( ! $this->images->dossier( $n, $tmp ) ) {
				WP_CLI::warning( "Dossier {$n}: render failed" );
				continue;
			}
			$id = $this->images->import(
				$tmp,
				$file,
				$parent,
				array(
					'post_title'   => sprintf( 'REDACTED DOSSIER #%03d', $n ),
					'post_excerpt' => 'Released in full. (Not in full.)',
				),
				false
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "Dossier {$n}: " . $id->get_error_message() );
				continue;
			}
			update_post_meta( (int) $id, '_wp_attachment_image_alt', sprintf( 'Redacted dossier page %03d', $n ) );
			$this->dossiers[] = (int) $id;
			if ( 0 === $n % 20 || $n === $count ) {
				WP_CLI::log( sprintf( '    %d/%d dossiers (%.1fs)', $n, $count, microtime( true ) - $t ) );
			}
		}
	}

	private function contact_form(): void {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			WP_CLI::warning( 'Contact Form 7 is not active; the Contact page will show a plain notice.' );
			$this->cf7_shortcode = '<p><em>The contact form is offline. Leave a note under a rock.</em></p>';
			return;
		}
		$form = WPCF7_ContactForm::get_template( array( 'title' => 'Shadow Government Tip Line' ) );
		$mail = $form->prop( 'mail' );
		if ( is_array( $mail ) ) {
			$mail['recipient'] = '[_site_admin_email]';
			$mail['subject']   = '[Tip Line] [your-subject]';
		}
		$form->set_properties( array( 'mail' => $mail ) );
		$id = $form->save();
		if ( ! $id ) {
			WP_CLI::warning( 'Could not save the Contact Form 7 form.' );
			return;
		}
		$saved               = WPCF7_ContactForm::get_instance( $id );
		$this->cf7_shortcode = $saved ? $saved->shortcode() : sprintf( '[contact-form-7 id="%d"]', $id );
		WP_CLI::log( "    form #{$id}: {$this->cf7_shortcode}" );
	}

	private function fill_content(): void {
		$map = array(
			'home'            => $this->home,
			'http_home'       => $this->http_home,
			'cf7_shortcode'   => $this->cf7_shortcode,
			'dossier_gallery' => SG_Seed_Content::gallery_block( $this->dossiers ),
		);
		foreach ( $this->img as $slug => $att ) {
			$map[ 'img:' . $slug ]    = $att['url'];
			$map[ 'img_id:' . $slug ] = (string) $att['id'];
		}
		foreach ( $this->pages as $slug => $id ) {
			$map[ 'page:' . $slug ] = (string) get_permalink( $id );
		}
		foreach ( $this->posts as $slug => $id ) {
			$map[ 'post:' . $slug ] = (string) get_permalink( $id );
		}

		foreach ( $this->items as $item ) {
			$content = SG_Seed_Content::replace_tokens( $item['body'], $map, $item['file'] );
			$result  = wp_update_post(
				wp_slash(
					array(
						'ID'           => $item['id'],
						'post_content' => $content,
					)
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( "Content for {$item['file']}: " . $result->get_error_message() );
				continue;
			}
			$featured = (string) ( $item['meta']['featured'] ?? '' );
			if ( '' !== $featured ) {
				if ( isset( $this->img[ $featured ] ) ) {
					set_post_thumbnail( $item['id'], $this->img[ $featured ]['id'] );
				} else {
					WP_CLI::warning( "Unknown featured image '{$featured}' in {$item['file']}" );
				}
			}
		}
		WP_CLI::log( sprintf( '    %d items filled (%d tokens available)', count( $this->items ), count( $map ) ) );
	}

	private function comments(): void {
		$total = 0;
		foreach ( $this->items as $item ) {
			$comments = (array) ( $item['meta']['comments'] ?? array() );
			if ( 'post' !== $item['type'] || array() === $comments ) {
				continue;
			}
			$post   = get_post( $item['id'] );
			$base   = strtotime( $post->post_date_gmt . ' UTC' );
			$offset = 0;
			$total += $this->insert_comments( $item['id'], $comments, 0, $base, $offset );
		}
		WP_CLI::log( "    {$total} comments" );
	}

	/** @param list<array<string, mixed>> $comments */
	private function insert_comments( int $post_id, array $comments, int $parent, int $base, int &$offset ): int {
		$by_name = array();
		foreach ( self::USERS as $login => [ $name, $email ] ) {
			$by_name[ $name ] = array( $this->users[ $login ] ?? 0, $email );
		}
		$count = 0;
		foreach ( $comments as $c ) {
			$offset += 97; // Minutes between comments.
			$author  = (string) ( $c['author'] ?? 'Anonymous' );
			$gmt     = gmdate( 'Y-m-d H:i:s', $base + $offset * 60 );
			$user    = $by_name[ $author ] ?? array( 0, '' );
			$email   = (string) ( $c['email'] ?? ( '' !== $user[1] ? $user[1] : 'reader-' . substr( md5( $author ), 0, 8 ) . '@example.com' ) );
			$id      = wp_insert_comment(
				wp_slash(
					array(
						'comment_post_ID'      => $post_id,
						'comment_author'       => $author,
						'comment_author_email' => $email,
						'comment_author_url'   => '',
						'comment_author_IP'    => '127.0.0.1',
						'comment_agent'        => 'ShadowGov seed',
						'comment_content'      => (string) ( $c['content'] ?? '' ),
						'comment_parent'       => $parent,
						'comment_approved'     => 1,
						'comment_type'         => 'comment',
						'user_id'              => $user[0],
						'comment_date_gmt'     => $gmt,
						'comment_date'         => get_date_from_gmt( $gmt ),
					)
				)
			);
			if ( ! $id ) {
				WP_CLI::warning( "Comment by {$author} on #{$post_id} failed" );
				continue;
			}
			++$count;
			if ( ! empty( $c['replies'] ) && is_array( $c['replies'] ) ) {
				$count += $this->insert_comments( $post_id, $c['replies'], (int) $id, $base, $offset );
			}
		}
		return $count;
	}

	/* ------------------------------------------------------------------ */

	private function reading_and_menus(): void {
		foreach ( $this->items as $item ) {
			if ( ! empty( $item['meta']['front_page'] ) ) {
				update_option( 'show_on_front', 'page' );
				update_option( 'page_on_front', $item['id'] );
			}
			if ( ! empty( $item['meta']['privacy_page'] ) ) {
				update_option( 'wp_page_for_privacy_policy', $item['id'] );
			}
		}

		// Shared definition for the classic menu and the navigation block.
		$entries = array();
		foreach ( array( 'about' => 'About', 'evidence-locker' => 'Evidence Locker', 'redacted-archive' => 'Redacted Archive', 'report-a-sighting' => 'Report a Sighting', 'contact' => 'Contact' ) as $slug => $label ) {
			if ( isset( $this->pages[ $slug ] ) ) {
				$entries[] = array( 'page', $label, $this->pages[ $slug ] );
			}
		}
		foreach ( array( 'Punxsutawney Psyop', 'Weather Control' ) as $name ) {
			if ( isset( $this->cats[ $name ] ) ) {
				$entries[] = array( 'category', $name, $this->cats[ $name ] );
			}
		}
		$entries[] = array( 'custom', 'Tip Line 🦫', $this->home . '/report-a-sighting/#tip-line' );
		$entries[] = array( 'custom', "Phil's Manual", $this->home . '/phil' );
		$entries[] = array( 'custom', 'Archive (http mirror)', $this->http_home . '/redacted-archive/' );

		// Classic menu (serialized nav_menu_locations coverage).
		$menu_id = wp_create_nav_menu( 'Primary' );
		if ( is_wp_error( $menu_id ) ) {
			WP_CLI::warning( 'Menu: ' . $menu_id->get_error_message() );
		} else {
			$this->menu_id = (int) $menu_id;
			$position      = 0;
			foreach ( $entries as [ $type, $label, $target ] ) {
				$args = array(
					'menu-item-title'    => $label,
					'menu-item-status'   => 'publish',
					'menu-item-position' => ++$position,
				);
				if ( 'page' === $type ) {
					$args += array(
						'menu-item-type'      => 'post_type',
						'menu-item-object'    => 'page',
						'menu-item-object-id' => $target,
					);
				} elseif ( 'category' === $type ) {
					$args += array(
						'menu-item-type'      => 'taxonomy',
						'menu-item-object'    => 'category',
						'menu-item-object-id' => $target,
					);
				} else {
					$args += array(
						'menu-item-type' => 'custom',
						'menu-item-url'  => $target,
					);
				}
				wp_update_nav_menu_item( $this->menu_id, 0, wp_slash( $args ) );
			}
		}

		// Block theme navigation (the header's navigation block uses the newest wp_navigation post).
		$blocks = array();
		foreach ( $entries as [ $type, $label, $target ] ) {
			if ( 'page' === $type ) {
				$attrs = array(
					'label' => $label,
					'type'  => 'page',
					'id'    => $target,
					'url'   => get_permalink( $target ),
					'kind'  => 'post-type',
				);
			} elseif ( 'category' === $type ) {
				$attrs = array(
					'label' => $label,
					'type'  => 'category',
					'id'    => $target,
					'url'   => get_term_link( $target, 'category' ),
					'kind'  => 'taxonomy',
				);
			} else {
				$attrs = array(
					'label'          => $label,
					'url'            => $target,
					'kind'           => 'custom',
					'isTopLevelLink' => true,
				);
			}
			$blocks[] = array(
				'blockName'    => 'core/navigation-link',
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			);
		}
		$nav_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_navigation',
					'post_title'   => 'Primary',
					'post_name'    => 'primary',
					'post_status'  => 'publish',
					'post_content' => serialize_blocks( $blocks ),
				)
			),
			true
		);
		if ( is_wp_error( $nav_id ) ) {
			WP_CLI::warning( 'wp_navigation: ' . $nav_id->get_error_message() );
		}
		WP_CLI::log( sprintf( '    front page set, menu #%d and wp_navigation #%d with %d items', $this->menu_id, is_wp_error( $nav_id ) ? 0 : $nav_id, count( $entries ) ) );
	}

	private function options(): void {
		$evidence = array();
		foreach ( array( 'phil-animatronic-xray', 'phil-thermal', 'redacted-memo', 'shadow-probability-chart', 'fur-sample-evidence', 'dossier-cover', 'phil-thermal-webp', 'phil-thermal-avif', 'phil-thermal-heic' ) as $slug ) {
			if ( isset( $this->img[ $slug ] ) ) {
				$evidence[] = $this->img[ $slug ]['url'];
			}
		}
		foreach ( array_slice( $this->dossiers, 0, 5 ) as $id ) {
			$evidence[] = (string) wp_get_attachment_url( $id );
		}

		update_option(
			'sg_settings',
			array(
				'tip_line_url'        => $this->home . '/report-a-sighting/',
				'evidence_urls'       => $evidence,
				'evidence_locker_url' => isset( $this->pages['evidence-locker'] ) ? get_permalink( $this->pages['evidence-locker'] ) : '',
				'hq_url'              => $this->home . '/',
				'mirror_url'          => $this->http_home . '/',
				'canonical_url'       => 'https://shadowgovernment.fyi/',
				'logo_url'            => $this->img['logo']['url'] ?? '',
				'threat_level'        => 'severe',
				'motto'               => 'Trust no rodent 🦫',
			)
		);
		// Default flags: slashes escaped (https:\/\/...), as plugins commonly store JSON.
		update_option( 'sg_evidence_json', wp_json_encode( $evidence ) );

		update_option(
			'widget_block',
			array(
				2              => array(
					'content' => "<!-- wp:paragraph -->\n<p>🦫 Tip line: <a href=\"{$this->home}/report-a-sighting/\">report a sighting</a>. Mirror: <a href=\"{$this->http_home}/\">{$this->http_home}/</a></p>\n<!-- /wp:paragraph -->",
				),
				'_multiwidget' => 1,
			)
		);

		$mods = get_option( 'theme_mods_' . self::THEME, array() );
		$mods = is_array( $mods ) ? $mods : array();
		$mods = array_merge(
			$mods,
			array(
				'custom_logo'        => $this->img['logo']['id'] ?? 0,
				'sg_banner_url'      => $this->img['hero-burrow-surveillance']['url'] ?? $this->home . '/',
				'nav_menu_locations' => array( 'primary' => $this->menu_id ),
			)
		);
		update_option( 'theme_mods_' . self::THEME, $mods );
		if ( get_stylesheet() !== self::THEME ) {
			WP_CLI::warning( 'Active theme is ' . get_stylesheet() . ', not ' . self::THEME . '; theme mods were written to theme_mods_' . self::THEME . ' anyway.' );
		}
		WP_CLI::log( sprintf( '    sg_settings (%d evidence URLs), sg_evidence_json, widget_block, theme_mods_%s', count( $evidence ), self::THEME ) );
	}

	private function elementor(): void {
		$id = $this->pages['evidence-locker'] ?? 0;
		if ( ! $id ) {
			return;
		}
		$version = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.25.0';
		$builder = new SG_Seed_Elementor();
		$archive = isset( $this->pages['redacted-archive'] ) ? (string) get_permalink( $this->pages['redacted-archive'] ) : $this->home . '/';
		$data    = $builder->build( $this->img, $this->home, $archive );

		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_template_type', 'wp-page' );
		update_post_meta( $id, '_elementor_version', $version );
		update_post_meta( $id, '_wp_page_template', 'default' );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			WP_CLI::warning( 'Elementor is not active; Evidence Locker meta written, fallback content will render.' );
		}
		WP_CLI::log( "    page #{$id} (_elementor_version {$version})" );
	}

	private function redirection(): void {
		global $wpdb;
		if ( ! class_exists( 'Red_Item' ) || ! class_exists( 'Red_Group' ) ) {
			WP_CLI::warning( 'Redirection is not active; skipping redirect rules.' );
			return;
		}
		if ( ! $this->table_exists( $wpdb->prefix . 'redirection_items' ) ) {
			WP_CLI::warning( 'Redirection tables are missing (run `wp redirection database install`); skipping.' );
			return;
		}
		$group = Red_Group::create( self::REDIR_GROUP, 1 );
		if ( ! $group ) {
			WP_CLI::warning( 'Could not create the Redirection group.' );
			return;
		}
		$rules = array();
		if ( isset( $this->posts['animatronic-phil'] ) ) {
			$rules[] = array( '/phil', 'url', 301, (string) get_permalink( $this->posts['animatronic-phil'] ), 'Phil is an animatronic' );
		}
		if ( isset( $this->pages['about'] ) ) {
			$rules[] = array( '/truth', 'url', 302, (string) get_permalink( $this->pages['about'] ), 'The truth' );
		}
		$rules[] = array( '/groundhog-day', 'error', 410, '', 'Groundhog Day is gone' );

		$made = 0;
		foreach ( $rules as [ $source, $type, $code, $target, $title ] ) {
			$details = array(
				'url'         => $source,
				'match_type'  => 'url',
				'action_type' => $type,
				'action_code' => $code,
				'group_id'    => $group->get_id(),
				'title'       => $title,
				'action_data' => 'url' === $type ? array( 'url' => $target ) : array(),
			);
			$result  = Red_Item::create( $details );
			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( "Redirect {$source}: " . $result->get_error_message() );
				continue;
			}
			++$made;
		}
		WP_CLI::log( "    {$made} rules in group '" . self::REDIR_GROUP . "'" );
	}

	private function sightings(): void {
		global $wpdb;
		if ( ! function_exists( 'burrow_watch_insert_sighting' ) ) {
			WP_CLI::warning( 'burrow-watch is not active; skipping sightings.' );
			return;
		}
		// Contract entry point first; fall back to the installer class directly.
		$run = WP_CLI::runcommand(
			'burrow-watch install',
			array(
				'launch'     => false,
				'exit_error' => false,
				'return'     => 'all',
			)
		);
		if ( 0 !== (int) ( $run->return_code ?? 1 ) && class_exists( '\BurrowWatch\Installer' ) ) {
			\BurrowWatch\Installer::install();
		}
		$wpdb->suppress_errors( true );
		foreach ( array( 'sg_sightings', 'sg_sighting_counts' ) as $table ) {
			$this->truncate( $wpdb->prefix . $table );
		}
		$wpdb->suppress_errors( false );

		$locations = array(
			'Punxsutawney, PA 🦫', 'Gobbler’s Knob (behind the stump)', 'Zürich, Schweiz 🇨🇭', 'Berchtesgaden — Murmeltierweg',
			'東京都渋谷区 🗼', '大阪・梅田の地下', 'Huesca, España — Pirineos', 'Ciudad de México 🌮', 'Montréal, Québec ❄️',
			'Reykjavík 🇮🇸', 'Kraków, Polska', 'São Paulo 🇧🇷', 'Wiarton, ON (rival unit)', 'Area 51 snack bar 🛸', 'Erie, PA — Presque Isle',
		);
		$descriptions = array(
			'Saw a "groundhog" eat clover. No clover went missing. 🍀',
			'Warm hole in the yard, humming in B-flat. 🕳️',
			'Acorn said "hello?" when I picked it up. 🌰',
			'Man in a top hat bought exactly one can of 3-in-1 oil. 🎩',
			'Weather balloon with a rodent-shaped payload. 🛸',
			'Marmot turned its head 90° with an audible whir. 👁️',
			'Das Murmeltier pfiff in perfektem C-Dur. Verdächtig.',
			'グラウンドホッグを見たと思ったけど、たぶんロボットでした。',
			'La marmota tenía una etiqueta de precio. ¡Oferta!',
			'Thermal camera shows no heat except a rectangle. 🔥',
		);
		mt_srand( 4242 );
		$ok = 0;
		for ( $i = 1; $i <= 40; $i++ ) {
			$result = burrow_watch_insert_sighting(
				array(
					'location'       => $locations[ ( $i * 7 ) % count( $locations ) ],
					'description'    => $descriptions[ ( $i * 3 ) % count( $descriptions ) ],
					'reporter_email' => sprintf( 'witness%02d@example.com', $i ),
					'threat_level'   => mt_rand( 1, 5 ),
					'reported_at'    => gmdate( 'Y-m-d H:i:s', time() - ( 41 - $i ) * 86400 + mt_rand( 0, 3600 ) ),
				)
			);
			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( "Sighting {$i}: " . $result->get_error_message() );
				continue;
			}
			++$ok;
		}
		WP_CLI::log( "    {$ok} sightings inserted" );
	}
}
