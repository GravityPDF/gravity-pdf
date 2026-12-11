<?php

namespace GFPDF\Helper\Fields;

use Exception;
use GF_Field_Consent;
use GFPDF\Helper\Helper_Abstract_Fields;
use GFPDF\Helper\Helper_Abstract_Form;
use GFPDF\Helper\Helper_Misc;
use GFPDF\Model\Model_Font_Sources;
use GFPDF\Statics\Kses;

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
 * Controls the display and output of a Gravity Form field
 *
 * @since 5.1
 */
class Field_Consent extends Helper_Abstract_Fields {

	/**
	 * Check the appropriate variables are parsed in send to the parent construct
	 *
	 * @param object               $field The GF_Field_* Object
	 * @param array                $entry The Gravity Forms Entry
	 *
	 * @param Helper_Abstract_Form $gform
	 * @param Helper_Misc          $misc
	 *
	 * @throws Exception
	 *
	 * @since 5.1
	 */
	public function __construct( $field, $entry, Helper_Abstract_Form $gform, Helper_Misc $misc ) {

		if ( ! is_object( $field ) || ! $field instanceof GF_Field_Consent ) {
			throw new Exception( '$field needs to be in instance of GF_Field_Consent' );
		}

		/* call our parent method */
		parent::__construct( $field, $entry, $gform, $misc );
	}

	/**
	 * Display the HTML version of this field
	 *
	 * @param string $value
	 * @param bool   $label
	 *
	 * @return string
	 *
	 * @since 5.1
	 */
	public function html( $value = '', $label = true ) {
		$value       = $this->value();
		$has_consent = $value['value'];

		/* Allow people to remove the consent field if a user didn't consent */
		if ( ! $has_consent && apply_filters( 'gfpdf_hide_consent_field_if_empty', false, $this->field, $this->entry, $this->form ) ) {
			return '';
		}

		$markup = $has_consent ? $this->get_consented_markup( $value['label'] ) : $this->get_non_consent_markup();

		$description = ! empty( $value['description'] ) ? sprintf( '<div class="consent-text">%s</div>', $value['description'] ) : '';

		/* consent has been given, determine order of description */
		if ( empty( $value['placement'] ) || $value['placement'] === 'below' ) {
			$html = $markup . $description;
		} else {
			$html = $description . $markup;
		}

		return parent::html( $html );
	}

	/**
	 * Get the standard GF value of this field
	 *
	 * @return string|array
	 *
	 * @since 5.1
	 */
	public function value() {
		if ( $this->has_cache() ) {
			return $this->cache();
		}

		$value = array_values( $this->get_value() );

		$consent = [
			'value'       => $value[0],
			'label'       => Kses::parse( $this->gform->process_tags( $value[1], $this->form, $this->entry ) ),
			'description' => Kses::parse(
				wpautop(
					$this->gform->process_tags( (string) $this->field->get_field_description_from_revision( $value[2] ), $this->form, $this->entry )
				)
			),
			/* An empty field setting means "Use Form Setting" */
			'placement'   => $this->field->descriptionPlacement ?: ( $this->form['descriptionPlacement'] ?? '' ),
		];

		$this->cache( $consent );

		return $this->cache();
	}

	/**
	 * Get Consent Mark-up
	 *
	 * @param string $label
	 *
	 * @return string
	 *
	 * @since 5.2
	 */
	protected function get_consented_markup( $label ) {
		return sprintf(
			'<span class="consent-tick consent-accepted" style="font-family:%s,sans-serif;">&#10004;</span> <span class="consent-label consent-accepted-label">%s</span>',
			Model_Font_Sources::SYMBOLS_FONT,
			$label
		);
	}

	/**
	 * Get Non Consent Markup
	 *
	 * @return string
	 *
	 * @since 5.2
	 */
	protected function get_non_consent_markup() {
		return sprintf(
			'<span class="consent-tick consent-not-accepted" style="font-family:%s,sans-serif;">&#10006;</span> <span class="consent-label consent-not-accepted-label">%s</span>',
			Model_Font_Sources::SYMBOLS_FONT,
			__( 'Consent not given.', 'gravity-pdf' )
		);
	}
}
