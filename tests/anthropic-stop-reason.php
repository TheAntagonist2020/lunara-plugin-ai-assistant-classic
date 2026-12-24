<?php
/**
 * Anthropic replies: an early stop is an error, never a result.
 *
 * Anthropic answers HTTP 200 when a reply is cut off at the output ceiling
 * or declined. Only stop_reason tells the two apart from a complete reply.
 * This test stubs the HTTP layer, runs the two REST handlers that call
 * Anthropic, and checks what an editor gets back and what is stored.
 *
 * It also checks the request itself: the saved model id goes out unchanged,
 * the body carries no new parameter, and a model that refuses the output
 * ceiling is asked once more with the ceiling the plugin sent before. The
 * wait for a reply grows with the ceiling, a reply that never arrives in time
 * reads as a sentence, and a complete reply with no text is an error too.
 *
 * Run: php tests/anthropic-stop-reason.php
 */

require __DIR__ . '/provider-fixture.php';

/**
 * A Messages API reply body.
 *
 * @param string|null       $stop_reason Stop reason, or null to leave it out.
 * @param array<int,string> $texts       One text block per entry.
 * @return array
 */
function lunara_test_message( $stop_reason, array $texts ) {
	// The model's thinking arrives as its own block. It is never reply text.
	$content = array(
		array(
			'type'      => 'thinking',
			'thinking'  => '',
			'signature' => 'sig',
		),
	);
	foreach ( $texts as $text ) {
		$content[] = array(
			'type' => 'text',
			'text' => $text,
		);
	}

	$message = array(
		'id'      => 'msg_test',
		'type'    => 'message',
		'role'    => 'assistant',
		'model'   => 'saved-model-id',
		'content' => $content,
		'usage'   => array(
			'input_tokens'  => 10,
			'output_tokens' => 20,
		),
	);
	if ( null !== $stop_reason ) {
		$message['stop_reason'] = $stop_reason;
	}

	return $message;
}

// Saved settings pin Anthropic, with a model id that is not the default. The
// plugin must send exactly what the site saved.
$GLOBALS['lunara_test_options'][ Lunara_AI_Assistant_Classic::OPTION_KEY ] = array(
	'provider'          => 'anthropic',
	'anthropic_api_key' => 'test-key-not-real',
	'anthropic_model'   => 'saved-model-id',
	'system_prompt'     => 'Test system prompt.',
);

// 1. A complete reply is returned, and the request keeps its shape.
lunara_test_reset();
lunara_test_queue( 200, lunara_test_message( 'end_turn', array( 'First title.', 'Second title.' ) ) );
$result = lunara_test_generate();

lunara_test_check( is_array( $result ) && isset( $result['text'] ) && "First title.\nSecond title." === $result['text'], 'A complete reply must come back as the joined text blocks.' );
lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), 'A complete reply must take exactly one request.' );

$request = isset( $GLOBALS['lunara_test_requests'][0] ) ? $GLOBALS['lunara_test_requests'][0] : array( 'url' => '', 'headers' => array(), 'timeout' => null, 'body' => array() );
$body    = is_array( $request['body'] ) ? $request['body'] : array();
$sent    = array_keys( $body );
sort( $sent );

lunara_test_check( 'https://api.anthropic.com/v1/messages' === $request['url'], 'The request must go to the Anthropic Messages endpoint.' );
lunara_test_check( isset( $request['headers']['x-api-key'] ) && 'test-key-not-real' === $request['headers']['x-api-key'], 'The key must travel in the x-api-key header.' );
lunara_test_check( ! empty( $request['headers']['anthropic-version'] ), 'The request must name an API version.' );
lunara_test_check( isset( $body['model'] ) && 'saved-model-id' === $body['model'], 'The saved model id must be sent unchanged.' );
lunara_test_check( array( 'max_tokens', 'messages', 'model', 'system' ) === $sent, 'The request body must carry model, max_tokens, system and messages, and nothing else. Sent: ' . implode( ', ', $sent ) );
lunara_test_check( isset( $body['system'] ) && 'Test system prompt.' === $body['system'], 'The saved system prompt must be sent as the system field.' );
lunara_test_check( isset( $body['messages'][0]['role'], $body['messages'][0]['content'] ) && 1 === count( $body['messages'] ) && 'user' === $body['messages'][0]['role'] && false !== strpos( $body['messages'][0]['content'], 'The draft body.' ), 'The draft must travel as one user message.' );
lunara_test_check(
	isset( $body['max_tokens'] )
		&& Lunara_AI_Assistant_Classic::ANTHROPIC_MAX_TOKENS === $body['max_tokens']
		&& $body['max_tokens'] > Lunara_AI_Assistant_Classic::ANTHROPIC_FALLBACK_MAX_TOKENS,
	'The first request must ask for the higher output ceiling.'
);

