<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://webmuehle.at
 * @since      1.0.3
 *
 * @package    Courtres
 * @subpackage Courtres/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Courtres
 * @subpackage Courtres/public
 * @author     Webmühle e.U. <office@webmuehle.at>
 */
class Courtres_Public extends Courtres_Base {


	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.3
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.3
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	public $reservations;
	public $blocks;
	public $max_hours;
	public $isReservatedPerPersonInFuture;
	public $isSeveralReservePerson;
	public $assets_version;
	private $is_half_hour_cache = null;
	private $blocked_by_date_cache = array();
	private $blocked_by_date_multi_cache = array();

	/**
	 * Cached participant lists per request (event id + occurrence date).
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private $attach_participant_cache = array();

	/**
	 * Set when a reservation shortcode with calendar navigator is rendered.
	 *
	 * @var bool
	 */
	private static $reservation_flatpickr_needed = false;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.3
	 * @param      string $plugin_name       The name of the plugin.
	 * @param      string $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name    = $plugin_name;
		$this->version        = $version;
		$this->assets_version = $version . '.26';
	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.3
	 */
	public function enqueue_styles() {
		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/courtres-public.css', array(), $this->assets_version, 'all' );
		wp_enqueue_style( $this->plugin_name . '-ui', plugin_dir_url( __FILE__ ) . 'css/jquery-ui.min.css', array(), $this->version, 'all' );
		wp_enqueue_style( $this->plugin_name . '-ui-theme', plugin_dir_url( __FILE__ ) . 'css/jquery-ui.theme.min.css', array(), $this->version, 'all' );
		wp_enqueue_style( $this->plugin_name . '-ui-struct', plugin_dir_url( __FILE__ ) . 'css/jquery-ui.structure.min.css', array(), $this->version, 'all' );
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.3
	 */
	/**
	 * Register Flatpickr assets (enqueued when the reservation shortcode uses the calendar navigator).
	 */
	public function register_reservation_flatpickr_assets() {
		courtres_register_flatpickr_assets(
			'admin/js/courtres-flatpickr.js',
			$this->assets_version,
			array( $this->plugin_name )
		);
	}

	/**
	 * Mark that the current page needs the reservation calendar datepicker.
	 */
	public function request_reservation_flatpickr() {
		self::$reservation_flatpickr_needed = true;
	}

	/**
	 * Flatpickr for the reservation calendar date field (appendTo body avoids table clipping).
	 */
	public function enqueue_reservation_flatpickr() {
		static $enqueued = false;
		if ( $enqueued || ! self::$reservation_flatpickr_needed ) {
			return;
		}
		$enqueued = true;

		courtres_enqueue_flatpickr_assets();
	}

	/**
	 * Enqueue Flatpickr in the footer when the shortcode ran after wp_enqueue_scripts (page builders, blocks).
	 */
	public function enqueue_reservation_flatpickr_footer() {
		$this->enqueue_reservation_flatpickr();
	}

	public function enqueue_scripts() {
		 // 22.02.2019, astoian - resolving jquery-ui conflicts
		// wp_enqueue_script( 'jquery-ui-core', false, array('jquery') );
		wp_enqueue_script( 'jquery-ui-dialog', false, array( 'jquery' ) );
		// 04.02.2019, astoian - see bottom public_shortcode
		// wp_enqueue_script($this->plugin_name, plugin_dir_url(__FILE__) . 'js/courtres-public.js', array('jquery'), $this->version, false);
		// wp_localize_script($this->plugin_name,''.$this->plugin_name.'_params',array('cr_id'=>$atts['id']));
		// 2020-06-08, astoian - momentjs
		// wp_enqueue_script($this->plugin_name . '-moment', plugin_dir_url(__FILE__) . 'js/moment.js', array('jquery'), $this->version, false);
	}

	public function getCourtByID( $courtID ) {
		global $wpdb;
		$courtID = absint( $courtID );
		if ( 0 === $courtID ) {
			return null;
		}
		$table_courts = $this->getTable( 'courts' );
		$table_settings = $this->getTable( 'settings' );
		$court = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_courts WHERE id = %d", $courtID ) );

		if (isset($court))
		{
			$court_option = "option_payment_" . $courtID;
			$court_payable = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_settings WHERE option_name = %s ORDER BY `option_id` DESC LIMIT 1", $court_option ) );
			if ( $court_payable && $court_payable->option_value != 1 ) { $court->payable = $court_payable->option_value; }
			else
			{
				$court_option = "option_payment_id_" . $courtID;
				$court_payable_id = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_settings WHERE option_name = %s ORDER BY `option_id` DESC LIMIT 1", $court_option ) );
				if ( $court_payable_id && is_numeric($court_payable_id->option_value) && $court_payable_id->option_value > 0 )
				{ $court->payable = $court_payable_id->option_value; }
				else { $court->payable = 0; }
			}
		}

		return $court;
	}

	public function getAllCourts() {
		global $wpdb;
		$table_courts = $this->getTable( 'courts' );
		return $wpdb->get_results( "SELECT * FROM $table_courts" );
	}

	/**
	 * @return array courts or empty array
	 */
	public static function getCourts() {
		global $wpdb;
		$table_courts = $wpdb->prefix . 'courtres_courts';
		$items        = $wpdb->get_results( "SELECT * FROM $table_courts", ARRAY_A );
		return $items ? $items : array();
	}

	// 18.01.2019, astoian - if allow to show more the one court, if someone created directly in DB
	public function isCourtPremium( $courtID ) {
		global $wpdb;
		if ( ! cr_fs()->is_plan_or_trial( 'premium', false ) ) {
			$table_courts = $this->getTable( 'courts' );
			$court_first  = $wpdb->get_row( "SELECT * FROM $table_courts ORDER BY id ASC" );
			if ( $courtID != $court_first->id ) {
				return false;
			}
		}
		return true;
	}

	// 2021-03-14, astoian - if allow to show more the one court, if someone created directly in DB
	public function isCourtUltimate() {
		 // false - premium or higher, true - plan name exactly
		if ( ! cr_fs()->is_plan_or_trial( 'ultimate', false ) ) {
			return false;
		}
		return true;
	}

	// get future reservations without authors
	public function getCurrentReservationsByID( $courtID, $days ) {
		global $wpdb;

		$theTime = getCurrentDateTime();
		// 2020-07-23 as - for differt UTC is very important, db could have another time_zone
		// $wpdb->get_results('SET @@time_zone = "'.$theTime["offset"].'";');

				$sql_join = sprintf( ' LEFT JOIN %1$s ON %1$s.reservation_gid = %2$s.gid', $this->getTable( 'reserv_players' ), $this->getTable( 'reservations' ) );
		$sql_select_more  = sprintf( ', GROUP_CONCAT(%1$s.player_id) AS players, GROUP_CONCAT(%1$s.is_author) AS is_author', $this->getTable( 'reserv_players' ) );
		$group_by         = ' GROUP BY ' . $this->getTable( 'reservations' ) . '.id';
				$res      = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT {$this->getTable('reservations')}.*{$sql_select_more} 
			FROM {$this->getTable('reservations')}
			{$sql_join} 
			WHERE courtid = %d AND date >= CURDATE() 
			{$group_by}
			ORDER BY date, time, minute",
						absint( $courtID )
					)
				);

