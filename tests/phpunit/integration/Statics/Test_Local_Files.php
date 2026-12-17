<?php

declare( strict_types=1 );

namespace GFPDF\Statics;

use GFPDF\Helper\Helper_Misc;
use GFPDF\Tests\Integration\TestCase;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * @group statics
 */
class Test_Local_Files extends TestCase {

	public Helper_Misc $misc;

	public function set_up(): void {
		global $gfpdf;
		parent::set_up();
		$this->misc = new Helper_Misc( $gfpdf->log, $gfpdf->gform, $gfpdf->data );
	}

	public function test_convert_url_to_path_finds_files_in_allowed_folders() {
		$this->assertSame( PDF_PLUGIN_DIR . 'src/assets/images/cap-paws-sitting.png', $this->misc->convert_url_to_path( PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png' ) );

		$upload = wp_upload_dir();
		$file   = $upload['path'] . '/gfpdf-' . uniqid() . '.png';
		touch( $file );

		try {
			$this->assertSame( $file, $this->misc->convert_url_to_path( $upload['url'] . '/' . wp_basename( $file ) ) );
		} finally {
			unlink( $file );
		}
	}

	public function test_convert_url_to_path_ignores_a_scheme_differing_from_the_request() {
		$path = PDF_PLUGIN_DIR . 'src/assets/images/cap-paws-sitting.png';
		$url  = PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png';

		foreach ( [ 'http', 'https' ] as $scheme ) {
			$this->assertSame( $path, $this->misc->convert_url_to_path( set_url_scheme( $url, $scheme ) ), $scheme );
		}

		$upload = wp_upload_dir();
		$file   = $upload['path'] . '/gfpdf-' . uniqid() . '.png';
		touch( $file );

		try {
			$this->assertSame( $file, $this->misc->convert_url_to_path( set_url_scheme( $upload['url'], 'https' ) . '/' . wp_basename( $file ) ) );
		} finally {
			unlink( $file );
		}
	}

	public function test_convert_entry_upload_url_to_path_ignores_a_scheme_differing_from_the_upload_folder() {
		$dir      = get_temp_dir() . 'gfpdf-gf-scheme-' . uniqid();
		$file     = $dir . '/image.png';
		$url      = 'http://example.org/qa-gf-scheme/image.png';
		$entry_id = random_int( 100000, 999999 );
		wp_mkdir_p( $dir );
		touch( $file );

		gform_update_meta(
			$entry_id,
			\GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $url ),
			[
				'path' => $dir,
				'url'  => 'https://example.org/qa-gf-scheme',
			],
			1
		);

		try {
			if ( Local_Files::is_allowed( $dir ) ) {
				$this->markTestSkipped( 'The temp folder is inside an allowed folder' );
			}

			$this->assertSame( $file, $this->misc->convert_entry_upload_url_to_path( $url, $entry_id ) );
		} finally {
			unlink( $file );
			rmdir( $dir );
		}
	}

	public function test_convert_url_to_path_refuses_files_outside_allowed_folders() {
		$upload = wp_upload_dir();
		$dir    = get_temp_dir() . 'gfpdf-outside-' . uniqid();
		$file   = $dir . '/image.png';
		wp_mkdir_p( $dir );
		touch( $file );
		$link = $upload['basedir'] . '/gfpdf-link-' . uniqid() . '.png';
		symlink( $file, $link );

		try {
			if ( Local_Files::is_allowed( $dir ) ) {
				$this->markTestSkipped( 'The temp folder is inside an allowed folder' );
			}

			$this->assertFalse( $this->misc->convert_url_to_path( $file ) );

			$this->assertFalse( $this->misc->convert_url_to_path( $upload['baseurl'] . '/' . str_repeat( '../', 20 ) . ltrim( $file, '/' ) ) );

			/* A symlink inside an allowed folder may point anywhere, e.g. a Composer-installed plugin */
			$this->assertSame( $link, $this->misc->convert_url_to_path( $upload['baseurl'] . '/' . wp_basename( $link ) ) );

			add_filter(
				'gfpdf_allowed_local_folders',
				function ( $folders ) use ( $dir ) {
					return array_merge( $folders, [ $dir, [ 'nested' ], null, '' ] );
				}
			);

			$this->assertSame( $file, $this->misc->convert_url_to_path( $file ) );
		} finally {
			unlink( $link );
			unlink( $file );
			rmdir( $dir );
		}
	}

	public function test_convert_entry_upload_url_to_path_maps_the_gravity_forms_upload_folder() {
		$dir      = get_temp_dir() . 'gfpdf-gf-out-' . uniqid();
		$file     = $dir . '/image.png';
		$outside  = get_temp_dir() . 'gfpdf-gf-outside-' . uniqid() . '.png';
		$url      = 'http://example.org/qa-gf-out/image.png';
		$entry_id = random_int( 100000, 999999 );
		wp_mkdir_p( $dir );
		touch( $file );
		touch( $outside );

		gform_update_meta(
			$entry_id,
			\GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $url ),
			[
				'path' => $dir,
				'url'  => 'http://example.org/qa-gf-out',
			],
			1
		);

		try {
			if ( Local_Files::is_allowed( $dir ) ) {
				$this->markTestSkipped( 'The temp folder is inside an allowed folder' );
			}

			$this->assertFalse( $this->misc->convert_url_to_path( $url ) );
			$this->assertSame( $file, $this->misc->convert_entry_upload_url_to_path( $url, $entry_id ) );
			$this->assertFalse( $this->misc->convert_entry_upload_url_to_path( 'http://example.org/qa-gf-out/../' . wp_basename( $outside ), $entry_id ) );

			/* Other files still map through the usual folders */
			$plugin_file = PDF_PLUGIN_DIR . 'src/assets/images/cap-paws-sitting.png';
			$this->assertSame( $plugin_file, $this->misc->convert_entry_upload_url_to_path( PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png', $entry_id ) );
		} finally {
			unlink( $outside );
			unlink( $file );
			rmdir( $dir );
		}
	}

	public function test_get_file_upload_root_reads_the_entry_meta() {
		$url      = 'http://example.org/qa-gf-out/image.png';
		$entry_id = random_int( 100000, 999999 );
		$meta_key = \GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $url );

		$this->assertNull( Local_Files::get_file_upload_root( $url, 0 ) );

		gform_update_meta( $entry_id, $meta_key, [ 'path' => '/srv/gf', 'url' => 'http://example.org/qa-gf-out' ], 1 );
		$this->assertSame(
			[
				'url'  => 'http://example.org/qa-gf-out/',
				'path' => '/srv/gf/',
			],
			Local_Files::get_file_upload_root( $url, $entry_id )
		);

		gform_update_meta( $entry_id, $meta_key, [ 'path' => '', 'url' => 'http://example.org/qa-gf-out' ], 1 );
		$this->assertNull( Local_Files::get_file_upload_root( $url, $entry_id ) );
	}

	public function test_get_entry_upload_folders_returns_the_recorded_folders_not_already_allowed() {
		$entry_id = random_int( 100000, 999999 );
		$base     = 'http://example.org/qa-gf-out/';
		$uploads  = wp_upload_dir()['basedir'] . '/gravity_forms/qa';
		$recorded = [
			'one.png'    => '/srv/gf-out',
			'two.png'    => '/srv/gf-out',
			'three.png'  => '/srv/gf-other',
			'inside.png' => $uploads,
		];

		/* unrecorded.png has no upload record, so Gravity Forms falls back to its own folder inside uploads */
		foreach ( $recorded as $file => $path ) {
			gform_update_meta( $entry_id, \GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $base . $file ), [ 'path' => $path, 'url' => $base ], 1 );
		}

		$form  = [
			'id'     => 1,
			'fields' => [
				new \GF_Field_FileUpload( [ 'id' => 1 ] ),
				new \GF_Field_FileUpload( [ 'id' => 2, 'multipleFiles' => true ] ),
				new \GF_Field_Text( [ 'id' => 3 ] ),
			],
		];
		$entry = [
			'id' => $entry_id,
			'1'  => $base . 'one.png',
			'2'  => wp_json_encode( [ $base . 'two.png', $base . 'three.png', $base . 'inside.png', $base . 'unrecorded.png', 'not a url' ] ),
			'3'  => 'http://example.org/qa-gf-text/four.png',
		];

		$this->assertSame( [ '/srv/gf-out/', '/srv/gf-other/' ], Local_Files::get_entry_upload_folders( $form, $entry ) );
		$this->assertSame( [], Local_Files::get_entry_upload_folders( $form, [ 'id' => 0 ] + $entry ) );
		$this->assertSame( [], Local_Files::get_entry_upload_folders( [], $entry ) );
	}

