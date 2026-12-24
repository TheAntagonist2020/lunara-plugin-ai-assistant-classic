<?php
/**
 * OpenAI and Gemini replies: only a complete answer is a result.
 *
 * Both providers answer HTTP 200 when a reply was cut off, was declined or
 * holds no text. This test hands the two REST handlers replies in the shapes
 * that the providers document. It checks what an editor gets back, what is
 * stored, and what was sent.
 *
 * Run: php tests/openai-gemini-replies.php
 */

require __DIR__ . '/provider-fixture.php';

/**
 * An OpenAI Responses API reply.
 *
 * @param array $output Output items.
 * @param array $more   Fields that differ from a completed reply.
 * @return array
 */
function lunara_test_openai( array $output, array $more = array() ) {
	return array_merge(
		array(
			'object'             => 'response',
			'status'             => 'completed',
			'error'              => null,
			'incomplete_details' => null,
			'output'             => $output,
		),
		$more
	);
}

/**
 * One OpenAI message item.
 *
 * @param array<int,string> $texts One output_text part per entry.
 * @param array             $more  Further fields of the item.
 * @return array
 */
function lunara_test_openai_message( array $texts, array $more = array() ) {
	$content = array();
	foreach ( $texts as $text ) {
		$content[] = array(
			'type'        => 'output_text',
			'text'        => $text,
			'annotations' => array(),
		);
	}

	return array_merge(
		array(
			'type'    => 'message',
			'role'    => 'assistant',
			'content' => $content,
		),
		$more
	);
}

/**
 * A Gemini generateContent reply.
 *
 * @param array       $parts         Content parts.
 * @param string|null $finish_reason Finish reason, or null to leave it out.
 * @return array
 */
function lunara_test_gemini( array $parts, $finish_reason ) {
	$candidate = array(
		'content' => array(
			'role'  => 'model',
			'parts' => $parts,
		),
	);
	if ( null !== $finish_reason ) {
		$candidate['finishReason'] = $finish_reason;
	}

	return array( 'candidates' => array( $candidate ) );
}

$lunara_test_partial   = 'PARTIAL-REPLY-MARKER and then it stops mid';
$lunara_test_reasoning = array(
	'type'    => 'reasoning',
	'summary' => array(
		array(
			'type' => 'summary_text',
			'text' => 'NOT-THE-ANSWER',
		),
	),
);
$lunara_test_thought   = array(
	'text'    => 'NOT-THE-ANSWER',
	'thought' => true,
);

// 1. A complete reply is returned whole, without the model's reasoning or its
// progress notes. The parts of one answer join without a line break of our own.
$lunara_test_complete = array(
	'openai' => array(
		'reasoning, a progress note and an answer in 2 parts' => lunara_test_openai(
			array(
				$lunara_test_reasoning,
				lunara_test_openai_message( array( 'NOT-THE-ANSWER' ), array( 'phase' => 'commentary' ) ),
				lunara_test_openai_message( array( 'First ti', "tle.\nSecond title.\n" ), array( 'phase' => 'final_answer' ) ),
			)
		),
		'no status field' => array( 'output' => array( lunara_test_openai_message( array( "First title.\nSecond title." ) ) ) ),
	),
	'gemini' => array(
		'a thought and an answer in 2 parts' => lunara_test_gemini( array( $lunara_test_thought, array( 'text' => 'First ti' ), array( 'text' => "tle.\nSecond title.\n" ) ), 'STOP' ),
		'no finish reason'                   => lunara_test_gemini( array( array( 'text' => "First title.\nSecond title." ) ), null ),
	),
);
foreach ( $lunara_test_complete as $provider => $replies ) {
	lunara_test_settings( $provider );
	foreach ( $replies as $label => $reply ) {
		lunara_test_reset();
		lunara_test_queue( 200, $reply );
		$result = lunara_test_generate();

		lunara_test_check( is_array( $result ) && "First title.\nSecond title." === $result['text'], "A {$provider} reply with {$label} must return the answer, whole and alone." );
		lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), "A {$provider} reply with {$label} must take exactly one request." );
	}
}

