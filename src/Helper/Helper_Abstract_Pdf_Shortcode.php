<?php

namespace GFPDF\Helper;

use GFPDF\Exceptions\GravityPdfShortcodeEntryIdException;
use GFPDF\Exceptions\GravityPdfShortcodePdfConditionalLogicFailedException;
use GFPDF\Exceptions\GravityPdfShortcodePdfConfigNotFoundException;
use GFPDF\Exceptions\GravityPdfShortcodePdfInactiveException;
use GPDFAPI;
use GravityView_View;
use GFPDF_Vendor\Psr\Log\LoggerInterface;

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
 * Class Helper_Abstract_Pdf_Shortcode
 *
 * @package GFPDF\Helper
 *
 * @since   5.2
 */
abstract class Helper_Abstract_Pdf_Shortcode extends Helper_Abstract_Model {

	/**
	 * Set this constant to the Shortcode ID you're using
	 *
	 * @since 5.2
	 */
	const SHORTCODE = '';

	/**
	 * Marks a shortcode written in the text, rather than added by a merge tag. Lower case, as WordPress parses it
	 *
	 * @since 6.18.0
	 */
	private const WRITTEN_ATTR = 'gpdf_written';

	/**
	 * The per-request value of {@see WRITTEN_ATTR}
	 *
	 * @var string
	 * @since 6.18.0
	 */
	private static $written_stamp = '';

	/**
	 * The merge tag replacements in progress that stamped their text
	 *
	 * @var int
	 * @since 6.18.0
	 */
	private $replacing_depth = 0;

	/**
	 * @var Helper_Abstract_Form
	 * @since 5.2
	 */
	protected $gform;

	/**
	 * @var LoggerInterface
	 * @since 5.2
	 */
	protected $log;

	/**
	 * @var Helper_Abstract_Options
	 * @since 5.2
	 */
	protected $options;

	/**
	 * @var Helper_Misc
	 * @since 5.2
	 */
	protected $misc;

	/**
	 * @var Helper_Interface_Url_Signer
	 * @since 5.2
	 */
	protected $url_signer;

	/**
	 * Helper_Abstract_Pdf_Shortcode constructor.
	 *
	 * @param Helper_Abstract_Form        $gform
	 * @param LoggerInterface             $log
	 * @param Helper_Abstract_Options     $options
	 * @param Helper_Misc                 $misc
	 * @param Helper_Interface_Url_Signer $url_signer
	 *
	 * @since 5.2
	 */
	public function __construct( Helper_Abstract_Form $gform, LoggerInterface $log, Helper_Abstract_Options $options, Helper_Misc $misc, Helper_Interface_Url_Signer $url_signer ) {
		$this->gform      = $gform;
		$this->log        = $log;
		$this->options    = $options;
		$this->misc       = $misc;
		$this->url_signer = $url_signer;
	}

	/**
	 * Generate the mark-up for the shortcode
	 *
	 * @param array $attributes The shortcode attributes specified
	 *
	 * @return string
	 *
	 * @since 4.0
	 */
	abstract public function process( $attributes );

	/**
	 * Run a shortcode the plugin built, vouching for the ones that name the entry
	 *
	 * @internal Used by the Zapier and entry export integrations
	 *
	 * @param string $shortcode
	 * @param int    $entry_id
	 *
	 * @return string
	 *
	 * @since 6.18.0
	 */
	public function do_trusted_shortcode( $shortcode, $entry_id ) {
		foreach ( $this->get_shortcode_information( static::SHORTCODE, $shortcode ) as $code ) {
			$new_code = (int) ( $code['attr']['entry'] ?? 0 ) === (int) $entry_id ? $this->add_shortcode_signing_token( $code ) : $code;
			if ( $new_code['shortcode'] !== $code['shortcode'] ) {
				$shortcode = str_replace( $code['shortcode'], $new_code['shortcode'], $shortcode );
			}
		}

		return do_shortcode( $shortcode );
	}