	public function test_get_entry_upload_folders_includes_image_hopper_fields() {
		$entry_id = random_int( 100000, 999999 );
		$url      = 'http://example.org/qa-gf-out/hopper.png';
		$hopper   = new class( [ 'id' => 1 ] ) extends \GF_Field_FileUpload {
			public $type = 'image_hopper';
		};
		gform_update_meta( $entry_id, \GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $url ), [ 'path' => '/srv/gf-hopper', 'url' => 'http://example.org/qa-gf-out' ], 1 );

		$this->assertSame( [ '/srv/gf-hopper/' ], Local_Files::get_entry_upload_folders( [ 'fields' => [ $hopper ] ], [ 'id' => $entry_id, '1' => wp_json_encode( [ $url ] ) ] ) );
	}

	public function test_convert_url_to_path_never_stats_a_stream_wrapper() {
		stream_wrapper_register( 'gfpdftest', Recording_Stream_Wrapper::class );
		Recording_Stream_Wrapper::$stats = [];

		try {
			$this->assertFalse( $this->misc->convert_url_to_path( 'gfpdftest://host/image.png' ) );
			$this->assertSame( [], Recording_Stream_Wrapper::$stats );
		} finally {
			stream_wrapper_unregister( 'gfpdftest' );
		}
	}

	public function test_convert_url_to_path_follows_a_symlinked_uploads_folder() {
		$dir  = get_temp_dir() . 'gfpdf-uploads-' . uniqid();
		$link = get_temp_dir() . 'gfpdf-uploads-link-' . uniqid();
		wp_mkdir_p( $dir );
		touch( $dir . '/image.png' );
		symlink( $dir, $link );

		$filter = function ( $upload ) use ( $link ) {
			$upload['basedir'] = $link;
			$upload['baseurl'] = 'http://example.org/uploads';

			return $upload;
		};
		add_filter( 'upload_dir', $filter );

		try {
			$this->assertSame( $link . '/image.png', $this->misc->convert_url_to_path( 'http://example.org/uploads/image.png' ) );
		} finally {
			remove_filter( 'upload_dir', $filter );
			unlink( $link );
			unlink( $dir . '/image.png' );
			rmdir( $dir );
		}
	}

	/**
	 * @testWith [""]
	 *           ["/"]
	 */
	public function test_allowed_folders_include_the_site_root_above_a_wordpress_subdirectory( $home_suffix ) {
		$root = trailingslashit( dirname( wp_normalize_path( ABSPATH ) ) );
		$this->assertNotContains( $root, Local_Files::get_allowed_folders() );

		$home = get_option( 'home' );
		add_filter(
			'pre_option_home',
			function () use ( $home, $home_suffix ) {
				return $home . $home_suffix;
			}
		);
		add_filter(
			'pre_option_siteurl',
			function () use ( $home ) {
				return $home . '/' . wp_basename( ABSPATH );
			}
		);

		$this->assertContains( $root, Local_Files::get_allowed_folders() );
	}

	public function test_is_allowed_only_accepts_parent_segments_it_can_resolve() {
		$uploads = wp_upload_dir()['basedir'];

		$this->assertFalse( Local_Files::is_allowed( $uploads . '/../../../missing/../image.png' ) );
		$this->assertTrue( Local_Files::is_allowed( PDF_PLUGIN_DIR . 'src/../src/assets/images/cap-paws-sitting.png' ) );
		$this->assertTrue( Local_Files::is_allowed( $uploads . '/missing/image.png' ) );
	}

	public function test_is_in_folder_ignores_a_folder_sharing_the_name_prefix() {
		$dir = get_temp_dir() . 'gfpdf-folder-' . uniqid();
		wp_mkdir_p( $dir . '-sibling' );
		wp_mkdir_p( $dir );
		touch( $dir . '-sibling/file.php' );

		try {
			$this->assertFalse( Local_Files::is_in_folder( false, $dir ) );
			$this->assertFalse( Local_Files::is_in_folder( realpath( $dir . '-sibling/file.php' ), $dir ) );
			$this->assertTrue( Local_Files::is_in_folder( realpath( $dir . '-sibling/file.php' ), $dir . '-sibling/' ) );
		} finally {
			unlink( $dir . '-sibling/file.php' );
			rmdir( $dir . '-sibling' );
			rmdir( $dir );
		}
	}
}

/* Records each path PHP stats through it */
class Recording_Stream_Wrapper {
	/** @var resource|null */
	public $context;

	/** @var string[] */
	public static $stats = [];

	public function url_stat( $path, $flags ) {
		self::$stats[] = $path;

		return false;
	}
}
