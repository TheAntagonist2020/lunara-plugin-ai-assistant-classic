<?php
/**
 * Shared stand-ins for the provider tests: the WordPress functions that the
 * plugin calls, a queue in place of the HTTP layer, one draft post, and the
 * check counter. No request leaves the machine.
 *
 * Helper, not a test (AGENTS.md: `*-fixture.php`).
 */

define( 'ABSPATH', __DIR__ . '/' );

// A key in the shell must never reach this test. Settings supply a fake one.
foreach ( array( 'ANTHROPIC_API_KEY', 'OPENAI_API_KEY', 'GEMINI_API_KEY', 'GOOGLE_API_KEY' ) as $lunara_test_env ) {
	putenv( $lunara_test_env );
}

$GLOBALS['lunara_test_options']   = array();
$GLOBALS['lunara_test_posts']     = array();
$GLOBALS['lunara_test_meta']      = array();
$GLOBALS['lunara_test_requests']  = array();
$GLOBALS['lunara_test_responses'] = array();

class WP_Error {
	/** @var string */
	private $code;
	/** @var string */
	private $message;
	/** @var mixed */
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

class WP_REST_Request {
	/** @var array */
	private $params;

	public function __construct( array $params = array() ) {
		$this->params = $params;
	}

	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}
}

class WP_Post {
	public $ID           = 0;
	public $post_type    = 'journal';
	public $post_status  = 'draft';
	public $post_title   = '';
	public $post_excerpt = '';
	public $post_content = '';
}

function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://example.test/wp-content/plugins/' . basename( dirname( $file ) ) . '/';
}

function add_action() {
}

function __( $text ) {
	return $text;
}

function absint( $value ) {
	return abs( (int) $value );
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['lunara_test_options'] ) ? $GLOBALS['lunara_test_options'][ $name ] : $default;
}

function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, (array) $args );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_text_field( $text ) {
	return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) );
}

function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function wp_json_encode( $data, $options = 0 ) {
	return json_encode( $data, $options );
}

function rest_ensure_response( $data ) {
	return $data;
}

function get_post( $post_id ) {
	return isset( $GLOBALS['lunara_test_posts'][ $post_id ] ) ? $GLOBALS['lunara_test_posts'][ $post_id ] : null;
}

function get_the_title( $post ) {
	return $post->post_title;
}

function has_post_thumbnail( $post_id ) {
	return false;
}

function taxonomy_exists( $taxonomy ) {
	return false;
}

function get_post_meta( $post_id, $key, $single = false ) {
	return isset( $GLOBALS['lunara_test_meta'][ $post_id ][ $key ] ) ? $GLOBALS['lunara_test_meta'][ $post_id ][ $key ] : '';
}

function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['lunara_test_meta'][ $post_id ][ $key ] = $value;
	return true;
}

/**
 * The stubbed HTTP layer. It records each request and hands back the next
 * queued response. A test that sends more requests than it queued fails.
 */
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['lunara_test_requests'][] = array(
		'url'     => $url,
		'headers' => isset( $args['headers'] ) ? $args['headers'] : array(),
		'timeout' => isset( $args['timeout'] ) ? $args['timeout'] : null,
		'body'    => json_decode( isset( $args['body'] ) ? (string) $args['body'] : '', true ),
	);

	if ( ! $GLOBALS['lunara_test_responses'] ) {
		return new WP_Error( 'lunara_test_unqueued', 'The test queued no response for this request.' );
	}

	return array_shift( $GLOBALS['lunara_test_responses'] );
}

function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? $response['response']['code'] : '';
}

function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? $response['body'] : '';
}

require dirname( __DIR__ ) . '/lunara-ai-assistant-classic.php';

$lunara_test_failures = array();
$lunara_test_checks   = 0;

function lunara_test_check( $condition, $message ) {
	global $lunara_test_failures, $lunara_test_checks;
	++$lunara_test_checks;
	if ( ! $condition ) {
		$lunara_test_failures[] = $message;
	}
}

/**
 * Queue one HTTP response from a provider.
 *
 * @param int   $status HTTP status.
 * @param array $body   Decoded body.
 */
