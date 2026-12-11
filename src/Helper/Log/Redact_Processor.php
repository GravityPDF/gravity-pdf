<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Log;

use GFPDF_Vendor\Monolog\Processor\ProcessorInterface;
use JsonSerializable;
use Throwable;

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
 * Monolog processor that strips secrets and neutralises log-injection before a record is formatted.
 *
 * Gravity PDF logs licensing keys and signed EDD package/download URLs, so redaction is a real requirement.
 * Two rules a purely keyed model can't satisfy:
 *
 *  - Pattern-based message redaction. The message is a free-form sprintf-baked string with no key to match on, so a
 *    secret interpolated into it ("License $key rejected", a signed URL in an error, a Bearer token echoed from an
 *    HTTP failure) is invisible to key redaction. So the message body is regex-scrubbed: license/hex shapes,
 *    bearer/OAuth/secret-key tokens, and URL query-string values (which carry signed-link secrets) are masked.
 *  - Keyed, recursive context redaction. A default deny-key set covers what the plugin actually emits, plus
 *    secret-looking key shapes (*_key, *password*, *token*), recursing into nested arrays and objects so ['response']['headers']['authorization'] is caught. String leaves under non-deny
 *    keys are additionally scrub()'d (URL-query masking + secret patterns), so a raw non-JSON API body or
 *    string-encoded request body stored under a benign key ('response'/'body') can't leak a signed URL or echoed key.
 *    The gfpdf_logging_redact_keys filter (passed the logger slug) may only add keys (merged over the defaults so a
 *    host can't weaken them).
 *
 * Log-injection and CRLF forging: a newline in user-controlled message data would forge a second well-formed log line,
 * so message() collapses \r\n|\r|\n to a space and strips non-printable control chars before redacting (the GF
 * LineFormatter runs with allowInlineLineBreaks=false). Context is JSON-encoded to one line by the formatter, so it's
 * safe.
 *
 * @since 6.16.0
 */
class Redact_Processor implements ProcessorInterface {

	private const REPLACEMENT = '[redacted]';

	/* Query arguments whose values are logged: they hold no secret, and name the PDF a plain-permalink link points to */
	private const SAFE_QUERY_ARGS = [ 'gpdf', 'pid', 'lid', 'action', 'print', 'expires' ];

	/* Bound recursion so a circular or pathologically-deep context graph can't exhaust the stack (DoS). */
	private const MAX_DEPTH = 10;

	/* The same keys recur on every record and pair, so is_secret_key() answers are cached up to this many keys */
	private const SECRET_KEY_CACHE_LIMIT = 512;

	/**
	 * Default deny-keys (lower-case) for keyed context redaction: what the plugin actually emits, not just licensing.
	 */
	private const DEFAULT_KEYS = [
		'license',
		'edd_license_key',
		'package',
		'download_link',
		'access_token',
		'refresh_token',
		'authorization',
		'password',
		'user_pass',
		'user_activation_key',
		'secret',
		'token',
		'cookie',
		'set-cookie',
		'nonce',
	];

	/**
	 * Key shapes redacted on top of the exact deny-keys (matched lower-case): *_key, *password*, *secret*, *token*, …
	 */
	private const KEY_PATTERN = '/(?:^|[_\-.]|api|license|private|access)key$|(?:^|_)pass$|passw(?:or)?d|passphrase|secret|token|signature|nonce|cookie|credential|authorization/';

	/**
	 * Message-body patterns masked wherever they appear.
	 *
	 * @var list<string>
	 */
	private const PATTERNS = [
		'/\b[0-9a-f]{28,128}\b/i', // 28–128 hex: license keys, and HMAC signatures such as a signed PDF link's 64-hex
		'/Bearer\s+\S+/i',        // bearer tokens
		'/ya29\.[\w\-]+/',        // Google OAuth access tokens
		'/sk_[A-Za-z0-9]+/',      // Stripe-style secret keys
	];

	/**
	 * The effective deny-keys as a lower-cased lookup map (defaults plus any added via the filter), for O(1) matching.
	 *
	 * @var array<string, true>
	 */
	private $keys;

	/**
	 * Memoised is_secret_key() results, emptied at SECRET_KEY_CACHE_LIMIT entries.
	 *
	 * @var array<string, bool>
	 */
	private $secret_keys = [];

	/**
	 * @param string $slug The logger slug, used to scope the redact-keys filter.
	 *
	 * @since 6.16.0
	 */
	public function __construct( string $slug ) {
		$added = array_filter( (array) apply_filters( 'gfpdf_logging_redact_keys', self::DEFAULT_KEYS, $slug ), 'is_string' );

		$keys = array_merge( self::DEFAULT_KEYS, array_map( 'strtolower', $added ) );

		/* Flip to a lookup map so context() matches keys in O(1) on the per-record path; keys dedupe for free */
		$this->keys = array_fill_keys( $keys, true );
	}

	/**
	 * @param array $record
	 *
	 * @return array
	 *
	 * @since 6.16.0
	 */
	public function __invoke( array $record ) {
		$record['message'] = $this->message( $record['message'] );
		$record['context'] = $this->context( $record['context'] );

		return $record;
	}

	/**
	 * Normalise (anti log-forging) then pattern-redact the free-form message body.
	 *
	 * @param string $message
	 *
	 * @return string
	 *
	 * @since 6.16.0
	 */
	public function message( string $message ): string {
		/* Collapse line breaks and strip control chars before redacting (Monolog allowInlineLineBreaks=false). */
		$message = (string) preg_replace( '/\r\n|\r|\n/', ' ', $message );
		$message = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $message );

		return $this->scrub( $message );
	}

	/**
	 * Mask secrets in a string: mask URL query-string values (signed update/storage links carry secrets there — keep
	 * the path and argument names) then apply the token/hex patterns.
	 *
	 * @param string $value
	 *
	 * @return string
	 *
	 * @since 6.16.0
	 * @since 6.17.1 Covers root/protocol-relative paths, and keeps argument names and SAFE_QUERY_ARGS values
	 * @since 6.19.0 Finds URLs inside quotes, markup and after a ?, and masks secret-named pairs without a URL
	 */
	private function scrub( string $value ): string {
		/* A run holding a / before its ? is a URL or path. Runs end at whitespace, quotes, <, > and ?, and a match only
		   starts at a run's start so a long run stays linear */
		if ( strpos( $value, '?' ) !== false ) {
			$value = (string) preg_replace_callback(
				'#(?<![^\s"\'<>?])(?=[^\s?"\'<>]*/)([^\s?"\'<>]*+)\?([^\s"\'<>]*)#',
				function ( array $url ): string {
					return $url[1] . '?' . $this->mask_query_values( $url[2] );
				},
				$value
			);
		}

		/* A pair outside a URL, name=value or JSON-encoded "name": "value", whose name is_secret_key() */
		if ( strpbrk( $value, '=:' ) !== false ) {
			$value = (string) preg_replace_callback(
				[ '/(?<![\w-])([\w-]++)=[^\s&"\'<>]+/', '/"([\w-]++)"(\s*:\s*)"(?:[^"\\\\]|\\\\.)*"/' ],
				function ( array $pair ): string {
					if ( ! $this->is_secret_key( $pair[1] ) ) {
						return $pair[0];
					}

					return isset( $pair[2] )
						? '"' . $pair[1] . '"' . $pair[2] . '"' . self::REPLACEMENT . '"'
						: $pair[1] . '=' . self::REPLACEMENT;
				},
				$value
			);
		}

		return (string) preg_replace( self::PATTERNS, self::REPLACEMENT, $value );
	}

	/**
	 * Mask each query argument's value unless the argument is in SAFE_QUERY_ARGS, failing closed on a secret the list
	 * does not know by name (X-Amz-Signature, token, key, …).
	 *
	 * @param string $query The query string, without its ?
	 *
	 * @return string
	 *
	 * @since 6.17.1
	 */
	private function mask_query_values( string $query ): string {
		/* Split on & as well as the &amp; and &#038; an escaped URL uses, keeping each separator */
		$parts = (array) preg_split( '/(&(?:amp;|#0?38;)?)/', $query, -1, PREG_SPLIT_DELIM_CAPTURE );

		foreach ( $parts as $i => $part ) {
			if ( $i % 2 === 1 || $part === '' ) {
				continue;
			}

			$pair = explode( '=', $part, 2 );

			if ( ! isset( $pair[1] ) ) {
				$parts[ $i ] = self::REPLACEMENT;
			} elseif ( $pair[1] !== '' && ! in_array( strtolower( $pair[0] ), self::SAFE_QUERY_ARGS, true ) ) {
				$parts[ $i ] = $pair[0] . '=' . self::REPLACEMENT;
			}
		}

		return implode( '', $parts );
	}

	/**
	 * Keyed-redact a context array, recursing into nested arrays and objects up to a bounded depth.
	 *
	 * @param array<array-key, mixed> $context
	 * @param int                     $depth   Current recursion depth (internal).
	 *
	 * @return array<array-key, mixed>
	 *
	 * @since 6.16.0
	 * @since 6.19.0 Matches key shapes as well as exact keys, and walks private, protected and JsonSerializable data
	 */
	public function context( array $context, int $depth = 0 ): array {
		$out = [];

		foreach ( $context as $key => $value ) {
			$out[ $key ] = is_string( $key ) && $this->is_secret_key( $key )
				? self::REPLACEMENT
				: $this->value( $value, $depth );
		}

		return $out;
	}

	/**
	 * Whether a context key names a secret: an exact deny-key, or a secret-looking key shape.
	 *
	 * @param string $key
	 *
	 * @return bool
	 *
	 * @since 6.19.0
	 */
	private function is_secret_key( string $key ): bool {
		if ( ! isset( $this->secret_keys[ $key ] ) ) {
			if ( count( $this->secret_keys ) >= self::SECRET_KEY_CACHE_LIMIT ) {
				$this->secret_keys = [];
			}

			$lower = strtolower( $key );

			$this->secret_keys[ $key ] = isset( $this->keys[ $lower ] ) || preg_match( self::KEY_PATTERN, $lower ) === 1;
		}

		return $this->secret_keys[ $key ];
	}

	/**
	 * Redact one context value: walk arrays and objects, scrub strings, and pass other scalars through.
	 *
	 * @param mixed $value
	 * @param int   $depth The depth of the array holding the value.
	 *
	 * @return mixed
	 *
	 * @since 6.19.0
	 */
	private function value( $value, int $depth ) {
		if ( $value instanceof JsonSerializable ) {
			try {
				$value = $value->jsonSerialize();
			} catch ( Throwable $e ) {
				return self::REPLACEMENT;
			}
		}

		if ( is_object( $value ) ) {
			$value = $this->properties( $value );
		}

		if ( is_array( $value ) ) {
			return $depth < self::MAX_DEPTH ? $this->context( $value, $depth + 1 ) : self::REPLACEMENT;
		}

		/* Scrub string leaves too (a raw API body under a benign key like 'response' can carry a signed URL/key
		   keyed redaction misses); scrub() not message() — the formatter one-lines context, so normalization is moot */
		return is_string( $value ) ? $this->scrub( $value ) : $value;
	}

	/**
	 * An object's properties, private and protected included, keyed by their plain names so key redaction matches them.
	 *
	 * @param object $instance
	 *
	 * @return array<array-key, mixed>
	 *
	 * @since 6.19.0
	 */
	private function properties( $instance ): array {
		$properties = [];

		/* An array cast keys a private property "\0Class\0name" and a protected one "\0*\0name" */
		foreach ( (array) $instance as $name => $property ) {
			if ( is_string( $name ) && strpos( $name, "\0" ) === 0 ) {
				$name = substr( $name, strrpos( $name, "\0" ) + 1 );
			}

			$properties[ $name ] = $property;
		}

		return $properties;
	}
}
