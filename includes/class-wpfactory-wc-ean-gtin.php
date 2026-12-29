<?php
/**
 * EAN for WooCommerce - GTIN Class
 *
 * Keeps the plugin's code and the "GTIN, UPC, EAN, or ISBN" field of WooCommerce the same.
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_GTIN' ) ) :

class WPFactory_WC_EAN_GTIN {

	/**
	 * Meta key of the WooCommerce field.
	 *
	 * @version 6.0.0
	 */
	const GTIN_KEY = '_global_unique_id';

	/**
	 * before, i.e., both values of a product before the first change in this request.
	 *
	 * @version 6.0.0
	 */
	public $before = array();

	/**
	 * saving, i.e., products that are being saved by WooCommerce right now.
	 *
	 * @version 6.0.0
	 */
	public $saving = array();

	/**
	 * is_paused.
	 *
	 * @version 6.0.0
	 */
	public $is_paused = false;

	/**
	 * Constructor.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function __construct() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		// Remember the values before a change
		add_action( 'update_post_meta', array( $this, 'before_change' ), 10, 3 );
		add_action( 'delete_post_meta', array( $this, 'before_change' ), 10, 3 );
		add_action( 'add_post_meta', array( $this, 'before_add' ), 10, 2 );

		// After a change
		add_action( 'updated_post_meta', array( $this, 'after_change' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'after_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'after_change' ), 10, 3 );

		// WooCommerce saves a product: wait until both fields are saved
		add_action( 'woocommerce_before_product_object_save', array( $this, 'start_saving' ) );
		add_action( 'woocommerce_after_product_object_save', array( $this, 'stop_saving' ) );

		// Product edit page: the two fields are saved one after the other
		add_action( 'woocommerce_process_product_meta', array( $this, 'process_all' ), 9999 );
		add_action( 'woocommerce_ajax_save_product_variations', array( $this, 'process_all' ), 9999 );
		add_action( 'shutdown', array( $this, 'process_all' ), 0 );
	}

	/**
	 * is_supported, i.e., WooCommerce 9.2 or newer.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_supported() {
		return (
			method_exists( 'WC_Product', 'set_global_unique_id' ) &&
			self::GTIN_KEY !== get_option( 'alg_wc_ean_meta_key', '_alg_ean' )
		);
	}

	/**
	 * is_enabled.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_enabled() {
		return ( 'yes' === get_option( 'alg_wc_ean_gtin_sync', WPFactory_WC_EAN::get_new_store_default() ) && $this->is_supported() );
	}

	/**
	 * is_our_key.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_our_key( $meta_key ) {
		return ( self::GTIN_KEY === $meta_key || get_option( 'alg_wc_ean_meta_key', '_alg_ean' ) === $meta_key );
	}

	/**
	 * get_values.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_values( $product_id ) {
		return array(
			'ean'  => (string) get_post_meta( $product_id, get_option( 'alg_wc_ean_meta_key', '_alg_ean' ), true ),
			'gtin' => (string) get_post_meta( $product_id, self::GTIN_KEY, true ),
		);
	}

	/**
	 * before_add.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function before_add( $product_id, $meta_key ) {
		$this->before_change( 0, $product_id, $meta_key );
	}

	/**
	 * before_change.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function before_change( $meta_id, $product_id, $meta_key ) {
		if ( $this->is_paused || ! $this->is_our_key( $meta_key ) || isset( $this->before[ $product_id ] ) ) {
			return;
		}
		if ( in_array( get_post_type( $product_id ), array( 'product', 'product_variation' ), true ) ) {
			$this->before[ $product_id ] = $this->get_values( $product_id );
		}
	}

	/**
	 * after_change.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function after_change( $meta_id, $product_id, $meta_key ) {
		if (
			$this->is_paused ||
			! $this->is_our_key( $meta_key ) ||
			! empty( $this->saving[ $product_id ] ) ||
			$this->is_product_form()
		) {
			return;
		}
		$this->process( $product_id );
	}

	/**
	 * is_product_form, i.e., the product edit page or its variations are being saved.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_product_form() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return ( is_admin() && ( isset( $_POST['_alg_wc_ean_save_input_nonce'] ) || isset( $_POST['variable_post_id'] ) ) );
	}

	/**
	 * start_saving.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function start_saving( $product ) {
		if ( ( $product_id = $product->get_id() ) ) {
			$this->saving[ $product_id ] = true;
		}
	}

	/**
	 * stop_saving.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function stop_saving( $product ) {
		$product_id = $product->get_id();
		unset( $this->saving[ $product_id ] );
		if ( ! $this->is_product_form() ) {
			$this->process( $product_id );
		}
	}

	/**
	 * process_all.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function process_all() {
		foreach ( array_keys( $this->before ) as $product_id ) {
			$this->process( $product_id );
		}
	}

	/**
	 * process.
	 *
	 * The field that was changed is copied to the other one. If both were changed, the setting decides.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function process( $product_id ) {
		if ( ! isset( $this->before[ $product_id ] ) ) {
			return;
		}
		$old = $this->before[ $product_id ];
		$new = $this->get_values( $product_id );
		unset( $this->before[ $product_id ] );

		$core            = wpfactory_wc_ean()->core;
		$is_ean_changed  = ( $old['ean'] !== $new['ean'] );
		$is_gtin_changed = ( $old['gtin'] !== $new['gtin'] );
		if (
			( ! $is_ean_changed && ! $is_gtin_changed ) ||
			$core->normalize_code( $new['ean'] ) === $core->normalize_code( $new['gtin'] )
		) {
			return;
		}

		$from = ( $is_ean_changed ? 'ean' : 'gtin' );
		if ( $is_ean_changed && $is_gtin_changed ) {
			$from = get_option( 'alg_wc_ean_gtin_sync_main', 'ean' );
			if ( '' === $new[ $from ] ) {
				$from = ( 'ean' === $from ? 'gtin' : 'ean' ); // a filled field wins over an empty one
			}
		}
		$to = ( 'ean' === $from ? 'gtin' : 'ean' );

		// The field was cleared: clear the other one only if both were the same
		if ( '' === $new[ $from ] && $core->normalize_code( $old['ean'] ) !== $core->normalize_code( $old['gtin'] ) ) {
			return;
		}

		if ( 'gtin' === $to ) {
			$this->set_gtin( $product_id, $new['ean'] );
		} else {
			$this->set_ean( $product_id, $new['gtin'] );
		}
	}

	/**
	 * can_set_gtin.
	 *
	 * WooCommerce accepts a code for one product only.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function can_set_gtin( $product_id, $code ) {
		return (
			wpfactory_wc_ean()->core->is_gtin( $code ) &&
			wc_product_has_global_unique_id( $product_id, wpfactory_wc_ean()->core->normalize_code( $code ) )
		);
	}

	/**
	 * set_gtin.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function set_gtin( $product_id, $code ) {
		if ( '' !== $code && ! $this->can_set_gtin( $product_id, $code ) ) {
			return false;
		}
		$is_paused       = $this->is_paused;
		$this->is_paused = true;
		$code            = wpfactory_wc_ean()->core->normalize_code( $code );
		$result          = ( '' === $code ? delete_post_meta( $product_id, self::GTIN_KEY ) : update_post_meta( $product_id, self::GTIN_KEY, $code ) );
		$this->update_lookup_table( $product_id );
		$this->is_paused = $is_paused;
		return (bool) $result;
	}

	/**
	 * set_ean.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function set_ean( $product_id, $code ) {
		if ( wpfactory_wc_ean()->core->is_gtin( $code ) ) {
			$code = wpfactory_wc_ean()->core->normalize_code( $code );
		}
		$is_paused       = $this->is_paused;
		$this->is_paused = true;
		$result          = wpfactory_wc_ean()->core->set_ean( $product_id, $code );
		$this->is_paused = $is_paused;
		return (bool) $result;
	}

	/**
	 * update_lookup_table.
	 *
	 * WooCommerce searches for the code in this table.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function update_lookup_table( $product_id ) {
		global $wpdb;
		if ( ! empty( $wpdb->wc_product_meta_lookup ) ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->wc_product_meta_lookup,
				array( 'global_unique_id' => (string) get_post_meta( $product_id, self::GTIN_KEY, true ) ),
				array( 'product_id' => $product_id )
			);
			wp_cache_delete( 'lookup_table', 'object_' . $product_id );
		}
		wc_delete_product_transients( $product_id );
	}

}

endif;

return new WPFactory_WC_EAN_GTIN();
