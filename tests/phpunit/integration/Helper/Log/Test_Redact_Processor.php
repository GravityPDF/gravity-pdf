<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Log;

use GFPDF\Tests\Integration\TestCase;
use GFPDF_Vendor\Monolog\DateTimeImmutable;
use GFPDF_Vendor\Monolog\Handler\TestHandler;
use GFPDF_Vendor\Monolog\Logger as MonoLogger;

/**
 * @group logger
 */
class Test_Redact_Processor extends TestCase {

	protected function processor( $slug = 'test-plugin' ) {
		return new Redact_Processor( $slug );
	}

	/**
	 * Keyed context redaction replaces the whole value with the placeholder, case-insensitively.
	 */
	public function test_redacts_context_by_key() {
		$context = $this->processor()->context(
			[
				'license'       => 'abc123',
				'Authorization' => 'Bearer xyz',
				'status'        => 'valid',
			]
		);

		$this->assertSame( '[redacted]', $context['license'] );
		$this->assertSame( '[redacted]', $context['Authorization'] );
		$this->assertSame( 'valid', $context['status'] );
	}

	/**
	 * Recurses into nested arrays so deeply-nested secrets (eg. HTTP response headers) are caught.
	 */
	public function test_redacts_nested_arrays() {
		$context = $this->processor()->context(
			[
				'response' => [
					'headers' => [
						'authorization' => 'Bearer xyz',
						'content-type'  => 'application/json',
					],
				],
			]
		);

		$this->assertSame( '[redacted]', $context['response']['headers']['authorization'] );
		$this->assertSame( 'application/json', $context['response']['headers']['content-type'] );
	}

	/**
	 * Objects are cast to arrays and recursed so an object-valued context can't smuggle secrets past redaction.
	 */
	public function test_redacts_nested_objects() {
		$obj           = new \stdClass();
		$obj->token    = 'secret-value';
		$obj->harmless = 'keep-me';

		$context = $this->processor()->context( [ 'data' => $obj ] );

		$this->assertSame( '[redacted]', $context['data']['token'] );
		$this->assertSame( 'keep-me', $context['data']['harmless'] );
	}

	/**
	 * A user object logged as context keeps its login but loses its password hash and reset key.
	 */
	public function test_redacts_user_password_hash() {
		$user = new \WP_User(
			(object) [
				'ID'                  => 7,
				'user_login'          => 'probe',
				'user_pass'           => '$wp$2y$10$abcdefghijklmnopqrstuv',
				'user_activation_key' => '1700000000:$generic$abcdef',
			]
		);

		$context = $this->processor()->context( [ 'user' => $user ] );

		$this->assertSame( '[redacted]', $context['user']['data']['user_pass'] );
		$this->assertSame( '[redacted]', $context['user']['data']['user_activation_key'] );
		$this->assertSame( 'probe', $context['user']['data']['user_login'] );
	}

	/**
	 * A circular reference must not recurse forever — the depth cap replaces the value instead of exhausting the stack.
	 */
	public function test_caps_recursion_on_circular_references() {
		$node        = new \stdClass();
		$node->child = $node;

		/* Without the depth cap this overflows the stack before returning; reaching the assertion proves it terminates. */
		$result = $this->processor()->context( [ 'root' => $node ] );

		/* Follow the self-referential chain; it must bottom out at the marker rather than loop. */
		$cursor = $result['root'];
		while ( is_array( $cursor ) ) {
			$cursor = $cursor['child'];
		}

		$this->assertSame( '[redacted]', $cursor );
	}

	/**
	 * Non-string keys and scalar values that don't match a deny-key pass through untouched.
	 */
	public function test_preserves_untargeted_values() {
		$context = $this->processor()->context(
			[
				0         => 'positional',
				'count'   => 5,
				'enabled' => true,
				'nothing' => null,
			]
		);

		$this->assertSame( [ 0 => 'positional', 'count' => 5, 'enabled' => true, 'nothing' => null ], $context );
	}

