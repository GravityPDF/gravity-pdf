<?php

declare( strict_types=1 );

namespace GFPDF\Model;

use GFPDF\Helper\Helper_Form;
use GFPDF\Tests\Integration\TestCase;

/**
 * @group model
 * @group field-pass
 */
class Test_Model_Field_Pass extends TestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		static::load_fixtures( [ 'all-form-fields' ], [ 'all-form-fields' ] );
		static::copy_test_fonts();
	}

	public static function tear_down_after_class(): void {
		static::remove_test_fonts();
		parent::tear_down_after_class();
	}

	private Model_Field_Pass $pass;

	private Helper_Form $gform;

	/** @var array<int,string> */
	private array $contexts = [];

	public function set_up(): void {
		parent::set_up();

		$this->pass     = new Model_Field_Pass();
		$this->gform    = new Helper_Form();
		$this->contexts = [];

		add_filter( 'gfpdf_current_form_object', [ $this, 'record' ], 10, 3 );
	}

	public function record( $form, $entry, $context ) {
		$this->contexts[] = $context;

		return $form;
	}

	public function test_filters_every_call_outside_a_pass(): void {
		$entry = $this->entry( 'all-form-fields' );

		$this->pass->filter_form( $this->gform, $entry );
		$this->pass->filter_form( $this->gform, $entry );

		$this->assertCount( 2, $this->contexts );
	}

	public function test_filters_once_per_entry_in_a_pass(): void {
		$entry = $this->entry( 'all-form-fields' );
		$item  = array_merge( $entry, [ '1' => 'A repeater row' ] );

		$this->pass->run(
			function () use ( $entry, $item ) {
				$form = $this->pass->filter_form( $this->gform, $entry );
				$this->assertSame( $form, $this->pass->filter_form( $this->gform, $entry ) );
				$this->assertSame( $entry['form_id'], (string) $form['id'] );

				$this->pass->filter_form( $this->gform, $item );
			}
		);

		$this->assertSame( [ 'helper_abstract_fields', 'helper_abstract_fields' ], $this->contexts );
	}

	public function test_filters_again_when_the_callbacks_change(): void {
		$entry = $this->entry( 'all-form-fields' );

		$this->pass->run(
			function () use ( $entry ) {
				$this->pass->filter_form( $this->gform, $entry );

				add_filter( 'gfpdf_current_form_object', '__return_empty_array', 20 );
				$this->assertSame( [], $this->pass->filter_form( $this->gform, $entry ) );
				remove_filter( 'gfpdf_current_form_object', '__return_empty_array', 20 );
			}
		);

		$this->assertCount( 2, $this->contexts );
	}

	public function test_forgets_forms_when_the_pass_ends(): void {
		$entry = $this->entry( 'all-form-fields' );
		$title = 'First';
		$set   = function ( $form ) use ( &$title ) {
			$form['title'] = $title;

			return $form;
		};
		add_filter( 'gfpdf_current_form_object', $set );

		$get = function () use ( $entry ) {
			return $this->pass->run(
				function () use ( $entry ) {
					return $this->pass->filter_form( $this->gform, $entry )['title'];
				}
			);
		};

		$this->assertSame( 'First', $get() );

		$title = 'Second';
		$this->assertSame( 'Second', $get() );
	}

	public function test_a_nested_pass_filters_its_own_forms(): void {
		$entry = $this->entry( 'all-form-fields' );
		$title = 'Outer';
		add_filter(
			'gfpdf_current_form_object',
			function ( $form ) use ( &$title ) {
				$form['title'] = $title;

				return $form;
			}
		);
		$get = fn() => $this->pass->filter_form( $this->gform, $entry )['title'];

		$this->pass->run(
			function () use ( &$title, $get ) {
				$this->assertSame( 'Outer', $get() );

				$title = 'Inner';
				$this->assertSame( 'Inner', $this->pass->run( $get ) );
				$this->assertSame( 'Outer', $get(), 'The outer pass keeps its own form' );
			}
		);
	}

	public function test_ends_the_pass_when_the_callback_throws(): void {
		$entry = $this->entry( 'all-form-fields' );

		try {
			$this->pass->run(
				function () {
					throw new \RuntimeException( 'Render failed' );
				}
			);
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Render failed', $e->getMessage() );
		}

		/* Outside a pass, every call filters */
		$this->pass->filter_form( $this->gform, $entry );
		$this->pass->filter_form( $this->gform, $entry );
		$this->assertCount( 2, $this->contexts );
	}

	/**
	 * get_entry_form() uses a form passed in for the entry, and looks up any other
	 */
	public function test_get_entry_form_uses_a_passed_form_only_for_its_entry(): void {
		$fixture = $this->gform->get_form( $this->entry( 'all-form-fields' )['form_id'] );
		$entry   = [ 'form_id' => (string) $fixture['id'] ];
		$passed  = [
			'id'    => $fixture['id'],
			'title' => 'Passed in',
		];

		$this->assertSame( $passed, $this->pass->get_entry_form( $this->gform, $entry, $passed ) );

		foreach ( [ null, [], [ 'id' => 999999 ], 'form', new \WP_Error() ] as $form ) {
			$this->assertSame( $fixture['id'], $this->pass->get_entry_form( $this->gform, $entry, $form )['id'] );
		}

		$this->assertNull( $this->pass->get_entry_form( $this->gform, [] ) );
		$this->assertNull( $this->pass->get_entry_form( $this->gform, [], [ 'id' => 0 ] ) );
	}

	public function test_hands_out_the_raw_form_it_runs_with(): void {
		$entry       = $this->entry( 'all-form-fields' );
		$form        = $this->gform->get_form( $entry['form_id'] );
		$outer       = array_merge( $form, [ 'title' => 'Outer' ] );
		$inner       = array_merge( $form, [ 'title' => 'Inner' ] );
		$other_entry = [ 'form_id' => 0 ];
		$get_title   = function () use ( $entry ) {
			return $this->pass->get_entry_form( $this->gform, $entry )['title'];
		};

		$this->pass->with_form(
			$outer,
			function () use ( $entry, $inner, $other_entry, $form, $get_title ) {
				$this->assertSame( 'Outer', $get_title() );
				$this->assertSame( 'Outer', $this->pass->filter_form( $this->gform, $entry )['title'] );
				$this->assertSame( $form['title'], $this->pass->get_entry_form( $this->gform, $entry, $form )['title'] );
				$this->assertSame( 'Outer', $this->pass->get_entry_form( $this->gform, $entry, [ 'id' => 999999 ] )['title'] );
				$this->assertNull( $this->pass->get_entry_form( $this->gform, $other_entry ) );

				$this->assertSame( 'Inner', $this->pass->with_form( $inner, $get_title ) );
				$this->assertSame( 'Outer', $this->pass->with_form( null, $get_title ) );
				$this->assertSame( 'Outer', $this->pass->with_form( new \WP_Error(), $get_title ) );
				$this->assertSame( 'Inner', $this->pass->run( $get_title, $inner ) );
				$this->assertSame( 'Outer', $get_title() );
			}
		);

		$this->assertSame( $form['title'], $get_title() );
		$this->assertSame( 'Ran', $this->pass->with_form( null, fn() => 'Ran' ) );
	}

	public function test_hands_out_the_held_form_only_on_its_own_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Not running multisite tests' );
		}

		$entry = $this->entry( 'all-form-fields' );
		$held  = array_merge( $this->gform->get_form( $entry['form_id'] ), [ 'title' => 'Held' ] );

		$this->pass->with_form(
			$held,
			function () use ( $entry ) {
				switch_to_blog( self::factory()->blog->create() );

				try {
					$this->assertNotSame( 'Held', $this->pass->get_entry_form( $this->gform, $entry )['title'] ?? null );
				} finally {
					restore_current_blog();
				}

				$this->assertSame( 'Held', $this->pass->get_entry_form( $this->gform, $entry )['title'] );
			}
		);
	}

	public function test_filters_again_for_another_raw_form_in_a_pass(): void {
		$entry = $this->entry( 'all-form-fields' );
		$form  = $this->gform->get_form( $entry['form_id'] );
		$other = array_merge( $form, [ 'title' => 'Other' ] );

		$this->pass->run(
			function () use ( $entry, $other ) {
				$this->pass->filter_form( $this->gform, $entry );

				$this->assertSame( 'Other', $this->pass->with_form( $other, fn() => $this->pass->filter_form( $this->gform, $entry )['title'] ) );
			},
			$form
		);

		$this->assertCount( 2, $this->contexts );
	}

	public function test_form_data_hands_a_passed_form_to_fields_in_a_running_pass(): void {
		$entry = $this->entry( 'all-form-fields' );
		$form  = $this->gform->get_form( $entry['form_id'] );
		$model = \GPDFAPI::get_mvc_class( 'Model_PDF' );
		$seen  = [];
		add_filter(
			'gfpdf_current_form_object',
			function ( $form, $entry, $context ) use ( &$seen ) {
				$seen[ $context ][] = $form['title'];

				return $form;
			},
			10,
			3
		);

		\GPDFAPI::get_mvc_class( 'Model_Field_Pass' )->run(
			function () use ( $model, $entry, $form ) {
				$model->get_form_data( $entry, array_merge( $form, [ 'title' => 'Passed' ] ) );
			},
			array_merge( $form, [ 'title' => 'Render' ] )
		);

		$this->assertSame( [ 'Passed' ], array_unique( $seen['helper_abstract_fields'] ) );
		$this->assertSame( [ 'Passed' ], array_unique( $seen['get_form_data'] ) );
	}

	public function test_forgets_the_raw_form_when_the_callback_throws(): void {
		$entry = $this->entry( 'all-form-fields' );
		$form  = $this->gform->get_form( $entry['form_id'] );

		try {
			$this->pass->with_form(
				array_merge( $form, [ 'title' => 'Render failed' ] ),
				function () {
					throw new \RuntimeException( 'Render failed' );
				}
			);
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Render failed', $e->getMessage() );
		}

		$this->assertSame( $form['title'], $this->pass->get_entry_form( $this->gform, $entry )['title'] );
	}

	/**
	 * A render filters the form once per field-building pass, and an add-on changing its state between the passes
	 * (as Core Booster does at gfpdf_pre_html_fields) still reaches the HTML pass
	 *
	 * @group slow
	 */
	public function test_render_filters_once_per_pass(): void {
		$results              = $this->form_and_entry();
		$settings             = $this->gfpdf()->options->get_pdf( $results['form']['id'], '555ad84787d7e' );
		$settings['template'] = 'zadani';

		$phase  = 'form data';
		$titles = [];
		$label  = function ( $form, $entry, $context ) use ( &$phase ) {
			if ( $context === 'helper_abstract_fields' ) {
				$form['title'] = $phase;
			}

			return $form;
		};
		$track  = function () use ( &$phase ) {
			$phase = 'html';
		};
		$check  = function ( $class ) use ( &$titles ) {
			$titles[] = $class->form['title'] ?? null;

			return $class;
		};

		add_filter( 'gfpdf_current_form_object', $label, 10, 3 );
		add_action( 'gfpdf_pre_html_fields', $track );
		add_filter( 'gfpdf_field_class', $check );

		$path = \GPDFAPI::get_mvc_class( 'Model_PDF' )->generate_and_save_pdf( $results['entry'], $settings, true );

		$this->assertFileExists( $path );
		unlink( $path );

		$this->assertSame( 2, count( array_keys( $this->contexts, 'helper_abstract_fields', true ) ) );
		$this->assertContains( 'form data', $titles );
		$this->assertSame( 'html', end( $titles ) );
	}

	/**
	 * A PDF rendered while another renders (e.g. a template calling create_pdf()) filters its own forms, so an add-on
	 * whose state differs between the form data and HTML passes isn't handed the outer render's HTML-pass form
	 *
	 * @group slow
	 */
	public function test_a_render_inside_a_render_filters_its_own_forms(): void {
		$results              = $this->form_and_entry();
		$settings             = $this->gfpdf()->options->get_pdf( $results['form']['id'], '555ad84787d7e' );
		$settings['template'] = 'zadani';
		$model                = \GPDFAPI::get_mvc_class( 'Model_PDF' );

		$phase      = '';
		$mismatches = [];
		$paths      = [];
		$nested     = false;

		add_filter(
			'gfpdf_current_form_object',
			function ( $form, $entry, $context ) use ( &$phase ) {
				if ( $context === 'helper_abstract_fields' ) {
					$form['title'] = $phase;
				}

				return $form;
			},
			10,
			3
		);
		add_filter(
			'gfpdf_entry_pre_form_data',
			function ( $entry ) use ( &$phase ) {
				$phase = 'form data';

				return $entry;
			}
		);
		add_action(
			'gfpdf_pre_html_fields',
			function () use ( &$phase ) {
				$phase = 'html';
			}
		);
		add_filter(
			'gfpdf_field_class',
			function ( $class ) use ( &$phase, &$mismatches, &$paths, &$nested, $model, $results, $settings ) {
				if ( ( $class->form['title'] ?? null ) !== $phase ) {
					$mismatches[] = $phase;
				}

				if ( $phase === 'html' && ! $nested ) {
					$nested  = true;
					$paths[] = $model->generate_and_save_pdf( $results['entry'], $settings, true );
				}

				return $class;
			}
		);

		$paths[] = $model->generate_and_save_pdf( $results['entry'], $settings, true );

		foreach ( array_unique( $paths ) as $path ) {
			$this->assertFileExists( $path );
			unlink( $path );
		}

		$this->assertTrue( $nested );
		$this->assertSame( [], $mismatches );
	}
}
