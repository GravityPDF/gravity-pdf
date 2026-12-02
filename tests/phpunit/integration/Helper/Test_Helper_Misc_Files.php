<?php

declare( strict_types=1 );

namespace GFPDF\Helper;

use GFPDF\Tests\Integration\TestCase;
use WP_Error;

/**
 * @group helper-misc
 */
class Test_Helper_Misc_Files extends TestCase {

	public Helper_Misc $misc;

	private string $tmp;

	public function set_up(): void {
		global $gfpdf;
		parent::set_up();
		$this->misc = new Helper_Misc( $gfpdf->log, $gfpdf->gform, $gfpdf->data );
		$this->tmp  = $gfpdf->data->template_tmp_location . 'misc-files-' . wp_generate_password( 8, false ) . '/'; /* rmdir() only deletes our own folders */
	}

	public function tear_down(): void {
		if ( is_dir( $this->tmp ) ) {
			$this->misc->rmdir( $this->tmp );
		}
		parent::tear_down();
	}

	public function test_copyr_copies_a_folder_tree_into_a_new_destination() {
		wp_mkdir_p( $this->tmp . 'source/nested/deeper' );
		wp_mkdir_p( $this->tmp . 'source/empty' );
		file_put_contents( $this->tmp . 'source/top.txt', 'top' );
		file_put_contents( $this->tmp . 'source/nested/deeper/inner.txt', 'inner' );

		/* The destination is concatenated with each relative path, so it needs its trailing slash */
		$this->assertTrue( $this->misc->copyr( $this->tmp . 'source', $this->tmp . 'destination/' ) );

		$this->assertStringEqualsFile( $this->tmp . 'destination/top.txt', 'top' );
		$this->assertStringEqualsFile( $this->tmp . 'destination/nested/deeper/inner.txt', 'inner' );
		$this->assertDirectoryExists( $this->tmp . 'destination/empty' );
	}

	public function test_copyr_overwrites_files_and_keeps_extra_ones_in_an_existing_destination() {
		wp_mkdir_p( $this->tmp . 'source' );
		wp_mkdir_p( $this->tmp . 'destination' );
		file_put_contents( $this->tmp . 'source/file.txt', 'new' );
		file_put_contents( $this->tmp . 'destination/file.txt', 'old' );
		file_put_contents( $this->tmp . 'destination/extra.txt', 'extra' );

		$this->assertTrue( $this->misc->copyr( $this->tmp . 'source', $this->tmp . 'destination/' ) );

		$this->assertStringEqualsFile( $this->tmp . 'destination/file.txt', 'new' );
		$this->assertStringEqualsFile( $this->tmp . 'destination/extra.txt', 'extra' );
	}

	public function test_copyr_returns_an_error_when_the_destination_cannot_be_created() {
		wp_mkdir_p( $this->tmp . 'source' );
		file_put_contents( $this->tmp . 'blocker', '' );

		$result = $this->misc->copyr( $this->tmp . 'source', $this->tmp . 'blocker/destination/' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'recursion_copy_problem', $result->get_error_code() );
	}