	/**
	 * Add the entry, and outside a PDF a signing `token`, to shortcodes in merged text that a form editor put in an
	 * administrative field's default value
	 *
	 * @internal Hooked to gform_replace_merge_tags
	 *
	 * @param mixed $text  The filtered text, which another callback may have changed to a non-string
	 * @param mixed $form  The form passed to the filter, which may not be an array
	 * @param array $entry
	 *
	 * @return mixed
	 *
	 * @since 6.18.0
	 */
	public function gravitypdf_trust_administrative_field_shortcodes( $text, $form, $entry ) {
		if ( ! is_string( $text ) || strpos( $text, '[' . static::SHORTCODE ) === false || empty( $entry['id'] ) || ! is_array( $form ) || $this->get_trust()->is_untrusted() ) {
			return $text;
		}

		$trusted = [];
		foreach ( $this->get_trust()->get_trusted_field_tags( $form, $entry ) as $tag ) {
			foreach ( $this->get_shortcode_information( static::SHORTCODE, $tag ) as $shortcode ) {
				$trusted[] = $shortcode['shortcode'];
			}
		}

		if ( empty( $trusted ) ) {
			return $text;
		}

		/* Merged field values are HTML-escaped, so compare and rebuild the decoded shortcodes */
		foreach ( $this->get_shortcode_information( static::SHORTCODE, $text ) as $shortcode ) {
			$decoded = wp_specialchars_decode( $shortcode['shortcode'], ENT_QUOTES );

			/* A form field can't vouch for an entry it names itself */
			if ( isset( $shortcode['attr']['entry'] ) || ! in_array( $decoded, $trusted, true ) ) {
				continue;
			}

			$text = str_replace( $shortcode['shortcode'], $this->stamp_written_shortcodes( $this->add_entry_id_to_shortcode( $decoded, $entry['id'] ) ), $text );
		}

		return $text;
	}

	/**
	 * Stamp the shortcodes written in the text, before any merge tag is replaced
	 *
	 * @internal Hooked first to gform_pre_replace_merge_tags
	 *
	 * @param mixed $text The filtered text, which another callback may have changed to a non-string
	 *
	 * @return mixed
	 *
	 * @since 6.18.0
	 */
	public function gravitypdf_stamp_written_shortcodes( $text ) {
		++$this->replacing_depth;

		return $this->stamp_written_shortcodes( $text );
	}

	/**
	 * GFCommon::replace_variables() returns before gform_replace_merge_tags when no merge tags are left, so disarm here
	 *
	 * @internal Hooked last to gform_pre_replace_merge_tags
	 *
	 * @param mixed  $text
	 * @param string $format The merge tag format, `text` or `html`. The hook's other arguments are passed along
	 *
	 * @return mixed
	 *
	 * @since 6.18.0
	 */
	public function gravitypdf_disarm_if_no_merge_tags_left( $text, $form = null, $entry = null, $url_encode = false, $esc_html = false, $nl2br = false, $format = 'html' ) {
		return ! is_string( $text ) || strpos( $text, '{' ) === false ? $this->gravitypdf_disarm_merged_shortcodes( $text, $form, $entry, $url_encode, $esc_html, $nl2br, $format ) : $text;
	}

	/**
	 * Escape the shortcodes a merge tag added, so they're printed rather than run, and remove the stamps from the written
	 * ones, unsigning any whose entry a merge tag set
	 *
	 * @internal Hooked last to gform_replace_merge_tags
	 *
	 * @param mixed  $text   The filtered text, which another callback may have changed to a non-string
	 * @param string $format The merge tag format, `text` or `html`. The hook's other arguments are unused
	 *
	 * @return mixed
	 *
	 * @since 6.18.0
	 */
	public function gravitypdf_disarm_merged_shortcodes( $text, $form = null, $entry = null, $url_encode = false, $esc_html = false, $nl2br = false, $format = 'html' ) {
		/* Gravity Forms also fires the hook when it resolves default values, which the stamping hook didn't see */
		if ( $this->replacing_depth < 1 ) {
			return $text;
		}

		--$this->replacing_depth;

		$trust = $this->get_trust();
		if ( ! is_string( $text ) || $trust->is_resolving_administrative_defaults() ) {
			return $text;
		}

		/* Plain text prints an entity as is, so a zero-width space stops the `[` parsing. Not `&#91;`, do_shortcode() decodes it */
		$escape = $format === 'text' ? "[\u{200B}" : '&#x5b;';

		/* Gravity Forms 3.2.3 encodes a merged value's `[` as `&#91;`, which do_shortcode() turns back into `[` */
		if ( static::SHORTCODE !== '' && strpos( $text, '&#' ) !== false ) {
			$text = preg_replace( '/&#0*91;(?=' . static::SHORTCODE . '\b)/', $escape, $text ) ?? $text;
		}

		if ( strpos( $text, '[' . static::SHORTCODE ) === false ) {
			return $text;
		}

		$stamp = ' ' . self::WRITTEN_ATTR . '="' . $this->get_written_stamp() . '"'; /* As add_shortcode_attr() writes it */

		/* In one pass, as a written shortcode can match a merged one once its stamp is removed */
		$replacements = [];
		foreach ( $this->get_live_shortcodes( $text ) as $code => $shortcode ) {
			$attr = $shortcode['attr'];

			if ( ( $attr[ self::WRITTEN_ATTR ] ?? '' ) !== $this->get_written_stamp() ) {
				$this->log->notice( 'Escaped a [gravitypdf] shortcode a merge tag added', [ 'shortcode' => $code ] );
				$replacements[ $code ] = $escape . substr( $code, 1 );
				continue;
			}

			/* Inside a PDF only the entries it shows sign */
			if ( ! empty( $attr['signed'] ) && ! $trust->is_rendering_pdf() && ! $trust->is_valid_shortcode_signing_token( $attr['token'] ?? '', static::SHORTCODE, $attr['id'] ?? '', $attr['entry'] ?? '' ) ) {
				$shortcode = $this->add_shortcode_attr( $shortcode, 'signed', '' );
			}

			$replacements[ $code ] = str_replace( $stamp, '', $shortcode['shortcode'] );
		}

		return strtr( $text, $replacements );
	}

