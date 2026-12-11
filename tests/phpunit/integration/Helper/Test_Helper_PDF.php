<?php

declare( strict_types=1 );

namespace GFPDF\Helper;

use Exception;
use GFPDF\Tests\Concerns\AccessesPrivateState;
use GFPDF\Tests\Concerns\CopiesFontFixtures;
use GFPDF\Tests\Concerns\CreatesLegacyTemplates;
use GFPDF\Tests\Concerns\SpawnsPhpProcesses;
use GFPDF\Tests\Concerns\UsesLockableTmpLocation;
use GFPDF\Helper\Mpdf\On_Demand_Font_File_Finder;
use GFPDF\Model\Model_Font_Downloader;
use GFPDF\Tests\Integration\TestCase;
use GFPDF_Vendor\Monolog\Handler\TestHandler;
use GFPDF_Vendor\Monolog\Logger;
use GFPDF_Vendor\Mpdf\Fonts\FontFileFinder;
use GFPDF_Vendor\Mpdf\Mpdf as MpdfCore;
use GPDFAPI;

/**
 * @group   helper
 * @group   pdf
 */
class Test_Helper_PDF extends TestCase {

	use AccessesPrivateState;
	use CopiesFontFixtures;
	use CreatesLegacyTemplates;
	use SpawnsPhpProcesses;
	use UsesLockableTmpLocation;

