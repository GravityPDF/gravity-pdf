<?php

namespace GFPDF\Model;

use GFPDF\Helper\Helper_Abstract_Form;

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
 * Runs a field's `gfpdf_current_form_object` filter once per form and entry while a pass builds field objects, and
 * hands every pass in a render the raw form that render was given
 *
 * A filtered form is kept only for the pass: add-ons change what the filter returns between passes (e.g. at
 * `gfpdf_pre_html_fields`, or by adding a callback for one PDF), so it's never reused across them.
 *
 * @since 7.0
 */
class Model_Field_Pass {

	/**
	 * The open pass's last filtered form for each form ID, with what it was made from, or null outside a pass
	 *
	 * Kept per form so a Nested Form field's child entries don't push out the parent form
	 *
	 * @var array<int,array{entry:array,held:array|null,callbacks:mixed,form:mixed}>|null
	 */
	protected $forms;

	/**
	 * The raw form of the render in progress, with the site it was held on
	 *
	 * @var array{blog_id:int,form:array}|null
	 */
	protected $held;

	/**
	 * Run a callback with a raw form that get_entry_form() hands out in place of looking it up again
	 *
	 * @param array|null $form     See get_entry_form(). Anything but an array keeps the form already held.
	 * @param callable   $callback
	 *
	 * @return mixed What the callback returns
	 *
	 * @since 7.0
	 */
	public function with_form( $form, callable $callback ) {
		$previous = $this->held;

		if ( is_array( $form ) ) {
			$this->held = [
				'blog_id' => get_current_blog_id(),
				'form'    => $form,
			];
		}

		try {
			return $callback();
		} finally {
			$this->held = $previous;
		}
	}

	/**
	 * Get an entry's raw form: the one passed, else the one with_form() holds, else a fresh lookup
	 *
	 * A form is used only if its ID is the entry's, so a Nested Forms child entry never gets its parent's form, and the
	 * held form only on its own site, so code that switches site gets that site's form.
	 *
	 * Pass only a form get_form() returned, never one the `gfpdf_current_form_object` filter (or a Gravity Forms hook)
	 * has changed: callers still run that filter on what this returns.
	 *
	 * @param Helper_Abstract_Form $gform
	 * @param array                $entry
	 * @param array|null           $form  The entry's form, as get_form() returns it
	 *
	 * @return array|null
	 *
	 * @since 7.0
	 */
	public function get_entry_form( Helper_Abstract_Form $gform, $entry, $form = null ) {
		$held = ( $this->held['blog_id'] ?? null ) === get_current_blog_id() ? $this->held['form'] : null;

		foreach ( [ $form, $held ] as $candidate ) {
			if ( $this->is_entry_form( $entry, $candidate ) ) {
				return $candidate;
			}
		}

		return $gform->get_form( $entry['form_id'] ?? 0 );
	}

	/**
	 * Whether a form is the entry's: an array whose ID is the entry's form ID
	 *
	 * @param array $entry
	 * @param mixed $form
	 *
	 * @return bool
	 *
	 * @since 7.0
	 */
	public function is_entry_form( $entry, $form ): bool {
		$form_id = (int) ( $entry['form_id'] ?? 0 );

		return $form_id > 0 && is_array( $form ) && (int) ( $form['id'] ?? 0 ) === $form_id;
	}

	/**
	 * Run a callback as its own pass: it starts with no filtered forms, and the enclosing pass gets its own back after
	 *
	 * @param callable   $callback
	 * @param array|null $form     The raw form the pass hands out. See with_form().
	 *
	 * @return mixed What the callback returns
	 *
	 * @since 7.0
	 */
	public function run( callable $callback, $form = null ) {
		$previous    = $this->forms;
		$this->forms = [];

		try {
			return $this->with_form( $form, $callback );
		} finally {
			$this->forms = $previous;
		}
	}

	/**
	 * Get a field's form after `gfpdf_current_form_object`, reusing the last result in this pass for the same entry
	 *
	 * @param Helper_Abstract_Form $gform
	 * @param array                $entry
	 *
	 * @return mixed
	 *
	 * @since 7.0
	 */
	public function filter_form( Helper_Abstract_Form $gform, $entry ) {
		$key       = (int) ( $entry['form_id'] ?? 0 );
		$callbacks = $GLOBALS['wp_filter']['gfpdf_current_form_object']->callbacks ?? null;
		$cached    = $this->forms[ $key ] ?? null;

		if ( $cached !== null && $cached['entry'] === $entry && $cached['held'] === $this->held && $cached['callbacks'] === $callbacks ) {
			return $cached['form'];
		}

		$form = apply_filters( 'gfpdf_current_form_object', $this->get_entry_form( $gform, $entry ), $entry, 'helper_abstract_fields' );

		if ( $this->forms !== null ) {
			$this->forms[ $key ] = [
				'entry'     => $entry,
				'held'      => $this->held,
				'callbacks' => $callbacks,
				'form'      => $form,
			];
		}

		return $form;
	}
}