	/**
	 * Separate from the hook, so vouching for an administrative default doesn't count as a replacement
	 *
	 * @param mixed $text
	 *
	 * @return mixed
	 *
	 * @since 6.18.0
	 */
	private function stamp_written_shortcodes( $text ) {
		if ( ! $this->guards_shortcodes( $text ) ) {
			return $text;
		}

		$replacements = [];
		foreach ( $this->get_live_shortcodes( $text ) as $code => $shortcode ) {
			$replacements[ $code ] = $this->add_shortcode_attr( $shortcode, self::WRITTEN_ATTR, $this->get_written_stamp() )['shortcode'];
		}

		return strtr( $text, $replacements );
	}

	/**
	 * Whether the text has shortcodes to stamp or disarm. Not while Gravity Forms saves administrative defaults, which
	 * are merged again with their entry.
	 *
	 * @param mixed $text
	 *
	 * @return bool
	 *
	 * @since 6.18.0
	 */
	private function guards_shortcodes( $text ) {
		return is_string( $text ) && strpos( $text, '[' . static::SHORTCODE ) !== false && ! $this->get_trust()->is_resolving_administrative_defaults();
	}

	/**
	 * @param string $text
	 *
	 * @return array[] The shortcodes WordPress runs, without the `[[gravitypdf]]` it prints, keyed by their text
	 *
	 * @since 6.18.0
	 */
	private function get_live_shortcodes( $text ) {
		$live = [];
		foreach ( $this->get_shortcode_information( static::SHORTCODE, $text ) as $shortcode ) {
			if ( strpos( $shortcode['shortcode'], '[[' ) !== 0 ) {
				$live[ $shortcode['shortcode'] ] = $shortcode;
			}
		}

		return $live;
	}

	/**
	 * @return string
	 *
	 * @since 6.18.0
	 */
	private function get_written_stamp() {
		if ( self::$written_stamp === '' ) {
			self::$written_stamp = wp_generate_password( 20, false );
		}

		return self::$written_stamp;
	}

	/**
	 * @return \GFPDF\Model\Model_Signed_Url_Trust
	 *
	 * @since 6.18.0
	 */
	private function get_trust() {
		return GPDFAPI::get_mvc_class( 'Model_Signed_Url_Trust' );
	}

	/**
	 * Try get the Entry ID from specific $_GET keys
	 *
	 * @param int $entry_id
	 *
	 * @return int
	 *
	 * @throws GravityPdfShortcodeEntryIdException
	 *
	 * @since 5.2
	 */
	protected function get_entry_id_if_empty( $entry_id ) {
		if ( ! empty( $entry_id ) ) {
			return $entry_id;
		}

		/* phpcs:disable WordPress.Security.NonceVerification.Recommended */
		if ( isset( $_GET['lid'] ) || isset( $_GET['entry'] ) ) {
			return isset( $_GET['lid'] ) ? (int) $_GET['lid'] : (int) $_GET['entry'];
		}
		/* phpcs:enable */

		throw new GravityPdfShortcodeEntryIdException();
	}