// 2. A reply that was cut off, was declined or holds no text is an error. The
// editor box does not show it and Control Desk does not store it.
$lunara_test_unusable = array(
	'openai' => array(
		'that ran into the output limit' => array( 'truncated', lunara_test_openai( array( lunara_test_openai_message( array( $lunara_test_partial ), array( 'status' => 'incomplete' ) ) ), array( 'status' => 'incomplete', 'incomplete_details' => array( 'reason' => 'max_output_tokens' ) ) ) ),
		'that the content filter stopped' => array( 'refusal', lunara_test_openai( array( lunara_test_openai_message( array( $lunara_test_partial ) ) ), array( 'status' => 'incomplete', 'incomplete_details' => array( 'reason' => 'content_filter' ) ) ) ),
		'that the model declined'         => array( 'refusal', lunara_test_openai( array( lunara_test_openai_message( array( $lunara_test_partial ), array( 'content' => array( array( 'type' => 'output_text', 'text' => $lunara_test_partial ), array( 'type' => 'refusal', 'refusal' => $lunara_test_partial ) ) ) ) ) ) ),
		'that failed'                     => array( 'stopped', lunara_test_openai( array(), array( 'status' => 'failed', 'error' => array( 'code' => 'server_error', 'message' => 'THE-REASON' ) ) ) ),
		'that was cancelled'              => array( 'stopped', lunara_test_openai( array( lunara_test_openai_message( array( $lunara_test_partial ) ) ), array( 'status' => 'cancelled' ) ) ),
		'with reasoning only'             => array( 'empty', lunara_test_openai( array( $lunara_test_reasoning ) ) ),
		'with a blank answer'             => array( 'empty', lunara_test_openai( array( lunara_test_openai_message( array( " \n " ) ) ) ) ),
	),
	'gemini' => array(
		'that ran into the output limit'      => array( 'truncated', lunara_test_gemini( array( array( 'text' => $lunara_test_partial ) ), 'MAX_TOKENS' ) ),
		'that needs a continuation'           => array( 'truncated', lunara_test_gemini( array( array( 'text' => $lunara_test_partial ) ), 'CONTINUATION' ) ),
		'to a blocked prompt'                 => array( 'refusal', array( 'promptFeedback' => array( 'blockReason' => 'PROHIBITED_CONTENT' ) ) ),
		'that a safety filter stopped'        => array( 'stopped', lunara_test_gemini( array( array( 'text' => $lunara_test_partial ) ), 'SAFETY' ) ),
		'that stopped for an unknown reason'  => array( 'stopped', lunara_test_gemini( array( array( 'text' => $lunara_test_partial ) ), 'THE-REASON' ) ),
		'with a thought only'                 => array( 'empty', lunara_test_gemini( array( $lunara_test_thought ), 'STOP' ) ),
		'with no candidate'                   => array( 'empty', array( 'candidates' => array() ) ),
	),
);
foreach ( $lunara_test_unusable as $provider => $replies ) {
	lunara_test_settings( $provider );
	foreach ( $replies as $label => list( $kind, $reply ) ) {
		$name = "A {$provider} reply {$label}";

		lunara_test_reset();
		lunara_test_queue( 200, $reply );
		$result  = lunara_test_generate();
		$message = is_wp_error( $result ) ? $result->get_error_message() : '';
		$data    = is_wp_error( $result ) ? $result->get_error_data() : array();

		lunara_test_check( is_wp_error( $result ) && "lunara_{$provider}_{$kind}" === $result->get_error_code(), "{$name} must be the error lunara_{$provider}_{$kind}." );
		lunara_test_check( '' !== $message && false === strpos( $message, 'PARTIAL-REPLY-MARKER' ), "{$name} must say something an editor can read, without the partial text." );
		lunara_test_check( isset( $data['status'] ) && $data['status'] >= 400, "{$name} must carry an HTTP error status." );
		lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), "{$name} must not be retried by itself." );
		if ( false !== strpos( json_encode( $reply ), 'THE-REASON' ) ) {
			lunara_test_check( false !== strpos( $message, 'THE-REASON' ), "{$name} must pass on the reason that the provider gave." );
		}

		lunara_test_reset();
		lunara_test_queue( 200, $reply );
		lunara_test_check( is_wp_error( lunara_test_suggest() ) && empty( $GLOBALS['lunara_test_meta'][41][ $lunara_test_snapshots ] ), "{$name} must not be stored as a snapshot." );
	}
}

