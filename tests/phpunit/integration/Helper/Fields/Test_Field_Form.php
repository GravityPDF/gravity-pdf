<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Fields {

	use WP_UnitTestCase;

	/**
	 * @package     Gravity PDF
	 * @copyright   Copyright (c) 2026, Blue Liquid Designs
	 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
	 */

	/**
	 * @package GFPDF\Helper\Fields
	 *
	 * @group   helper
	 * @group   fields
	 */
	class Test_Field_Form extends WP_UnitTestCase {

		public $form;

		public $gf_field;

		public $pdf_field;

		public $children;

		public function set_up() {
			parent::set_up();

			\GPNF_Entry::$editable = [];

			$this->form = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
			$this->children = array_map( 'intval', array_column( $GLOBALS['GFPDF_Test']->entries['all-form-fields'], 'id' ) );
			foreach ( $this->children as $id ) {
				$this->link( $id, '900' );
			}

			$entry = [
				'id'      => 900,
				'form_id' => $this->form['id'],
				'1'       => implode( ',', $this->children ),
			];

			$this->gf_field = new \GP_Field_Nested_Form( [
				'id'       => 1,
				'gpnfForm' => $this->form['id'],
			] );

			$this->pdf_field = new Field_Form( $this->gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );
		}

		public function test_unique_ids() {
			$html = $this->pdf_field->html();

			$this->assertStringNotContainsString( 'id="field-1"', $html );
			$this->assertStringContainsString( 'id="field-1-0"', $html );
			$this->assertStringContainsString( 'id="field-1-1"', $html );

			$this->assertStringNotContainsString( 'id="field-3"', $html );
			$this->assertStringContainsString( 'id="nested-field-3-0"', $html );
			$this->assertStringContainsString( 'id="nested-field-3-1"', $html );

			$this->assertStringNotContainsString( 'id="field-41-option-1"', $html);
			$this->assertStringContainsString( 'id="nested-field-41-option-1-0"', $html );
			$this->assertStringContainsString( 'id="nested-field-41-option-1-1"', $html );
		}

		public function test_container_class_filter_receives_nested_form_entry_and_config() {
			$calls    = [];
			$listener = function ( $container, $form, $entry, $config ) use ( &$calls ) {
				$calls[] = [ $form['id'], $entry['id'], $config ];

				return $container;
			};
			add_filter( 'gfpdf_field_container_class', $listener, 10, 4 );

			$this->pdf_field->set_pdf_config( [ 'meta' => [ 'empty' => true ] ] );
			$this->pdf_field->html();

			$expected_config = [ 'meta' => [ 'empty' => true, 'individual_products' => true ] ];
			$expected        = array_map(
				function ( $entry ) use ( $expected_config ) {
					return [ $this->form['id'], $entry['id'], $expected_config ];
				},
				$GLOBALS['GFPDF_Test']->entries['all-form-fields']
			);

			$this->assertSame( $expected, $calls );
		}

		public function test_only_active_entries_from_the_nested_form_are_rendered() {
			$children = $this->children;
			$other    = (int) $GLOBALS['GFPDF_Test']->entries['gravityform-1'][0]['id'];
			$trashed  = $this->add_child( 'trash' );
			$spam     = $this->add_child( 'spam' );
			$this->link( $other, '900' );

			$value = implode( ',', [ $children[0], $other, $trashed, $spam, $children[1] ] );

			$this->assertSame( [ $children[0], $children[1] ], $this->get_rendered_entry_ids( [ 'id' => 900, '1' => $value ] ) );
		}

		public function test_only_this_fields_children_of_the_saved_parent_are_rendered() {
			$own          = $this->add_child();
			$other_parent = $this->add_child( 'active', '901' );
			$session      = $this->add_child( 'active', '900a' );
			$other_field  = $this->add_child( 'active', '900', '2' );
			$unlinked     = $this->add_child();
			gform_delete_meta( $unlinked, 'gpnf_entry_parent' );

			/* A saved parent ignores who can edit the children */
			\GPNF_Entry::$editable = [ $own, $other_parent, $session, $other_field, $unlinked ];

			$value = "$own,$other_parent,$session,$other_field,$unlinked";

			$this->assertSame( [ $own ], $this->get_rendered_entry_ids( [ 'id' => 900, '1' => $value ] ) );
		}

		public function test_static_value_filter_trusts_the_stored_children_of_this_field() {
			$other_parent = $this->add_child( 'active', '901' );
			$other_field  = $this->add_child( 'active', '900', '2' );
			add_filter( 'gpnf_should_use_static_value', '__return_true' );

			$this->assertSame( [ $other_parent ], $this->get_rendered_entry_ids( [ 'id' => 900, '1' => "$other_parent,$other_field" ] ) );
		}

		public function test_trashed_parent_renders_its_trashed_entries() {
			$active  = $this->add_child();
			$trashed = $this->add_child( 'trash' );

			$this->assertSame( [ $trashed ], $this->get_rendered_entry_ids( [ 'id' => 900, 'status' => 'trash', '1' => "$active,$trashed" ] ) );
		}

		public function test_unsaved_parent_renders_only_children_the_visitor_can_edit() {
			$own   = $this->add_child();
			$other = $this->add_child();

			\GPNF_Entry::$editable = [ $own ];

			$this->assertSame( [ $own ], $this->get_rendered_entry_ids( [ 'id' => null, '1' => "$own,$other" ] ) );
			$this->assertSame( [ $own ], $this->get_rendered_entry_ids( [ 'id' => 0, '1' => "$own,$other" ] ) );
		}

		protected function add_child( $status = 'active', $parent_id = '900', $field_id = '1' ) {
			$id = \GFAPI::add_entry( [ 'form_id' => $this->form['id'], 'status' => $status, '1' => 'Child' ] );
			$this->link( $id, $parent_id, $field_id );

			return (int) $id;
		}

		protected function link( $id, $parent_id, $field_id = '1' ) {
			gform_update_meta( $id, 'gpnf_entry_parent', $parent_id );
			gform_update_meta( $id, 'gpnf_entry_nested_form_field', $field_id );
		}

		protected function get_rendered_entry_ids( $entry ) {
			$ids      = [];
			$listener = function ( $container, $form, $child ) use ( &$ids ) {
				$ids[] = (int) $child['id'];

				return $container;
			};
			add_filter( 'gfpdf_field_container_class', $listener, 10, 3 );

			$field = new Field_Form( $this->gf_field, $entry + [ 'form_id' => $this->form['id'] ], \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );
			$field->html();

			remove_filter( 'gfpdf_field_container_class', $listener );

			return $ids;
		}
	}
}

namespace {

	class GP_Field_Nested_Form extends \GF_Field {
		public $type = 'form';
	}

	class GPNF_Entry {
		public static $editable = [];

		public static function can_current_user_edit_entry( $entry ) {
			return in_array( (int) $entry['id'], self::$editable, true );
		}
	}

}