	/**
	 * Get a valid PDF configuration
	 *
	 * @param int    $entry_id The Gravity Forms Entry ID
	 * @param string $pdf_id   The Gravity PDF ID
	 *
	 * @return array
	 *
	 * @throws GravityPdfShortcodePdfConditionalLogicFailedException
	 * @throws GravityPdfShortcodePdfConfigNotFoundException
	 * @throws GravityPdfShortcodePdfInactiveException
	 *
	 * @since 5.2
	 */
	protected function get_pdf_config( $entry_id, $pdf_id ) {
		$entry    = $this->gform->get_entry( $entry_id );
		$settings = ! is_wp_error( $entry ) ? GPDFAPI::get_pdf( $entry['form_id'], $pdf_id ) : $entry;

		if ( is_wp_error( $settings ) ) {
			throw new GravityPdfShortcodePdfConfigNotFoundException();
		}

		if ( $settings['active'] !== true ) {
			throw new GravityPdfShortcodePdfInactiveException();
		}

		if ( ! $this->misc->conditional_logic_passes( $settings, $entry ) ) {
			throw new GravityPdfShortcodePdfConditionalLogicFailedException();
		}

		return $settings;
	}

	/**
	 * Auto-inject the entry ID into the [gravitypdf] shortcode when merge tags are processed
	 *
	 * @param string $html  The text to be processed
	 * @param array  $form  The Gravity Form array
	 * @param array  $entry The Gravity Form entry information
	 *
	 * @return string
	 *
	 * @since 6.3
	 */
	public function gravitypdf_process_during_merge_tag_replacement( $html, $form, $entry ) {
		if ( ! is_array( $entry ) || empty( $entry['id'] ) || ! is_string( $html ) ) {
			return $html;
		}

		/* User-submitted content mustn't get an injected entry ID or signing `token` */
		if ( $this->get_trust()->is_untrusted() ) {
			return $html;
		}

		return $this->add_entry_id_to_shortcode( $html, $entry['id'] );
	}

	/**
	 * Update our Gravity Forms "Text" Confirmation Shortcode to include the current entry ID
	 *
	 * @param string|array $confirmation The confirmation text
	 * @param array        $form         The Gravity Form array
	 * @param array        $entry        The Gravity Form entry information
	 *
	 * @return string|array               The confirmation text
	 *
	 * @since 4.0
	 *
	 * @depecated 6.3. Processing handled automatically when merge tags processed
	 * @see Helper_Abstract_Pdf_Shortcode::gravitypdf_process_during_merge_tag_replacement()
	 */
	public function gravitypdf_confirmation( $confirmation, $form, $entry ) {
		return $this->gravitypdf_process_during_merge_tag_replacement( $confirmation, $form, $entry );
	}

	/**
	 * Update our Gravity Forms Notification Shortcode to include the current entry ID
	 *
	 * @param array $notification The notification
	 * @param array $form         The Gravity Form array
	 * @param array $entry        The Gravity Form entry information
	 *
	 * @return array               The notification
	 *
	 * @since 4.0
	 *
	 * @depecated 6.3. Processing handled automatically when merge tags processed
	 * @see Helper_Abstract_Pdf_Shortcode::gravitypdf_process_during_merge_tag_replacement()
	 */
	public function gravitypdf_notification( $notification, $form, $entry ) {
		if ( is_array( $notification ) && isset( $notification['message'] ) ) {
			$notification['message'] = $this->gravitypdf_process_during_merge_tag_replacement( $notification['message'], $form, $entry );
		}

		return $notification;
	}

	/**
	 * Add basic GravityView support and parse the Custom Content field for the [gravitypdf] shortcode
	 * This means users can copy and paste our sample shortcode without having to worry about an entry ID being passed.
	 *
	 * @param string $html
	 *
	 * @return string
	 *
	 * @since 4.0
	 */
	public function gravitypdf_gravityview_custom( $html ) {

		if ( ! class_exists( '\GravityView_View' ) ) {
			return $html;
		}

		$gravityview_view = GravityView_View::getInstance();
		$entry            = $gravityview_view->getCurrentEntry();

		return ! empty( $entry['id'] ) ? $this->add_entry_id_to_shortcode( $html, $entry['id'] ) : $html;
	}