	/**
	 * The filter may add deny-keys.
	 */
	public function test_filter_adds_keys() {
		add_filter(
			'gfpdf_logging_redact_keys',
			function ( $keys ) {
				$keys[] = 'my_custom_secret';

				return $keys;
			}
		);

		$context = $this->processor()->context( [ 'my_custom_secret' => 'hunter2', 'license' => 'abc' ] );

		$this->assertSame( '[redacted]', $context['my_custom_secret'] );
		$this->assertSame( '[redacted]', $context['license'] );
	}

	/**
	 * The filter may only add keys — returning an empty set can't weaken the defaults.
	 */
	public function test_filter_cannot_remove_defaults() {
		add_filter(
			'gfpdf_logging_redact_keys',
			function () {
				return [];
			}
		);

		$context = $this->processor()->context( [ 'license' => 'abc123' ] );

		$this->assertSame( '[redacted]', $context['license'] );
	}

	/**
	 * A raw non-JSON API body stored under a benign key (eg. 'response'/'body') isn't caught by keyed redaction, so
	 * its string value is run through the same message() pattern scrub — masking the signed URLs and echoed keys the
	 * raw-body fallback path would otherwise leak.
	 */
	public function test_pattern_scrubs_context_string_leaves() {
		$context = $this->processor()->context(
			[
				'response' => 'package https://store.com/download/file.zip?signature=deadbeef',
				'body'     => 'license 098f6bcd4621d373cade4e832627b4f6 rejected',
			]
		);

		$this->assertSame( 'package https://store.com/download/file.zip?signature=[redacted]', $context['response'] );
		$this->assertSame( 'license [redacted] rejected', $context['body'] );
	}

	/**
	 * @dataProvider provider_secret_key_shapes
	 */
	public function test_redacts_secret_key_shapes( $key, $redacted ) {
		$context = $this->processor()->context( [ $key => 'value' ] );

		$this->assertSame( $redacted ? '[redacted]' : 'value', $context[ $key ] );
	}

	public function provider_secret_key_shapes() {
		return [
			'license_key'     => [ 'license_key', true ],
			'licenseKey'      => [ 'licenseKey', true ],
			'api-key'         => [ 'api-key', true ],
			'key'             => [ 'key', true ],
			'master_password' => [ 'master_password', true ],
			'passwd'          => [ 'passwd', true ],
			'client_secret'   => [ 'client_secret', true ],
			'csrf_token'      => [ 'csrf_token', true ],
			'signature'       => [ 'signature', true ],
			'credentials'     => [ 'credentials', true ],
			'form_id'         => [ 'form_id', false ],
			'license_status'  => [ 'license_status', false ],
			'monkey'          => [ 'monkey', false ],
			'bypass_cache'    => [ 'bypass_cache', false ],
		];
	}

	/**
	 * Private and protected properties are matched by their plain names, and JsonSerializable objects by their data.
	 */
	public function test_redacts_object_properties() {
		$object = new class() {
			public $name             = 'kept';
			protected $password      = 'hunter2';
			private $edd_license_key = 'abc';
		};

		$serializable = new class() implements \JsonSerializable {
			public function jsonSerialize(): array {
				return [ 'access_token' => 'abc', 'status' => 'ok' ];
			}
		};

		$context = $this->processor()->context( [ 'object' => $object, 'serializable' => $serializable ] );

		$this->assertSame( [ 'name' => 'kept', 'password' => '[redacted]', 'edd_license_key' => '[redacted]' ], $context['object'] );
		$this->assertSame( [ 'access_token' => '[redacted]', 'status' => 'ok' ], $context['serializable'] );
	}

	/**
	 * @dataProvider provider_secret_pairs
	 */
	public function test_redacts_secret_pairs_outside_urls( $value, $expected ) {
		$this->assertSame( $expected, $this->processor()->message( $value ) );
	}

	public function provider_secret_pairs() {
		return [
			'bare host'  => [ 'Requested example.com?signature=abc&pid=1', 'Requested example.com?signature=[redacted]&pid=1' ],
			'key value'  => [ 'license_key=abc rejected', 'license_key=[redacted] rejected' ],
			'json pair'  => [ 'Body {"license_key":"ab\\"c","status":"ok"}', 'Body {"license_key":"[redacted]","status":"ok"}' ],
			'nonce pair' => [ 'nonce=abc pass=def', 'nonce=[redacted] pass=[redacted]' ],
			'safe pairs' => [ 'pid=1 lid=2 monkey=3', 'pid=1 lid=2 monkey=3' ],
		];
	}