// The plugin waited 60 seconds while the ceiling was the earlier, lower one.
// A higher ceiling with the same wait would time out before it could fill.
// The wait per token must not shrink.
$lunara_test_earlier_timeout = 60;
lunara_test_check(
	is_int( $request['timeout'] )
		&& isset( $body['max_tokens'] )
		&& $request['timeout'] * Lunara_AI_Assistant_Classic::ANTHROPIC_FALLBACK_MAX_TOKENS >= $lunara_test_earlier_timeout * $body['max_tokens'],
	'The request must wait long enough for the higher ceiling: at least as many seconds per token as before. Timeout sent: ' . var_export( $request['timeout'], true )
);

// 2. A reply cut off at the output ceiling is an error. The partial text is not passed on.
lunara_test_reset();
lunara_test_queue( 200, lunara_test_message( 'max_tokens', array( 'PARTIAL-REPLY-MARKER and then it stops mid' ) ) );
$result = lunara_test_generate();

lunara_test_check( is_wp_error( $result ), 'A reply that stopped at max_tokens must be an error.' );
lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_truncated' === $result->get_error_code(), 'A max_tokens stop must use the truncated error code.' );
lunara_test_check( is_wp_error( $result ) && false === strpos( $result->get_error_message(), 'PARTIAL-REPLY-MARKER' ), 'The error must not carry the partial reply.' );
lunara_test_check( is_wp_error( $result ) && '' !== trim( $result->get_error_message() ), 'The truncated error must say something an editor can read.' );
lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), 'A truncated reply must not be retried by itself.' );

$data = is_wp_error( $result ) ? $result->get_error_data() : array();
lunara_test_check( isset( $data['status'] ) && $data['status'] >= 400, 'The truncated error must carry an HTTP error status for the REST response.' );

// 3. A reply cut off by the context window is the same failure.
lunara_test_reset();
lunara_test_queue( 200, lunara_test_message( 'model_context_window_exceeded', array( 'PARTIAL-REPLY-MARKER' ) ) );
$result = lunara_test_generate();

lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_truncated' === $result->get_error_code(), 'A context-window stop must use the truncated error code.' );

// 4. A declined request is an error, with or without partial text.
foreach ( array( array(), array( 'PARTIAL-REPLY-MARKER before the decline' ) ) as $texts ) {
	lunara_test_reset();
	$declined                 = lunara_test_message( 'refusal', $texts );
	$declined['stop_details'] = null;
	if ( ! $texts ) {
		$declined['content'] = array();
	}
	lunara_test_queue( 200, $declined );
	$result = lunara_test_generate();
	$label  = $texts ? 'with partial text' : 'with no content';

	lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_refusal' === $result->get_error_code(), "A refusal {$label} must use the refusal error code." );
	lunara_test_check( is_wp_error( $result ) && false === strpos( $result->get_error_message(), 'PARTIAL-REPLY-MARKER' ), "A refusal {$label} must not carry partial text." );
	lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), "A refusal {$label} must not be retried by itself." );

	$data = is_wp_error( $result ) ? $result->get_error_data() : array();
	lunara_test_check( isset( $data['status'] ) && $data['status'] >= 400, "A refusal {$label} must carry an HTTP error status." );
}

// 5. Control Desk: a complete package is stored as a snapshot.
lunara_test_reset();
lunara_test_queue( 200, lunara_test_message( 'end_turn', array( '{"summary":"Ready.","fields":{"titles":["Title one","Title two"]}}' ) ) );
$result = lunara_test_suggest();
$stored = isset( $GLOBALS['lunara_test_meta'][41][ $lunara_test_snapshots ] ) ? $GLOBALS['lunara_test_meta'][41][ $lunara_test_snapshots ] : array();

lunara_test_check( is_array( $result ) && isset( $result['fields']['titles'] ) && array( 'Title one', 'Title two' ) === $result['fields']['titles'], 'A complete Control Desk package must return its titles.' );
lunara_test_check( 1 === count( $stored ), 'A complete Control Desk package must be stored as one snapshot.' );