	/**
	 * Check for the shortcode and add the entry ID to it, and a signing `token` to a signed one outside a PDF
	 *
	 * @param string $text     The text to search
	 * @param int    $entry_id The entry ID to add to our shortcode
	 *
	 * @return string
	 *
	 * @since 4.0
	 */
	protected function add_entry_id_to_shortcode( $text, $entry_id ) {
		$vouch = ! $this->get_trust()->is_rendering_pdf();

		foreach ( $this->get_shortcode_information( static::SHORTCODE, $text ) as $shortcode ) {
			$new_shortcode = $shortcode;

			/* if the user hasn't explicitly defined an entry to display, or used {entry_id} for this one... */
			if ( ! isset( $shortcode['attr']['entry'] ) || $shortcode['attr']['entry'] === '{entry_id}' ) {
				$new_shortcode = $this->add_shortcode_attr( $new_shortcode, 'entry', $entry_id );
			}

			if ( $vouch ) {
				$new_shortcode = $this->add_shortcode_signing_token( $new_shortcode );
			}

			if ( $new_shortcode['shortcode'] !== $shortcode['shortcode'] ) {
				$text = str_replace( $shortcode['shortcode'], $new_shortcode['shortcode'], $text );
			}
		}

		return $text;
	}

	/**
	 * Vouch for a signed shortcode's entry, so it still signs inside a PDF
	 *
	 * @param array $code An individual shortcode array pulled in from the $this->get_shortcode_information() function
	 *
	 * @return array
	 *
	 * @since 6.18.0
	 */
	private function add_shortcode_signing_token( $code ) {
		$entry_id = (string) ( $code['attr']['entry'] ?? '' );

		/* An entry set by a merge tag isn't known until the tags are replaced */
		if ( empty( $code['attr']['signed'] ) || empty( $code['attr']['id'] ) || ! ctype_digit( $entry_id ) ) {
			return $code;
		}

		return $this->add_shortcode_attr( $code, 'token', $this->get_trust()->get_shortcode_signing_token( static::SHORTCODE, $code['attr']['id'], $entry_id ) );
	}

	/**
	 * Update a shortcode attributes
	 *
	 * @param array  $code  In individual shortcode array pulled in from the $this->get_shortcode_information() function
	 * @param string $attr  The attribute to add / replace
	 * @param string $value The new attribute value
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function add_shortcode_attr( $code, $attr, $value ) {

		/* if the attribute doesn't already exist... */
		if ( ! isset( $code['attr'][ $attr ] ) ) {

			$raw_attr = "{$code['attr_raw']} {$attr}=\"{$value}\"";

			/* if there are no attributes at all we'll need to fix our str replace */
			if ( strlen( $code['attr_raw'] ) === 0 ) {
				$pattern           = '^\[([a-zA-Z]+)';
				$code['shortcode'] = preg_replace( "/$pattern/s", "[$1 {$attr}=\"{$value}\"", $code['shortcode'] );
			} else {
				$code['shortcode'] = str_ireplace( $code['attr_raw'], $raw_attr, $code['shortcode'] );
			}

			$code['attr_raw'] = $raw_attr;

		} else { /* replace the current attribute, however it's quoted */
			$pattern           = '/(?<=\s)' . preg_quote( $attr, '/' ) . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'\]]+)/i';
			$code['shortcode'] = preg_replace( $pattern, $attr . '="' . $value . '"', $code['shortcode'] );
			$code['attr_raw']  = preg_replace( $pattern, $attr . '="' . $value . '"', $code['attr_raw'] );
		}

		/* Update the actual attribute */
		$code['attr'][ $attr ] = $value;

