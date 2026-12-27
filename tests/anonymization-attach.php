<?php
/**
 * Attach-event rendering with anonymization mode option values.
 *
 * Run: php tests/anonymization-attach.php
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function __( $text, $domain = null ) {
	return $text;
}

function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}

function _n( $single, $plural, $number, $domain = null ) {
	return ( 1 === (int) $number ) ? $single : $plural;
}

function wp_list_pluck( $list, $field ) {
	$out = array();
	foreach ( (array) $list as $item ) {
		if ( is_array( $item ) && isset( $item[ $field ] ) ) {
			$out[] = $item[ $field ];
		} elseif ( is_object( $item ) && isset( $item->$field ) ) {
			$out[] = $item->$field;
		}
	}
	return $out;
}

function get_current_user_id() {
	return 0;
}

function is_user_logged_in() {
	return false;
}

function current_user_can( $cap ) {
	return false;
}

function current_time( $type ) {
	return 1700000000;
}

function date_i18n( $format, $timestamp = false ) {
	return date( $format, false === $timestamp ? time() : (int) $timestamp );
}

function get_userdata( $user_id ) {
	$user               = new stdClass();
	$user->display_name = ( 7 === (int) $user_id ) ? 'Alice Example' : 'Bob Example';
	return $user;
}

class AnonymizationAttachFs {
	public $ultimate = true;

	public function is_plan( $plan ) {
		return $this->ultimate && 'ultimate' === $plan;
	}
}

$courtres_fs = new AnonymizationAttachFs();

function cr_fs() {
	global $courtres_fs;
	return $courtres_fs;
}

class AnonymizationAttachWpdb {
	public $prefix       = 'wp_';
	public $option_value = '1';
	public $has_option   = true;

	public function prepare( $query, $args = array() ) {
		$values = ( is_array( $args ) && func_num_args() === 2 ) ? $args : array_slice( func_get_args(), 1 );
		$query  = str_replace( array( "'%s'", '"%s"' ), '%s', $query );
		$query  = preg_replace( '|(?<!%)%s|', "'%s'", $query );
		foreach ( $values as &$value ) {
			if ( is_float( $value ) ) {
				continue;
			}
			$value = addslashes( (string) $value );
		}
		unset( $value );
		$prepared = vsprintf( $query, $values );
		if ( ! is_string( $prepared ) ) {
			throw new RuntimeException( 'prepare failed for ' . $query );
		}
		return $prepared;
	}

	public function get_row( $query ) {
		if ( false !== strpos( $query, 'option_anonymization_mode' ) ) {
			if ( ! $this->has_option ) {
				return null;
			}
			return (object) array(
				'option_name'  => 'option_anonymization_mode',
				'option_value' => $this->option_value,
			);
		}
		return null;
	}

	public function get_results( $query, $output = OBJECT ) {
		return array(
			array(
				'user_id'    => 7,
				'created_at' => '2026-01-01 10:00:00',
			),
			array(
				'user_id'    => 8,
				'created_at' => '2026-01-01 10:05:00',
			),
		);
	}

	public function get_var( $query ) {
		return 0;
	}
}

$wpdb = new AnonymizationAttachWpdb();

require dirname( __DIR__ ) . '/includes/class-courtres-base.php';
require dirname( __DIR__ ) . '/includes/class-courtres-event-attachment.php';
require dirname( __DIR__ ) . '/public/class-courtres-public.php';

$failures = 0;

function check( $label, $condition, $detail = '' ) {
	global $failures;
	if ( $condition ) {
		echo "ok  $label\n";
		return;
	}
	$failures++;
	echo "FAIL $label" . ( $detail ? " — $detail" : '' ) . "\n";
}

$public = new Courtres_Public( 'court-reservation', '1.12.5' );
$build  = new ReflectionMethod( 'Courtres_Public', 'build_event_attach_html' );
$build->setAccessible( true );

$block = (object) array(
	'id'             => 11,
	'attach_enabled' => 1,
	'attach_max'     => 8,
	'end_ts'         => strtotime( '2026-12-31 18:00:00' ),
);
$court = (object) array( 'id' => 3 );

function render_attach_html( $mode ) {
	global $public, $build, $block, $court;
	return $build->invoke( $public, $block, '2099-01-15', $court, $mode );
}

$wpdb->option_value = '1';
$mode               = $public->getAnonymizationMode();
check( 'string option_value 1 is returned as int', 1 === $mode, gettype( $mode ) . ' ' . var_export( $mode, true ) );

$wpdb->option_value = '0';
$mode_off           = $public->getAnonymizationMode();
check( 'string option_value 0 is returned as int', 0 === $mode_off, gettype( $mode_off ) . ' ' . var_export( $mode_off, true ) );

$wpdb->has_option = false;
$mode_missing     = $public->getAnonymizationMode();
check( 'missing option is returned as int 0', 0 === $mode_missing, gettype( $mode_missing ) . ' ' . var_export( $mode_missing, true ) );
$wpdb->has_option = true;

foreach ( array( '1', 1 ) as $on_mode ) {
	$html  = render_attach_html( $on_mode );
	$label = 'mode ' . var_export( $on_mode, true );
	check( $label . ' shows participant count', false !== strpos( $html, '2 participants' ), $html );
	check( $label . ' omits participant names', false === strpos( $html, 'Alice Example' ) && false === strpos( $html, 'Bob Example' ), $html );
}

foreach ( array( '0', 0 ) as $off_mode ) {
	$html  = render_attach_html( $off_mode );
	$label = 'mode ' . var_export( $off_mode, true );
	check( $label . ' shows participant names', false !== strpos( $html, 'Alice Example' ) && false !== strpos( $html, 'Bob Example' ), $html );
	check( $label . ' omits participant count label', false === strpos( $html, '2 participants' ), $html );
}

$wpdb->option_value = '1';
$html_from_getter   = render_attach_html( $public->getAnonymizationMode() );
check( 'getter value renders participant count', false !== strpos( $html_from_getter, '2 participants' ), $html_from_getter );
check( 'getter value omits participant names', false === strpos( $html_from_getter, 'Alice Example' ), $html_from_getter );

if ( $failures ) {
	echo "\n$failures check(s) failed\n";
	exit( 1 );
}

echo "\nanonymization attach checks ok\n";
exit( 0 );