// 6. Control Desk: a cut-off or declined package is not stored.
foreach ( array( 'max_tokens', 'model_context_window_exceeded', 'refusal' ) as $stop_reason ) {
	lunara_test_reset();
	lunara_test_queue( 200, lunara_test_message( $stop_reason, array( '{"summary":"Half a pack","fields":{"titles":["Title one","Tit' ) ) );
	$result = lunara_test_suggest();

	lunara_test_check( is_wp_error( $result ), "A Control Desk reply that stopped with {$stop_reason} must be an error." );
	lunara_test_check( empty( $GLOBALS['lunara_test_meta'][41][ $lunara_test_snapshots ] ), "A Control Desk reply that stopped with {$stop_reason} must not be stored as a snapshot." );
}

// 7. A saved model that refuses the output ceiling is asked once more with the earlier ceiling.
lunara_test_reset();
lunara_test_queue(
	400,
	array(
		'type'  => 'error',
		'error' => array(
			'type'    => 'invalid_request_error',
			'message' => 'max_tokens: 16000 > 8192, which is the maximum allowed number of output tokens for saved-model-id',
		),
	)
);
lunara_test_queue( 200, lunara_test_message( 'end_turn', array( 'Reply from the older model.' ) ) );
$result   = lunara_test_generate();
$requests = $GLOBALS['lunara_test_requests'];

lunara_test_check( is_array( $result ) && isset( $result['text'] ) && 'Reply from the older model.' === $result['text'], 'A model that refuses the ceiling must still answer after the second request.' );
lunara_test_check( 2 === count( $requests ), 'A refused ceiling must lead to exactly one more request.' );
lunara_test_check( 2 === count( $requests ) && Lunara_AI_Assistant_Classic::ANTHROPIC_FALLBACK_MAX_TOKENS === $requests[1]['body']['max_tokens'], 'The second request must use the earlier, lower ceiling.' );
lunara_test_check( 2 === count( $requests ) && 'saved-model-id' === $requests[1]['body']['model'], 'The second request must keep the saved model id.' );

if ( 2 === count( $requests ) ) {
	$first  = $requests[0]['body'];
	$second = $requests[1]['body'];
	unset( $first['max_tokens'], $second['max_tokens'] );
	lunara_test_check( $first === $second && $requests[0]['headers'] === $requests[1]['headers'] && $requests[0]['timeout'] === $requests[1]['timeout'], 'The second request must differ from the first only in max_tokens.' );
}

// 8. If the lower ceiling is refused too, the provider's message surfaces. There is no loop.
lunara_test_reset();
for ( $i = 0; $i < 3; $i++ ) {
	lunara_test_queue(
		400,
		array(
			'type'  => 'error',
			'error' => array(
				'type'    => 'invalid_request_error',
				'message' => 'max_tokens: value is not allowed',
			),
		)
	);
}
$result = lunara_test_generate();

lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_error' === $result->get_error_code(), 'A ceiling refused twice must surface as the provider error.' );
lunara_test_check( is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'max_tokens' ), 'A ceiling refused twice must show the provider message.' );
lunara_test_check( 2 === count( $GLOBALS['lunara_test_requests'] ), 'A ceiling refused twice must stop after the second request.' );

// 9. Any other provider error is not retried.
lunara_test_reset();
lunara_test_queue(
	400,
	array(
		'type'  => 'error',
		'error' => array(
			'type'    => 'invalid_request_error',
			'message' => 'model: saved-model-id is not available',
		),
	)
);
lunara_test_queue( 200, lunara_test_message( 'end_turn', array( 'This reply must never be read.' ) ) );
$result = lunara_test_generate();
$data   = is_wp_error( $result ) ? $result->get_error_data() : array();

lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_error' === $result->get_error_code(), 'A provider error must surface as the provider error.' );
lunara_test_check( isset( $data['status'] ) && 400 === $data['status'], 'A provider error must keep the provider HTTP status.' );
lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), 'A provider error that is not about the ceiling must not be retried.' );

lunara_test_reset();
lunara_test_queue(
	529,
	array(
		'type'  => 'error',
		'error' => array(
			'type'    => 'overloaded_error',
			'message' => 'Overloaded',
		),
	)
);
$result = lunara_test_generate();

lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_error' === $result->get_error_code() && 1 === count( $GLOBALS['lunara_test_requests'] ), 'An overloaded provider must surface as one provider error.' );

// 10. A transport failure surfaces as a request failure.
lunara_test_reset();
$result = lunara_test_generate();

lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_request_failed' === $result->get_error_code(), 'A transport failure must surface as a request failure.' );