		return $code;
	}

	/**
	 * Check if user is currently submitting a new confirmation redirect URL in the admin area,
	 * if so replace any shortcodes with a version that will be correctly saved and generated
	 *
	 * @param array $form Gravity Form Array
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function gravitypdf_redirect_confirmation( $form ) {

		/* Check if the confirmation is currently being saved */
		/* phpcs:ignore WordPress.Security.NonceVerification.Missing */
		if ( isset( $_POST['confirmation_id'] ) ) {

			$this->log->notice(
				'Begin Converting Shortcode to URL for Redirect Confirmation',
				[
					'form_id'         => $form['id'],
					/* phpcs:ignore WordPress.Security.NonceVerification.Missing */
					'confirmation_id' => sanitize_key( wp_unslash( $_POST['confirmation_id'] ) ),
				]
			);

			/* phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- shortcode parsed below */
			$url = wp_unslash( $_POST['_gform_setting_url'] ?? '' );

			/* check if our shortcode exists and convert it to a URL */
			$shortcode_information = $this->get_shortcode_information( static::SHORTCODE, $url );

			if ( count( $shortcode_information ) > 0 ) {
				foreach ( $shortcode_information as $shortcode ) {
					$new_shortcode = $this->add_shortcode_attr( $shortcode, 'entry', '{entry_id}' );
					$new_shortcode = $this->add_shortcode_attr( $new_shortcode, 'raw', '1' );

					/* update our confirmation message */
					$_POST['_gform_setting_url'] = str_replace( $shortcode['shortcode'], $new_shortcode['shortcode'], $url );
				}
			}
		}

		return $form;
	}

	/**
	 * If a Redirect Confirmation, convert the Gravity PDF shortcode to it's URL form, if one exists
	 *
	 * @param string|array $confirmation
	 * @param array        $form
	 * @param array        $entry
	 *
	 * @return string|array
	 *
	 * @since 5.1
	 */
	public function gravitypdf_redirect_confirmation_shortcode_processing( $confirmation, $form, $entry ) {

		/**
		 * Do nothing if WP_Error is passed
		 * This resolves a conflict with a third party GF plugin which was passing an error instead of the expected GF confirmation response
		 *
		 * @see https://github.com/GravityPDF/gravity-pdf/issues/999
		 */
		if ( is_wp_error( $confirmation ) || is_wp_error( $form ) || is_wp_error( $entry ) ) {
			return $confirmation;
		}

		if ( $form['confirmation']['type'] === 'redirect' ) {
			$shortcode_information = $this->get_shortcode_information( static::SHORTCODE, $form['confirmation']['url'] );

			if ( count( $shortcode_information ) > 0 ) {
				$confirmation = [ 'redirect' => '' ];

				foreach ( $shortcode_information as $shortcode ) {
					$url = $this->do_trusted_shortcode( str_replace( '{entry_id}', $entry['id'], $shortcode['shortcode'] ), $entry['id'] );

					/* Add Query string parameters if they exist (but not with signed URLs) */
					$has_query_string = strrpos( $form['confirmation']['url'], '?' );
					if ( $has_query_string !== false ) {
						$query_string = substr( $form['confirmation']['url'], $has_query_string + 1 );
						if ( empty( $shortcode['attr']['signed'] ) && strlen( $query_string ) > 0 ) {
							$url .= ( strpos( $url, '?' ) !== false ) ? '&' . $query_string : '?' . $query_string;
						}
					}

					$form['confirmation']['url'] = str_replace( $shortcode['shortcode'], $url, $form['confirmation']['url'] );
				}

				$confirmation['redirect'] = $form['confirmation']['url'];
			}
		}

		return $confirmation;
	}

	/**
	 * Search for any shortcodes in the text and return any matches
	 *
	 * @param string $shortcode The shortcode to search for
	 * @param string $text      The text to search in
	 *
	 * @return array             The shortcode information
	 *
	 * @since 4.0
	 */
	public function get_shortcode_information( $shortcode, $text ) {
		$shortcodes = [];

		if ( ! is_string( $text ) ) {
			$this->log->error(
				'The $text parameter is not a string',
				[
					'shortcode' => $shortcode,
					'text'      => $text,
				]
			);

			return $shortcodes;
		}

		/* Cheaper than has_shortcode(), which regex-scans for every registered shortcode */
		if ( ! shortcode_exists( $shortcode ) || strpos( $text, '[' . $shortcode ) === false ) {
			return $shortcodes;
		}

		preg_match_all( '/' . get_shortcode_regex( [ $shortcode ] ) . '/', $text, $matches, PREG_SET_ORDER );

		foreach ( $matches as $item ) {
			$attr = shortcode_parse_atts( $item[3] );

			$shortcodes[] = [
				'shortcode' => $item[0],
				'attr_raw'  => $item[3],
				'attr'      => is_array( $attr ) ? $attr : [],
			];
		}

		return $shortcodes;
	}
}
