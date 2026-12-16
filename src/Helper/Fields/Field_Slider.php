<?php

namespace GFPDF\Helper\Fields;

use Exception;
use GFPDF\Helper\Helper_Abstract_Fields;
use GFPDF\Helper\Helper_Abstract_Form;
use GFPDF\Helper\Helper_Misc;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/* Exit if accessed directly */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controls the display and output of the Slider field (Gravity Forms 3.3+)
 *
 * @since 6.19.0
 */
class Field_Slider extends Helper_Abstract_Fields {

	/**
	 * Reject other plugins' "slider" fields so they fall back to Field_Default
	 *
	 * @param object               $field The GF_Field_* Object
	 * @param array                $entry The Gravity Forms Entry
	 * @param Helper_Abstract_Form $gform
	 * @param Helper_Misc          $misc
	 *
	 * @throws Exception
	 *
	 * @since 6.19.0
	 */
	public function __construct( $field, $entry, Helper_Abstract_Form $gform, Helper_Misc $misc ) {
		if ( ! is_a( $field, 'GF_Field_Slider' ) ) {
			throw new Exception( '$field needs to be an instance of GF_Field_Slider' );
		}

		parent::__construct( $field, $entry, $gform, $misc );
	}

	/**
	 * Display the HTML version of this field
	 *
	 * @param string $value
	 * @param bool   $show_label
	 *
	 * @return string
	 *
	 * @since 6.19.0
	 */
	public function html( $value = '', $show_label = true ) {
		$value = apply_filters( 'gform_entry_field_value', $this->value(), $this->field, $this->entry, $this->form );

		return parent::html( $value, $show_label );
	}

	/**
	 * Get the value as formatted on the Entry Details page
	 *
	 * @return string|array
	 *
	 * @since 6.19.0
	 */
	public function value() {
		if ( $this->has_cache() ) {
			return $this->cache();
		}

		$value = $this->get_value();

		if ( is_array( $value ) ) {
			$value = array_map( 'esc_html', $value );
		} else {
			/** @var \GF_Field $field */
			$field = $this->field;
			$value = esc_html( $field->get_value_entry_detail( $value, $this->entry ) );
		}

		$this->cache( $value );

		return $this->cache();
	}
}