		return $res;
	}

	public function getBlocksByID( $courtID ) {
		global $wpdb;
		$table_blocks = $this->getTable( 'events' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table_blocks WHERE courtid = %d ORDER BY dow", absint( $courtID ) ) );
	}

	public function getBlocksRepeatFutureByID( $courtID ) {
		global $wpdb;

		$theTime = getCurrentDateTime();
		// 2020-07-23 as - for differt UTC is very important, db could have another time_zone
		// $wpdb->get_results('SET @@time_zone = "'.$theTime["offset"].'";');

		$table_blocks = $this->getTable( 'events' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table_blocks WHERE courtid = %d AND (repeatone IS NULL OR repeatone >= CURDATE()) ORDER BY dow, start", absint( $courtID ) ) );
	}

	public function getMaxHours() {
		 global $wpdb;
		$table_settings = $this->getTable( 'settings' );
		$max_hours      = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'max_hours_per_reservation'" );
		if ( ! $max_hours ) {
			return static::DEFAULT_MAX_HOURS;
		}

		return $max_hours->option_value;
	}

	public function getColour() {
		global $wpdb;
		$table_settings = $this->getTable( 'option' );
		$colour      = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'option_reservation_type_color'" );
		if ( ! $colour ) {
			return static::DEFAULT_COLOUR;
		}

		return $colour->option_value;
	}

	public function getAnonymizationMode() {
		global $wpdb;
 		if ( ! cr_fs()->is_plan( 'ultimate' ) ) { return 0; }
		$table_settings = $this->getTable( 'settings' );
		$anonymization      = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'option_anonymization_mode'" );
		if ( ! $anonymization ) {
			return 0;
		}

		return (int) $anonymization->option_value;
	}

	public function getCourtresClosed($courtID) {
		global $wpdb;
		$table_settings = $this->getTable( 'settings' );
		$court_option = "option_closed_court_" . absint( $courtID->id );
		$court_closed = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_settings WHERE option_name = %s ORDER BY `option_id` DESC LIMIT 1", $court_option ) );
		if ( ! $court_closed ) {
			return 0;
		}

		return $court_closed->option_value;
	}

	private function doesOverlap( $hour, $from, $to ) {
		return ( $hour >= $from && $hour < $to );
	}


	private function isBlockedByDate( $date, $hour, $is_half_hour = null, $court_id = 0 ) {
		if ( null === $is_half_hour ) {
			$is_half_hour = $this->ishalfhour();
		}
		$cache_key = $date . '|' . (string) $hour . '|' . (int) $court_id . '|' . ( $is_half_hour ? '1' : '0' );
		if ( array_key_exists( $cache_key, $this->blocked_by_date_cache ) ) {
			return $this->blocked_by_date_cache[ $cache_key ];
		}

		foreach ( $this->blocks as $block ) {
			if ( $court_id && isset( $block->courtid ) && (int) $block->courtid !== (int) $court_id ) {
				continue;
			}
			$event_start_m    = property_exists( $block, 'start_ts' ) && $block->start_ts ? date_i18n( 'i', $block->start_ts ) : 0;
			$event_start_time = (int) $block->start + (int) $event_start_m / 60;

			$event_end_m    = property_exists( $block, 'end_ts' ) && $block->end_ts ? date_i18n( 'i', $block->end_ts ) : 0;
			$event_end_time = (int) $block->end + (int) $event_end_m / 60;

			if ( ! $is_half_hour ) {
				$event_start_time = floor( $event_start_time );
				$event_end_time   = ceil( $event_end_time );
			}

			if ( $block->weekly_repeat ) {
				if ( $this->event_occurs_on_date( $block, $date ) && $this->doesOverlap( $hour, $event_start_time, $event_end_time ) ) {
					$this->blocked_by_date_cache[ $cache_key ] = $block;
					return $block;
				}
			} else {
				if ( $block->event_date == $date ) {
					if ( $this->doesOverlap( $hour, $event_start_time, $event_end_time ) ) {
						$this->blocked_by_date_cache[ $cache_key ] = $block;
						return $block;
					}
				}
			}
		}
		$this->blocked_by_date_cache[ $cache_key ] = null;
		return null;
	}

	private function isBlockedByDate_multi( $date, $hour, $court_id, $is_half_hour = null ) {
		if ( null === $is_half_hour ) {
			$is_half_hour = $this->ishalfhour();
		}
		$cache_key = $date . '|' . (string) $hour . '|' . (int) $court_id . '|' . ( $is_half_hour ? '1' : '0' );
		if ( array_key_exists( $cache_key, $this->blocked_by_date_multi_cache ) ) {
			return $this->blocked_by_date_multi_cache[ $cache_key ];
		}

		foreach ( $this->blocks as $block ) {
			// proba($block);
			if ( $block->courtid == $court_id ) {
				$event_start_m    = property_exists( $block, 'start_ts' ) && $block->start_ts ? date_i18n( 'i', $block->start_ts ) : 0;
				$event_start_time = (int) $block->start + (int) $event_start_m / 60;

				$event_end_m    = property_exists( $block, 'end_ts' ) && $block->end_ts ? date_i18n( 'i', $block->end_ts ) : 0;
				$event_end_time = (int) $block->end + (int) $event_end_m / 60;

				if ( ! $is_half_hour ) {
					$event_start_time = floor( $event_start_time );
					$event_end_time   = ceil( $event_end_time );
				}

				if ( $block->weekly_repeat ) {
					if ( $this->event_occurs_on_date( $block, $date ) && $this->doesOverlap( $hour, $event_start_time, $event_end_time ) ) {
						$this->blocked_by_date_multi_cache[ $cache_key ] = $block;
						return $block;
					}
				} else {
					if ( $block->event_date == $date ) {
						if ( $this->doesOverlap( $hour, $event_start_time, $event_end_time ) ) {
							$this->blocked_by_date_multi_cache[ $cache_key ] = $block;
							return $block;
						}
					}
				}
			}
		}
		$this->blocked_by_date_multi_cache[ $cache_key ] = null;
		return null;
	}


	private function isReservated( $day, $hour, $min ) {
		if ( $hour >= 24 ) { $hour = $hour - 24; }
		$theTime  = getCurrentDateTime();
		$datetime = new DateTime( $theTime['datetime'] );
		$datetime->modify( '+' . $day . ' day' );
		$now = $datetime->format( 'Y-m-d' );
		foreach ( $this->reservations as $res ) {
			$restime = ( new DateTime( $res->date ) )->format( 'Y-m-d' );
			if ( $now != $restime ) {
				continue;
			}
			if ( $min > -1 ) {
				if ( $hour == $res->time && $min == $res->minute ) {
					return $res;
				}
			} else {
				if ( $hour == $res->time ) {
					return $res;
				}
			}
		}
		return null;
	}

	private function isReservated_byID( $day, $hour, $min, $court ) {
		if ( $hour >= 24 ) { $hour = $hour - 24; }
		$theTime  = getCurrentDateTime();
		$datetime = new DateTime( $theTime['datetime'] );
		$datetime->modify( '+' . $day . ' day' );
		$now         = $datetime->format( 'Y-m-d' );
		$rezervacije = $this->getCurrentReservationsByID( $court->id, $court->days + 1 );
		foreach ( $rezervacije as $res ) {
			$restime = ( new DateTime( $res->date ) )->format( 'Y-m-d' );
			if ( $now != $restime ) {
				continue;
			}
			if ( $min > -1 ) {
				if ( $hour == $res->time && $min == $res->minute ) {
					return $res;
				}
			} else {
				if ( $hour == $res->time ) {
					return $res;
				}
			}
		}
		return null;
	}

	private function reservationLastTime( $reservation ) {
		global $wpdb;
		$founds = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->getTable('reservations')} WHERE gid = %s ORDER BY time DESC, minute DESC LIMIT 1", $reservation->gid ) );
		foreach ( $founds as $res ) {
			return $res;
		}
		return null;
	}


	private function isReservatedOnce( $courtID, $day, $gid ) {
		global $wpdb;
		$theTime  = getCurrentDateTime();
		$datetime = new DateTime( $theTime['datetime'] );
		$datetime->modify( '+' . absint( $day ) . ' day' );
		$sdt      = $datetime->format( 'Y-m-d' );
		$rowcount = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->getTable('reservations')} WHERE courtid = %d AND DATE(date) = %s AND gid = %s", absint( $courtID ), $sdt, $gid ) );
		return $rowcount;
	}

	/**
	 * Unix timestamp for end of an event on a calendar day.
	 *
	 * @param object $event           Event row.
	 * @param string $occurrence_date Y-m-d.
	 * @return int|false
	 */
	private function get_event_occurrence_end_unix( $event, $occurrence_date ) {
		if ( empty( $event->end_ts ) ) {
			return false;
		}
		$time = date_i18n( 'H:i:s', (int) $event->end_ts );
		$ts   = strtotime( $occurrence_date . ' ' . $time );
		return $ts ? (int) $ts : false;
	}

	/**
	 * Whether the occurrence has fully ended (join/leave no longer allowed).
	 *
	 * @param object $event           Event row.
	 * @param string $occurrence_date Y-m-d.
	 * @return bool
	 */
	private function is_event_attach_in_past( $event, $occurrence_date ) {
		$end = $this->get_event_occurrence_end_unix( $event, $occurrence_date );
		if ( ! $end ) {
			return true;
		}
		return $end < current_time( 'timestamp' );
	}

	/**
	 * Participant rows for UI / AJAX (cached per request).
	 *
	 * @param int    $event_id        Event id.
	 * @param string $occurrence_date Y-m-d.
	 * @return array<int, array{user_id:int, name:string}>
	 */
	private function get_attach_participant_items( $event_id, $occurrence_date ) {
		$key = absint( $event_id ) . '|' . $occurrence_date;
		if ( isset( $this->attach_participant_cache[ $key ] ) ) {
			return $this->attach_participant_cache[ $key ];
		}
		$rows = Courtres_Event_Attachment::get_rows( $event_id, $occurrence_date );
		$out  = array();
		foreach ( $rows as $row ) {
			$uid = (int) $row['user_id'];
			$u   = get_userdata( $uid );
			$out[] = array(
				'user_id' => $uid,
				'name'    => $u ? $u->display_name : '',
			);
		}
		$this->attach_participant_cache[ $key ] = $out;
		return $out;
	}

	/**
	 * Validate attach AJAX and return event row or WP_Error.
	 *
	 * @param int    $event_id        Event id.
	 * @param string $occurrence_date Y-m-d.
	 * @param int    $court_id        Court id from client.
	 * @param bool   $require_future  If false, past occurrences still validate (leave).
	 * @return object|WP_Error
	 */
	private function validate_event_attach_request( $event_id, $occurrence_date, $court_id, $require_future = true ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'place_reservation' ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to join.', 'court-reservation' ) );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $occurrence_date ) ) {
			return new WP_Error( 'bad_date', __( 'Invalid date.', 'court-reservation' ) );
		}
		global $wpdb;
		$table = $this->getTable( 'events' );
		$event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $event_id ) ) );
		if ( ! $event ) {
			return new WP_Error( 'not_found', __( 'Event not found.', 'court-reservation' ) );
		}
		if ( (int) $event->courtid !== absint( $court_id ) ) {
			return new WP_Error( 'court', __( 'Invalid court.', 'court-reservation' ) );
		}
		if ( empty( $event->attach_enabled ) ) {
			return new WP_Error( 'disabled', __( 'Joining is not enabled for this event.', 'court-reservation' ) );
		}
		if ( ! $this->event_occurs_on_date( $event, $occurrence_date ) ) {
			return new WP_Error( 'date', __( 'This date does not match the event.', 'court-reservation' ) );
		}
		if ( $require_future && $this->is_event_attach_in_past( $event, $occurrence_date ) ) {
			return new WP_Error( 'past', __( 'This occurrence is in the past.', 'court-reservation' ) );
		}
		return $event;
	}

	/**
	 * HTML fragment for optional event attachment UI (Dazuhängen).
	 *
	 * @param object $block               Event row from blocks query.
	 * @param string $occurrence_date     Y-m-d for this table column.
	 * @param object $court               Court row.
	 * @param int    $anonymization_mode  From getAnonymizationMode().
	 * @return string
	 */
	private function build_event_attach_html( $block, $occurrence_date, $court, $anonymization_mode ) {
		if ( empty( $occurrence_date ) || empty( $block->attach_enabled ) ) {
			return '';
		}

		$anonymization_mode = (int) $anonymization_mode;

		$link_join = '';
		$link_leave = '';
		if ( ! $this->isuilink() ) {
			$link_join  = ' button button_green button_size_1 ';
			$link_leave = ' button button_red button_size_1 ';
		}

		$event_id = (int) $block->id;
		$court_id = isset( $court->id ) ? (int) $court->id : 0;
		$items    = $this->get_attach_participant_items( $event_id, $occurrence_date );
		$count    = count( $items );
		$max      = isset( $block->attach_max ) ? absint( $block->attach_max ) : 0;
		$is_full  = $max > 0 && $count >= $max;

		$uid          = get_current_user_id();
		$joined       = $uid && Courtres_Event_Attachment::is_user_attached( $event_id, $occurrence_date, $uid );
		$past         = $this->is_event_attach_in_past( $block, $occurrence_date );
		$logged_in    = is_user_logged_in();
		$can_reserve  = $logged_in && current_user_can( 'place_reservation' );

		$names_part = '';
		if ( $anonymization_mode === 1 ) {
			$names_part = '<span class="courtres-event-attach-names">' . esc_html( sprintf( _n( '%d participant', '%d participants', $count, 'court-reservation' ), $count ) ) . '</span>';
		} elseif ( $items ) {
			$names_part = '<span class="courtres-event-attach-names">' . esc_html( implode( ', ', wp_list_pluck( $items, 'name' ) ) ) . '</span>';
		}

		$actions = '';
		if ( $past ) {
			$actions .= '<span class="courtres-event-attach-msg">' . esc_html__( 'Ended', 'court-reservation' ) . '</span>';
		} elseif ( ! $logged_in ) {
			$actions .= '<span class="courtres-event-attach-msg">' . esc_html__( 'Log in to join.', 'court-reservation' ) . '</span>';
		} elseif ( ! $can_reserve ) {
			$actions .= '<span class="courtres-event-attach-msg">' . esc_html__( 'You cannot join.', 'court-reservation' ) . '</span>';
		} elseif ( $joined ) {
			$actions .= '<a href="#" class="' . esc_attr( trim( $link_leave ) ) . ' courtres-event-attach-leave">' . esc_html__( 'aushängen', 'court-reservation' ) . '</a>';
		} elseif ( $is_full ) {
			$actions .= '<span class="courtres-event-attach-msg">' . esc_html__( 'Full.', 'court-reservation' ) . '</span>';
		} else {
			$actions .= '<a href="#" class="' . esc_attr( trim( $link_join ) ) . ' courtres-event-attach-join">' . esc_html__( 'dazuhängen', 'court-reservation' ) . '</a>';
		}

		$inner = $names_part;
		if ( '' !== $names_part && '' !== $actions ) {
			$inner .= '<br/>';
		}
		$inner .= $actions;

		return '<div class="courtres-event-attach" data-event-id="' . esc_attr( (string) $event_id )
			. '" data-occurrence="' . esc_attr( $occurrence_date )
			. '" data-court-id="' . esc_attr( (string) $court_id )
			. '" data-max="' . esc_attr( (string) $max )
			. '" data-count="' . esc_attr( (string) $count )
			. '">' . $inner . '</div>';
	}

	/**
	 * AJAX: join event occurrence.
	 */
	public function ajax_event_attach_join() {
		check_ajax_referer( 'courtres_event_attach', 'nonce' );

		$event_id        = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
		$occurrence_date = isset( $_POST['occurrence_date'] ) ? sanitize_text_field( wp_unslash( $_POST['occurrence_date'] ) ) : '';
		$court_id        = isset( $_POST['court_id'] ) ? absint( wp_unslash( $_POST['court_id'] ) ) : 0;

		$validated = $this->validate_event_attach_request( $event_id, $occurrence_date, $court_id );
		if ( is_wp_error( $validated ) ) {
			wp_send_json_error(
				array( 'message' => $validated->get_error_message() ),
				400
			);
		}
		$event = $validated;

		$user_id = get_current_user_id();
		if ( Courtres_Event_Attachment::is_user_attached( $event_id, $occurrence_date, $user_id ) ) {
			wp_send_json_success( $this->ajax_event_attach_payload( $event, $occurrence_date ) );
		}

		$max   = isset( $event->attach_max ) ? absint( $event->attach_max ) : 0;
		$count = Courtres_Event_Attachment::count_for_occurrence( $event_id, $occurrence_date );
		if ( $max > 0 && $count >= $max ) {
			wp_send_json_error(
				array( 'message' => __( 'This occurrence is full.', 'court-reservation' ) ),
				409
			);
		}

		$inserted = Courtres_Event_Attachment::insert_row( $event_id, $occurrence_date, $user_id );
		if ( false === $inserted ) {
			if ( Courtres_Event_Attachment::is_user_attached( $event_id, $occurrence_date, $user_id ) ) {
				wp_send_json_success( $this->ajax_event_attach_payload( $event, $occurrence_date ) );
			}
			wp_send_json_error(
				array( 'message' => __( 'Could not save. Please try again.', 'court-reservation' ) ),
				500
			);
		}

		wp_send_json_success( $this->ajax_event_attach_payload( $event, $occurrence_date ) );
	}

	/**
	 * AJAX: leave event occurrence.
	 */
	public function ajax_event_attach_leave() {
		check_ajax_referer( 'courtres_event_attach', 'nonce' );

		$event_id        = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
		$occurrence_date = isset( $_POST['occurrence_date'] ) ? sanitize_text_field( wp_unslash( $_POST['occurrence_date'] ) ) : '';
		$court_id        = isset( $_POST['court_id'] ) ? absint( wp_unslash( $_POST['court_id'] ) ) : 0;

		$validated = $this->validate_event_attach_request( $event_id, $occurrence_date, $court_id, false );
		if ( is_wp_error( $validated ) ) {
			wp_send_json_error(
				array( 'message' => $validated->get_error_message() ),
				400
			);
		}
		$event = $validated;

		$user_id = get_current_user_id();
		Courtres_Event_Attachment::delete_row( $event_id, $occurrence_date, $user_id );

		wp_send_json_success( $this->ajax_event_attach_payload( $event, $occurrence_date ) );
	}

	/**
	 * Build JSON payload after attach/detach.
	 *
	 * @param object $event           Event row.
	 * @param string $occurrence_date Y-m-d.
	 * @return array<string, mixed>
	 */
	private function ajax_event_attach_payload( $event, $occurrence_date ) {
		unset( $this->attach_participant_cache[ absint( $event->id ) . '|' . $occurrence_date ] );

		$event_id = (int) $event->id;
		$mode     = (int) $this->getAnonymizationMode();
		$items    = $this->get_attach_participant_items( $event_id, $occurrence_date );
		$count    = count( $items );
		$max      = isset( $event->attach_max ) ? absint( $event->attach_max ) : 0;
		$uid      = get_current_user_id();
		$joined   = $uid && Courtres_Event_Attachment::is_user_attached( $event_id, $occurrence_date, $uid );

		$participants = array();
		if ( 1 === $mode ) {
			$participants[] = array(
				'user_id' => 0,
				'name'    => sprintf( _n( '%d participant', '%d participants', $count, 'court-reservation' ), $count ),
			);
		} else {
			foreach ( $items as $it ) {
				$participants[] = array(
					'user_id' => $it['user_id'],
					'name'    => $it['name'],
				);
			}
		}

		return array(
			'participants'      => $participants,
			'count'             => $count,
			'max'               => $max,
			'is_full'           => $max > 0 && $count >= $max,
			'is_joined'         => (bool) $joined,
			'anonymization'     => $mode,
			'participant_label' => sprintf(
				_n( '%d participant', '%d participants', $count, 'court-reservation' ),
				$count
			),
		);
	}

	/**
	 * For displaying table cell
	 *
	 * @param  [type]  $court  - court ID
	 * @param  [type]  $day    - cell day
	 * @param  [type]  $hour   - cell hour
	 * @param  integer $mstart - cell minutes (0 four hours and 30 for halfhours rows)
	 * @param  integer $mend   - cell minutes (30 four hours and 0 for halfhours rows)
	 * @param  boolean $date   - cell date
	 * @return string of table cell  <td...>
	 */
	public function getTD( $court, $day, $hour, $mstart = 0, $mend = 0, $date = false ) {
		global $wpdb;
		$now     = getCurrentDateTime();
		$theTime = getCurrentDateTime();
		$nowTZ   = new DateTime( $theTime['datetime'] );
		$nowTZTS = $nowTZ->format( 'U' );

		$is_half_hour = $this->ishalfhour();
		$isPast       = false;
		$hourD        = $hour + round( $mstart / 60, 2 );
		$nowHourD = $now['hour'] + round( $now['minute'] / 60, 2 );
		if ( $day == 0 && $hourD <= $nowHourD ) {
			$isPast = true;
		}

		$helper = ' date: ' . $date . ', hour: ' . $hour . ', hourD: ' . $hourD;


		$courtres_closed_mode = $this->getCourtresClosed($court);

		if ( $courtres_closed_mode == 1 )
		{
			$output = '<td class="unavailable" data-now="' . $now['hour'] . ':' . $now['minute'] . '">' . __( 'Closed', 'court-reservation' ) . '</td>';
			return $output;
		}

		// Events >


		$block = $this->isBlockedByDate( $date, $hourD, $is_half_hour, isset( $court->id ) ? (int) $court->id : 0 );
		if ( $block != null ) {

			$event_start_m    = property_exists( $block, 'start_ts' ) && $block->start_ts ? date_i18n( 'i', $block->start_ts ) : 0;
			$event_start_time = (int) $block->start + (int) $event_start_m / 60;

			$event_end_m    = property_exists( $block, 'end_ts' ) && $block->end_ts ? date_i18n( 'i', $block->end_ts ) : 0;
			$event_end_time = (int) $block->end + (int) $event_end_m / 60;

			if ( ! $is_half_hour ) {
				$event_start_time = floor( $event_start_time );
				$event_end_time   = ceil( $event_end_time );
			}

			// to display ONLY FIRST time cell of event (others will be unioned by rowspan)
			if ( max( $event_start_time, $court->open ) != $hourD ) {
				return '';
			}

			$rowspan = 1;

			if ( $is_half_hour ) {
				$rowspan = ( min( $event_end_time, $court->close ) - max( $event_start_time, $court->open ) ) * 2;
			} else {
				$rowspan = ceil( ( min( $event_end_time, $court->close ) - max( $event_start_time, $court->open ) ) );
			}

			$helper .= ', event_start_time: ' . $event_start_time;
			$helper .= ', event_end_time: ' . $event_end_time;
			$helper .= ', rowspan: ' . $rowspan;

			// as: if block end time is in the range of current time
			if ( $isPast ) {
				$hourDBlockLastTime = $block->end;
				if ( $hourDBlockLastTime <= $nowHourD ) {
					return '<td class="unavailable" rowspan="' . $rowspan . '" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h">&mdash;</td>';
				}
			}

			$helper       = false; // set to false before pushing to production to remove dev data!
			$helper_title = $helper ? ' title="' . $helper . '"' : '';

			$block_colours = get_option('option_event_type_color');
			$block_type=$block->name; 
			if (!isset($block_colours) || !is_array($block_colours)) { $block_colours=array(); }
			if (!isset($block_colours[$block_type]) || $block_colours[$block_type]=="0") { $block_colours[$block_type]="inherit"; }
			else { $block_colours[$block_type]=$block_colours[$block_type] . " !important"; }

			// $output       = '<td class="blocked" style="background-color: ' . $block_colours[$block_type] . '" rowspan="' . $rowpan . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '"' . $style . $helper_title . '  data-gid="' . $reservation->gid . '">';

			$output       = '<td class="blocked" style="background-color: ' . $block_colours[$block_type] . '" rowspan="' . $rowspan . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '"' . $helper_title . '>';

			$anonymization_mode = $this->getAnonymizationMode();

			if ( $anonymization_mode == 1 ) {
				$output .= __( 'Booked', 'court-reservation' );
			} else {
				$output .= '<strong>' . esc_html( $block->name ) . '</strong>';
			}
			if ( ! empty( $block->attach_enabled ) ) {
				$output .= $this->build_event_attach_html( $block, $date, $court, $anonymization_mode );
			}
			$output .= '</td>';

			return $output;
		}
		// < events

		// 20.05.2019, astoian - define link class
		$link_class_red   = '';
		$link_class_green = '';
		if ( ! $this->isuilink() ) {
			$link_class_red   = ' button button_red button_size_1 ';
			$link_class_green = ' button button_green button_size_1 ';
		}

		// cells for author of reservation and partners >>
		$mincheckres = $mstart;
		if ( ! $is_half_hour ) {
			$mincheckres = -1;}
		$reservation = $this->isReservated( $day, $hour, $mincheckres );




		// normal reservartion



		if ( $reservation != null ) 
		{
			$style  = '';
			$rowpan = 1;

			if ( ! is_null( $reservation->gid ) && $reservation->gid !== '' ) {
				$timeResMinus = $now['DateTime'];
				$timeResMinus->setTime( $hour, $mstart, 0 );
				if ( $is_half_hour ) {
					$timeResMinus->sub( new DateInterval( 'PT30M' ) );
					$reservation_prev_gid = $this->isReservated( $day, $timeResMinus->format( 'H' ), $timeResMinus->format( 'i' ) );
				} else {
					$timeResMinus->sub( new DateInterval( 'PT30M' ) );
					$reservation_prev_gid = $this->isReservated( $day, $timeResMinus->format( 'H' ), $mincheckres );
				}
				if ( ! is_null( $reservation_prev_gid ) && $reservation->gid === $reservation_prev_gid->gid ) {
					return '';
				}

				$helper .= ', r_gid: ' . $reservation->gid . ', r_time: ' . $reservation->time . ', r_minute: ' . $reservation->minute;

				if ( ! is_null( $reservation->id ) && $reservation->id !== '' ) {
					$rowpan = $this->isReservatedOnce( $court->id, $day, $reservation->gid );

					if ( $rowpan > 1 && ! $is_half_hour ) {
						$rowpan = (int) ( $rowpan / 2 ) + ( ( $rowpan % 2 ) > 0 ? 1 : 0 );
						if ( $reservation->minute > 0 ) {
							$rowpan++;
						}
					}
				}
			}

			// as: if blocked reservation end time is in the range of current time
			if ( $isPast ) {
				$reservationLastTime = $this->reservationLastTime( $reservation );
				if ( $reservationLastTime ) {
					if ( $reservationLastTime->minute == 30 ) {
						$hourDReservationLastTime = ( $reservationLastTime->time + 1 );
					} else {
						$hourDReservationLastTime = ( $reservationLastTime->time ) + round( $reservationLastTime->minute / 60, 2 );
					}
					if ( $hourDReservationLastTime <= $nowHourD ) {
						return '<td class="unavailable" rowspan="' . $rowpan . '" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h">&mdash;</td>';
					}
				}
			}

			if ( $isPast ) {
				$style = ' style = "opacity:.5; pointer-events: none;"';
			}

			$helper       = false; // activate before pushing to production to remove dev data!
			$helper_title = $helper ? ' title="' . $helper . '"' : '';

			$block_colours = get_option('option_reservation_type_color');

			$block_type=$reservation->type; 
			if (is_bool($block_colours)) { unset($block_colours); $block_colours=array(); $block_colours[$block_type]="inherit"; }
			elseif ($block_colours[$block_type]=="0") { $block_colours[$block_type]="inherit"; }
			else { $block_colours[$block_type]=$block_colours[$block_type] . " !important"; }

			$output       = '<td class="blocked" style="background-color: ' . $block_colours[$block_type] . '" rowspan="' . $rowpan . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '"' . $style . $helper_title . '  data-gid="' . $reservation->gid . '">';

			$anonymization_mode = $this->getAnonymizationMode();

			$court_user_id = $reservation->userid;
			$court_payment_status = $this->court_payment_status($court_user_id, $court, $reservation); // "none";
			
			if ( $court_payment_status != "none" )
			{
				$output .= __( $court_payment_status, 'court-reservation' );
			}
			elseif ( $anonymization_mode == 1 )
			{
				$output .= __( 'Booked', 'court-reservation' );
			}
			else
			{

				// Display players >
				$output .= ( new WP_User( $reservation->userid ) )->display_name . '<br/>';
				$output .= '<strong>';
				$output .= esc_html( $reservation->type );
				$output .= '</strong>';

				// from 1.5.0 >
				if ( property_exists( $reservation, 'players' ) ) {
					$partners = explode( ',', $reservation->players );

					// remove author from result
					$is_authors = explode( ',', $reservation->is_author );
					$author_key = array_search( 1, $is_authors );
					if ( $author_key !== false ) {
						array_splice( $partners, $author_key, 1 );
					}
					if ( $partners ) {
						$wp_users = get_users(
							array(
								'include' => $partners,
								'orderby' => 'display_name',
								'order'   => 'ASC',
							)
						);
						if ( count( $wp_users ) ) {
							$first_user = array_shift( $wp_users );
							$output    .= '<br/>' . $first_user->display_name;
						}
						if ( count( $wp_users ) ) {
						//	$output .= '<div class="cr-tooltip"><span class="cr-tooltiptext cr-tooltip-right">';
							$counter = 0;
							foreach ( $wp_users as $key => $wp_user ) {
								$output .= ( $counter > -1 ? ', ' : '' ) . $wp_user->display_name;
								$counter++;
							}
						//	$output .= '</span></div>';
						}
					}
				}
			// <from 1.5.0
			// < Display players

			}

			if ( (int) $reservation->userid == wp_get_current_user()->ID ) {
				$output .= '<br/><a class="' . $link_class_red . ' delete" data-id="' . $reservation->id . '">' . $this->option_ui_btn_title_2() . '</a>';
			}

			$output .= '</td>';
			return $output;
		}

		// << past cells for author of reservation and partners
		// as: allow users to reserve a court till the end of the HOUR/HALF-HOUR
		if ( $isPast ) {
			$hourD = $hour + round( $mstart / 60, 2 );
			if ( $is_half_hour ) {
				if ( ( $now['minute'] - 30 ) <= 0 ) {
					$nowHourDPlus = ( $now['hour'] - 1 ) + round( $now['minute'] / 60, 2 );
				} else {
					$nowHourDPlus = ( $now['hour'] ) + round( ( $now['minute'] - 30 ) / 60, 2 );
				}
			} else {
				$nowHourDPlus = ( $now['hour'] - 1 ) + round( $now['minute'] / 60, 2 );
			}
			if ( $hourD <= $nowHourDPlus ) {
				$output = '<td class="unavailable" data-now="' . $now['hour'] . ':' . $now['minute'] . '">-</td>';
				return $output;
			}
		}

		// << cells for user who can't to reserve
		if ( ! $this->isSeveralReservePerson ) {
			if ( $this->isReservatedPerPersonInFuture ) {
				$output = '<td class="unavailable" data-now="' . $now['hour'] . ':' . $now['minute'] . '">-</td>';
				return $output;
			}
		}
		// << cells for reserve

		$min_players = $this->getMinPlayers();
		// print_r($min_players);

		if (!isset($min_players['Single'])) { $min_players['Single']=0; }
		if (!isset($min_players['Double'])) { $min_players['Double']=0; }
		if (!isset($min_players['Championship'])) { $min_players['Championship']=0; }
		if (!isset($min_players['Training'])) { $min_players['Training']=0; }
		if (!isset($min_players['Competition'])) { $min_players['Competition']=0; }

		$helper       = false; // activate before pushing to production to remove dev data!
		$helper_title = $helper ? ' title="' . $helper . '"' : '';
		// $output = '<td class="available" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h"><a class=" ' . $link_class_green . ' reservation" data-day="'
		$output = '<td class="available" court-id="' . $court->id . '" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h"><a class=" ' . $link_class_green . ' reservation" court-id="' . $court->id . '" data-day="'
		. $day
		. '" data-hour="' . $hour
		. '" data-hourD="' . $hourD
		. '" data-date="'
		. date_i18n( 'Y-m-d', strtotime( '+' . $day . ' day', $nowTZTS ) )
		. '" data-date-display="'
		. date_i18n( get_option( 'date_format' ), strtotime( '+' . $day . ' day', $nowTZTS ) )
		. '" data-time="' . $hour . ' - ' . ( $hour + 1 ) . ' ' . '"'
		. ' data-min-start="' . $mstart . '"'
		. ' data-min-player="' . $min_players['Single'] . ',' . $min_players['Double'] . ',' . $min_players['Championship'] . ',' . $min_players['Training'] . ',' . $min_players['Competition'] . '"'
		. $helper_title
		. '>' . $this->option_ui_btn_title_1() . '</a></td>';
		return $output;
	}

	public function getTD_multi( $court, $day, $hour, $klasa, $mstart = 0, $mend = 0, $date = false ) {
		$now     = getCurrentDateTime();
		$theTime = getCurrentDateTime();
		$nowTZ   = new DateTime( $theTime['datetime'] );
		$nowTZTS = $nowTZ->format( 'U' );

		$is_half_hour = $this->ishalfhour();
		$isPast       = false;
		$hourD        = $hour + round( $mstart / 60, 2 );
		$nowHourD = $now['hour'] + round( $now['minute'] / 60, 2 );
		if ( $day == 0 && $hourD <= $nowHourD ) {
			$isPast = true;
		}

		$helper = ' date: ' . $date . ', hour: ' . $hour . ', hourD: ' . $hourD;

		$courtres_closed_mode = $this->getCourtresClosed($court);

		if ( $courtres_closed_mode == 1 )
		{
			$output = '<td class="unavailable ' . $klasa . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '">' . __( 'Closed', 'court-reservation' ) . '</td>';
			return $output;
		}


		// Events >
		$block = $this->isBlockedByDate_multi( $date, $hourD, $court->id, $is_half_hour );
		if ( $block != null && $block->courtid == $court->id ) {
			$event_start_m    = property_exists( $block, 'start_ts' ) && $block->start_ts ? date_i18n( 'i', $block->start_ts ) : 0;
			$event_start_time = (int) $block->start + (int) $event_start_m / 60;

			$event_end_m    = property_exists( $block, 'end_ts' ) && $block->end_ts ? date_i18n( 'i', $block->end_ts ) : 0;
			$event_end_time = (int) $block->end + (int) $event_end_m / 60;

			if ( ! $is_half_hour ) {
				$event_start_time = floor( $event_start_time );
				$event_end_time   = ceil( $event_end_time );
			}

			// to display ONLY FIRST time cell of event (others will be unioned by rowspan)
			if ( max( $event_start_time, $court->open ) != $hourD ) {
				return '';
			}

			$rowspan = 1;

			if ( $is_half_hour ) {
				$rowspan = ( min( $event_end_time, $court->close ) - max( $event_start_time, $court->open ) ) * 2;
			} else {
				$rowspan = ceil( ( min( $event_end_time, $court->close ) - max( $event_start_time, $court->open ) ) );
			}

			$helper .= ', event_start_time: ' . $event_start_time;
			$helper .= ', event_end_time: ' . $event_end_time;
			$helper .= ', rowspan: ' . $rowspan;

			// as: if block end time is in the range of current time
			if ( $isPast ) {
				$hourDBlockLastTime = $block->end;
				if ( $hourDBlockLastTime <= $nowHourD ) {
					return '<td class="unavailable ' . $klasa . '" rowspan="' . $rowspan . '" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h">&mdash;</td>';
				}
			}

			$helper       = false; // set to false before pushing to production to remove dev data!
			$helper_title = $helper ? ' title="' . $helper . '"' : '';

			$block_colours = get_option('option_event_type_color');
			$block_type=$block->name; 
			if ($block_colours[$block_type]=="0") { $block_colours[$block_type]="inherit"; }
			else { $block_colours[$block_type]=$block_colours[$block_type] . " !important"; }

			$output       = "<td class=\"blocked $klasa\" style='background-color: " . $block_colours[$block_type] . "' rowspan=\"" . $rowspan . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '"' . $helper_title . '>';

			$anonymization_mode = $this->getAnonymizationMode();
			if ( $anonymization_mode == 1 ) {
				$output .= __( 'Booked', 'court-reservation' );
			} else {
				$output .= '<strong>' . esc_html( $block->name ) . '</strong>';
			}
			if ( ! empty( $block->attach_enabled ) ) {
				$output .= $this->build_event_attach_html( $block, $date, $court, $anonymization_mode );
			}
			$output .= '</td>';

			return $output;
		}
		// < events

		// 20.05.2019, astoian - define link class
		$link_class_red   = '';
		$link_class_green = '';
		if ( ! $this->isuilink() ) {
			$link_class_red   = ' button button_red button_size_1 ';
			$link_class_green = ' button button_green button_size_1 ';
		}

		// cells for author of reservation and partners >>
		$mincheckres = $mstart;
		if ( ! $is_half_hour ) {
			$mincheckres = -1;}
		$reservation = $this->isReservated_byID( $day, $hour, $mincheckres, $court );
		if ( $reservation != null ) {
			$style  = '';
			$rowpan = 1;

			if ( ! is_null( $reservation->gid ) && $reservation->gid !== '' ) {
				$timeResMinus = $now['DateTime'];
				$timeResMinus->setTime( $hour, $mstart, 0 );
				if ( $is_half_hour ) {
					$timeResMinus->sub( new DateInterval( 'PT30M' ) );
					$reservation_prev_gid = $this->isReservated_byID( $day, $timeResMinus->format( 'H' ), $timeResMinus->format( 'i' ), $court );
				} else {
					$timeResMinus->sub( new DateInterval( 'PT30M' ) );
					$reservation_prev_gid = $this->isReservated_byID( $day, $timeResMinus->format( 'H' ), $mincheckres, $court );
				}
				if ( ! is_null( $reservation_prev_gid ) && $reservation->gid === $reservation_prev_gid->gid ) {
					return '';
				}

				$helper .= ', r_gid: ' . $reservation->gid . ', r_time: ' . $reservation->time . ', r_minute: ' . $reservation->minute;

				if ( ! is_null( $reservation->id ) && $reservation->id !== '' ) {
					$rowpan = $this->isReservatedOnce( $court->id, $day, $reservation->gid );

					if ( $rowpan > 1 && ! $is_half_hour ) {
						$rowpan = (int) ( $rowpan / 2 ) + ( ( $rowpan % 2 ) > 0 ? 1 : 0 );
						if ( $reservation->minute > 0 ) {
							$rowpan++;
						}
					}
				}
			}

			// as: if blocked reservation end time is in the range of current time
			if ( $isPast ) {
				$reservationLastTime = $this->reservationLastTime( $reservation );
				if ( $reservationLastTime ) {
					if ( $reservationLastTime->minute == 30 ) {
						$hourDReservationLastTime = ( $reservationLastTime->time + 1 );
					} else {
						$hourDReservationLastTime = ( $reservationLastTime->time ) + round( $reservationLastTime->minute / 60, 2 );
					}
					if ( $hourDReservationLastTime <= $nowHourD ) {
						return '<td class="unavailable ' . $klasa . '" rowspan="' . $rowpan . '" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h">&mdash;</td>';
					}
				}
			}

			if ( $isPast ) {
				$style = ' style = "opacity:.5; pointer-events: none;"';
			}

			$block_colours = get_option('option_reservation_type_color');
			$block_type=$reservation->type; 
			if ($block_colours[$block_type]=="0") { $block_colours[$block_type]="inherit"; }
			else { $block_colours[$block_type]=$block_colours[$block_type] . " !important"; }

			$helper       = false; // activate before pushing to production to remove dev data!
			$helper_title = $helper ? ' title="' . $helper . '"' : '';
			$output       = "<td class=\"blocked $klasa\" style=\"background-color: " . $block_colours[$block_type] . "\" rowspan=\"" . $rowpan . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '"' . $style . $helper_title . '  data-gid="' . $reservation->gid . '">';

			$anonymization_mode = $this->getAnonymizationMode();

			$court_user_id = $reservation->userid;
			$court_payment_status = $this->court_payment_status($court_user_id, $court, $reservation); // "none";
			
			if ( $court_payment_status != "none" )
			{
				$output .= __( $court_payment_status, 'court-reservation' );
			}
			elseif ( $anonymization_mode == 1 )
			{
				$output .= __( 'Booked', 'court-reservation' );
			}
			else
			{
			
				// Display players >
				$output .= ( new WP_User( $reservation->userid ) )->display_name . '<br/>';
				$output .= '<strong>';
				$output .= esc_html( $reservation->type );
				$output .= '</strong>';

				// from 1.5.0 >
				if ( property_exists( $reservation, 'players' ) ) {
					$partners = explode( ',', $reservation->players );

					// remove author from result
					$is_authors = explode( ',', $reservation->is_author );
					$author_key = array_search( 1, $is_authors );
					if ( $author_key !== false ) {
						array_splice( $partners, $author_key, 1 );
					}
					if ( $partners ) {
						$wp_users = get_users(
							array(
								'include' => $partners,
								'orderby' => 'display_name',
								'order'   => 'ASC',
							)
						);
						if ( count( $wp_users ) ) {
							$first_user = array_shift( $wp_users );
							$output    .= '<br/>' . $first_user->display_name;
						}
						if ( count( $wp_users ) ) {
							// $output .= '<div class="cr-tooltip"> <span class="cr-tooltiptext cr-tooltip-right">';
							$counter = 0;
							foreach ( $wp_users as $key => $wp_user ) {
								$output .= ( $counter > 0 ? ', ' : '' ) . $wp_user->display_name;
								$counter++;
							}
							// $output .= '</span></div>';
						}
					}
				}
			// <from 1.5.0
			// < Display players
			}


			if ( (int) $reservation->userid == wp_get_current_user()->ID ) {
				$output .= '<br/><a class="' . $link_class_red . ' delete" data-id="' . $reservation->id . '">' . $this->option_ui_btn_title_2() . '</a>';
			}

			$output .= '</td>';
			return $output;
		}

		// << past cells for author of reservation and partners
		// as: allow users to reserve a court till the end of the HOUR/HALF-HOUR
		if ( $isPast ) {
			$hourD = $hour + round( $mstart / 60, 2 );
			if ( $is_half_hour ) {
				if ( ( $now['minute'] - 30 ) <= 0 ) {
					$nowHourDPlus = ( $now['hour'] - 1 ) + round( $now['minute'] / 60, 2 );
				} else {
					$nowHourDPlus = ( $now['hour'] ) + round( ( $now['minute'] - 30 ) / 60, 2 );
				}
			} else {
				$nowHourDPlus = ( $now['hour'] - 1 ) + round( $now['minute'] / 60, 2 );
			}
			if ( $hourD <= $nowHourDPlus ) {
				$output = '<td class="unavailable ' . $klasa . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '">-</td>';
				return $output;
			}
		}

		// << cells for user who can't to reserve
		if ( ! $this->isSeveralReservePerson ) {
			if ( $this->isReservatedPerPersonInFuture ) {
				$output = '<td class="unavailable ' . $klasa . '" data-now="' . $now['hour'] . ':' . $now['minute'] . '">-</td>';
				return $output;
			}
		}
		// << cells for reserve

		$min_players = $this->getMinPlayers();
		// print_r($min_players);

		if (!isset($min_players['Single'])) { $min_players['Single']=0; }
		if (!isset($min_players['Double'])) { $min_players['Double']=0; }
		if (!isset($min_players['Championship'])) { $min_players['Championship']=0; }
		if (!isset($min_players['Training'])) { $min_players['Training']=0; }
		if (!isset($min_players['Competition'])) { $min_players['Competition']=0; }


		$helper       = false; // activate before pushing to production to remove dev data!
		$helper_title = $helper ? ' title="' . $helper . '"' : '';
		// $output = '<td class="available" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h"><a class=" ' . $link_class_green . ' reservation" data-day="'
		$output = '<td class="available ' . $klasa . '" court-id="' . $court->id . '" data-now="' . $nowHourD . 'h" data-cell="' . $hourD . 'h"><a class=" ' . $link_class_green . ' reservation" court-id="' . $court->id . '" data-day="'
		. $day
		. '" data-hour="' . $hour
		. '" data-hourD="' . $hourD
		. '" data-date="'
		. date_i18n( 'Y-m-d', strtotime( '+' . $day . ' day', $nowTZTS ) )
		. '" data-date-display="'
		. date_i18n( get_option( 'date_format' ), strtotime( '+' . $day . ' day', $nowTZTS ) )
		. '" data-time="' . $hour . ' - ' . ( $hour + 1 ) . ' ' . '"'
		. ' data-min-start="' . $mstart . '"'
		. ' data-min-player="' . $min_players['Single'] . ',' . $min_players['Double'] . ',' . $min_players['Championship'] . ',' . $min_players['Training'] . ',' . $min_players['Competition'] . '"'
		. $helper_title
		. '>' . $this->option_ui_btn_title_1() . '</a></td>';
		return $output;
	}
	public function public_shortcode( $atts, $content = null ) {
		global $cr_ids;
		$cr_ids[] = $atts['id'];
		ob_start();
		include 'partials/' . $this->plugin_name . '-public-display.php';
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/courtres-public.js', array( 'jquery' ), $this->assets_version, true );
		if ( $this->iscalenderviewnavigator() ) {
			$this->request_reservation_flatpickr();
			$this->enqueue_reservation_flatpickr();
		}

		$court_id = $atts['id'];
		$ctr_btn_save_ = array( $court_id => 'Save' );

		if (isset($atts['id']) && is_numeric($atts['id'])) {



			$court = $this->getCourtByID( $atts['id'] ); {
				if (isset( $court->payable ) && is_numeric( $court->payable ) && $court->payable > 0) {
					if ( is_user_logged_in() ) {
						$court_userroles = wp_get_current_user()->roles;
						if (in_array('guest_player', $court_userroles)) {
							$ctr_btn_save_ = array( $court_id => 'Proceed to payment' );
						}
					}
				}
			}

		}

		$attach_local = array(
			'attach_nonce'       => wp_create_nonce( 'courtres_event_attach' ),
			'attach_join_class'  => trim( ( ! $this->isuilink() ? ' button button_green button_size_1 ' : '' ) . ' courtres-event-attach-join' ),
			'attach_leave_class' => trim( ( ! $this->isuilink() ? ' button button_red button_size_1 ' : '' ) . ' courtres-event-attach-leave' ),
			'attach_txt_join'    => __( 'dazuhängen', 'court-reservation' ),
			'attach_txt_leave'   => __( 'aushängen', 'court-reservation' ),
			'attach_txt_full'    => __( 'Full.', 'court-reservation' ),
			'attach_txt_login'   => __( 'Log in to join.', 'court-reservation' ),
			'attach_txt_cannot'  => __( 'You cannot join.', 'court-reservation' ),
			'attach_txt_ended'   => __( 'Ended', 'court-reservation' ),
		);

		$reservation_nonce = is_user_logged_in() ? wp_create_nonce( 'courtres_add_reservation' ) : '';
		$players_nonce     = is_user_logged_in() ? wp_create_nonce( 'courtres_players_select' ) : '';

		wp_localize_script(
			$this->plugin_name,
			$this->plugin_name . '_params',
			array_merge(
				array(
					'cr_ids'                  => $cr_ids,
					'cr_url'                  => plugins_url( '', __FILE__ ),
					'cr_btn_save'             => __( $ctr_btn_save_[$court_id], 'court-reservation' ),
					'cr_btn_save_1'           => array( $court_id => __( $ctr_btn_save_[$court_id], 'court-reservation' ) ),
					'cr_btn_cancel'           => __( 'Cancel', 'court-reservation' ),
					'cr_option_ui_dateformat' => $this->getDateFormat(),
					'ajax_url'                => admin_url( 'admin-ajax.php' ),
					'today_ymd'               => gmdate( 'Y-m-d' ),
					'locale'                  => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
					'reservation_nonce'       => $reservation_nonce,
					'players_nonce'           => $players_nonce,
				),
				$attach_local
			)
		);

		return ob_get_clean();
	}

	public function public_shortcode_full_view( $atts, $content = null ) {
		global $cr_ids;

		// $cr_ids[] = $atts['id'];
		if (!is_array($cr_ids)) { $cr_ids=array(); }
		if (!is_array($atts)) { $atts=array(); }
		if (isset($atts['id'])) { $cr_ids[] = str_replace(",","_",$atts['id']); }
		$cr_ids_ = explode(",",$atts['id']);
		ob_start();
		include 'partials/' . $this->plugin_name . '-public-display-full-view.php';
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/courtres-public.js', array( 'jquery' ), $this->assets_version, true );
		if ( $this->iscalenderviewnavigator() ) {
			$this->request_reservation_flatpickr();
			$this->enqueue_reservation_flatpickr();
		}

		$ctr_btn_save_ = 'Save';

		$court_userroles = array();
		if ( is_user_logged_in() ) {
			$court_userroles = wp_get_current_user()->roles;
			if (in_array('guest_player', $court_userroles)) {
				$ctr_btn_save_ = 'Proceed to payment';
			}
		}

		$ctr_btn_save_ = 'Save';

		$courts_save_buttons = array();
		if ( is_user_logged_in() ) { $court_userroles = wp_get_current_user()->roles; } else { $court_userroles = array(); }
		foreach ($cr_ids_ as $cr_id) {
			$courts_save_buttons[$cr_id] = "Save";
			$court = $this->getCourtByID( $cr_id ); 
			    if (isset( $court->payable ) && is_numeric( $court->payable ) && $court->payable > 0) {
				if (in_array('guest_player', $court_userroles)) {
				    $courts_save_buttons[$cr_id] = 'Proceed to payment';
				}
			    }
		}

		$attach_local = array(
			'attach_nonce'       => wp_create_nonce( 'courtres_event_attach' ),
			'attach_join_class'  => trim( ( ! $this->isuilink() ? ' button button_green button_size_1 ' : '' ) . ' courtres-event-attach-join' ),
			'attach_leave_class' => trim( ( ! $this->isuilink() ? ' button button_red button_size_1 ' : '' ) . ' courtres-event-attach-leave' ),
			'attach_txt_join'    => __( 'dazuhängen', 'court-reservation' ),
			'attach_txt_leave'   => __( 'aushängen', 'court-reservation' ),
			'attach_txt_full'    => __( 'Full.', 'court-reservation' ),
			'attach_txt_login'   => __( 'Log in to join.', 'court-reservation' ),
			'attach_txt_cannot'  => __( 'You cannot join.', 'court-reservation' ),
			'attach_txt_ended'   => __( 'Ended', 'court-reservation' ),
		);

		$reservation_nonce = is_user_logged_in() ? wp_create_nonce( 'courtres_add_reservation' ) : '';
		$players_nonce     = is_user_logged_in() ? wp_create_nonce( 'courtres_players_select' ) : '';

		wp_localize_script(
			$this->plugin_name,
			$this->plugin_name . '_params',
			array_merge(
				array(
					'cr_ids'                  => $cr_ids,
					'cr_url'                  => plugins_url( '', __FILE__ ),
					'cr_btn_save'             => __( $ctr_btn_save_, 'court-reservation' ),
					'cr_btn_save_1'           => $courts_save_buttons,
					'cr_btn_cancel'           => __( 'Cancel', 'court-reservation' ),
					'cr_option_ui_dateformat' => $this->getDateFormat(),
					'ajax_url'                => admin_url( 'admin-ajax.php' ),
					'today_ymd'               => gmdate( 'Y-m-d' ),
					'locale'                  => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
					'reservation_nonce'       => $reservation_nonce,
					'players_nonce'           => $players_nonce,
				),
				$attach_local
			)
		);

		return ob_get_clean();
	}

	public function isseveralreserveperson() {
		global $wpdb;
		$table_name                    = $this->getTable( 'settings' );
		$option_several_reserve_person = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'several_reserve_person'" );
		if ( ! isset( $option_several_reserve_person ) ) {
			return false;
		}
		return $option_several_reserve_person->option_value === '1' ? true : false;
	}

	public function iscalenderviewnavigator() {
		 global $wpdb;
		$table_name                     = $this->getTable( 'settings' );
		$option_calender_view_navigator = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'calender_view_navigator'" );
		if ( ! isset( $option_calender_view_navigator ) ) {
			return false;
		}
		return $option_calender_view_navigator->option_value === '1' ? true : false;
	}

	public function ishalfhour() {
		if ( null !== $this->is_half_hour_cache ) {
			return $this->is_half_hour_cache;
		}

		global $wpdb;
		$table_name       = $this->getTable( 'settings' );
		$option_half_hour = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'half_hour_reservation'" );
		if ( ! isset( $option_half_hour ) ) {
			$this->is_half_hour_cache = false;
			return false;
		}

		$this->is_half_hour_cache = ( $option_half_hour->option_value === '1' );
		return $this->is_half_hour_cache;
	}

	public function isuilink() {
		global $wpdb;
		$table_name     = $this->getTable( 'settings' );
		$option_ui_link = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_link'" );
		if ( ! isset( $option_ui_link ) ) {
			return false;
		}
		return $option_ui_link->option_value === '1' ? true : false;
	}

	public function option_ui_tbl_brdr_clr() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_tbl_brdr_clr'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		return '<style>
		  table.reservations, table.reservations td, table.reservations th {
			border-color: ' . $opt->option_value . ';
			border-style: solid;
		  }
		</style>';
	}

	public function option_ui_tbl_bg_clr_1() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_tbl_bg_clr_1'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		return '<style>
		  table.reservations td.available {
			background-color: ' . $opt->option_value . ' ;
		  }
		</style>';
	}

	public function option_ui_tbl_bg_clr_2() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_tbl_bg_clr_2'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		return '<style>
		  table.reservations td.blocked {
			background-color: ' . $opt->option_value . ' !important;
		  }
		</style>';
	}

	public function option_ui_tbl_bg_clr_3() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_tbl_bg_clr_3'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		return '<style>
		  table.reservations td.unavailable {
			background-color: ' . $opt->option_value . ' !important;
		  }
		</style>';
	}

	public function option_ui_tbl_bg_clr_4() {
		global $wpdb;
		// $bg_color = "#f8f8f8";
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_tbl_bg_clr_4'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		$bg_color = $opt->option_value;
		return '<style>
		table.reservations thead th,
		table.reservations tbody th {
			background-color: ' . $bg_color . ' !important ;
		}
		</style>';
	}

	public function option_ui_link_clr() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_link_clr'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		return '<style>
		  table.reservations td a.reservation:not(.button), table.reservations td a.delete:not(.button), table.reservations td a.courtres-event-attach-join:not(.button), table.reservations td a.courtres-event-attach-leave:not(.button), .cr-dialog-reserve .login_button {
			color: ' . $opt->option_value . ';
		  }
		</style>';
	}

	public function option_ui_button_clr() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_button_clr'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		return '<style>
		  table.reservations td a.button {
			background-color: ' . $opt->option_value . ';
		  }
		</style>';
	}

	public function option_ui_btn_title_1() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_btn_title_1'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return __( 'reserve', 'court-reservation' );
		}
		return $opt->option_value;
	}

	public function option_ui_btn_title_2() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_btn_title_2'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return __( 'delete', 'court-reservation' );
		}
		return $opt->option_value;
	}

	public function option_ui_table_cell_width() {
		global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_table_cell_width'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		return '<style>
		table.reservations {
			min-width: initial;
			width: initial;
		  }
		table.reservations th, table.reservations td {
			min-width: ' . $opt->option_value . 'px;
		}
		table.reservations tbody th {
			position: sticky;
			left: 0;
			white-space: nowrap;
		}
		</style>';
	}

	public function option_ui_table_cell_height() {
		 global $wpdb;
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_table_cell_height'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		$height = absint( $opt->option_value );
		if ( $height <= 0 ) {
			return '';
		}
		return '<style>
		table.table.reservations {
			height: auto;
		}
		table.table.reservations thead, table.table.reservations tbody tr {
			table-layout:fixed;
			height: auto;
		}
		table.table.reservations th, table.table.reservations td {
			height: auto;
			max-height: ' . $height . 'px;
			padding-top: 0;
			padding-bottom: 0;
		}
		</style>';
	}

	public function option_ui_table_cell_mouseover_background() {
		global $wpdb;
		// $bg_color = "#f8f8f8";
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_table_cell_mouseover_background'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		$bg_color = $opt->option_value;
		return '<style>
		table.reservations th:hover, table.reservations td:hover {
			background-color: ' . $bg_color . ' !important;
		}
		</style>';
	}

	public function option_ui_table_cell_mouseover_linktext() {
		 global $wpdb;
		$color      = '#333333';
		$table_name = $this->getTable( 'settings' );
		$opt        = $wpdb->get_row( "SELECT * FROM $table_name WHERE option_name = 'option_ui_table_cell_mouseover_linktext'" );
		if ( ! isset( $opt ) || $opt->option_value === '' ) {
			return '';
		}
		$bg_color = $opt->option_value;
		return '<style>
		table.reservations th:hover, table.reservations td:hover {
			color: ' . $bg_color . ' !important;
		}
		</style>';
	}

	public function ajax_cr_navigator() {
		global $wpdb;
		status_header( 200 );
		$courtID = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		include 'partials/' . $this->plugin_name . '-public-table.php';
		wp_die();
	}

	public function ajax_cr_navigator_full_view() {
		global $wpdb;
		status_header( 200 );
		$courtID_raw = isset( $_REQUEST['id'] ) ? sanitize_text_field( $_REQUEST['id'] ) : '';
		$courtID = preg_match( '/^[\d_]+$/', $courtID_raw ) ? $courtID_raw : '';
		include 'partials/' . $this->plugin_name . '-public-table-full-view.php';
		wp_die();
	}

	public function ajax_cr_navigator2() {
		global $wpdb;
		status_header( 200 );
		include 'partials/' . $this->plugin_name . '-public-table-full-view.php';
		wp_die();
	}

	public function ajax_cr_navigator_calendar() {
		global $wpdb;
		status_header( 200 );
		$courtID_raw = isset( $_REQUEST['id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['id'] ) ) : '';
		$courtID     = preg_match( '/^[\d_]+$/', $courtID_raw ) ? $courtID_raw : absint( $courtID_raw );
		include 'partials/' . $this->plugin_name . '-public-table-calendar.php';
		wp_die();
	}

	/**
	 * get list of possible reservation types
	 *
	 * @return separated by "\r\n" string of types ("Single\r\nDouble\r\nChampionship\r\nTraining\r\nCompetition") or false if not exists in db
	 */
	public function getReservationTypes() {
		 global $wpdb;
		$table_settings    = $this->getTable( 'settings' );
		$reservation_types = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'reservation_types'" );
		if ( ! $reservation_types ) {
			return false;
		}

		return $reservation_types->option_value;
	}

	/**
	 * get available reservation types
	 *
	 * @return array of types or false if not exists in db
	 */
	public function getAvailableReservationTypes() {
		global $wpdb;
		/*
		$table_settings = $this->getTable('settings');
		$reservation_types = $wpdb->get_row("SELECT * FROM $table_settings WHERE option_name = 'available_reservation_types'");
		if (!$reservation_types) {
			return false;
		}

		// return unserialize($reservation_types->option_value);
		 */
		 $reservation_types = get_option( 'available_reservation_types' );
		return $reservation_types;
	}

	/**
	 * get Max. Number of Other Players
	 *
	 * @return array of types or empty array if not exists in db
	 */
	public function getMaxPlayers() {
		global $wpdb;

		$option_max_players_for_reserv_type = get_option( 'max_players_for_reserv_type' );

		/*
		$table_settings = $this->getTable('settings');
		$option_max_players_for_reserv_type = $wpdb->get_row("SELECT * FROM $table_settings WHERE option_name = 'max_players_for_reserv_type'");
		 */
		if ( ! $option_max_players_for_reserv_type ) {
			return array();
		}
		return $option_max_players_for_reserv_type;
	}

	/**
	 * get Min. Number of Other Players
	 *
	 * @return array of types or empty array if not exists in db
	 */
	public function getMinPlayers() {
		global $wpdb;
		/*
		$table_settings = $this->getTable('settings');
		$option_min_players_for_reserv_type = $wpdb->get_row("SELECT * FROM $table_settings WHERE option_name = 'court_min_players_for_reserv_type'");
		if (!$option_min_players_for_reserv_type) {
			return array();
		}
		// return unserialize($option_min_players_for_reserv_type->option_value);
		 */

		$option_min_players_for_reserv_type = get_option( 'court_min_players_for_reserv_type' );

		if ( ! $option_min_players_for_reserv_type ) {
			return array();
		}
		return $option_min_players_for_reserv_type;
	}

	/**
	 * get Fixed Match Duration
	 *
	 * @return array of Fixed Match Durations in sec or empty array if not exists in db
	 */
	public function getMatchDurations() {
		global $wpdb;
		/*
		$table_settings = $this->getTable('settings');
		$option_match_durations_ts = $this->getOption("match_durations_ts");
		if (!$option_match_durations_ts) {
			return array();
		}
		return unserialize($option_match_durations_ts->option_value);
		 */
		$get_duration = get_option( 'match_durations_ts' );
		if ( ! $get_duration ) {
			return array();
		}
		return $get_duration;
	}

	/**
	 * get comfirmation email with placeholders
	 *
	 * @return string
	 */
	public function getEmailComfirmationTemplate() {
		global $wpdb;
		$table_settings = $this->getTable( 'settings' );
		$email_template = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'option_email_template'" );
		if ( ! $email_template ) {
			return false;
		}

		return $email_template->option_value;
	}

	/**
	 * get array of available date formats
	 *
	 * @param string  Example: "d.m. = German\r\nm.d. = USA"
	 * @return array  Example: array("d.m." => "German", "m.d." => "U.S.");
	 */
	public function getDateformats( $str = '' ) {
		global $wpdb;
		if ( '' === (string) $str ) {
			$table_settings = $this->getTable( 'settings' );
			$result         = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'option_dateformats'" );
			$str            = $result ? (string) $result->option_value : '';
		}

		$normalized  = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $str ) );
		$dateformats = array();

		if ( $normalized !== '' && preg_match_all( '/([^\s=]+)\s*=\s*([^=]+?)(?=(?:\s+[^\s=]+\s*=)|$)/', $normalized, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$format = trim( $match[1] );
				$name   = trim( $match[2] );
				if ( $format !== '' && $name !== '' ) {
					$dateformats[] = array(
						'format' => $format,
						'name'   => $name,
					);
				}
			}
		}

		if ( empty( $dateformats ) && $normalized !== '' ) {
			$items = explode( "\n", $normalized );
			foreach ( $items as $item ) {
				$parts = explode( '=', $item, 2 );
				if ( count( $parts ) !== 2 ) {
					continue;
				}
				$format = trim( $parts[0] );
				$name   = trim( $parts[1] );
				if ( $format !== '' && $name !== '' ) {
					$dateformats[] = array(
						'format' => $format,
						'name'   => $name,
					);
				}
			}
		}

		if ( empty( $dateformats ) ) {
			return array(
				array(
					'format' => 'd.m.',
					'name'   => 'German',
				),
				array(
					'format' => 'm.d.',
					'name'   => 'USA',
				),
			);
		}

		return $dateformats;
	}

	/**
	 * get setted date format
	 *
	 * @return string date format for date_i18n()
	 */
	public function getDateFormat() {
		global $wpdb;
		$table_settings = $this->getTable( 'settings' );
		$dateformat     = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'option_ui_dateformat'" );
		if ( ! $dateformat ) {
			return false;
		}
		return $dateformat->option_value;
	}

	/**
	 * check if option_is_team_mate_mandatory
	 *
	 * @return bool
	 */
	public function isTeamMateMandatory() {
		 global $wpdb;
		$table_settings                = $this->getTable( 'settings' );
		$option_is_team_mate_mandatory = $wpdb->get_row( "SELECT * FROM $table_settings WHERE option_name = 'option_is_team_mate_mandatory'" );
		if ($option_is_team_mate_mandatory && property_exists($option_is_team_mate_mandatory,'option_value')) { $option_is_team_mate_mandatory->option_value=0; }
		if ( ! $option_is_team_mate_mandatory ) {
			return false;
		}
		return (bool) $option_is_team_mate_mandatory->option_value;
	}

	// Add Reservation Popup
	// get teammate row
	function get_teammate_row( $args ) {

		$player_counter    = isset( $args['player_counter'] ) ? intval( $args['player_counter'] ) : '';
		$isPartnerRequired = $player_counter === 0 && $this->isTeamMateMandatory();

		$players = $this->getAvailablePlayers();
		// fppr($players, __FILE__.' $players');

		// $html_options = '<option value="0">' . __('Select partner', 'court-reservation') . '</option>';
		$html_options = '';
		$html_select='<datalist id="polja_">';
		foreach ( $players as $player ) 
		{
			$html_options .= '<option data-value="' . esc_attr( $player->id ) . '">' . esc_html( $player->display_name ) . '</option>';
			$html_select=$html_select . '<option data-value="' . esc_attr( $player->id ) . '">' . esc_html( $player->display_name ) . '</option>';
		}
		$html_select=$html_select . '</datalist>';
		/*
		$html_select = '
			<select 
				class="partner-select" name="partners[]"' .
				' data-parnter-counter="' . $player_counter . '"' .
				' autocomplete="off" multiple size="5"' .
				' data-min="' . ( $isPartnerRequired ? 1 : 0 ) . '"' .
				' data-max="1"' .
				( $isPartnerRequired ? ' required' : '' ) .
			'>' .
				$html_options .
			'</select>'; */


			$args['court_id_']=wp_rand(1,999999);

		for ( $x__=1; $x__<=$args['max_players']; $x__++ )
		{ 


			$html_select = $html_select . '
				<input style="margin-bottom: 10px;" list="igrac' . $x__ . '" placeholder="' . __('Type or click to select', 'court-reservation') . '" oninput="
					var vrijednost=this.value;
					var igracici = document.querySelectorAll(\'#igrac' . $x__ . ' option\');
					show_options(igracici,vrijednost,\'' . $x__ . '_' . $args['court_id_'] . '\');
					datalistevi=[]; 
					skriveni_=[]; ';

					for ( $y__=0; $y__<$args['max_players']; $y__++ )
					{ 
						$html_select = $html_select . '

					datalistevi[' . $y__ . ']=\'igrac' . ($y__+1) . '\'; 
					skriveni_[' . $y__ . ']=\'odg_' . ($y__+1) . '_' . $args['court_id_'] . '\'; ';
					}


			$html_select = $html_select . '

					makni(datalistevi,skriveni_);
				">
				<datalist name="igrac[' .  $x__ . ']" id="igrac' . $x__  . '">
					' . $html_options . '
				</datalist>
				<input type="hidden" value="" name="partners[]" id="odg_' . $x__ . '_' . $args['court_id_'] . '" class="odg_' . $x__ . '_' . $args['court_id_'] . '">
			';

		} 

		$html_select = $html_select . '
			<input type="hidden" id="player-min" name="player-min" value="' .  $args['min_players'] . '">
			<input type="hidden" id="player-number" name="player-number" value="' .  $args['max_players'] . '">
		';
		$html        = '
		<div class="type-depending-row cr-field partner-row">
			<div class="cr-label">' .
				__( 'Teammate', 'court-reservation' ) . ( $isPartnerRequired ? '*' : '' ) . '<br /><span id="part_min">' .
				( $isPartnerRequired ? __( 'min.', 'court-reservation' ) . ': 1' : '' ) . '</span><br />' .
				__( 'max.', 'court-reservation' ) . ': ' . '<span class="max-players-quantity"></span>' . '<br />' .
			'</div>
			<div class="cr-control">' .
				$html_select .
			'</div>
		</div>
		';
		return $html;
	}

	// for ajax calls
	function ajax_get_court() {
		$response = array(
			'errors'  => array(),
			'success' => false,
		);

		if ( ! is_user_logged_in() || ! current_user_can( 'place_reservation' ) ) {
			$response['errors'][] = __( 'No permission.', 'court-reservation' );
			echo wp_json_encode( $response );
			wp_die();
		}

		check_ajax_referer( 'courtres_get_court', 'court_nonce' );

		$court_id = isset( $_POST['court_id'] ) ? absint( $_POST['court_id'] ) : 0;
		if ( ! $court_id ) {
			$response['errors'][] = __( 'Court id is not received', 'courtres' );
			echo wp_json_encode( $response );
			wp_die();
		}

		$court = $this->getCourtByID( $court_id );
		if ( ! $court ) {
			$response['errors'][] = __( 'Court id is not received', 'courtres' );
			echo wp_json_encode( $response );
			wp_die();
		}

		$response['court']   = array(
			'id'    => (int) $court->id,
			'open'  => (int) $court->open,
			'close' => (int) $court->close,
		);
		$response['success'] = true;
		echo wp_json_encode( $response );
		wp_die();
	}


	// Add Reservation Popup
	// get Time select row
	function get_time_row( $args ) {
		$row_template = '
		<div class="type-depending-row cr-field time-row">
			<div class="cr-label">' . __( 'Time', 'court-reservation' ) . '*</div>
			<div class="cr-control">%s</div>
		</div>
		';

		$court_id = isset( $args['court_id'] ) ? intval( $args['court_id'] ) : false;
		// echo "<pre>"; print_r($args); die;
		if ( ! $court_id ) {
			$html = sprintf( $row_template, __( 'The court_id param not defined', 'court-reservation' ) );
			return $html;
		}
		$start_ts = isset( $args['start_ts'] ) ? intval( $args['start_ts'] ) : false;
		if ( ! $start_ts ) {
			$html = sprintf( $row_template, __( 'The start_ts param not defined', 'court-reservation' ) );
			return $html;
		}
		$is_halfhour = isset( $args['is_halfhour'] ) ? intval( $args['is_halfhour'] ) : false;
		$exact_duration = ! empty( $args['exact_duration'] );

				$date_format = get_option( 'date_format' );
		$time_format         = get_option( 'time_format' );
		$time_step_m         = $is_halfhour ? 30 : 60;
		$time_step_ts        = $time_step_m * 60;

		$max_hours_per_reserv_option = $this->getOption( 'max_hours_per_reservation' );
		$max_hours_per_reserv        = is_object( $max_hours_per_reserv_option ) ? $max_hours_per_reserv_option->option_value : static::DEFAULT_MAX_HOURS;

		$court          = $this->getCourtByID( $court_id );
		$court_close_ts = $court->close * 3600;

		$duration_ts  = isset( $args['duration_ts'] ) && $args['duration_ts'] ? intval( $args['duration_ts'] ) : false;
		$time_options = array();
		if ( ! $duration_ts ) {
			$max_hours_ts = $max_hours_per_reserv * 3600;
			$limit_ts     = $start_ts + $max_hours_ts;
			$i            = 1;
			$end_ts       = $start_ts;
			while ( $end_ts < $limit_ts && $end_ts < $court_close_ts ) {
				$end_ts        += $time_step_ts;
				$time_options[] = array(
					'value' => $time_step_m * $i,
					'name'  => date_i18n( $time_format, $start_ts ) . ' - ' . date_i18n( $time_format, $end_ts ),
				);
				$i++;
			}
		} else {
			$max_hours_ts = $max_hours_per_reserv * 3600;
			$limit_ts = $start_ts + $duration_ts;

			// Exact duration mode: only offer the configured duration if it fits.
			if ( $exact_duration && $limit_ts <= ( $start_ts + $max_hours_ts ) && $limit_ts <= $court_close_ts ) {
				$minutes_value = (int) floor( $duration_ts / 60 );
				$time_options[] = array(
					'value' => $minutes_value,
					'name'  => date_i18n( $time_format, $start_ts ) . ' - ' . date_i18n( $time_format, $limit_ts ),
				);
			} else {
				// Fallback: incremental durations up to the configured duration (or closing time).
				$i      = 1;
				$end_ts = $start_ts;
				while ( $end_ts < $limit_ts && $end_ts < $court_close_ts ) {
					$end_ts        += $time_step_ts;
					$time_options[] = array(
						'value' => $time_step_m * $i,
						'name'  => date_i18n( $time_format, $start_ts ) . ' - ' . date_i18n( $time_format, $end_ts ),
					);
					$i++;
				}
			}
			// $end_ts         = $start_ts + $duration_ts;
			// $time_options[] = array(
			//	'value' => floor( $duration_ts / 60 ),
			//	'name'  => date_i18n( $time_format, $start_ts ) . ' - ' . date_i18n( $time_format, $end_ts ),
			// );
		}

		$html_options = '';
		foreach ( $time_options as $option ) {
			$html_options .= '<option value="' . $option['value'] . '">' . $option['name'] . '</option>';
		}
		$html_select = '
			<select 
				class="time-select" name="hourplus" id="hourplus"' .
				' autocomplete="off" size="1"' .
			'>' .
				$html_options .
			'</select>
		';

		$html = sprintf( $row_template, $html_select );
		return $html;
	}


	// Add Reservation Popup
	// for ajax call
	// get Time select row
	function get_more_rows_html() {

		global $wpdb;

		$args = array(
			'court_id'       => isset( $_POST['court_id'] ) ? absint( $_POST['court_id'] ) : 0,
			'is_halfhour'    => isset( $_POST['is_halfhour'] ) ? absint( $_POST['is_halfhour'] ) : 0,
			'start_ts'       => isset( $_POST['start_ts'] ) ? absint( $_POST['start_ts'] ) : 0,
			'duration_ts'    => isset( $_POST['duration_ts'] ) ? absint( $_POST['duration_ts'] ) : 0,
			'exact_duration' => ! empty( $_POST['exact_duration'] ) ? 1 : 0,
			'player_counter' => isset( $_POST['player_counter'] ) ? absint( $_POST['player_counter'] ) : 0,
			'max_players'    => isset( $_POST['max_players'] ) ? min( 12, absint( $_POST['max_players'] ) ) : 0,
			'min_players'    => isset( $_POST['min_players'] ) ? absint( $_POST['min_players'] ) : 0,
		);

		$html  = $this->get_time_row( $args );

		if ( is_user_logged_in() ) { $court_userroles = wp_get_current_user()->roles; } else { $court_userroles = array(); }

		$table_settings = $this->getTable( 'settings' );

		if ( $args['court_id'] && in_array( 'guest_player', $court_userroles, true ) ) 
		{ 

			$court_id = $args['court_id'];
			$is_court_payable = $this->is_court_payable($court_id,$table_settings);
			if ( $is_court_payable > 0 )
			{ 

				$court_product = new WC_Product($is_court_payable);

			$html .= '
				<div class="type-depending-row cr-field price-row">
					<div class="cr-label">' . __( 'Price', 'court-reservation' ) . ":";

				$html .= '
					</div>
					<div class="cr-control">' . $court_product->get_price_html() . ' ';

				if ( $args['is_halfhour'] == 1 ) { $html .= __( ' per half-hour', 'court-reservation' ); }
				else { $html .= __( 'per hour', 'court-reservation' ); }
	
				$html .= '
					</div>
				</div>
				';

			}
		}

		$anonymization_mode = $this->getAnonymizationMode();
		if ( $anonymization_mode != 1 && is_user_logged_in() && current_user_can( 'place_reservation' ) ) {
			$html .= $this->get_teammate_row( $args );
		}

		$allowed_html = array(
			'div'  => array(
				'class'      => array()
			),
			'td' => array(
				'class'     => array(),
			),
			'select'  => array(
				'class' => array(),
				'name' => array(),
				'data-partner-counter' => array(),
				'multiple' => array(),
				'required' => array(),
				'data-min' => array(),
				'data-max' => array(),
				'id' => array(),
				'autocomplete' => array(),
				'size' => array()
			),
			'datalist'  => array(
				'class' => array(),
				'name' => array(),
				'data-partner-counter' => array(),
				'multiple' => array(),
				'required' => array(),
				'data-min' => array(),
				'data-max' => array(),
				'id' => array(),
				'autocomplete' => array(),
				'size' => array()
			),
			'option' => array(
				'value'     => array(),
				'data-value'     => array()
			),
			'span' => array(
				'id'     => array(),
				'class'     => array()
			),
			'br' => array(),
			'i' => array(
				'class'     => array()
			),
			'p' => array(
				'class'     => array()
			),
			'input' => array(
				'type'     => array(),
				'style'     => array(),
				'id'     => array(),
				'name'     => array(),
				'oninput'     => array(),
				'value'     => array(),
				'list'     => array(),
				'placeholder'     => array(),
				'class'     => array()
			)

		);

		echo wp_kses( $html, $allowed_html );
		wp_die();
	}

    function is_court_payable($courtID,$table_settings)
    {
	global $wpdb;
	$courtID = absint( $courtID );
	$court_option = "option_payment_" . $courtID;
	$court_payable = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_settings WHERE option_name = %s ORDER BY `option_id` DESC LIMIT 1", $court_option ) );
	if ( $court_payable != 1 ) { return 0; }
	else
	{
	    $court_option = "option_payment_id_" . $courtID;
	    $court_payable_id = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_settings WHERE option_name = %s ORDER BY `option_id` DESC LIMIT 1", $court_option ) );
	    if ( $court_payable_id && is_numeric($court_payable_id->option_value) && $court_payable_id->option_value > 0 )
		{ return $court_payable_id->option_value; }
		else { return 0; }
	}

    }

    function court_payable_check($reservations,$table)
    {
	global $wpdb;
	$args = array( 'role'    => 'guest_player' );
	$court_player_guest_users_ = get_users( $args );
	$court_player_guest_users = array();

	if ( ! empty( $court_player_guest_users_ ) ) {
		foreach ( $court_player_guest_users_ as $court_player_guest_user ) {
			$court_player_guest_users[] = $court_player_guest_user->ID;
		}
	}

	foreach ($reservations as $key => $reservation) {
		// print_r($reservation); echo "<br>";
		$player_id = $reservation->userid;

		if ( in_array($player_id, $court_player_guest_users) ) {

			$court_delete = 0;
			$court_current_utc_time = new DateTime('now', new DateTimeZone('UTC'));
			$court_reservation_time_obj = DateTime::createFromFormat('Y-m-d H:i:s', $reservation->reservation_time, new DateTimeZone('UTC'));
			$court_reservation_time_obj_plus_15 = $court_reservation_time_obj->modify('+15 minutes');
			// print_r($court_current_utc_time); echo "<br>";
			// print_r($court_reservation_time_obj_plus_15); echo "<br>";

			if ($court_current_utc_time > $court_reservation_time_obj_plus_15) {

			    $court_delete = 1;

			    $court_payment_meta = $wpdb->get_row( $wpdb->prepare(
				    "SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_value = %s AND meta_key = 'court_gid'",
				    $reservation->gid
			    ) );

			    if (isset($court_payment_meta->order_item_id) && is_numeric($court_payment_meta->order_item_id) && $court_payment_meta->order_item_id > 0) {

				    $court_payment_order_id = $wpdb->get_row( $wpdb->prepare(
					    "SELECT order_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_id = %d",
					    $court_payment_meta->order_item_id
				    ) );

					if (isset($court_payment_order_id->order_id) && is_numeric($court_payment_order_id->order_id) && $court_payment_order_id->order_id > 0) {

					    $court_payment_order = wc_get_order($court_payment_order_id->order_id);
					    $court_payment_status=$court_payment_order->get_status();

					    if ($court_payment_status != 'checkout-draft') {

						$court_delete = 0; 
							
					    }

					}

			    }

			    if ($court_delete == 1)
			    {

				$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE gid = %s", $reservation->gid ) );
				if ( class_exists( 'WooCommerce' ) ) {
					if ( WC()->cart && WC()->cart->get_cart_contents_count() > 0 ) {
						WC()->cart->empty_cart();
					}
				}

			    }

			}
		}

	}

	if ( is_user_logged_in()) {
		if (!isset($wpdb)) {
			global $wpdb;
		}
		$court_this_user = $wpdb->get_results( $wpdb->prepare( "SELECT id,date,time,minute FROM $table WHERE userid = %d", get_current_user_id() ) );

		$court_current_utc_time_ = new DateTime('now', new DateTimeZone('UTC'));
		$court_current_utc_time = $court_current_utc_time_->format('Y-m-d H:i:s'); 

		$court_numbers = 0;

		if ( ! empty($court_this_user) ) {

			foreach ( $court_this_user as $court_reservation_time ) {
				$court_reservation_time_date = explode(" ", $court_reservation_time->date);
				$court_reservation_time_date = $court_reservation_time_date[0];
				if ( $court_reservation_time->time < 10 ) {
					$court_reservation_time->time = "0" . $court_reservation_time->time;
				}
				if ( $court_reservation_time->minute < 10 ) {
					$court_reservation_time->minute = "0" . $court_reservation_time->minute;
				}
				$court_reservation_time_full = $court_reservation_time_date . " " . $court_reservation_time->time . ":" . $court_reservation_time->minute . ":00";

				if ( $court_reservation_time_full > $court_current_utc_time ) { $court_numbers = 1; } }

		}

		if ( $court_numbers == 0 ) {
		    if ( class_exists( 'WooCommerce' ) ) {
			if ( WC()->cart && WC()->cart->get_cart_contents_count() > 0 ) {
				WC()->cart->empty_cart();
			}
		    }
		}
	}
    }

    function court_add_to_cart() {

      if ( isset($_GET['add_cart']) && $_GET['add_cart'] === 'true' ) {
	if (is_numeric($_GET['court_id']) && $_GET['court_id'] > 0 && class_exists( 'WooCommerce' )) {

	    if ( $this->ishalfhour() ) { 
        	$quantity = intval($_GET['quantity']);
	    } else {
        	$quantity = round(intval($_GET['quantity'])/2);
	    }
		      
	    $court_id = intval($_GET['court_id']);
	    $table_settings = $this->getTable( 'settings' );
	    $courtres_option_payment = "option_payment_" . (int) $court_id;
	    if (!isset($wpdb)) { global $wpdb; }

	    $database_payment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_settings WHERE option_name = %s ORDER BY `option_id` DESC LIMIT 1", $courtres_option_payment ) );
	    if ( isset($database_payment->option_value ) && $database_payment->option_value === '1') {

	        $courtres_option_payment_id = "option_payment_id_" . (int) $court_id;
		$database_payment_id = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_settings WHERE option_name = %s ORDER BY `option_id` DESC LIMIT 1", $courtres_option_payment_id ) );
		if ( isset( $database_payment_id->option_value ) && is_numeric ( $database_payment_id->option_value ) && $database_payment_id->option_value > 0 ) {

		    if ( is_user_logged_in() ) {
			$court_userroles = wp_get_current_user()->roles;
			if (in_array('guest_player', $court_userroles)) {

			    $product_id = $database_payment_id->option_value;
		    	    $gid =  sanitize_text_field($_GET['gid']);
		    	    $cart_item_data = array( 'gid' => $gid);

		    	    WC()->cart->add_to_cart($product_id, $quantity, 0, array(), $cart_item_data);
		    	    $cart_page_id = wc_get_page_id( 'cart' );
		    	    $cart_page_url = $cart_page_id ? get_permalink( $cart_page_id ) : '';
		    	    if ( $cart_page_url && $cart_page_url!='' ) {
		    	    	wp_safe_redirect( sanitize_url($cart_page_url) );
		            	exit;
		    	    }
			    else 
			    {
	    		    wp_safe_redirect( remove_query_arg(['court_id', 'add_cart', 'gid', 'product_id', 'quantity']) );
		            exit;
		    	    }
		     	}

		     	}
	    	    }
	    }

	    wp_safe_redirect( remove_query_arg(['court_id', 'add_cart', 'gid', 'product_id', 'quantity']) );
	    exit;

	    }
    	}

  }

function court_payment_status($court_user_id, $court, $reservation) { 

			global $wpdb;

			if (isset($court->payable) && is_numeric ($court->payable) && $court->payable > 0 && $reservation->reservation_time > 0) {


				/*
				$court_user_meta = get_userdata($court_user_id);
				$court_userroles = $court_user_meta->roles;

				if (in_array('guest_player', $court_userroles)) {

					$court_current_utc_time = new DateTime('now', new DateTimeZone('UTC'));
					$court_reservation_time_obj = DateTime::createFromFormat('Y-m-d H:i:s', $reservation->reservation_time, new DateTimeZone('UTC'));
					$court_reservation_time_obj_plus_15 = $court_reservation_time_obj->modify('+15 minutes');
					// print_r($court_current_utc_time); echo "<br>";
					// print_r($court_reservation_time_obj_plus_15); echo "<br>";
	
					if ($court_current_utc_time > $court_reservation_time_obj_plus_15) {
						$court_delete = "DELETE FROM {$this->getTable('reservations')} WHERE gid = '" . $reservation->gid . "';";
						$wpdb->query( $court_delete );
					}
				}
				 */

			    if ( is_user_logged_in() && get_current_user_id() == $reservation->userid ) {
				$court_userroles = wp_get_current_user()->roles;
				if (in_array('guest_player', $court_userroles)) {

					if (isset($court->payable) && is_numeric ($court->payable) && $court->payable > 0) {


						$court_payment_status = __( 'Booked', 'court-reservation' );


						$court_payment_meta = $wpdb->get_row( $wpdb->prepare(
							"SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_value = %s AND meta_key = 'court_gid'",
							$reservation->gid
						) );
						if (isset($court_payment_meta->order_item_id) && is_numeric($court_payment_meta->order_item_id) && $court_payment_meta->order_item_id > 0) {
							$court_payment_order_id = $wpdb->get_row( $wpdb->prepare(
								"SELECT order_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_id = %d",
								$court_payment_meta->order_item_id
							) );
							if (isset($court_payment_order_id->order_id) && is_numeric($court_payment_order_id->order_id) && $court_payment_order_id->order_id > 0) {
								$court_payment_order = wc_get_order($court_payment_order_id->order_id);
								$court_payment_status=$court_payment_order->get_status();
								if ($court_payment_status != 'checkout-draft') {
									$court_payment_status = __( 'Booked', 'court-reservation' );
								}
								else 
								{
									$court_payment_status = __( 'Pending', 'court-reservation' );
								}
								return $court_payment_status;
							}
						} 
						else 
						{ 
							$court_payment_status = __( 'Booked', 'court-reservation' ); 
							return $court_payment_status;
						}
					}

				}
			    }
			}
		 	return "none";
		}

}