	/** mPDF's backupSubsFont on a site with no language font */
	private const SUBSTITUTES = [ 'arimo', 'gfpdf-dejavu-symbols', 'dejavusanscondensed', 'freesans', 'garuda', 'khmeros', 'padaukbook', 'kaputaunicode', 'abyssinicasil', 'sun-exta' ];

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		static::load_fixtures( [ 'gravityform-1' ], [ 'gravityform-1' ] );
		static::copy_test_fonts();
	}

	public static function tear_down_after_class(): void {
		static::remove_test_fonts();
		parent::tear_down_after_class();
	}

	private Helper_PDF $pdf;

	private array $server;

	public function set_up(): void {
		parent::set_up();

		$this->server = $_SERVER;

		global $gfpdf;

		$entry    = $this->entry( 'gravityform-1' );
		$settings = [
			'template'    => 'zadani',
			'pdf_size'    => 'A4',
			'orientation' => 'portrait',
			'format'      => 'standard',
			'security'    => 'No',
			'rtl'         => 'No',
			'font'        => 'dejavusans',
			'font_size'   => 9,
			'font_colour' => '#000',
		];

		$this->pdf = new Helper_PDF(
			$entry,
			$settings,
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);
	}

	public function tear_down(): void {
		$_SERVER = $this->server;
		remove_all_filters( 'gfpdf_send_inline_pdf_headers' );
		$this->restore_tmp_location();
		$this->remove_font_fixtures();

		parent::tear_down();
	}

	public function test_set_and_get_output_type(): void {
		$this->pdf->set_output_type( 'SAVE' );
		$this->assertSame( 'SAVE', $this->pdf->get_output_type() );

		$this->pdf->set_output_type( 'display' );
		$this->assertSame( 'DISPLAY', $this->pdf->get_output_type() );

		$this->pdf->set_output_type( 'download' );
		$this->assertSame( 'DOWNLOAD', $this->pdf->get_output_type() );
	}

	public function test_set_output_type_throws_for_invalid_type(): void {
		$this->expectException( Exception::class );
		$this->pdf->set_output_type( 'STREAM' );
	}

	public function test_a_native_cli_runtime_does_not_need_inline_pdf_headers(): void {
		if ( stripos( php_uname( 'm' ), 'wasm' ) !== false ) {
			$this->markTestSkipped( 'The suite is running on php-wasm' );
		}

		$this->assertFalse( $this->invoke_private( $this->pdf, 'needs_inline_pdf_headers' ) );
	}

	public function test_playground_needs_inline_pdf_headers(): void {
		$_SERVER['SERVER_SOFTWARE'] = 'PHP.wasm';

		$this->assertTrue( $this->invoke_private( $this->pdf, 'needs_inline_pdf_headers' ) );
	}

	public function test_the_inline_header_filter_can_opt_out_on_playground(): void {
		$_SERVER['SERVER_SOFTWARE'] = 'PHP.wasm';
		add_filter( 'gfpdf_send_inline_pdf_headers', '__return_false' );

		$this->assertFalse( $this->invoke_private( $this->pdf, 'needs_inline_pdf_headers' ) );
	}

	public function test_the_inline_header_filter_can_opt_in_other_runtimes(): void {
		add_filter( 'gfpdf_send_inline_pdf_headers', '__return_true' );

		$this->assertTrue( $this->invoke_private( $this->pdf, 'needs_inline_pdf_headers' ) );
	}

	public function test_set_and_get_filename(): void {
		$this->pdf->set_filename( 'my-document' );
		$this->assertSame( 'my-document.pdf', $this->pdf->get_filename() );

		$this->pdf->set_filename( 'invoice.pdf' );
		$this->assertSame( 'invoice.pdf', $this->pdf->get_filename() );
	}

	public function test_get_path_returns_trailingslash_string(): void {
		$path = $this->pdf->get_path();

		$this->assertNotEmpty( $path );
		$this->assertSame( '/', substr( $path, -1 ) );
	}

	public function test_get_full_pdf_path_concatenates_path_and_filename(): void {
		$this->pdf->set_filename( 'test-concat' );
		$full = $this->pdf->get_full_pdf_path();

		$this->assertStringEndsWith( 'test-concat.pdf', $full );
		$this->assertStringStartsWith( $this->pdf->get_path(), $full );
	}

	public function test_set_print_dialog_throws_for_non_boolean(): void {
		$this->expectException( Exception::class );
		$this->pdf->set_print_dialog( 1 );
	}

	public function test_get_entry_returns_the_injected_entry(): void {
		$entry  = $this->entry( 'gravityform-1' );
		$result = $this->pdf->get_entry();

		$this->assertSame( $entry['id'], $result['id'] );
	}

	public function test_get_settings_returns_injected_settings(): void {
		$settings = $this->pdf->get_settings();

		$this->assertArrayHasKey( 'template', $settings );
		$this->assertSame( 'A4', $settings['pdf_size'] );
	}

	public function test_set_template_resolves_path_for_zadani(): void {
		$this->pdf->set_template();

		$path = $this->pdf->get_template_path();

		$this->assertNotEmpty( $path );
		$this->assertStringEndsWith( 'zadani.php', $path );
		$this->assertFileExists( $path );
	}

	/**
	 * A v3 template is refused rather than included, since the Gravity Forms scaffolding its boilerplate guards on
	 * is gone: it would return early, and mPDF would write a blank PDF the caller reads as a success
	 */
	public function test_set_template_refuses_a_legacy_template(): void {
		global $gfpdf;

		$path = $this->create_legacy_template();

		$pdf = new Helper_PDF(
			$this->entry( 'gravityform-1' ),
			array_merge( $this->pdf->get_settings(), [ 'template' => 'my-legacy-template' ] ),
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		try {
			$this->expectException( Exception::class );
			$this->expectExceptionMessage( 'is a legacy (v3) template' );

			$pdf->set_template();
		} finally {
			$this->delete_legacy_templates( $path );
		}
	}

	public function test_init_constructs_mpdf_object_for_save_output(): void {
		$this->pdf->set_output_type( 'SAVE' );

		$this->pdf->init();

		$this->assertInstanceOf( \GFPDF\Helper\Mpdf\Mpdf::class, $this->pdf->get_pdf_class() );
	}

	public function test_init_limits_mpdf_to_the_allowed_local_folders() {
		$config = [];
		add_filter(
			'gfpdf_mpdf_class_config',
			function ( $settings ) use ( &$config ) {
				$config = $settings;

				return $settings;
			}
		);

		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( \GFPDF\Statics\Local_Files::get_allowed_folders(), $config['allowedLocalPaths'] );
	}

	public function test_init_allows_the_entry_upload_folders_outside_the_web_root() {
		global $gfpdf;

		$entry = [
			'id'      => random_int( 100000, 999999 ),
			'form_id' => $this->entry( 'gravityform-1' )['form_id'],
			'1'       => 'http://example.org/qa-gf-out/one.png',
		];
		$form  = [
			'id'     => $entry['form_id'],
			'fields' => [ new \GF_Field_FileUpload( [ 'id' => 1 ] ) ],
		];
		gform_update_meta( $entry['id'], \GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $entry['1'] ), [ 'path' => '/srv/gf-out', 'url' => 'http://example.org/qa-gf-out' ], 1 );

		$config = [];
		add_filter(
			'gfpdf_current_form_object',
			function () use ( $form ) {
				return $form;
			}
		);
		add_filter(
			'gfpdf_mpdf_class_config',
			function ( $settings ) use ( &$config ) {
				$config = $settings;

				return $settings;
			}
		);

		$pdf = new Helper_PDF( $entry, $this->get_private( $this->pdf, 'settings' ), $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log );
		$pdf->set_output_type( 'SAVE' );
		$pdf->init();

		$this->assertSame( '/srv/gf-out/', end( $config['allowedLocalPaths'] ) );
	}

	public function test_mpdf_finds_fonts_with_the_on_demand_finder() {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$finder = $this->get_private( $this->pdf->get_pdf_class(), 'fontFileFinder', MpdfCore::class );

		$this->assertInstanceOf( On_Demand_Font_File_Finder::class, $finder );
		$this->assertSame( 'DejaVuSans.ttf', $this->get_private( $finder, 'default_font_file' ) );

		/* The bundled fonts' directory arrives through gfpdf_mpdf_class_config */
		$this->assertSame(
			[ GPDFAPI::get_data_class()->template_font_location, PDF_PLUGIN_DIR . 'fonts/' ],
			$this->get_private( $finder, 'directories', FontFileFinder::class )
		);
	}

	/**
	 * @dataProvider provider_broken_mpdf_filters
	 *
	 * @param mixed $junk
	 */
	public function test_a_filter_that_breaks_the_mpdf_config_or_container_is_ignored( string $filter, $junk ) {
		global $gfpdf;

		$return_junk = static function () use ( $junk ) {
			return $junk;
		};
		add_filter( $filter, $return_junk, PHP_INT_MAX );

		$log = new TestHandler();
		$gfpdf->log->pushHandler( $log );
		try {
			$this->pdf->set_output_type( 'SAVE' );
			$this->pdf->init();
		} finally {
			$gfpdf->log->popHandler();
		}

		$this->assertInstanceOf( On_Demand_Font_File_Finder::class, $this->get_private( $this->pdf->get_pdf_class(), 'fontFileFinder', MpdfCore::class ) );
		$this->assertTrue(
			$log->hasRecordThatPasses(
				static function ( $record ) use ( $filter ) {
					return $record['message'] === "The $filter filter did not return an array, so it was ignored";
				},
				Logger::ERROR
			)
		);
	}

	public function provider_broken_mpdf_filters(): array {
		return [
			'config: null'      => [ 'gfpdf_mpdf_class_config', null ],
			'config: a string'  => [ 'gfpdf_mpdf_class_config', 'config' ],
			'container: false'  => [ 'gfpdf_mpdf_class_container', false ],
			'container: object' => [ 'gfpdf_mpdf_class_container', new \stdClass() ],
		];
	}

	public function test_mpdf_finds_fonts_with_the_injected_downloader() {
		global $gfpdf;

		$finder     = null;
		$downloader = $this->createMock( Model_Font_Downloader::class );
		$downloader->expects( $this->once() )
			->method( 'get_font_file_finder' )
			->willReturnCallback(
				function ( array $config ) use ( $downloader, &$finder ) {
					$finder = new On_Demand_Font_File_Finder( $config['fontDir'], $downloader, '' );

					return $finder;
				}
			);

		$pdf = new Helper_PDF( $this->entry( 'gravityform-1' ), $this->get_private( $this->pdf, 'settings' ), $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log, $downloader );
		$pdf->set_output_type( 'SAVE' );
		$pdf->init();

		$this->assertSame( $finder, $this->get_private( $pdf->get_pdf_class(), 'fontFileFinder', MpdfCore::class ) );
	}

	public function test_mpdf_substitutes_from_arimo_the_symbols_and_the_core_substitutes() {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( self::SUBSTITUTES, $this->pdf->get_pdf_class()->backupSubsFont );
	}

	public function test_mpdf_does_not_substitute_from_the_pdfs_own_font() {
		$this->set_private( $this->pdf, 'settings', array_merge( $this->get_private( $this->pdf, 'settings' ), [ 'font' => 'arimo' ] ) );
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( 'arimo', $this->pdf->get_pdf_class()->default_font );
		$this->assertSame( array_slice( self::SUBSTITUTES, 1 ), $this->pdf->get_pdf_class()->backupSubsFont );
	}

	public function test_mpdf_falls_back_to_sun_extb_whether_or_not_it_is_on_disk() {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( 'sun-extb', $this->pdf->get_pdf_class()->backupSIPFont );
		$this->assertSame( 'sun-extb', $this->pdf->get_pdf_class()->fontdata['sun-exta']['sip-ext'] );
	}

	public function test_a_substitution_list_from_the_config_filter_is_kept() {
		add_filter(
			'gfpdf_mpdf_class_config',
			static function ( $config ) {
				$config['backupSubsFont'] = [ 'freeserif' ];

				return $config;
			}
		);

		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( [ 'freeserif' ], $this->pdf->get_pdf_class()->backupSubsFont );
	}

	public function test_an_add_on_can_replace_the_font_finder() {
		$finder  = new FontFileFinder( [ GPDFAPI::get_data_class()->template_font_location ] );
		$replace = static function ( $services ) use ( $finder ) {
			$services['fontFileFinder'] = $finder;

			return $services;
		};
		add_filter( 'gfpdf_mpdf_class_container', $replace );

		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( $finder, $this->get_private( $this->pdf->get_pdf_class(), 'fontFileFinder', MpdfCore::class ) );
	}

	public function test_mpdf_starts_in_the_pdfs_font(): void {
		$config  = [];
		$capture = static function ( $mpdf_config ) use ( &$config ) {
			$config = $mpdf_config;

			return $mpdf_config;
		};
		add_filter( 'gfpdf_mpdf_class_config', $capture, PHP_INT_MAX );

		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( 'dejavusans', $config['default_font'] );
		$this->assertSame( 'dejavusans', $this->pdf->get_pdf_class()->default_font );
	}

	public function test_mpdf_renders_arimo_from_the_bundled_faces() {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$mpdf = $this->pdf->get_pdf_class();
		$mpdf->WriteHTML( '<p style="font-family: arimo">Arimo</p>' );

		$this->assertSame( 'gfpdf-Arimo-Regular.ttf', basename( $mpdf->fonts['arimo']['ttffile'] ) );
	}

	public function test_init_recreates_a_deleted_tmp_folder_with_its_protection(): void {
		$data = $this->gfpdf()->data;

		/* A tmp folder that doesn't exist yet stands in for one deleted since the last cleanup */
		$this->use_lockable_tmp_location();
		$tmp                     = $data->template_tmp_location;
		$data->mpdf_tmp_location = untrailingslashit( $tmp );

		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertFileExists( $tmp . '.htaccess' );
		$this->assertFileExists( $tmp . 'index.html' );
		$this->assertFileExists( $tmp . 'mpdf/ttfontdata/index.html' );
	}

	public function test_generate_returns_pdf_binary_for_save_output(): void {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();
		$this->pdf->render_html( [ 'settings' => $this->pdf->get_settings() ], '<p>Generated PDF body</p>' );

		$binary = $this->pdf->generate();

		$this->assertIsString( $binary );
		$this->assertNotEmpty( $binary );
		$this->assertStringStartsWith( '%PDF-', $binary );
	}

	public function test_render_html_runs_with_the_pdf_entry_as_the_signing_context(): void {
		$trust    = \GPDFAPI::get_mvc_class( 'Model_Signed_Url_Trust' );
		$entry_id  = (int) $this->pdf->get_entry()['id'];
		$rendering = null;
		$capture   = function ( $html ) use ( $trust, $entry_id, &$rendering ) {
			$rendering = $trust->is_rendering_entry( $entry_id );

			return $html;
		};

		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		add_filter( 'gfpdf_pdf_html_output', $capture );
		$this->pdf->render_html( [ 'settings' => $this->pdf->get_settings() ], '<p>Body</p>' );
		remove_filter( 'gfpdf_pdf_html_output', $capture );

		$this->assertTrue( $rendering );
		$this->assertFalse( $trust->is_rendering_pdf() );
	}

	public function test_save_pdf_writes_binary_to_disk_at_expected_path(): void {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->set_filename( 'test-helper-pdf-save-' . uniqid() );
		$this->pdf->init();
		$this->pdf->render_html( [ 'settings' => $this->pdf->get_settings() ], '<p>Saved PDF body</p>' );

		$path = $this->pdf->save_pdf( $this->pdf->generate() );

		try {
			$this->assertFileExists( $path );
			$this->assertSame( $this->pdf->get_full_pdf_path(), $path );
			$this->assertStringStartsWith( '%PDF-', file_get_contents( $path ) );
		} finally {
			@unlink( $path );
		}
	}

	public function test_save_pdf_leaves_no_temporary_file(): void {
		$this->use_scratch_path( 'atomic' );

		$path = $this->pdf->save_pdf( '%PDF-1.4 body' );

		try {
			$this->assertSame( '%PDF-1.4 body', file_get_contents( $path ) );
			$this->assertSame( [], glob( $this->pdf->get_path() . '*.tmp' ) );
		} finally {
			$this->gfpdf()->misc->rmdir( $this->pdf->get_path() );
		}
	}

	public function test_save_pdf_rejects_empty_output(): void {
		$this->use_scratch_path( 'empty' );

		try {
			$this->pdf->save_pdf( '' );
			$this->fail( 'An empty PDF should not be saved' );
		} catch ( Exception $e ) {
			$this->assertFileDoesNotExist( $this->pdf->get_full_pdf_path() );
		}
	}

	public function test_save_pdf_removes_the_temporary_file_when_the_rename_fails(): void {
		$this->use_scratch_path( 'blocked' );

		/* A non-empty directory where the PDF should go makes the rename fail */
		wp_mkdir_p( $this->pdf->get_full_pdf_path() . '/child' );

		try {
			$this->pdf->save_pdf( '%PDF-1.4 body' );
			$this->fail( 'A failed rename should throw' );
		} catch ( Exception $e ) {
			$this->assertStringContainsString( 'Could not save PDF', $e->getMessage() );
			$this->assertSame( [], glob( $this->pdf->get_path() . '*.tmp' ) );
		} finally {
			$this->gfpdf()->misc->rmdir( $this->pdf->get_path() );
		}
	}

	/**
	 * @group slow
	 */
	public function test_a_concurrent_writer_never_leaves_a_torn_pdf(): void {
		$this->use_lockable_tmp_location();
		$this->use_scratch_path( 'rival-writers' );

		$mine   = '%PDF-' . str_repeat( 'A', 2 * MB_IN_BYTES );
		$theirs = $this->pdf->save_pdf( '%PDF-' . str_repeat( 'B', 3 * MB_IN_BYTES ) ) . '.source';
		rename( $this->pdf->get_full_pdf_path(), $theirs );

		/* The same stage-and-rename save_pdf() does */
		$script = '$end = microtime( true ) + $argv[3];'
			. 'while ( microtime( true ) < $end ) {'
			. '$tmp = $argv[1] . "." . uniqid( "", true ) . ".tmp";'
			. 'if ( copy( $argv[2], $tmp ) ) { rename( $tmp, $argv[1] ); } elseif ( is_file( $tmp ) ) { unlink( $tmp ); }'
			. '}';

		try {
			$writer = $this->spawn_php( $script, [ $this->pdf->get_full_pdf_path(), $theirs, '1' ] );
			$end    = microtime( true ) + 1;

			while ( microtime( true ) < $end ) {
				$this->pdf->save_pdf( $mine );
			}

			proc_close( $writer );

			$this->assertContains( md5_file( $this->pdf->get_full_pdf_path() ), [ md5( $mine ), md5_file( $theirs ) ] );
			$this->assertSame( [], glob( $this->pdf->get_path() . '*.tmp' ) );
		} finally {
			$this->gfpdf()->misc->rmdir( $this->pdf->get_path() );
		}
	}

	/**
	 * @group slow
	 */
	public function test_a_reader_never_sees_a_partial_pdf(): void {
		$this->use_lockable_tmp_location();
		$this->use_scratch_path( 'read-during-write' );

		$pdfs   = [ '%PDF-' . str_repeat( 'A', 2 * MB_IN_BYTES ), '%PDF-' . str_repeat( 'B', 3 * MB_IN_BYTES ) ];
		$file   = $this->pdf->save_pdf( $pdfs[0] );
		$result = $this->pdf->get_path() . 'reads.txt';

		$script = '$end = microtime( true ) + $argv[2]; $good = 0; $bad = 0;'
			. 'while ( microtime( true ) < $end ) {'
			. '$pdf = @file_get_contents( $argv[1] ); if ( $pdf === false ) { continue; }'
			. 'in_array( md5( $pdf ), [ $argv[3], $argv[4] ], true ) ? $good++ : $bad++;'
			. '}'
			. 'file_put_contents( $argv[5], "$good $bad" );';

		try {
			$reader = $this->spawn_php( $script, [ $file, '1', md5( $pdfs[0] ), md5( $pdfs[1] ), $result ] );

			for ( $i = 1; proc_get_status( $reader )['running']; $i++ ) {
				$this->pdf->save_pdf( $pdfs[ $i % 2 ] );
			}

			proc_close( $reader );

			[ $good, $bad ] = array_map( 'intval', explode( ' ', (string) file_get_contents( $result ) ) );

			$this->assertSame( 0, $bad, 'A read came back part-written' );
			$this->assertGreaterThan( 50, $good, 'Too few reads landed to say anything about the race' );
		} finally {
			$this->gfpdf()->misc->rmdir( $this->pdf->get_path() );
		}
	}

	public function test_is_cache_path(): void {
		$this->assertTrue( $this->pdf->is_cache_path() );
		$this->assertStringContainsString( '/cache/', $this->pdf->get_path() );

		$this->pdf->set_path( get_temp_dir() );
		$this->assertFalse( $this->pdf->is_cache_path() );

		$this->pdf->set_path();
		$this->assertTrue( $this->pdf->is_cache_path() );
	}

	public function test_set_path_uses_a_one_off_path_when_the_cache_key_cannot_be_built(): void {
		global $gfpdf;

		$settings              = $this->pdf->get_settings();
		$settings['font_size'] = INF;

		$pdf1 = new Helper_PDF( $this->pdf->get_entry(), $settings, $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log );
		$pdf2 = new Helper_PDF( $this->pdf->get_entry(), $settings, $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log );

		$this->assertFalse( $pdf1->is_cache_path() );
		$this->assertStringContainsString( '/uncached/', $pdf1->get_path() );
		$this->assertNotSame( $pdf1->get_path(), $pdf2->get_path() );
	}

	public function test_set_creator_overrides_default_value(): void {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->pdf->set_creator( 'Custom Creator' );

		$this->assertSame( 'Custom Creator', $this->pdf->get_pdf_class()->creator );
	}

	public function test_get_pdf_class_returns_the_mpdf_instance_set_js_writes_to(): void {
		$this->pdf->set_output_type( 'SAVE' );
		$this->pdf->init();

		$this->assertSame( $this->get_private( $this->pdf, 'mpdf' ), $this->pdf->get_pdf_class() );

		$this->pdf->set_JS( 'this.print();' );
		$this->assertSame( 'this.print();', $this->pdf->get_pdf_class()->js );
	}

	private function use_scratch_path( string $filename ): void {
		$this->pdf->set_path( $this->gfpdf()->data->template_tmp_location . 'test-save-' . uniqid() );
		$this->pdf->set_filename( $filename );
	}
}