	/**
	 * The secret-key cache empties when full, and answers stay right on both sides of the reset.
	 */
	public function test_secret_key_cache_survives_overflow() {
		$processor = $this->processor();
		$probe     = [ 'password' => 'x', 'field_1' => 'kept' ];
		$probed    = [ 'password' => '[redacted]', 'field_1' => 'kept' ];
		$limit     = ( new \ReflectionClassConstant( Redact_Processor::class, 'SECRET_KEY_CACHE_LIMIT' ) )->getValue();

		$this->assertSame( $probed, $processor->context( $probe ) );

		/* Two resets, each triggered on an even index, so even indexes are secrets */
		$input    = [];
		$expected = [];
		for ( $i = 0; $i <= 2 * $limit; $i++ ) {
			$secret           = 0 === $i % 2;
			$key              = ( $secret ? 'token_' : 'field_' ) . $i;
			$input[ $key ]    = 'value';
			$expected[ $key ] = $secret ? '[redacted]' : 'value';
		}
		$this->assertSame( $expected, $processor->context( $input ) );

		$this->assertSame( $probed, $processor->context( $probe ) );
	}

	/**
	 * set-cookie is a deny-key: a Set-Cookie header can carry a session secret.
	 */
	public function test_redacts_set_cookie_key() {
		$context = $this->processor()->context( [ 'set-cookie' => 'session=abc; HttpOnly' ] );

		$this->assertSame( '[redacted]', $context['set-cookie'] );
	}

	/**
	 * @dataProvider provider_message_patterns
	 */
	public function test_redacts_message_patterns( $message, $expected ) {
		$this->assertSame( $expected, $this->processor()->message( $message ) );
	}

	public function provider_message_patterns() {
		return [
			'hex license'  => [ 'License 098f6bcd4621d373cade4e832627b4f6 rejected', 'License [redacted] rejected' ],
			'hex signature' => [ 'signature=' . str_repeat( 'e9f0bc97', 8 ) . '&expires=1790044992', 'signature=[redacted]&expires=1790044992' ],
			'bearer token' => [ 'Auth failed: Bearer abc.def.ghi', 'Auth failed: [redacted]' ],
			'google oauth' => [ 'token ya29.a0AfB_xyz-123 expired', 'token [redacted] expired' ],
			'stripe key'   => [ 'using sk_4eC39HqLyjWDarjtT1zdp7dc', 'using [redacted]' ],
			'plain text'   => [ 'nothing sensitive here', 'nothing sensitive here' ],
		];
	}

	/**
	 * Signed-link secrets live in query-string values, so mask those and keep the path and argument names.
	 */
	public function test_masks_url_query_values_in_messages() {
		$this->assertSame(
			'Download failed https://example.com/file.zip?token=[redacted]&exp=[redacted]',
			$this->processor()->message( 'Download failed https://example.com/file.zip?token=secret&exp=123' )
		);
	}

	/**
	 * @dataProvider provider_url_query_values
	 */
	public function test_masks_url_query_values( $value, $expected ) {
		$context = $this->processor()->context( [ 'request_uri' => $value ] );

		$this->assertSame( $expected, $context['request_uri'] );
	}

