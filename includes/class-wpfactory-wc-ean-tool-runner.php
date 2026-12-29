<?php
/**
 * EAN for WooCommerce - Tool Runner Class
 *
 * Runs a tool in small steps, shows the progress, and can undo the last run.
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Tool_Runner' ) ) :

class WPFactory_WC_EAN_Tool_Runner {

	/**
	 * Option names. They do not start with `alg_wc_ean`, i.e., they are not exported with the settings.
	 *
	 * @version 6.0.0
	 */
	const RUN_OPTION  = 'wpfactory_wc_ean_run';
	const UNDO_OPTION = 'wpfactory_wc_ean_undo';

	/**
	 * recorded, i.e., old values of what is changed right now.
	 *
	 * @version 6.0.0
	 */
	public $recorded = array();

	/**
	 * recorded_keys.
	 *
	 * @version 6.0.0
	 */
	public $recorded_keys = array();

	/**
	 * Constructor.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function __construct() {
		if ( is_admin() ) {
			add_action( 'wp_ajax_wpfactory_wc_ean_tool', array( $this, 'ajax' ) );
			add_action( 'alg_wc_ean_settings_before_cards', array( $this, 'output_card' ) );
		}
	}

	/**
	 * get_script_data.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	static function get_script_data() {
		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wpfactory_wc_ean_tool' ),
			'error'   => __( 'Something went wrong. Reload the page and try again.', 'ean-for-woocommerce' ),
			'stopped' => __( 'Stopped. What is done so far can be undone.', 'ean-for-woocommerce' ),
			'working' => __( 'Working...', 'ean-for-woocommerce' ),
		);
	}

	/**
	 * get_tools.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_tools( $section ) {
		if ( 'order_tools' === $section ) {
			return array(
				'orders_add'    => __( 'Add codes to past orders', 'ean-for-woocommerce' ),
				'orders_delete' => __( 'Delete codes from past orders', 'ean-for-woocommerce' ),
			);
		}
		$tools = array(
			'generate'     => __( 'Generate codes', 'ean-for-woocommerce' ),
			'assign_list'  => __( 'Assign codes from the list', 'ean-for-woocommerce' ),
			'copy_sku'     => __( 'Copy the SKU to EAN', 'ean-for-woocommerce' ),
			'copy_id'      => __( 'Copy the product ID to EAN', 'ean-for-woocommerce' ),
			'copy_meta'    => __( 'Copy a product meta field to EAN', 'ean-for-woocommerce' ),
			'copy_attr'    => __( 'Copy a product attribute to EAN', 'ean-for-woocommerce' ),
			'copy_to_sku'  => __( 'Copy EAN to the SKU', 'ean-for-woocommerce' ),
			'copy_to_meta' => __( 'Copy EAN to a product meta field', 'ean-for-woocommerce' ),
			'copy_to_attr' => __( 'Copy EAN to a product attribute', 'ean-for-woocommerce' ),
			'gtin_from'    => __( 'Copy EAN to the WooCommerce GTIN field', 'ean-for-woocommerce' ),
			'gtin_to'      => __( 'Copy the WooCommerce GTIN field to EAN', 'ean-for-woocommerce' ),
			'delete'       => __( 'Delete all codes', 'ean-for-woocommerce' ),
		);
		if ( ! wpfactory_wc_ean()->core->gtin->is_supported() ) {
			unset( $tools['gtin_from'], $tools['gtin_to'] );
		}
		if ( 'gtin' === $section ) {
			return array_intersect_key( $tools, array_flip( array( 'gtin_from', 'gtin_to' ) ) );
		}
		return $tools;
	}

	/**
	 * output_card.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_card( $section ) {
		if ( ! in_array( $section, array( 'tools', 'order_tools', 'gtin' ), true ) || ! ( $tools = $this->get_tools( $section ) ) ) {
			return;
		}
		$undo = $this->get_undo();
		?>
		<div class="wpfean-card" id="wpfean-tool">
			<h2><?php esc_html_e( 'Run a tool', 'ean-for-woocommerce' ); ?></h2>
			<div class="wpfean-body">
				<p><?php esc_html_e( 'Check first what will change, then run the tool. You can undo the last run. The tool uses the saved settings, so save your changes first.', 'ean-for-woocommerce' ); ?></p>
				<div class="wpfean-row">
					<select class="wpfean-tool-select" aria-label="<?php esc_attr_e( 'Tool', 'ean-for-woocommerce' ); ?>">
						<?php foreach ( $tools as $id => $title ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button wpfean-tool-check"><?php esc_html_e( 'Check', 'ean-for-woocommerce' ); ?></button>
					<button type="button" class="button button-primary wpfean-tool-run wpfean-hidden"><?php esc_html_e( 'Run', 'ean-for-woocommerce' ); ?></button>
					<button type="button" class="button wpfean-tool-stop wpfean-hidden"><?php esc_html_e( 'Stop', 'ean-for-woocommerce' ); ?></button>
					<button type="button" class="button wpfean-tool-undo<?php echo ( $undo ? '' : ' wpfean-hidden' ); ?>"><?php esc_html_e( 'Undo the last run', 'ean-for-woocommerce' ); ?></button>
				</div>
				<div class="wpfean-status" role="status"<?php echo ( $undo ? '' : ' hidden' ); ?>><?php echo ( $undo ? esc_html( $this->get_undo_text( $undo ) ) : '' ); ?></div>
				<div class="wpfean-progress" hidden><span></span></div>
			</div>
		</div>
		<?php
	}

	/**
	 * get_undo.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_undo() {
		$undo = get_option( self::UNDO_OPTION, array() );
		return ( ! empty( $undo['chunks'] ) ? $undo : false );
	}

	/**
	 * get_undo_text.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_undo_text( $undo ) {
		$tools = array_merge( $this->get_tools( 'tools' ), $this->get_tools( 'order_tools' ) );
		return sprintf(
			/* Translators: %1$s: Tool name, %2$s: Date and time. */
			__( 'Last run: %1$s, %2$s.', 'ean-for-woocommerce' ),
			( isset( $tools[ $undo['tool'] ] ) ? $tools[ $undo['tool'] ] : $undo['tool'] ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $undo['time'] )
		);
	}

	/**
	 * ajax.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function ajax() {
		check_ajax_referer( 'wpfactory_wc_ean_tool', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'ean-for-woocommerce' ) ), 403 );
		}
		$operation = ( isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '' );
		$tool      = ( isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : '' );
		$tools     = array_merge( $this->get_tools( 'tools' ), $this->get_tools( 'order_tools' ) );
		if ( in_array( $operation, array( 'check', 'start' ), true ) && ! isset( $tools[ $tool ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown tool.', 'ean-for-woocommerce' ) ) );
		}
		switch ( $operation ) {
			case 'check':
				$result = $this->check( $tool );
				break;
			case 'start':
				$result = $this->start( $tool );
				break;
			case 'step':
				$result = $this->step();
				break;
			case 'undo':
				$result = $this->undo_step();
				break;
			default:
				$result = array( 'error' => __( 'Unknown tool.', 'ean-for-woocommerce' ) );
		}
		if ( isset( $result['error'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * is_order_tool.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_order_tool( $tool ) {
		return in_array( $tool, array( 'orders_add', 'orders_delete' ), true );
	}

	/**
	 * get_ids.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_ids( $tool ) {
		return array_map(
			'intval',
			(
				$this->is_order_tool( $tool ) ?
				wpfactory_wc_ean()->core->order_tools->get_orders() :
				wpfactory_wc_ean()->core->product_tools->get_products( $tool )
			)
		);
	}

	/**
	 * check.
	 *
	 * Counts what the tool will do. Nothing is changed.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function check( $tool ) {
		$core  = wpfactory_wc_ean()->core;
		$ids   = $this->get_ids( $tool );
		$total = count( $ids );

		if ( $this->is_order_tool( $tool ) ) {
			return array(
				'can_run' => ( $total > 0 ),
				'message' => (
					'orders_add' === $tool ?
					/* Translators: %s: Number of orders. */
					sprintf( _n( '%s order will be looked at. Codes that are already saved in it stay as they are.', '%s orders will be looked at. Codes that are already saved in them stay as they are.', $total, 'ean-for-woocommerce' ), number_format_i18n( $total ) ) :
					/* Translators: %s: Number of orders. */
					sprintf( _n( 'The codes will be deleted from %s order.', 'The codes will be deleted from %s orders.', $total, 'ean-for-woocommerce' ), number_format_i18n( $total ) )
				),
			);
		}

		$prepared = $core->product_tools->prepare_action( $tool );
		if ( isset( $prepared['error'] ) ) {
			return $prepared;
		}

		$codes = $this->get_meta_values( $core->ean_key );
		$with  = 0;
		foreach ( $ids as $id ) {
			if ( isset( $codes[ $id ] ) ) {
				$with++;
			}
		}
		$without = $total - $with;
		$num     = $without;
		$message = array();

		if ( 'delete' === $tool ) {
			$num       = $with;
			/* Translators: %s: Number of products. */
			$message[] = sprintf( _n( '%s product will lose its code.', '%s products will lose their codes.', $with, 'ean-for-woocommerce' ), number_format_i18n( $with ) );
		} elseif ( 'gtin_from' === $tool || 'gtin_to' === $tool ) {
			$gtins   = $this->get_meta_values( WPFactory_WC_EAN_GTIN::GTIN_KEY );
			$num     = 0;
			$differs = 0;
			$invalid = 0;
			$source  = ( 'gtin_from' === $tool ? $codes : $gtins );
			$target  = ( 'gtin_from' === $tool ? $gtins : $codes );
			foreach ( $ids as $id ) {
				if ( ! isset( $source[ $id ] ) ) {
					continue;
				}
				if ( isset( $target[ $id ] ) ) {
					$differs += ( $core->normalize_code( $source[ $id ] ) !== $core->normalize_code( $target[ $id ] ) ? 1 : 0 );
				} elseif ( ! $core->is_gtin( $source[ $id ] ) ) {
					$invalid++;
				} else {
					$num++;
				}
			}
			/* Translators: %s: Number of products. */
			$message[] = sprintf( _n( '%s product has a code to copy.', '%s products have a code to copy.', $num, 'ean-for-woocommerce' ), number_format_i18n( $num ) );
			if ( $differs ) {
				/* Translators: %s: Number of products. */
				$message[] = sprintf( _n( '%s product has two different codes and stays as it is. See Tools > Code Check.', '%s products have two different codes and stay as they are. See Tools > Code Check.', $differs, 'ean-for-woocommerce' ), number_format_i18n( $differs ) );
			}
			if ( $invalid ) {
				/* Translators: %s: Number of products. */
				$message[] = sprintf( _n( '%s code is not a valid GTIN and is not copied.', '%s codes are not a valid GTIN and are not copied.', $invalid, 'ean-for-woocommerce' ), number_format_i18n( $invalid ) );
			}
		} elseif ( 0 === strpos( $tool, 'copy_to_' ) ) {
			$num       = $with;
			/* Translators: %s: Number of products. */
			$message[] = sprintf( _n( '%s product has a code to copy. The value in the other field will be replaced.', '%s products have a code to copy. The values in the other field will be replaced.', $with, 'ean-for-woocommerce' ), number_format_i18n( $with ) );
			if ( 'copy_to_attr' === $tool ) {
				$message[] = __( 'This tool cannot be undone.', 'ean-for-woocommerce' );
			}
		} else {
			/* Translators: %s: Number of products. */
			$message[] = sprintf( _n( '%s product has no code and can get one.', '%s products have no code and can get one.', $without, 'ean-for-woocommerce' ), number_format_i18n( $without ) );
			/* Translators: %s: Number of products. */
			$message[] = sprintf( _n( '%s product already has a code and stays as it is.', '%s products already have a code and stay as they are.', $with, 'ean-for-woocommerce' ), number_format_i18n( $with ) );
			if ( 'assign_list' === $tool ) {
				$in_list   = count( $prepared['data'] );
				/* Translators: %s: Number of codes. */
				$message[] = sprintf( _n( 'The list has %s code.', 'The list has %s codes.', $in_list, 'ean-for-woocommerce' ), number_format_i18n( $in_list ) );
			}
			if ( 'generate' === $tool && $this->is_in_store_prefix( $prepared['data'] ) ) {
				$message[] = __( 'The country prefix is for codes inside your own shop only. Google and marketplaces do not accept these codes.', 'ean-for-woocommerce' );
			}
		}

		return array(
			'can_run' => ( $num > 0 ),
			'message' => implode( ' ', $message ),
		);
	}

	/**
	 * is_in_store_prefix.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_in_store_prefix( $data ) {
		if ( ! empty( $data['is_rand_prefix'] ) ) {
			return false;
		}
		$length = strlen( $data['prefix'] ) + strlen( $data['seed_prefix'] ) + $data['seed_length'] + 1;
		return wpfactory_wc_ean()->core->is_in_store_code( str_pad( $data['prefix'], $length, '0' ) );
	}

	/**
	 * get_meta_values.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_meta_values( $meta_key ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''", $meta_key )
		);
		return wp_list_pluck( $rows, 'meta_value', 'post_id' );
	}

	/**
	 * start.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function start( $tool ) {
		if ( ! $this->is_order_tool( $tool ) ) {
			$prepared = wpfactory_wc_ean()->core->product_tools->prepare_action( $tool );
			if ( isset( $prepared['error'] ) ) {
				return $prepared;
			}
		}
		$ids = $this->get_ids( $tool );
		$this->start_undo( $tool );
		update_option(
			self::RUN_OPTION,
			array(
				'tool'    => $tool,
				'ids'     => implode( ',', $ids ),
				'total'   => count( $ids ),
				'done'    => 0,
				'count'   => 0,
				'no_code' => 0,
			),
			false
		);
		return $this->step();
	}

	/**
	 * step.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function step() {
		$run = get_option( self::RUN_OPTION, array() );
		if ( empty( $run['tool'] ) ) {
			return array( 'error' => __( 'Nothing is running.', 'ean-for-woocommerce' ) );
		}
		$ids      = array_slice( ( '' !== $run['ids'] ? explode( ',', $run['ids'] ) : array() ), $run['done'], 200 );
		$tools    = wpfactory_wc_ean()->core->product_tools;
		$is_order = $this->is_order_tool( $run['tool'] );
		$data     = array();
		if ( ! $is_order ) {
			$prepared = $tools->prepare_action( $run['tool'] );
			if ( isset( $prepared['error'] ) && 'assign_list' !== $run['tool'] ) {
				return $prepared;
			}
			$data = ( isset( $prepared['data'] ) ? $prepared['data'] : array() );
		}

		// Work for some seconds, then report the progress
		$end = microtime( true ) + 8;
		$this->start_recording( $run['tool'] );
		foreach ( $ids as $id ) {
			if ( $is_order ) {
				$run['count'] += wpfactory_wc_ean()->core->order_tools->process_order( $run['tool'], (int) $id );
			} else {
				$result = $tools->process_action_for_product( $run['tool'], (int) $id, $data );
				if ( false === $result ) {
					$run['no_code']++;
				} else {
					$run['count'] += $result;
				}
			}
			$run['done']++;
			if ( microtime( true ) > $end ) {
				break;
			}
		}
		if ( 'assign_list' === $run['tool'] ) {
			$tools->save_list( $data );
		}
		$this->stop_recording();

		$is_finished = ( $run['done'] >= $run['total'] );
		if ( $is_finished ) {
			delete_option( self::RUN_OPTION );
		} else {
			update_option( self::RUN_OPTION, $run, false );
		}

		/* Translators: %s: Number of changes. */
		$message = sprintf( _n( 'Done: %s change.', 'Done: %s changes.', $run['count'], 'ean-for-woocommerce' ), number_format_i18n( $run['count'] ) );
		if ( ! $is_finished ) {
			/* Translators: %1$s: Number of finished items, %2$s: Total number of items. */
			$message = sprintf( __( '%1$s of %2$s', 'ean-for-woocommerce' ), number_format_i18n( $run['done'] ), number_format_i18n( $run['total'] ) );
		} elseif ( $run['no_code'] ) {
			$message .= ' ' . $tools->get_no_free_codes_message( $run['no_code'] );
		}

		return array(
			'done'     => $run['done'],
			'total'    => $run['total'],
			'count'    => $run['count'],
			'finished' => $is_finished,
			'can_undo' => (bool) $this->get_undo(),
			'message'  => $message,
		);
	}

	/**
	 * start_undo.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function start_undo( $tool ) {
		$old = get_option( self::UNDO_OPTION, array() );
		if ( ! empty( $old['chunks'] ) ) {
			for ( $i = 1; $i <= $old['chunks']; $i++ ) {
				delete_option( self::UNDO_OPTION . '_' . $i );
			}
		}
		update_option(
			self::UNDO_OPTION,
			array(
				'tool'   => $tool,
				'time'   => time(),
				'chunks' => 0,
			),
			false
		);
	}

	/**
	 * start_recording.
	 *
	 * Remembers the old value of everything that the tool changes, including the synced field.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function start_recording( $tool ) {
		$this->recorded      = array();
		$this->recorded_keys = array( wpfactory_wc_ean()->core->ean_key, '_sku', WPFactory_WC_EAN_GTIN::GTIN_KEY );
		if ( 'copy_to_meta' === $tool ) {
			$data                = get_option( 'alg_wc_ean_tool_product_copy_to_meta', array() );
			$this->recorded_keys = array_merge( $this->recorded_keys, array_filter( explode( ',', ( isset( $data['key'] ) ? $data['key'] : '' ) ) ) );
		}
		foreach ( array( 'post', 'order_item' ) as $type ) {
			add_action( "update_{$type}_meta", array( $this, 'record' ), 1, 3 );
			add_action( "delete_{$type}_meta", array( $this, 'record' ), 1, 3 );
			add_action( "add_{$type}_meta", array( $this, 'record_add' ), 1, 2 );
		}
	}

	/**
	 * record_add.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function record_add( $object_id, $meta_key ) {
		$this->record( 0, $object_id, $meta_key );
	}

	/**
	 * record.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function record( $meta_id, $object_id, $meta_key ) {
		$type = ( false !== strpos( current_action(), 'order_item' ) ? 'order_item' : 'post' );
		$id   = $type . '|' . $object_id . '|' . $meta_key;
		if ( in_array( $meta_key, $this->recorded_keys, true ) && ! array_key_exists( $id, $this->recorded ) ) {
			$this->recorded[ $id ] = array( $type, (int) $object_id, $meta_key, $this->get_value( $type, $object_id, $meta_key ) );
		}
	}

	/**
	 * get_value.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 *
	 * @return  mixed `null` if there is no such field.
	 */
	function get_value( $type, $object_id, $meta_key ) {
		return ( metadata_exists( $type, $object_id, $meta_key ) ? get_metadata( $type, $object_id, $meta_key, true ) : null );
	}

	/**
	 * stop_recording.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function stop_recording() {
		foreach ( array( 'post', 'order_item' ) as $type ) {
			remove_action( "update_{$type}_meta", array( $this, 'record' ), 1 );
			remove_action( "delete_{$type}_meta", array( $this, 'record' ), 1 );
			remove_action( "add_{$type}_meta", array( $this, 'record_add' ), 1 );
		}
		$changes = array();
		foreach ( $this->recorded as $row ) {
			$new = $this->get_value( $row[0], $row[1], $row[2] );
			if ( $new !== $row[3] ) {
				$row[]     = $new;
				$changes[] = $row;
			}
		}
		$this->recorded = array();
		if ( $changes ) {
			$undo = get_option( self::UNDO_OPTION, array() );
			$undo['chunks']++;
			update_option( self::UNDO_OPTION . '_' . $undo['chunks'], $changes, false );
			update_option( self::UNDO_OPTION, $undo, false );
		}
	}

	/**
	 * undo_step.
	 *
	 * Restores one part of the last run. A value that was changed after the run stays as it is.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function undo_step() {
		if ( ! ( $undo = $this->get_undo() ) ) {
			return array( 'error' => __( 'There is nothing to undo.', 'ean-for-woocommerce' ) );
		}
		delete_option( self::RUN_OPTION );
		if ( ! isset( $undo['total'] ) ) {
			$undo['total']    = $undo['chunks'];
			$undo['restored'] = 0;
			$undo['skipped']  = 0;
		}

		$gtin            = wpfactory_wc_ean()->core->gtin;
		$gtin->is_paused = true;
		$codes           = array();
		foreach ( (array) get_option( self::UNDO_OPTION . '_' . $undo['chunks'], array() ) as $row ) {
			list( $type, $object_id, $meta_key, $old, $new ) = $row;
			if ( $this->get_value( $type, $object_id, $meta_key ) !== $new ) {
				$undo['skipped']++;
				continue;
			}
			if ( null === $old ) {
				delete_metadata( $type, $object_id, $meta_key );
			} else {
				update_metadata( $type, $object_id, $meta_key, wp_slash( $old ) );
			}
			$undo['restored']++;
			if ( 'post' === $type ) {
				if ( '_sku' === $meta_key ) {
					wpfactory_wc_ean()->core->product_tools->update_sku_lookup_table( $object_id );
				} elseif ( WPFactory_WC_EAN_GTIN::GTIN_KEY === $meta_key ) {
					$gtin->update_lookup_table( $object_id );
				} elseif ( 'assign_list' === $undo['tool'] && wpfactory_wc_ean()->core->ean_key === $meta_key ) {
					$codes[] = $new;
				}
			}
		}
		$gtin->is_paused = false;

		// The codes go back to the list
		if ( $codes ) {
			$tools = wpfactory_wc_ean()->core->product_tools;
			$tools->save_list( array_merge( $codes, $tools->parse_list( get_option( 'alg_wc_ean_tool_product_assign_list', '' ) ) ) );
		}

		delete_option( self::UNDO_OPTION . '_' . $undo['chunks'] );
		$undo['chunks']--;
		$is_finished = ( 0 === $undo['chunks'] );
		if ( $is_finished ) {
			delete_option( self::UNDO_OPTION );
		} else {
			update_option( self::UNDO_OPTION, $undo, false );
		}

		/* Translators: %s: Number of values. */
		$message = sprintf( _n( '%s value is back to what it was.', '%s values are back to what they were.', $undo['restored'], 'ean-for-woocommerce' ), number_format_i18n( $undo['restored'] ) );
		if ( $undo['skipped'] ) {
			/* Translators: %s: Number of values. */
			$message .= ' ' . sprintf( _n( '%s value was changed after the run and stays as it is.', '%s values were changed after the run and stay as they are.', $undo['skipped'], 'ean-for-woocommerce' ), number_format_i18n( $undo['skipped'] ) );
		}

		return array(
			'done'     => $undo['total'] - $undo['chunks'],
			'total'    => $undo['total'],
			'finished' => $is_finished,
			'can_undo' => ! $is_finished,
			'message'  => $message,
		);
	}

}

endif;

return new WPFactory_WC_EAN_Tool_Runner();
