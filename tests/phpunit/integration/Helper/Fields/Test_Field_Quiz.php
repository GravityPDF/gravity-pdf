<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Fields;

use GFPDF\Statics\Local_Files;
use GFPDF\Tests\Integration\TestCase;

/**
 * @group   helper
 * @group   fields
 */
class Test_Field_Quiz extends TestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		static::load_fixtures( [ 'all-form-fields' ], [ 'all-form-fields' ] );
	}


	protected function quiz_field_by_id( int $field_id ): \GF_Field {
		$form = $this->form( 'all-form-fields' );

		foreach ( $form['fields'] as $field ) {
			if ( (int) $field->id === $field_id ) {
				return $field;
			}
		}

		$this->fail( "Quiz field {$field_id} not found in all-form-fields fixture." );
	}

	public function test_value_returns_matching_choice_text_for_single_answer() {
		$form  = $this->form( 'all-form-fields' );
		$entry = $this->entry( 'all-form-fields' );

		$gf_field  = $this->quiz_field_by_id( 24 );
		$pdf_field = new Field_Quiz( $gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );

		$value = $pdf_field->value();

		$this->assertIsArray( $value );
		$this->assertSame( 'Quiz Dropdown - Second Choice', $value['text'] );
	}

	public function test_value_returns_empty_array_when_no_entry_match() {
		$form      = $this->form( 'all-form-fields' );
		$gf_field  = $this->quiz_field_by_id( 24 );
		$entry     = [ 'id' => 0, 'form_id' => $form['id'] ];
		$pdf_field = new Field_Quiz( $gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );

		$this->assertSame( [], $pdf_field->value() );
	}

	public function test_value_includes_correctness_flag() {
		$form  = $this->form( 'all-form-fields' );
		$entry = $this->entry( 'all-form-fields' );

		$gf_field  = $this->quiz_field_by_id( 24 );
		$pdf_field = new Field_Quiz( $gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );

		$value = $pdf_field->value();

		$this->assertArrayHasKey( 'isCorrect', $value );
		$this->assertArrayHasKey( 'weight', $value );
	}

	public function test_html_loads_local_icon_from_disk() {
		$upload = wp_upload_dir();
		$icon   = '/gravityformsquiz-' . uniqid() . '.png';
		$path   = $upload['basedir'] . $icon;
		touch( $path );

		try {
			$html = $this->html_with_icon( $upload['baseurl'] . $icon );
		} finally {
			unlink( $path );
		}

		$this->assertStringContainsString( 'src="' . $path . '"', $html );
		$this->assertStringContainsString( 'class="gf-quiz-img"', $html );
	}

	public function test_html_keeps_icon_url_when_symlinked_outside_allowed_folders() {
		$upload = wp_upload_dir();
		$icon   = '/gravityformsquiz-' . uniqid() . '.png';
		$link   = $upload['basedir'] . $icon;
		$url    = $upload['baseurl'] . $icon;
		$target = tempnam( get_temp_dir(), 'gfpdf' );
		symlink( $target, $link );

		try {
			if ( Local_Files::is_allowed( $target ) ) {
				$this->markTestSkipped( 'The temp folder is inside an allowed folder' );
			}

			$html = $this->html_with_icon( $url );
		} finally {
			unlink( $link );
			unlink( $target );
		}

		$this->assertStringContainsString( 'src="' . $url . '"', $html );
	}

	public function test_html_keeps_external_icon_url() {
		$url = 'https://cdn.example.net/gravityformsquiz/images/red-x-icon.png';

		$this->assertStringContainsString( 'src="' . $url . '"', $this->html_with_icon( $url ) );
	}

	protected function html_with_icon( string $url ): string {
		$markup = static function () use ( $url ) {
			return '<div class="gquiz-field">Second Choice <img src="' . esc_url( $url ) . '" alt="Incorrect" /></div>';
		};

		add_filter( 'gform_entry_field_value', $markup );

		$pdf_field = new Field_Quiz( $this->quiz_field_by_id( 24 ), $this->entry( 'all-form-fields' ), \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );

		return $pdf_field->html();
	}
}