lunara_test_reset();
lunara_test_queue_transport_error( 'cURL error 6: Could not resolve host: api.anthropic.com' );
$result = lunara_test_generate();

lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_request_failed' === $result->get_error_code(), 'A transport failure that is not a timeout must stay a request failure.' );
lunara_test_check( is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'Could not resolve host' ), 'A transport failure that is not a timeout must keep its own message.' );

// 11. A body with no stop_reason keeps the earlier behaviour: the text is returned.
lunara_test_reset();
lunara_test_queue( 200, lunara_test_message( null, array( 'A reply with no stop reason.' ) ) );
$result = lunara_test_generate();

lunara_test_check( is_array( $result ) && isset( $result['text'] ) && 'A reply with no stop reason.' === $result['text'], 'A reply with no stop_reason must still be returned.' );

// 12. A reply that does not arrive in time reads as a sentence, not as a transport code.
$lunara_test_timeouts = array(
	'cURL error 28: Operation timed out after 240001 milliseconds with 0 bytes received',
	'cURL error 28: Connection timeout after 10001 ms',
	'fsocket timed out',
);
foreach ( $lunara_test_timeouts as $transport_message ) {
	lunara_test_reset();
	lunara_test_queue_transport_error( $transport_message );
	lunara_test_queue( 200, lunara_test_message( 'end_turn', array( 'This reply must never be read.' ) ) );
	$result = lunara_test_generate();
	$data   = is_wp_error( $result ) ? $result->get_error_data() : array();

	lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_timeout' === $result->get_error_code(), "A timeout ({$transport_message}) must use the timeout error code." );
	lunara_test_check( is_wp_error( $result ) && '' !== trim( $result->get_error_message() ) && false === stripos( $result->get_error_message(), 'cURL' ) && false === stripos( $result->get_error_message(), 'fsocket' ), "A timeout ({$transport_message}) must not show the transport text to the editor." );
	lunara_test_check( is_wp_error( $result ) && false !== strpos( $result->get_error_message(), (string) Lunara_AI_Assistant_Classic::REPLY_TIMEOUT ), "A timeout ({$transport_message}) must say how long the plugin waited." );
	lunara_test_check( isset( $data['status'] ) && $data['status'] >= 400, "A timeout ({$transport_message}) must carry an HTTP error status." );
	lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), "A timeout ({$transport_message}) must not be retried by itself." );
}

lunara_test_reset();
lunara_test_queue_transport_error( $lunara_test_timeouts[0] );
$result = lunara_test_suggest();

lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_timeout' === $result->get_error_code(), 'A Control Desk request that timed out must be an error.' );
lunara_test_check( empty( $GLOBALS['lunara_test_meta'][41][ $lunara_test_snapshots ] ), 'A Control Desk request that timed out must not be stored as a snapshot.' );

// 13. A complete reply with no text in it is an error. Nothing is shown or stored in its place.
$lunara_test_empty_replies = array(
	'only a thinking block' => lunara_test_message( 'end_turn', array() ),
	'blank text blocks'     => lunara_test_message( 'end_turn', array( '', "  \n " ) ),
	'no content at all'     => array_merge( lunara_test_message( 'end_turn', array() ), array( 'content' => array() ) ),
);
foreach ( $lunara_test_empty_replies as $label => $empty_reply ) {
	lunara_test_reset();
	lunara_test_queue( 200, $empty_reply );
	$result = lunara_test_generate();
	$data   = is_wp_error( $result ) ? $result->get_error_data() : array();

	lunara_test_check( is_wp_error( $result ) && 'lunara_anthropic_empty' === $result->get_error_code(), "A reply with {$label} must use the empty error code." );
	lunara_test_check( is_wp_error( $result ) && '' !== trim( $result->get_error_message() ), "A reply with {$label} must say something an editor can read." );
	lunara_test_check( isset( $data['status'] ) && $data['status'] >= 400, "A reply with {$label} must carry an HTTP error status." );
	lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), "A reply with {$label} must not be retried by itself." );

	lunara_test_reset();
	lunara_test_queue( 200, $empty_reply );
	$result = lunara_test_suggest();

	lunara_test_check( is_wp_error( $result ), "A Control Desk reply with {$label} must be an error." );
	lunara_test_check( empty( $GLOBALS['lunara_test_meta'][41][ $lunara_test_snapshots ] ), "A Control Desk reply with {$label} must not be stored as a snapshot." );
}

lunara_test_finish( 'Anthropic stop reason' );