function lunara_test_queue( $status, array $body ) {
	$GLOBALS['lunara_test_responses'][] = array(
		'response' => array( 'code' => $status ),
		'body'     => json_encode( $body ),
	);
}

/**
 * Queue one transport failure, as wp_remote_post() reports it.
 *
 * @param string $message Transport message.
 */
function lunara_test_queue_transport_error( $message ) {
	$GLOBALS['lunara_test_responses'][] = new WP_Error( 'http_request_failed', $message );
}

function lunara_test_reset() {
	$GLOBALS['lunara_test_requests']  = array();
	$GLOBALS['lunara_test_responses'] = array();
	$GLOBALS['lunara_test_meta']      = array();
}

function lunara_test_generate() {
	return Lunara_AI_Assistant_Classic::rest_generate(
		new WP_REST_Request(
			array(
				'mode'        => 'titles',
				'postType'    => 'journal',
				'postTitle'   => 'A working title',
				'postContent' => '<p>The draft body.</p>',
				'notes'       => 'Sharper, please.',
			)
		)
	);
}

function lunara_test_suggest() {
	return Lunara_AI_Assistant_Classic::rest_suggest(
		new WP_REST_Request(
			array(
				'postId' => 41,
				'intent' => 'package',
				'note'   => '',
			)
		)
	);
}

$lunara_test_post               = new WP_Post();
$lunara_test_post->ID           = 41;
$lunara_test_post->post_title   = 'A working title';
$lunara_test_post->post_content = '<p>The draft body.</p>';
$GLOBALS['lunara_test_posts'][41] = $lunara_test_post;

$lunara_test_snapshots = Lunara_AI_Assistant_Classic::SUGGESTION_META;

/**
 * Save settings that pin one provider, with a fake key.
 *
 * @param string $provider Provider key.
 * @param array  $settings Further saved settings.
 */
function lunara_test_settings( $provider, array $settings = array() ) {
	$GLOBALS['lunara_test_options'][ Lunara_AI_Assistant_Classic::OPTION_KEY ] = array_merge(
		array(
			'provider'          => $provider,
			'api_key'           => 'test-key-not-real',
			'anthropic_api_key' => 'test-key-not-real',
			'gemini_api_key'    => 'test-key-not-real',
			'system_prompt'     => 'Test system prompt.',
		),
		$settings
	);
}

/**
 * The body of a complete reply, in the shape that each provider documents.
 *
 * @param string $provider Provider key.
 * @param string $text     The answer.
 * @return array
 */
function lunara_test_answer( $provider, $text ) {
	if ( 'openai' === $provider ) {
		return array(
			'status' => 'completed',
			'output' => array(
				array(
					'type'    => 'message',
					'content' => array(
						array(
							'type' => 'output_text',
							'text' => $text,
						),
					),
				),
			),
		);
	}

	if ( 'gemini' === $provider ) {
		return array(
			'candidates' => array(
				array(
					'content'      => array(
						'role'  => 'model',
						'parts' => array( array( 'text' => $text ) ),
					),
					'finishReason' => 'STOP',
				),
			),
		);
	}

	return array(
		'stop_reason' => 'end_turn',
		'content'     => array(
			array(
				'type' => 'text',
				'text' => $text,
			),
		),
	);
}

/**
 * The model that a recorded request asked for. Gemini names it in the URL.
 *
 * @param array $request Recorded request.
 * @return string
 */
function lunara_test_sent_model( array $request ) {
	if ( preg_match( '#/models/([^/:]+):generateContent$#', $request['url'], $match ) ) {
		return rawurldecode( $match[1] );
	}

	return isset( $request['body']['model'] ) ? $request['body']['model'] : '';
}

/**
 * Print the result of a test file and end it.
 *
 * @param string $name Name of the test.
 */
function lunara_test_finish( $name ) {
	global $lunara_test_failures, $lunara_test_checks;

	if ( $lunara_test_failures ) {
		fwrite( STDERR, "{$name} test failed:\n- " . implode( "\n- ", $lunara_test_failures ) . "\n" );
		exit( 1 );
	}

	echo "{$name} test passed: {$lunara_test_checks} checks.\n";
}
