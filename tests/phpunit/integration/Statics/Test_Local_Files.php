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
