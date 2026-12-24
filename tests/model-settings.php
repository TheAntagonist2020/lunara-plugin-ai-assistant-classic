<?php
/**
 * Saved models: a model that is gone does not stop the assistant.
 *
 * Until 0.6.4 each save of the settings form also stored the default model of
 * that day, so a site can hold a model that its provider shut down since. This
 * test checks three things. An old default reads as the current default. The
 * settings form no longer stores a default. A model that a person typed goes
 * out unchanged, and when the provider does not offer it, the default model
 * answers and the editor is told.
 *
 * Run: php tests/model-settings.php
 */

require __DIR__ . '/provider-fixture.php';

function current_user_can() {
	return true;
}

function wp_unslash( $value ) {
	return $value;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $text ) {
	return esc_html( $text );
}

function esc_textarea( $text ) {
	return esc_html( $text );
}

function esc_html_e( $text ) {
	echo esc_html( $text );
}

function selected( $value, $current ) {
	echo $value === $current ? ' selected="selected"' : '';
}

function settings_fields() {
}

function submit_button() {
}

/**
 * Render the settings page and read it as a browser does.
 *
 * @return array The values that a submit sends, the placeholders, and the visible text.
 */
function lunara_test_settings_page() {
	ob_start();
	Lunara_AI_Assistant_Classic::render_settings_page();
	$document = new DOMDocument();
	$document->loadHTML( '<!DOCTYPE html><meta charset="utf-8">' . ob_get_clean(), LIBXML_NOERROR | LIBXML_NOWARNING );

	$page = array(
		'values'       => array(),
		'placeholders' => array(),
		'text'         => $document->textContent,
	);
	foreach ( ( new DOMXPath( $document ) )->query( '//input | //select/option[@selected] | //textarea' ) as $element ) {
		$named = 'option' === $element->nodeName ? $element->parentNode : $element;
		if ( 'checkbox' === $element->getAttribute( 'type' ) || ! preg_match( '/\[(\w+)\]$/', $named->getAttribute( 'name' ), $match ) ) {
			continue;
		}
		$page['values'][ $match[1] ]       = 'textarea' === $element->nodeName ? $element->textContent : $element->getAttribute( 'value' );
		$page['placeholders'][ $match[1] ] = $element->getAttribute( 'placeholder' );
	}

	return $page;
}

$lunara_test_defaults = Lunara_AI_Assistant_Classic::default_settings();
$lunara_test_old      = array(
	'openai'    => 'gpt-4o',
	'anthropic' => 'claude-sonnet-4-20250514',
	'gemini'    => 'gemini-2.0-flash',
);

foreach ( $lunara_test_old as $provider => $old_model ) {
	$field   = Lunara_AI_Assistant_Classic::MODEL_FIELDS[ $provider ];
	$default = $lunara_test_defaults[ $field ];

	// 1. An old default, an empty value and a missing value all use the current default.
	$saved_values = array(
		'the old default' => array( $field => $old_model ),
		'an empty value'  => array( $field => '' ),
		'no value'        => array(),
	);
	foreach ( $saved_values as $label => $saved ) {
		lunara_test_settings( $provider, $saved );
		lunara_test_reset();
		lunara_test_queue( 200, lunara_test_answer( $provider, 'A title.' ) );
		$result = lunara_test_generate();

		lunara_test_check( $default === lunara_test_sent_model( $GLOBALS['lunara_test_requests'][0] ), "With {$label} saved, {$provider} must be asked for the default model." );
		lunara_test_check( is_array( $result ) && $default === $result['model'] && '' === $result['notice'], "With {$label} saved, a {$provider} reply must name the default model and carry no notice." );
	}
	lunara_test_check( ! in_array( $default, Lunara_AI_Assistant_Classic::OLD_DEFAULT_MODELS, true ), "The current {$provider} default must not be on the list of old defaults." );

	// 2. The settings form shows the default as a placeholder and does not store it.
	lunara_test_settings( $provider, array( $field => $old_model ) );
	$page   = lunara_test_settings_page();
	$stored = Lunara_AI_Assistant_Classic::sanitize_settings( $page['values'] );

	lunara_test_check( '' === $page['values'][ $field ] && $default === $page['placeholders'][ $field ], "With the old {$provider} default saved, the field must be empty and name the current default." );
	lunara_test_check( false !== strpos( $page['text'], $old_model ), "The settings page must say that the saved {$provider} model {$old_model} is not used." );
	lunara_test_check( '' === $stored[ $field ], "A save of the form must not store a default {$provider} model." );
	lunara_test_check( 'Test system prompt.' === $stored['system_prompt'] && $provider === $stored['provider'], 'A save of the form must keep the system prompt and the provider.' );
	lunara_test_check( array( 'test-key-not-real' ) === array_values( array_unique( array( $stored['api_key'], $stored['anthropic_api_key'], $stored['gemini_api_key'] ) ) ), 'A save of the form must keep the stored keys.' );
	lunara_test_check( ! in_array( 'test-key-not-real', $page['values'], true ) && false === strpos( $page['text'], 'test-key-not-real' ), 'The settings page must not print a stored key.' );

	// 3. A model that a person typed stays, in the form and in the option.
	lunara_test_settings( $provider, array( $field => 'typed-model-id' ) );
	$page   = lunara_test_settings_page();
	$stored = Lunara_AI_Assistant_Classic::sanitize_settings( $page['values'] );

	lunara_test_check( 'typed-model-id' === $page['values'][ $field ] && 'typed-model-id' === $stored[ $field ], "A typed {$provider} model must survive a save of the form." );
	lunara_test_check( false === strpos( $page['text'], 'out of date' ), "A typed {$provider} model must not be called out of date." );
}

