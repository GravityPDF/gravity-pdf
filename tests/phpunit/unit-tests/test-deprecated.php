<?php

namespace GFPDF\Tests;

use PDF_Common;
use PDFRender;
use WP_UnitTestCase;

/**
 * Test Gravity PDF deprecated classes / methods / functions
 *
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       4.0
 */

/**
 * Test all deprecated functionality
 *
 * @since 4.0
 * @group deprecated
 */
class Test_Deprecated extends WP_UnitTestCase {
	/**
	 * Ensure all deprecated classes have appropriate fallbacks
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_deprecated
	 */
	public function test_deprecated( $class ) {
		$this->assertTrue( class_exists( $class ) );
	}

	/**
	 * Test we have appropriate deprecated classes frm our v3 version
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function provider_deprecated() {
		return [
			[ 'GFPDF_Core' ],
			[ 'PDFGenerator' ],
			[ 'GFPDF_Settings' ],
			[ 'GFPDF_Core_Model' ],
			[ 'GFPDF_Settings_Model' ],
			[ 'GFPDFE_DATA' ],
			[ 'GFPDF_InstallUpdater' ],
			[ 'GFPDF_Notices' ],
			[ 'PDF_Common' ],
			[ 'GFPDFEntryDetail' ],
			[ 'PDF_Generator' ],
		];
	}

	/**
	 * Check our v3 constants have been defined
	 *
	 * @since 4.0
	 */
	public function test_constants() {
		global $gfpdf;

		$this->assertTrue( defined( 'PDF_SAVE_LOCATION' ) );
		$this->assertTrue( defined( 'PDF_FONT_LOCATION' ) );
		$this->assertTrue( defined( 'PDF_TEMPLATE_LOCATION' ) );
		$this->assertTrue( defined( 'PDF_TEMPLATE_URL_LOCATION' ) );

		$this->assertEquals( $gfpdf->data->template_tmp_location, PDF_SAVE_LOCATION );
		$this->assertEquals( $gfpdf->data->template_font_location, PDF_FONT_LOCATION );

		if ( is_multisite() ) {
			$this->assertEquals( $gfpdf->data->multisite_template_location, PDF_TEMPLATE_LOCATION );
			$this->assertEquals( $gfpdf->data->multisite_template_location_url, PDF_TEMPLATE_URL_LOCATION );
		} else {
			$this->assertEquals( $gfpdf->data->template_location, PDF_TEMPLATE_LOCATION );
			$this->assertEquals( $gfpdf->data->template_location_url, PDF_TEMPLATE_URL_LOCATION );
		}
	}

	/**
	 * Test the PDFRender::savePDF() method
	 *
	 * @since 4.0
	 */
	public function test_render_save_pdf() {
		global $gfpdf;

		$this->setExpectedDeprecated( 'PDFRender::savePDF' );

		$render = new PDFRender();
		$render->savePDF( 'testing', 'mydocument.pdf', 20 );

		$this->assertFileExists( $gfpdf->data->template_tmp_location . '20/mydocument.pdf' );
		$this->assertEquals( 'testing', file_get_contents( $gfpdf->data->template_tmp_location . '20/mydocument.pdf' ) );

		/* cleanup directory */
		$gfpdf->misc->rmdir( $gfpdf->data->template_tmp_location . '20' );

	}

	/**
	 * Test the PDFRender::prepare_ids function
	 *
	 * @since 4.0
	 */
	public function test_render_prepare_ids() {
		unset( $GLOBALS['lead_ids'] );

		$render  = new PDFRender();
		$form_id = $render->prepare_ids( 'fid', '', '', '', '', '', [], [ 'lead_ids' => 'lead IDs' ] );

		$this->assertEquals( 'fid', $form_id );
		$this->assertEquals( 'lead IDs', $GLOBALS['lead_ids'] );
	}

	/**
	 * Test PDF_Common::get_ids()
	 *
	 * @since 4.0
	 */
	public function test_common_get_ids() {
		$this->setExpectedDeprecated( 'PDF_Common::get_ids' );

		$GLOBALS['form_id'] = '20';
		$_GET['lid']        = '20,21,23';

		$this->assertTrue( PDF_Common::get_ids() );

		unset( $GLOBALS['form_id'] );
		$this->assertFalse( PDF_Common::get_ids() );
	}

	/**
	 * Test PDF_Common::get_pdf_filename()
	 *
	 * @since 4.0
	 */
	public function test_common_get_pdf_filename() {
		$this->setExpectedDeprecated( 'PDF_Common::get_pdf_filename' );

		$this->assertEquals( 'form-50-entry-2091.pdf', PDF_Common::get_pdf_filename( 50, 2091 ) );
	}

	public function test_deprecated_mpdf_uses_the_plugin_http_client_and_hides_its_version() {
		$this->setExpectedDeprecated( 'mPDF::__construct' );

		$pdf = new \mPDF( 'c' );

		$wrapped = new \ReflectionProperty( \mPDF::class, 'mpdf' );
		$http    = new \ReflectionProperty( \GFPDF_Vendor\Mpdf\Mpdf::class, 'httpClient' );
		if ( PHP_VERSION_ID < 80100 ) {
			$wrapped->setAccessible( true );
			$http->setAccessible( true );
		}

		$this->assertInstanceOf( \GFPDF\Helper\Mpdf\Request::class, $http->getValue( $wrapped->getValue( $pdf ) ) );
		$this->assertFalse( $pdf->exposeVersion );
	}

	public function test_deprecated_mpdf_gives_the_http_client_a_logger() {
		$this->setExpectedDeprecated( 'mPDF::__construct' );

		$pdf = new \mPDF( 'c' );

		$wrapped = new \ReflectionProperty( \mPDF::class, 'mpdf' );
		$http    = new \ReflectionProperty( \GFPDF_Vendor\Mpdf\Mpdf::class, 'httpClient' );
		$logger  = new \ReflectionProperty( \GFPDF\Helper\Mpdf\Request::class, 'logger' );
		if ( PHP_VERSION_ID < 80100 ) {
			$wrapped->setAccessible( true );
			$http->setAccessible( true );
			$logger->setAccessible( true );
		}

		$this->assertInstanceOf( \GFPDF_Vendor\Psr\Log\LoggerInterface::class, $logger->getValue( $http->getValue( $wrapped->getValue( $pdf ) ) ) );
	}

	public function test_get_ids_ignores_an_array_parameter() {
		$this->setExpectedDeprecated( 'PDF_Common::get_ids' );

		$_GET['fid'] = 1;
		$_GET['lid'] = [ '1,2' ];

		$this->assertFalse( PDF_Common::get_ids() );
	}
}