// 3. The request: the key travels in a header only, and the draft, the system
// prompt and the saved model go out unchanged.
$lunara_test_headers = array(
	'openai' => array( 'Authorization', 'Bearer test-key-not-real' ),
	'gemini' => array( 'x-goog-api-key', 'test-key-not-real' ),
);
foreach ( $lunara_test_headers as $provider => list( $header, $value ) ) {
	lunara_test_settings( $provider, array( Lunara_AI_Assistant_Classic::MODEL_FIELDS[ $provider ] => 'saved-model-id' ) );
	lunara_test_reset();
	lunara_test_queue( 200, lunara_test_answer( $provider, 'A title.' ) );
	lunara_test_generate();
	$request = $GLOBALS['lunara_test_requests'][0];
	$sent    = json_encode( $request['body'] );

	lunara_test_check( isset( $request['headers'][ $header ] ) && $value === $request['headers'][ $header ], "The {$provider} key must travel in the {$header} header." );
	lunara_test_check( false === strpos( $request['url'] . $sent, 'test-key-not-real' ), "The {$provider} key must not be in the URL or in the body." );
	lunara_test_check( 'saved-model-id' === lunara_test_sent_model( $request ), "The saved {$provider} model must be sent unchanged." );
	lunara_test_check( false !== strpos( $sent, 'The draft body.' ) && false !== strpos( $sent, 'Test system prompt.' ), "The {$provider} request must carry the draft and the saved system prompt." );
	lunara_test_check( Lunara_AI_Assistant_Classic::REPLY_TIMEOUT === $request['timeout'], "The {$provider} request must wait as long as every other provider request." );
}

// 4. Gemini answers in JSON only for the caller that reads JSON.
lunara_test_settings( 'gemini' );
lunara_test_reset();
lunara_test_queue( 200, lunara_test_answer( 'gemini', 'A title.' ) );
lunara_test_queue( 200, lunara_test_answer( 'gemini', '{"summary":"Ready.","fields":{"titles":["Title one"]}}' ) );
lunara_test_generate();
$result   = lunara_test_suggest();
$requests = $GLOBALS['lunara_test_requests'];

lunara_test_check( ! isset( $requests[0]['body']['generationConfig']['responseMimeType'] ), 'The editor box must not ask Gemini for JSON.' );
lunara_test_check( isset( $requests[1]['body']['generationConfig']['responseMimeType'] ) && 'application/json' === $requests[1]['body']['generationConfig']['responseMimeType'], 'Control Desk must ask Gemini for JSON.' );
lunara_test_check( is_array( $result ) && array( 'Title one' ) === $result['fields']['titles'], 'Control Desk must read the titles out of the JSON reply.' );

// 5. A provider error keeps its status and its own words. A transport failure
// keeps its own words, except a timeout, which reads as a sentence.
foreach ( array( 'openai', 'gemini' ) as $provider ) {
	lunara_test_settings( $provider );

	lunara_test_reset();
	lunara_test_queue( 429, array( 'error' => array( 'message' => 'You exceeded your current quota.' ) ) );
	$result = lunara_test_generate();
	$data   = is_wp_error( $result ) ? $result->get_error_data() : array();
	lunara_test_check( is_wp_error( $result ) && "lunara_{$provider}_error" === $result->get_error_code() && 'You exceeded your current quota.' === $result->get_error_message() && 429 === $data['status'], "A {$provider} error must keep the status and the words of the provider." );

	lunara_test_reset();
	$GLOBALS['lunara_test_responses'][] = array(
		'response' => array( 'code' => 502 ),
		'body'     => '<html>Bad gateway</html>',
	);
	$result = lunara_test_generate();
	lunara_test_check( is_wp_error( $result ) && "lunara_{$provider}_error" === $result->get_error_code() && '' !== $result->get_error_message(), "A {$provider} error without JSON must still say something." );

	lunara_test_reset();
	lunara_test_queue_transport_error( 'cURL error 6: Could not resolve host' );
	$result = lunara_test_generate();
	lunara_test_check( is_wp_error( $result ) && "lunara_{$provider}_request_failed" === $result->get_error_code() && 'cURL error 6: Could not resolve host' === $result->get_error_message(), "A {$provider} transport failure must keep its own message." );

	lunara_test_reset();
	lunara_test_queue_transport_error( 'cURL error 28: Operation timed out after 240001 milliseconds with 0 bytes received' );
	$result = lunara_test_generate();
	lunara_test_check( is_wp_error( $result ) && "lunara_{$provider}_timeout" === $result->get_error_code() && false === stripos( $result->get_error_message(), 'cURL' ), "A {$provider} timeout must read as a sentence." );
	lunara_test_check( 1 === count( $GLOBALS['lunara_test_requests'] ), "A {$provider} timeout must not be retried by itself." );
}

lunara_test_finish( 'OpenAI and Gemini replies' );