// 4. A typed model that the provider does not offer: the default model answers
// the same request once, and the editor is told.
$lunara_test_gone = array(
	array( 'openai', 404, array( 'error' => array( 'message' => 'The model `typed-model-id` has been deprecated.', 'type' => 'invalid_request_error', 'code' => 'model_not_found' ) ) ),
	array( 'openai', 400, array( 'error' => array( 'message' => 'The requested model typed-model-id does not exist.', 'type' => 'invalid_request_error', 'code' => 'model_not_found' ) ) ),
	array( 'anthropic', 404, array( 'type' => 'error', 'error' => array( 'type' => 'not_found_error', 'message' => 'model: typed-model-id' ) ) ),
	array( 'gemini', 404, array( 'error' => array( 'code' => 404, 'message' => 'models/typed-model-id is not found.', 'status' => 'NOT_FOUND' ) ) ),
);
foreach ( $lunara_test_gone as list( $provider, $status, $gone ) ) {
	$field   = Lunara_AI_Assistant_Classic::MODEL_FIELDS[ $provider ];
	$default = $lunara_test_defaults[ $field ];
	$name    = "A typed {$provider} model that answers HTTP {$status}";

	lunara_test_settings( $provider, array( $field => 'typed-model-id' ) );
	lunara_test_reset();
	lunara_test_queue( $status, $gone );
	lunara_test_queue( 200, lunara_test_answer( $provider, 'A title.' ) );
	$result   = lunara_test_generate();
	$requests = $GLOBALS['lunara_test_requests'];

	lunara_test_check( 2 === count( $requests ) && 'typed-model-id' === lunara_test_sent_model( $requests[0] ) && $default === lunara_test_sent_model( $requests[1] ), "{$name} must lead to one more request, with the default model." );
	lunara_test_check( is_array( $result ) && 'A title.' === $result['text'] && $default === $result['model'], "{$name} must still give the editor a reply." );
	lunara_test_check( is_array( $result ) && false !== strpos( $result['notice'], 'typed-model-id' ) && false !== strpos( $result['notice'], $default ), "{$name} must give a notice that names both models." );

	unset( $requests[0]['url'], $requests[1]['url'], $requests[0]['body']['model'], $requests[1]['body']['model'] );
	lunara_test_check( $requests[0] === $requests[1], "{$name} must repeat the same request." );

	// Control Desk stores the reply with the model that wrote it.
	lunara_test_reset();
	lunara_test_queue( $status, $gone );
	lunara_test_queue( 200, lunara_test_answer( $provider, '{"summary":"Ready.","fields":{"titles":["Title one"]}}' ) );
	lunara_test_suggest();
	$snapshots = $GLOBALS['lunara_test_meta'][41][ $lunara_test_snapshots ];
	lunara_test_check( 1 === count( $snapshots ) && $default === $snapshots[0]['model'], "{$name} must leave one snapshot that names the default model." );

	// When the default fails too, the editor sees the error about the saved model.
	lunara_test_reset();
	lunara_test_queue( $status, $gone );
	lunara_test_queue( 500, array( 'error' => array( 'message' => 'The second error.' ) ) );
	$result = lunara_test_generate();
	lunara_test_check( is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'typed-model-id' ) && 2 === count( $GLOBALS['lunara_test_requests'] ), "{$name} must show the first error when the default model fails too." );

	// The default model itself has no second model to fall back to.
	lunara_test_settings( $provider );
	lunara_test_reset();
	lunara_test_queue( $status, $gone );
	lunara_test_check( is_wp_error( lunara_test_generate() ) && 1 === count( $GLOBALS['lunara_test_requests'] ), "A default {$provider} model that answers HTTP {$status} must not be asked twice." );
}

// 5. Any other error is not about the model, so it is not answered by a second model.
foreach ( array_keys( $lunara_test_old ) as $provider ) {
	lunara_test_settings( $provider, array( Lunara_AI_Assistant_Classic::MODEL_FIELDS[ $provider ] => 'typed-model-id' ) );
	foreach ( array( 400, 401, 403, 429, 500, 503 ) as $status ) {
		lunara_test_reset();
		lunara_test_queue( $status, array( 'error' => array( 'message' => 'Another error.' ) ) );
		lunara_test_check( is_wp_error( lunara_test_generate() ) && 1 === count( $GLOBALS['lunara_test_requests'] ), "A {$provider} error with HTTP {$status} must not switch the model." );
	}
}

lunara_test_finish( 'Saved models' );