	public function test_copyr_returns_an_error_when_the_source_is_missing() {
		$result = $this->misc->copyr( $this->tmp . 'missing', $this->tmp . 'destination/' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'recursion_copy_problem', $result->get_error_code() );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_create_mpdf_cache_folders() {
		$cache = \GPDFAPI::get_data_class()->mpdf_tmp_location . '/mpdf';

		wp_mkdir_p( $cache );
		$this->misc->rmdir( $cache );
		$this->assertDirectoryDoesNotExist( $cache );

		$this->misc->create_mpdf_cache_folders();
		$this->assertDirectoryExists( $cache . '/ttfontdata' );

		/* Folders that already exist are left as they are */
		touch( $cache . '/ttfontdata/dejavusans.mtx.json' );
		$this->misc->create_mpdf_cache_folders();
		$this->assertFileExists( $cache . '/ttfontdata/dejavusans.mtx.json' );

		unlink( $cache . '/ttfontdata/dejavusans.mtx.json' );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_get_tmp_locations() {
		$data = \GPDFAPI::get_data_class();

		/* mPDF's tempDir is the tmp folder by default, so it isn't listed twice */
		$this->assertSame( [ $data->template_tmp_location ], $this->misc->get_tmp_locations() );

		$mpdf_tmp_location       = $data->mpdf_tmp_location;
		$data->mpdf_tmp_location = '/srv/pdf-tmp';

		$outside = $this->misc->get_tmp_locations();

		/* Only the cache is mPDF's, so a parent of tmp/ lists the cache beside it, not the parent */
		$data->mpdf_tmp_location = dirname( $data->template_tmp_location );

		$parent = $this->misc->get_tmp_locations();

		/* A Windows-style path to tmp/ is still inside it */
		$data->mpdf_tmp_location = str_replace( '/', '\\', $data->template_tmp_location ) . 'mpdf';

		$windows = $this->misc->get_tmp_locations();

		$data->mpdf_tmp_location = $mpdf_tmp_location;

		$this->assertSame( [ $data->template_tmp_location, '/srv/pdf-tmp/mpdf' ], $outside );
		$this->assertSame( [ $data->template_tmp_location, dirname( $data->template_tmp_location ) . '/mpdf' ], $parent );
		$this->assertSame( [ $data->template_tmp_location ], $windows );
	}

	public function test_rmdir_refuses_a_folder_sharing_the_name_prefix() {
		global $gfpdf;

		$sibling = untrailingslashit( $gfpdf->data->template_location ) . '-sibling';
		wp_mkdir_p( $sibling );

		try {
			$this->assertInstanceOf( \WP_Error::class, $this->misc->rmdir( $sibling ) );
		} finally {
			rmdir( $sibling );
		}
	}

	/**
	 * @since 6.18.0
	 */
	public function test_rmdir_only_deletes_the_mpdf_cache_of_a_folder_outside_tmp() {
		$data   = \GPDFAPI::get_data_class();
		$saved  = $data->mpdf_tmp_location;
		$folder = get_temp_dir() . 'gfpdf-mpdf-' . wp_generate_password( 8, false );

		wp_mkdir_p( $folder . '/mpdf/ttfontdata' );
		wp_mkdir_p( $folder . '/other-app' );
		$data->mpdf_tmp_location = $folder;

		try {
			$this->assertInstanceOf( WP_Error::class, $this->misc->rmdir( $folder . '/other-app' ) );
			$this->assertDirectoryExists( $folder . '/other-app' );

			$this->assertTrue( $this->misc->rmdir( $folder . '/mpdf/ttfontdata' ) );
			$this->assertDirectoryDoesNotExist( $folder . '/mpdf/ttfontdata' );
		} finally {
			$data->mpdf_tmp_location = $saved;
			@rmdir( $folder . '/other-app' ); //phpcs:ignore
			@rmdir( $folder . '/mpdf/ttfontdata' ); //phpcs:ignore
			@rmdir( $folder . '/mpdf' ); //phpcs:ignore
			@rmdir( $folder ); //phpcs:ignore
		}
	}

	/**
	 * @since 6.18.0
	 */
	public function test_is_directory_writable() {
		wp_mkdir_p( $this->tmp );

		$this->assertTrue( $this->misc->is_directory_writable( $this->tmp ) );
		$this->assertSame( [], glob( $this->tmp . '.gfpdf-write-test-*' ) );

		$this->assertFalse( $this->misc->is_directory_writable( $this->tmp . 'does-not-exist' ) );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_create_folder_adds_an_index_to_every_folder_it_makes() {
		file_put_contents( $this->tmp . '../blocker', '' );

		$this->assertTrue( $this->misc->create_folder( $this->tmp . 'a/b' ) );
		$this->assertDirectoryExists( $this->tmp . 'a/b' );
		$this->assertFileExists( $this->tmp . 'index.html' );
		$this->assertFileExists( $this->tmp . 'a/index.html' );
		$this->assertFileExists( $this->tmp . 'a/b/index.html' );

		/* An existing folder is left alone */
		wp_delete_file( $this->tmp . 'a/b/index.html' );
		$this->assertTrue( $this->misc->create_folder( $this->tmp . 'a/b/' ) );
		$this->assertFileDoesNotExist( $this->tmp . 'a/b/index.html' );

		$this->assertFalse( $this->misc->create_folder( $this->tmp . '../blocker/sub' ) );
		wp_delete_file( $this->tmp . '../blocker' );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_create_folder_protects_a_recreated_tmp_folder() {
		$tmp = \GPDFAPI::get_data_class()->template_tmp_location;

		$this->misc->rmdir( $tmp );

		$this->assertTrue( $this->misc->create_folder( $tmp . 'f00d1234/' ) );
		$this->assertDirectoryExists( $tmp . 'f00d1234' );
		$this->assertFileExists( $tmp . 'index.html' );
		$this->assertStringEqualsFile( $tmp . '.htaccess', \GFPDF\Model\Model_Install::TMP_HTACCESS );

		/* A folder that already existed is left to the installer */
		wp_delete_file( $tmp . '.htaccess' );
		$this->assertTrue( $this->misc->create_folder( $tmp . 'f00d1234/' ) );
		$this->assertFileDoesNotExist( $tmp . '.htaccess' );

		/* A new folder in tmp restores it */
		$this->assertTrue( $this->misc->create_folder( $tmp . 'f00d5678/' ) );
		$this->assertStringEqualsFile( $tmp . '.htaccess', \GFPDF\Model\Model_Install::TMP_HTACCESS );

		$this->misc->rmdir( $tmp . 'f00d1234' );
		$this->misc->rmdir( $tmp . 'f00d5678' );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_create_folder_protects_a_tmp_folder_recreated_as_a_parent() {
		$tmp = \GPDFAPI::get_data_class()->template_tmp_location;

		$this->misc->rmdir( $tmp );

		$this->assertTrue( $this->misc->create_folder( $tmp . 'mpdf/ttfontdata' ) );
		$this->assertDirectoryExists( $tmp . 'mpdf/ttfontdata' );
		$this->assertFileExists( $tmp . 'index.html' );
		$this->assertFileExists( $tmp . 'mpdf/index.html' );
		$this->assertStringEqualsFile( $tmp . '.htaccess', \GFPDF\Model\Model_Install::TMP_HTACCESS );
	}

	/**
	 * @dataProvider provider_convert_path_to_url
	 *
	 * @param string|false $expected
	 */
	public function test_convert_path_to_url( string $path, $expected ) {
		$this->assertSame( $expected, $this->misc->convert_path_to_url( $path ) );
	}

	public function provider_convert_path_to_url(): array {
		$uploads = wp_upload_dir();

		return [
			'empty'               => [ '', '' ],
			'whitespace'          => [ '  ', '  ' ],
			'uploads'             => [ $uploads['basedir'] . '/2026/file.pdf', $uploads['baseurl'] . '/2026/file.pdf' ],
			'wp-content'          => [ WP_CONTENT_DIR . '/plugins/file.php', WP_CONTENT_URL . '/plugins/file.php' ],
			'outside the install' => [ '/somewhere/else/file.pdf', false ],
		];
	}
}