	public function provider_url_query_values() {
		$signature = str_repeat( 'e9f0bc97', 8 );

		return [
			'root-relative'       => [ "/pdf/632a486a7e7a8/2160/download/?expires=1790044992&signature=$signature", '/pdf/632a486a7e7a8/2160/download/?expires=1790044992&signature=[redacted]' ],
			'plain permalinks'    => [ "https://example.com/?gpdf=1&pid=632a486a7e7a8&lid=2160&action=download&print=1&signature=$signature", 'https://example.com/?gpdf=1&pid=632a486a7e7a8&lid=2160&action=download&print=1&signature=[redacted]' ],
			'protocol-relative'   => [ "//example.com/pdf/1/2/?signature=$signature", '//example.com/pdf/1/2/?signature=[redacted]' ],
			'mid-sentence'        => [ "Requested /pdf/1/2/?signature=$signature", 'Requested /pdf/1/2/?signature=[redacted]' ],
			'quoted'              => [ "url=\"/pdf/1/2/?signature=$signature\"", 'url="/pdf/1/2/?signature=[redacted]"' ],
			'json-encoded'        => [ "{\"url\":\"https:\\/\\/example.com\\/pdf\\/1\\/2\\/?signature=$signature\",\"pid\":1}", '{"url":"https:\\/\\/example.com\\/pdf\\/1\\/2\\/?signature=[redacted]","pid":1}' ],
			'html attribute'      => [ "<a href='/pdf/1/2/?expires=1&sig=abc'>PDF</a>", "<a href='/pdf/1/2/?expires=1&sig=[redacted]'>PDF</a>" ],
			'after a question'    => [ 'Valid?https://example.com/file.zip?token=abc', 'Valid?https://example.com/file.zip?token=[redacted]' ],
			'unknown secret name' => [ '/file.zip?X-Amz-Signature=abc&X-Amz-Credential=def', '/file.zip?X-Amz-Signature=[redacted]&X-Amz-Credential=[redacted]' ],
			'safe name any case'  => [ '/?PID=632a486a7e7a8&Lid=2160', '/?PID=632a486a7e7a8&Lid=2160' ],
			'value with no name'  => [ '/file.zip?abc123secret', '/file.zip?[redacted]' ],
			'empty value'         => [ '/file.zip?token=&pid=1', '/file.zip?token=&pid=1' ],
			'escaped separators'  => [ '/?gpdf=1&#038;pid=abc&amp;token=secret', '/?gpdf=1&#038;pid=abc&amp;token=[redacted]' ],
			'empty query'         => [ '/pdf/1/2/?', '/pdf/1/2/?' ],
			'plain question'      => [ 'Is the /tmp folder writable? No', 'Is the /tmp folder writable? No' ],
		];
	}

	/**
	 * A newline in message data must not be able to forge a second log line.
	 */
	public function test_collapses_line_breaks() {
		$this->assertSame(
			'line one line two line three',
			$this->processor()->message( "line one\r\nline two\nline three" )
		);
	}

	/**
	 * Non-printable control characters are stripped before redaction.
	 */
	public function test_strips_control_characters() {
		$this->assertSame( 'clean', $this->processor()->message( "cl\x00ea\x07n" ) );
	}

	/**
	 * __invoke redacts both the message body and the context in a single pass.
	 */
	public function test_invoke_redacts_message_and_context() {
		$record = [
			'message'  => 'License 098f6bcd4621d373cade4e832627b4f6 rejected',
			'context'  => [ 'license' => 'abc123', 'status' => 'invalid' ],
			'level'    => MonoLogger::toMonologLevel( MonoLogger::WARNING ),
			'channel'  => 'test',
			'datetime' => new DateTimeImmutable( true ),
			'extra'    => [],
		];

		$processed = ( $this->processor() )( $record );

		$this->assertSame( 'License [redacted] rejected', $processed['message'] );
		$this->assertSame( '[redacted]', $processed['context']['license'] );
		$this->assertSame( 'invalid', $processed['context']['status'] );
	}

	/**
	 * Works as a pushed Monolog processor end-to-end.
	 */
	public function test_works_as_monolog_processor() {
		$handler = new TestHandler();
		$logger  = new MonoLogger( 'Test', [ $handler ], [ $this->processor() ] );

		$logger->info( 'Key 098f6bcd4621d373cade4e832627b4f6', [ 'token' => 'shhh' ] );

		$this->assertTrue(
			$handler->hasRecordThatPasses(
				function ( $record ): bool {
					return $record['message'] === 'Key [redacted]' && $record['context']['token'] === '[redacted]';
				},
				MonoLogger::INFO
			)
		);
	}
}
