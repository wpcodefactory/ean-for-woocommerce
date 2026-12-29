<?php
/**
 * EAN for WooCommerce - Product Tools Class
 *
 * @version 5.6.0
 * @since   2.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Product_Tools' ) ) :

class WPFactory_WC_EAN_Product_Tools {

	/**
	 * first_saves.
	 *
	 * @version 6.0.0
	 */
	public $first_saves = array();

	/**
	 * used_eans.
	 *
	 * @version 6.0.0
	 */
	public $used_eans;

	/**
	 * next_numbers.
	 *
	 * @version 6.0.0
	 */
	public $next_numbers = array();

	/**
	 * Constructor.
	 *
	 * @version 5.5.8
	 * @since   2.1.0
	 *
	 * @todo    (dev) split into more files/classes, e.g., `class-wpfactory-wc-ean-crons.php`?
	 * @todo    (feature) Automatic actions: `updated_postmeta`?
	 * @todo    (dev) Automatic actions: `woocommerce_after_product_object_save`?
	 */
	function __construct() {

		// Products Tools
		add_action( 'alg_wc_ean_settings_saved', array( $this, 'products_delete' ) );
		add_action( 'alg_wc_ean_settings_saved', array( $this, 'products_create' ) );

		// Automatic actions
		add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 10, 3 );
		add_action( 'wp_insert_post', array( $this, 'on_insert_post_product' ), PHP_INT_MAX, 3 );
		add_action( 'woocommerce_new_product', array( $this, 'on_new_product' ), PHP_INT_MAX );
		add_action( 'woocommerce_update_product', array( $this, 'on_update_product' ), PHP_INT_MAX );

		// Periodic action
		if ( '' !== get_option( 'alg_wc_ean_products_periodic_action', '' ) ) {
			add_action( 'init', array( $this, 'schedule_products_periodic_action' ) );
			add_action( 'alg_wc_ean_products_periodic_action', array( $this, 'process_products_periodic_action' ) );
		} else {
			add_action( 'admin_init', array( $this, 'unschedule_products_periodic_action' ) );
		}

		// "Products > Bulk actions"
		add_filter( 'bulk_actions-edit-product', array( $this, 'add_product_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( $this, 'handle_product_bulk_actions' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'bulk_actions_confirmation_js' ) );

		// Assign from the list: Reuse deleted
		add_action( 'before_delete_post', array( $this, 'reuse_deleted' ), 10, 2 );

	}

	/**
	 * bulk_actions_confirmation_js.
	 *
	 * @version 5.6.0
	 * @since   4.1.2
	 */
	function bulk_actions_confirmation_js() {
		if (
			! function_exists( 'get_current_screen' ) ||
			! ( $current_screen = get_current_screen() ) ||
			! isset( $current_screen->id ) ||
			'edit-product' !== $current_screen->id
		) {
			return;
		}

		$actions     = get_option(
			'alg_wc_ean_product_bulk_actions',
			array( 'alg_wc_ean_delete', 'alg_wc_ean_generate' )
		);
		$confirm     = get_option(
			'alg_wc_ean_product_bulk_actions_confirm',
			array( 'alg_wc_ean_delete' )
		);
		$confirm_ids = array_intersect(
			$actions,
			$confirm
		);
		if ( empty( $confirm_ids ) ) {
			return;
		}

		$min = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		wp_enqueue_script(
			'wpfactory-wc-ean-bulk-actions-confirmation',
			wpfactory_wc_ean()->plugin_url() . '/assets/js/wpfactory-wc-ean-bulk-actions-confirmation' . $min . '.js',
			array( 'jquery' ),
			wpfactory_wc_ean()->version,
			true
		);
		wp_localize_script(
			'wpfactory-wc-ean-bulk-actions-confirmation',
			'wpfactoryWCEANBulkActionsConfirmation',
			array(
				'message'    => __( 'Are you sure?', 'ean-for-woocommerce' ),
				'confirmIDs' => array_values( $confirm_ids ),
			),
		);
	}

	/**
	 * reuse_deleted.
	 *
	 * @version 5.5.9
	 * @since   3.7.0
	 *
	 * @todo    (dev) `product_variation` + `alg_wc_ean_tool_product_variable`?
	 * @todo    (feature) add option to add to the end of the list (i.e., not to the beginning of the list, as it is now)
	 */
	function reuse_deleted( $postid, $post ) {
		// Check settings
		$assign_list_settings = get_option( 'alg_wc_ean_tool_product_assign_list_settings', array() );
		if (
			empty( $assign_list_settings['reuse_deleted'] ) ||
			'yes' !== $assign_list_settings['reuse_deleted']
		) {
			return;
		}

		// Check post type
		if ( ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}

		// Check ean
		$ean = get_post_meta( $postid, wpfactory_wc_ean()->core->ean_key, true );
		if ( '' === $ean ) {
			return;
		}

		// Check prefix
		if (
			! empty( $assign_list_settings['reuse_deleted_prefix'] ) &&
			0 !== strpos( $ean, $assign_list_settings['reuse_deleted_prefix'] )
		) {
			return;
		}

		// Check filter
		if ( ! apply_filters( 'alg_wc_ean_tool_product_assign_list_reuse_deleted', true, $postid, $ean ) ) {
			return;
		}

		// Add to the list
		$data = (
			'' !== ( $data = get_option( 'alg_wc_ean_tool_product_assign_list', '' ) ) ?
			array_map( 'trim', explode( PHP_EOL, $data ) ) :
			array()
		);
		update_option(
			'alg_wc_ean_tool_product_assign_list',
			implode( PHP_EOL, array_merge( array( $ean ), $data ) )
		);
	}

	/**
	 * process_products_periodic_action.
	 *
	 * @version 2.9.0
	 * @since   2.9.0
	 *
	 * @todo    (dev) log
	 */
	function process_products_periodic_action( $args ) {
		if ( '' !== ( $action = get_option( 'alg_wc_ean_products_periodic_action', '' ) ) ) {
			$this->process_action_for_all_products( $action );
		}
	}

	/**
	 * unschedule_products_periodic_action.
	 *
	 * @version 2.9.0
	 * @since   2.9.0
	 */
	function unschedule_products_periodic_action() {
		if (
			function_exists( 'as_has_scheduled_action' ) &&
			! wp_doing_ajax() &&
			as_has_scheduled_action( 'alg_wc_ean_products_periodic_action' )
		) {
			as_unschedule_all_actions( 'alg_wc_ean_products_periodic_action' );
		}
	}

	/**
	 * schedule_products_periodic_action.
	 *
	 * @version 2.9.0
	 * @since   2.9.0
	 */
	function schedule_products_periodic_action() {
		if (
			function_exists( 'as_has_scheduled_action' ) &&
			( $interval_in_seconds = get_option( 'alg_wc_ean_products_periodic_action_interval', 3600 ) ) &&
			false === as_has_scheduled_action( 'alg_wc_ean_products_periodic_action', array( $interval_in_seconds ) )
		) {
			as_unschedule_all_actions( 'alg_wc_ean_products_periodic_action' );
			as_schedule_recurring_action( time(), $interval_in_seconds, 'alg_wc_ean_products_periodic_action', array( $interval_in_seconds ) );
		}
	}

	/**
	 * handle_product_bulk_actions.
	 *
	 * @version 5.5.6
	 * @since   2.7.0
	 *
	 * @todo    (feature) all other actions, e.g., "Copy EAN from SKU", etc.
	 * @todo    (dev) notices
	 * @todo    (dev) merge with `products_create()`?
	 */
	function handle_product_bulk_actions( $redirect_to, $action, $post_ids ) {
		if ( in_array( $action, array( 'alg_wc_ean_generate', 'alg_wc_ean_delete' ) ) ) {
			$data  = ( 'alg_wc_ean_generate' === $action ? $this->get_generate_data() : false );
			$count = 0;
			foreach ( $post_ids as $post_id ) {
				$product = wc_get_product( $post_id );
				if ( $product->is_type( 'variable' ) ) {
					$variations = array_keys( get_children( array( 'post_parent' => $post_id, 'posts_per_page' => -1, 'post_type' => 'product_variation' ), 'ARRAY_N' ) );
					switch ( get_option( 'alg_wc_ean_tool_product_variable', 'all' ) ) {
						case 'variations_only':
							$product_ids = $variations;
							break;
						case 'variable_only':
							$product_ids = array( $post_id );
							break;
						default: // 'all'
							$product_ids = array_merge( array( $post_id ), $variations );
							break;
					}
				} else {
					$product_ids = array( $post_id );
				}
				foreach ( $product_ids as $product_id ) {
					switch ( $action ) {
						case 'alg_wc_ean_generate':
							$result = (
									'' === get_post_meta( $product_id, wpfactory_wc_ean()->core->ean_key, true ) &&
									'' !== ( $ean = $this->generate_ean( $product_id, $data ) ) &&
									wpfactory_wc_ean()->core->set_ean( $product_id, $ean )
								);
							if ( $result && '' !== $data['product_attribute'] ) {
								$this->add_product_attribute( $product_id, $ean, $data['product_attribute'] );
							}
							break;
						case 'alg_wc_ean_delete':
							$result = delete_post_meta( $product_id, wpfactory_wc_ean()->core->ean_key );
							break;
					}
					if ( $result ) {
						$count++;
					}
				}
			}
		}
		return $redirect_to;
	}

	/**
	 * add_product_bulk_actions.
	 *
	 * @version 2.9.0
	 * @since   2.7.0
	 */
	function add_product_bulk_actions( $actions ) {
		return array_merge( $actions, array_intersect_key( array(
				'alg_wc_ean_generate' => __( 'Generate EAN', 'ean-for-woocommerce' ),
				'alg_wc_ean_delete'   => __( 'Delete EAN', 'ean-for-woocommerce' ),
			), array_flip( get_option( 'alg_wc_ean_product_bulk_actions', array( 'alg_wc_ean_delete', 'alg_wc_ean_generate' ) ) ) ) );
	}

	/**
	 * get_products.
	 *
	 * @version 4.7.2
	 * @since   2.1.0
	 *
	 * @see     https://github.com/woocommerce/woocommerce/wiki/wc_get_products-and-WC_Product_Query
	 *
	 * @todo    (dev) `meta_query`: `ean` not empty
	 * @todo    (feature) optional: `meta_query`: `ean` not empty
	 */
	function get_products( $action = false ) {

		// Get product types
		$product_types = array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) );
		if ( 'all' !== ( $variable_products = get_option( 'alg_wc_ean_tool_product_variable', 'all' ) ) ) {
			$unset = ( 'variations_only' === $variable_products ? 'variable' : 'variation' );
			if ( false !== ( $key = array_search( $unset, $product_types ) ) ) {
				unset( $product_types[ $key ] );
			}
		}

		// Query args
		$args = array(
			'limit'   => -1,
			'return'  => 'ids',
			'orderby' => 'ID',
			'order'   => 'ASC',
			'type'    => $product_types,
		);

		// Product options
		$product_options = false;
		switch ( $action ) {
			case 'assign_list':
				$product_options = get_option( 'alg_wc_ean_tool_product_assign_list_settings', array() );
				break;
		}
		if ( $product_options ) {
			foreach ( array( 'product_cat' => 'category' ) as $taxonomy => $arg ) {
				$terms = ( isset( $product_options[ $taxonomy ] ) ? $product_options[ $taxonomy ] : array() );
				if ( ! empty( $terms ) ) {
					$args[ $arg ] = array_map( array( $this, "get_{$taxonomy}_slug" ), $terms );
				}
			}
		}

		// Fix variations `category`
		if ( ( $do_fix_variations = ( 'variable_only' !== $variable_products && ! empty( $args['category'] ) ) ) ) {
			$do_remove_variable = false;
			if ( 'variations_only' === $variable_products ) {
				// Temporarily get `variable` products
				$args['type'][] = 'variable';
				$do_remove_variable = true;
			}
		}

		// Query
		$products = wc_get_products( $args );

		// Fix variations `category`: Add variations
		if ( $do_fix_variations ) {
			$_products = array();
			foreach ( $products as $product_id ) {
				$children = ( 'variable' !== WC_Product_Factory::get_product_type( $product_id ) ? false :
					array_keys( get_children( array(
						'post_parent'    => $product_id,
						'posts_per_page' => -1,
						'post_type'      => 'product_variation',
					), 'ARRAY_N' ) ) );
				if ( ! empty( $children ) ) {
					// Variable products
					if ( ! $do_remove_variable ) {
						$_products[] = $product_id; // only when `$variable_products` is set to `all` (i.e., not to `variations_only`)
					}
					$_products = array_merge( $_products, $children );
				} else {
					// Other (e.g., simple) products
					$_products[] = $product_id;
				}
			}
			$products = $_products;
			sort( $products );
		}

		return $products;
	}

	/**
	 * get_product_cat_slug.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_product_cat_slug( $term_id ) {
		$term = get_term( $term_id, 'product_cat' );
		return ( $term && ! is_wp_error( $term ) ? $term->slug : '' );
	}

	/**
	 * products_delete.
	 *
	 * @version 5.5.6
	 * @since   2.1.0
	 *
	 * @todo    (dev) delete `product_attribute` as well
	 * @todo    (dev) delete directly with SQL from the `meta` table: `$counter = $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '" . wpfactory_wc_ean()->core->ean_key . "'" );`
	 * @todo    (dev) better notice(s)?
	 */
	function products_delete() {
		if ( 'yes' === get_option( 'alg_wc_ean_tool_delete_product_meta', 'no' ) ) {
			update_option( 'alg_wc_ean_tool_delete_product_meta', 'no' );
			if ( current_user_can( 'manage_woocommerce' ) ) {
				$count  = 0;
				$runner = wpfactory_wc_ean()->core->tool_runner;
				$runner->start_undo( 'delete' );
				$runner->start_recording( 'delete' );
				foreach ( $this->get_products() as $product_id ) {
					if ( delete_post_meta( $product_id, wpfactory_wc_ean()->core->ean_key ) ) {
						$count++;
					}
				}
				$runner->stop_recording();
				if ( method_exists( 'WC_Admin_Settings', 'add_message' ) ) {
					WC_Admin_Settings::add_message(
						sprintf(
							/* Translators: %s: Number of products. */
							__( 'EAN deleted for %s products.', 'ean-for-woocommerce' ),
							$count
						)
					);
				}
			}
		}
	}

	/**
	 * is_valid_product.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function is_valid_product( $post_id, $action ) {
		$product_options = false;
		switch ( $action ) {
			case 'assign_list':
				$product_options = get_option( 'alg_wc_ean_tool_product_assign_list_settings', array() );
				break;
		}
		if ( $product_options ) {
			foreach ( array( 'product_cat' => 'category' ) as $taxonomy => $arg ) {
				$terms = ( isset( $product_options[ $taxonomy ] ) ? $product_options[ $taxonomy ] : array() );
				if ( ! empty( $terms ) && ! has_term( $terms, $taxonomy, $post_id ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * on_insert_post_product.
	 *
	 * @version 5.5.8
	 * @since   5.5.8
	 */
	function on_insert_post_product( $post_id, $post, $update ) {
		if ( $this->is_waiting_for_first_save( $post ) ) {
			return;
		}
		if ( isset( $this->first_saves[ $post_id ] ) ) {
			unset( $this->first_saves[ $post_id ] );
			$this->on_create_update_product( $post_id, $post->post_type, false );
		}
		$this->on_create_update_product( $post_id, $post->post_type, $update );
	}

	/**
	 * is_waiting_for_first_save.
	 *
	 * Opening the "Add new product" page creates an "auto draft". It must not use up a code from the list or a counter number,
	 * as the product may never be saved.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_waiting_for_first_save( $post ) {
		if ( 'auto-draft' !== $post->post_status || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			return false;
		}
		return $this->is_limited_action( get_option( 'alg_wc_ean_tool_product_action_on_new', '' ) );
	}

	/**
	 * is_limited_action.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_limited_action( $action ) {
		if ( 'assign_list' === $action ) {
			return true;
		}
		if ( 'generate' === $action ) {
			$data = $this->get_generate_data();
			return ( 'counter' === $data['seed_method'] );
		}
		return false;
	}

	/**
	 * on_transition_post_status.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function on_transition_post_status( $new_status, $old_status, $post ) {
		if (
			'auto-draft' === $old_status && ! in_array( $new_status, array( 'auto-draft', 'trash' ), true ) &&
			in_array( $post->post_type, array( 'product', 'product_variation' ), true ) &&
			$this->is_limited_action( get_option( 'alg_wc_ean_tool_product_action_on_new', '' ) )
		) {
			$this->first_saves[ $post->ID ] = true;
		}
	}

	/**
	 * on_new_product.
	 *
	 * @version 5.5.8
	 * @since   5.5.8
	 *
	 * @todo    (v5.5.8) `woocommerce_create_product_variation`?
	 */
	function on_new_product( $product_id ) {
		$this->on_create_update_product( $product_id, 'product', false );
	}

	/**
	 * on_update_product.
	 *
	 * @version 5.5.8
	 * @since   5.5.8
	 *
	 * @todo    (v5.5.8) `woocommerce_update_product_variation`?
	 */
	function on_update_product( $product_id ) {
		$this->on_create_update_product( $product_id, 'product', true );
	}

	/**
	 * on_create_update_product.
	 *
	 * @version 5.5.9
	 * @since   2.2.8
	 *
	 * @todo    (dev) merge with `products_create()`?
	 * @todo    (dev) stop on first `update_post_meta`?
	 * @todo    (dev) `copy_to_variations`: copy empty value as well?
	 * @todo    (desc) `copy_to_variations`: `alg_wc_ean_tool_product_variable` option is ignored - add a note somewhere?
	 * @todo    (feature) `copy_to_variations`: all products?
	 */
	function on_create_update_product( $post_id, $post_type, $update ) {

		$option = (
			$update ?
			'alg_wc_ean_tool_product_action_on_update' :
			'alg_wc_ean_tool_product_action_on_new'
		);
		$action = get_option( $option, '' );

		if (
			! empty( $action ) &&
			in_array( $post_type, array( 'product', 'product_variation' ) ) &&
			$this->is_valid_product( $post_id, $action ) &&
			( $product = wc_get_product( $post_id ) )
		) {

			if ( 'copy_to_variations' === $action ) {
				if ( ! $product->is_type( 'variable' ) ) {
					return;
				}
			} elseif ( 'all' !== ( $variable_products = get_option( 'alg_wc_ean_tool_product_variable', 'all' ) ) ) {
				if (
					( $product->is_type( 'variable' )  && 'variations_only' === $variable_products ) ||
					( $product->is_type( 'variation' ) && 'variable_only'   === $variable_products )
				) {
					return;
				}
			}

			$current_ean = get_post_meta( $post_id, wpfactory_wc_ean()->core->ean_key, true );
			$current_ean = apply_filters(
				'alg_wc_ean_product_tools_insert_post_current_ean',
				$current_ean,
				$product,
				$action
			);
			if ( '' === $current_ean ) {

				// Action: Generate, Copy from SKU/ID/meta/attribute, Assign from the list
				$ean = '';
				switch ( $action ) {

					case 'generate':
						$data = $this->get_generate_data();
						$ean  = $this->generate_ean( $post_id, $data );
						break;

					case 'copy_sku':
						$ean = ( $product ? $product->get_sku() : get_post_meta( $post_id, '_sku', true ) );
						break;

					case 'copy_id':
						$ean = $post_id;
						break;

					case 'copy_meta':
						$data = array_replace( array( 'key' => '', 'sub_key' => '' ), get_option( 'alg_wc_ean_tool_product_copy_meta', array() ) );
						if ( '' !== $data['key'] ) {
							$ean = get_post_meta( $post_id, $data['key'], true );
							if ( '' !== $data['sub_key'] ) {
								$ean = ( isset( $ean[ $data['sub_key'] ] ) ? $ean[ $data['sub_key'] ] : '' );
							}
						}
						break;

					case 'copy_attr':
						$data = get_option( 'alg_wc_ean_tool_product_copy_attr', array() );
						if ( isset( $data['product_attribute'] ) && 'alg_wc_ean_product_attribute_custom' === $data['product_attribute'] ) {
							$data['product_attribute'] = ( isset( $data['product_attribute_custom'] ) ? $data['product_attribute_custom'] : '' );
						}
						if ( isset( $data['product_attribute'] ) && '' !== $data['product_attribute'] ) {
							$ean = ( $product ? $product->get_attribute( $data['product_attribute'] ) : get_post_meta( $post_id, 'attribute_' . $data['product_attribute'], true ) );
						}
						break;

					case 'assign_list':
						$ean = $this->take_from_list( $post_id );
						break;

				}

				if ( '' !== $ean ) {

					wpfactory_wc_ean()->core->set_ean( $post_id, $ean );

					if ( 'generate' === $action && '' !== $data['product_attribute'] ) {
						$this->add_product_attribute( $post_id, $ean, $data['product_attribute'] );
					}

					// Prevent the new EAN from being overwritten by the variation's `input` field on the product edit page
					if ( 'product_variation' === $post_type && isset( wpfactory_wc_ean()->core->edit ) ) {
						remove_action( 'woocommerce_save_product_variation', array( wpfactory_wc_ean()->core->edit, 'save_ean_input_variation' ), 10 );
					}

				}

			} else {

				// Action: Copy to product SKU/attribute/meta/variations
				switch ( $action ) {

					case 'copy_to_variations':
						$meta_key = wpfactory_wc_ean()->core->ean_key;
						$meta_key = apply_filters(
							'alg_wc_ean_product_tools_insert_post_copy_to_variations_meta_key',
							$meta_key,
							$product
						);
						foreach ( $product->get_children() as $child_id ) {
							update_post_meta( $child_id, $meta_key, $current_ean );
						}
						break;

					case 'copy_to_sku':
						$this->copy_to_sku( $post_id, $current_ean );
						break;

					case 'copy_to_meta':
						$data             = get_option( 'alg_wc_ean_tool_product_copy_to_meta', array() );
						$data['keys']     = ( isset( $data['key'] )     && '' !== $data['key']     ? explode( ',', $data['key'] )     : array() );
						$data['sub_keys'] = ( isset( $data['sub_key'] ) && '' !== $data['sub_key'] ? explode( ',', $data['sub_key'] ) : array() );
						foreach ( $data['keys'] as $i => $key ) {
							if ( '' === $key ) {
								continue;
							}
							if ( isset( $data['sub_keys'][ $i ] ) && '' !== $data['sub_keys'][ $i ] ) {
								if ( '' === ( $_value = get_post_meta( $post_id, $key, true ) ) ) {
									$_value = array();
								} elseif ( ! is_array( $_value ) ) {
									continue;
								}
								$_value[ $data['sub_keys'][ $i ] ] = $current_ean;
								update_post_meta( $post_id, $key, $_value );
								do_action(
									'alg_wc_ean_tool_on_create_update_product_copy_to_meta',
									$post_id,
									$key,
									$_value
								);
							} else {
								update_post_meta( $post_id, $key, $current_ean );
								do_action(
									'alg_wc_ean_tool_on_create_update_product_copy_to_meta',
									$post_id,
									$key,
									$current_ean
								);
							}
						}
						break;

					case 'copy_to_attr':
						$data = get_option( 'alg_wc_ean_tool_product_copy_to_attr', array() );
						if ( isset( $data['product_attribute'] ) && '' !== $data['product_attribute'] ) {
							$this->add_product_attribute( $post_id, $current_ean, $data['product_attribute'] );
						}
						break;

				}

			}

		}

	}

	/**
	 * prepare_action.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 *
	 * @return  array With `data` or `error`.
	 */
	function prepare_action( $action ) {

		$data = array();

		// Prepare (and validate) data
		switch ( $action ) {

			case 'generate':
				$data = $this->get_generate_data();
				$this->load_used_eans();
				break;

			case 'copy_meta':
				$data = array_replace( array( 'key' => '', 'sub_key' => '' ), get_option( 'alg_wc_ean_tool_product_copy_meta', array() ) );
				if ( '' === $data['key'] ) {
					return array( 'error' => __( 'Please set the "Meta key" option.', 'ean-for-woocommerce' ) );
				}
				break;

			case 'copy_attr':
				$data = get_option( 'alg_wc_ean_tool_product_copy_attr', array() );
				if ( ! isset( $data['product_attribute'] ) || '' === $data['product_attribute'] ) {
					return array( 'error' => __( 'Please set the "Product attribute" option.', 'ean-for-woocommerce' ) );
				}
				if ( 'alg_wc_ean_product_attribute_custom' === $data['product_attribute'] ) {
					if ( ! isset( $data['product_attribute_custom'] ) || '' === $data['product_attribute_custom'] ) {
						return array( 'error' => __( 'Please set the "Custom product attribute" option.', 'ean-for-woocommerce' ) );
					}
					$data['product_attribute'] = $data['product_attribute_custom'];
				}
				break;

			case 'assign_list':
				$data = get_option( 'alg_wc_ean_tool_product_assign_list', '' );
				if ( '' === $data ) {
					return array( 'error' => __( 'Please set the "List" option.', 'ean-for-woocommerce' ) );
				} else {
					$data = $this->parse_list( $data );
				}
				$this->load_used_eans();
				break;

			case 'copy_to_meta':
				$data             = get_option( 'alg_wc_ean_tool_product_copy_to_meta', array() );
				$data['keys']     = ( isset( $data['key'] )     && '' !== $data['key']     ? explode( ',', $data['key'] )     : array() );
				$data['sub_keys'] = ( isset( $data['sub_key'] ) && '' !== $data['sub_key'] ? explode( ',', $data['sub_key'] ) : array() );
				if ( empty( $data['keys'] ) ) {
					return array( 'error' => __( 'Please set the "Meta key" option.', 'ean-for-woocommerce' ) );
				}
				break;

			case 'copy_to_attr':
				$data = get_option( 'alg_wc_ean_tool_product_copy_to_attr', array() );
				$data['product_attribute'] = ( isset( $data['product_attribute'] ) ? $data['product_attribute'] : '' );
				break;

		}

		return array( 'data' => $data );

	}

	/**
	 * process_action_for_product.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 *
	 * @return  int|false Number of changes, or `false` if there is no free code left.
	 */
	function process_action_for_product( $action, $product_id, &$data ) {
		$core        = wpfactory_wc_ean()->core;
		$current_ean = get_post_meta( $product_id, $core->ean_key, true );

		// Action: Get stats
		if ( 'get_stats' === $action ) {
			return ( '' === $current_ean ? 1 : 0 );
		}

		// Action: Delete
		if ( 'delete' === $action ) {
			return ( delete_post_meta( $product_id, $core->ean_key ) ? 1 : 0 );
		}

		// Action: Copy to product SKU/meta/attribute, or to the WooCommerce GTIN field
		if ( in_array( $action, array( 'copy_to_sku', 'copy_to_meta', 'gtin_from' ), true ) || ( 'copy_to_attr' === $action && '' !== $data['product_attribute'] ) ) {
			if ( '' === $current_ean ) {
				return 0;
			}
			switch ( $action ) {
				case 'copy_to_sku':
					return ( $this->copy_to_sku( $product_id, $current_ean ) ? 1 : 0 );
				case 'copy_to_attr':
					return ( $this->add_product_attribute( $product_id, $current_ean, $data['product_attribute'] ) ? 1 : 0 );
				case 'gtin_from':
					return ( '' === (string) get_post_meta( $product_id, WPFactory_WC_EAN_GTIN::GTIN_KEY, true ) && $core->gtin->set_gtin( $product_id, $current_ean ) ? 1 : 0 );
			}
			$count = 0;
			foreach ( $data['keys'] as $i => $key ) {
				if ( '' === $key ) {
					continue;
				}
				$_value = $current_ean;
				if ( isset( $data['sub_keys'][ $i ] ) && '' !== $data['sub_keys'][ $i ] ) {
					if ( '' === ( $_value = get_post_meta( $product_id, $key, true ) ) ) {
						$_value = array();
					} elseif ( ! is_array( $_value ) ) {
						continue;
					}
					$_value[ $data['sub_keys'][ $i ] ] = $current_ean;
				}
				if ( update_post_meta( $product_id, $key, $_value ) ) {
					$count++;
				}
			}
			return $count;
		}

		// Action: Generate, Copy from SKU/ID/meta, Assign from the list
		if ( '' !== $current_ean ) {
			return 0;
		}
		$ean = '';
		switch ( $action ) {
			case 'generate':
				$ean = $this->generate_ean( $product_id, $data );
				break;
			case 'copy_sku':
				$ean = ( ( $product = wc_get_product( $product_id ) ) ? $product->get_sku() : get_post_meta( $product_id, '_sku', true ) );
				break;
			case 'copy_id':
				$ean = $product_id;
				break;
			case 'copy_meta':
				$ean = get_post_meta( $product_id, $data['key'], true );
				if ( '' !== $data['sub_key'] ) {
					$ean = ( isset( $ean[ $data['sub_key'] ] ) ? $ean[ $data['sub_key'] ] : '' );
				}
				break;
			case 'copy_attr':
				$ean = ( ( $product = wc_get_product( $product_id ) ) ? $product->get_attribute( $data['product_attribute'] ) : get_post_meta( $product_id, 'attribute_' . $data['product_attribute'], true ) );
				break;
			case 'assign_list':
				$ean = $this->shift_free_ean( $data, $product_id );
				break;
			case 'gtin_to':
				$ean = (string) get_post_meta( $product_id, WPFactory_WC_EAN_GTIN::GTIN_KEY, true );
				$ean = ( $core->is_gtin( $ean ) && ! $core->get_product_id_by_ean( $core->normalize_code( $ean ), $product_id ) ? $core->normalize_code( $ean ) : '' );
				break;
		}
		if ( '' === $ean ) {
			return ( 'generate' === $action ? false : 0 );
		}
		if ( ! $core->set_ean( $product_id, $ean ) ) {
			return 0;
		}
		if ( 'generate' === $action && '' !== $data['product_attribute'] ) {
			$this->add_product_attribute( $product_id, $ean, $data['product_attribute'] );
		}
		return 1;
	}

	/**
	 * save_list.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function save_list( $list ) {
		update_option( 'alg_wc_ean_tool_product_assign_list', implode( PHP_EOL, $list ) );
	}

	/**
	 * process_action_for_all_products.
	 *
	 * @version 6.0.0
	 * @since   2.9.0
	 *
	 * @todo    (dev) Copy to: do NOT overwrite?
	 * @todo    (dev) `array_shift()` vs `array_reverse()` + `array_pop()`?
	 */
	function process_action_for_all_products( $action ) {

		// Prepare (and validate) data
		$prepared = $this->prepare_action( $action );
		if ( isset( $prepared['error'] ) ) {
			return array( 'result' => false, 'message' => $prepared['error'] );
		}
		$data = $prepared['data'];

		// Product loop
		$products = $this->get_products( $action );
		$total    = count( $products );
		$count    = 0;
		$no_code  = 0;
		foreach ( $products as $product_id ) {
			$result = $this->process_action_for_product( $action, $product_id, $data );
			if ( false === $result ) {
				$no_code++;
				continue;
			}
			$count += $result;
			if ( 'assign_list' === $action ) {
				// Save the list on the way, i.e., not only at the end: the request can be stopped by a time limit
				if ( $result && 0 === $count % 50 ) {
					$this->save_list( $data );
				}
				if ( empty( $data ) ) {
					break;
				}
			}
		}

		if ( 'assign_list' === $action ) {
			$this->save_list( $data );
		}

		switch ( $action ) {
			case 'generate':
				/* Translators: %1$s: Number of products, %2$s: Total number of products. */
				$message = __( 'EAN generated for %1$s products (%2$s total products).', 'ean-for-woocommerce' );
				break;
			case 'assign_list':
				/* Translators: %1$s: Number of products, %2$s: Total number of products. */
				$message = __( 'EAN assigned for %1$s products (%2$s total products).', 'ean-for-woocommerce' );
				break;
			case 'get_stats':
				/* Translators: %1$s: Number of products, %2$s: Total number of products. */
				$message = __( '%1$s products without EAN (%2$s total products).', 'ean-for-woocommerce' );
				break;
			default:
				/* Translators: %1$s: Number of products, %2$s: Total number of products. */
				$message = __( 'EAN copied for %1$s products (%2$s total products).', 'ean-for-woocommerce' );
		}

		$message = sprintf( $message, $count, $total );
		if ( $no_code ) {
			$message .= ' ' . $this->get_no_free_codes_message( $no_code );
		}

		return array( 'result' => true, 'message' => $message );

	}

	/**
	 * products_create.
	 *
	 * @version 4.4.2
	 * @since   2.1.0
	 *
	 * @todo    (dev) message: "success/error" (i.e., check `$response['result']`)
	 * @todo    (feature) per individual product (JS or AJAX?)
	 * @todo    (dev) better notice(s)?
	 */
	function products_create() {
		$tools = array_replace( array(
			'generate'     => 'no',
			'copy_sku'     => 'no',
			'copy_id'      => 'no',
			'copy_meta'    => 'no',
			'copy_attr'    => 'no',
			'assign_list'  => 'no',
			'get_stats'    => 'no',
			'copy_to_sku'  => 'no',
			'copy_to_meta' => 'no',
			'copy_to_attr' => 'no',
		), get_option( 'alg_wc_ean_tool_product', array() ) );
		if ( in_array( 'yes', $tools ) ) {
			delete_option( 'alg_wc_ean_tool_product' );
			if ( current_user_can( 'manage_woocommerce' ) ) {
				foreach ( $tools as $tool => $is_enabled ) {
					if ( 'yes' === $is_enabled ) {
						$action = $tool;
						break;
					}
				}
				$runner = wpfactory_wc_ean()->core->tool_runner;
				if ( 'get_stats' !== $action ) {
					$runner->start_undo( $action );
					$runner->start_recording( $action );
				}
				$response = $this->process_action_for_all_products( $action );
				if ( 'get_stats' !== $action ) {
					$runner->stop_recording();
				}
				if ( ! empty( $response['message'] ) && method_exists( 'WC_Admin_Settings', 'add_message' ) ) {
					WC_Admin_Settings::add_message( $response['message'] );
				}
			}
		}
	}

	/**
	 * add_product_attribute.
	 *
	 * @version 3.9.0
	 * @since   3.7.2
	 *
	 * @todo    (feature) local (i.e., per product; non-taxonomy) product attribute
	 * @todo    (dev) use `$product->set_attributes()` instead of `update_post_meta( $product_id, '_product_attributes', $product_attributes )`
	 */
	function add_product_attribute( $product_id, $ean, $taxonomy ) {
		wp_set_object_terms( $product_id, $ean, $taxonomy );
		$product_attributes = get_post_meta( $product_id, '_product_attributes', true );
		if ( empty( $product_attributes ) ) {
			$product_attributes = array();
		}
		$product_attributes[ $taxonomy ] = array(
			'name'         => $taxonomy,
			'value'        => $ean,
			'is_visible'   => 1,
			'is_variation' => 0,
			'is_taxonomy'  => 1,
		);
		return update_post_meta( $product_id, '_product_attributes', $product_attributes );
	}

	/**
	 * get_generate_data.
	 *
	 * @version 3.9.0
	 * @since   2.2.8
	 *
	 * @todo    (dev) `ISBN13`, `JAN`
	 * @todo    (fix) `UPCA`: 1+5+5+1 (https://www.cognex.com/resources/symbologies/1-d-linear-barcodes/upc-a-barcodes)
	 * @todo    (dev) move to a separate class/file, e.g., `class-wpfactory-wc-ean-generator.php`?
	 */
	function get_generate_data() {
		$res = array();
		$default_data = array(
			'type'              => 'EAN13',
			'prefix'            => 200,
			'prefix_to'         => '',
			'prefix_length'     => 3,
			'seed_prefix'       => '',
			'seed_method'       => 'product_id',
			'product_attribute' => '',
		);
		$data = array_replace( $default_data, get_option( 'alg_wc_ean_tool_product_generate', array() ) );

		// Seed length
		switch ( $data['type'] ) {
			case 'EAN8':
				$length = 8;
				$res['prefix_length'] = $data['prefix_length'];
				break;
			case 'UPCA':
				$length = 12;
				$res['prefix_length'] = 3;
				break;
			default: // 'EAN13'
				$length = 13;
				$res['prefix_length'] = 3;
		}
		$res['seed_length'] = ( $length - $res['prefix_length'] - 1 );

		// Seed prefix, i.e., "Manufacturer code"
		$seed_prefix         = ( strlen( $data['seed_prefix'] ) > $res['seed_length'] ? substr( $data['seed_prefix'], 0, $res['seed_length'] ) : $data['seed_prefix'] );
		$res['seed_length'] -= strlen( $seed_prefix );
		$res['seed_prefix']  = $seed_prefix;

		// Prefix
		if ( '' === $data['prefix'] ) {
			$data['prefix'] = 0;
		}
		$res['is_rand_prefix'] = ( '' !== $data['prefix_to'] && $data['prefix'] != $data['prefix_to'] );
		$res['prefix'] = ( $res['is_rand_prefix'] ?
			array(
				'from' => ( $data['prefix_to'] > $data['prefix'] ? $data['prefix'] : $data['prefix_to'] ),
				'to'   => ( $data['prefix_to'] > $data['prefix'] ? $data['prefix_to'] : $data['prefix'] ),
			) :
			str_pad( substr( $data['prefix'], 0, $res['prefix_length'] ), $res['prefix_length'], '0', STR_PAD_LEFT )
		);

		// Seed method, i.e., "Product code"
		$res['seed_method'] = $data['seed_method'];

		// Product attribute
		$res['product_attribute'] = $data['product_attribute'];

		return $res;
	}

	/**
	 * get_rand_prefix.
	 *
	 * @version 5.5.5
	 * @since   3.9.0
	 */
	function get_rand_prefix( $from, $to, $length ) {
		return str_pad( substr( wp_rand( $from, $to ), 0, $length ), $length, '0', STR_PAD_LEFT );
	}

	/**
	 * get_seed.
	 *
	 * @version 3.9.0
	 * @since   3.9.0
	 *
	 * @todo    (dev) `counter`: (optional) max value?
	 */
	function get_seed( $method, $length, $args ) {
		switch ( $method ) {

			case 'product_id':
				$seed = $args['product_id'];
				break;

			case 'counter':
				global $wpdb;
				$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$seed = get_option( 'alg_wc_ean_tool_product_generate_seed_counter', 0 );
				update_option( 'alg_wc_ean_tool_product_generate_seed_counter', ( $seed + 1 ) );
				$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				break;

		}
		return $this->format_seed( $seed, $length );
	}

	/**
	 * format_seed.
	 *
	 * Uses the last digits when the number is too long: the first digits are the same for many products in a row.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function format_seed( $seed, $length ) {
		if ( $length <= 0 ) {
			return '';
		}
		return str_pad( substr( (string) $seed, -$length ), $length, '0', STR_PAD_LEFT );
	}

	/**
	 * generate_ean.
	 *
	 * Returns an empty string when there are no free codes left for the current settings.
	 *
	 * @version 6.0.0
	 * @since   2.2.8
	 */
	function generate_ean( $product_id, $data ) {

		$prefix      = ( $data['is_rand_prefix'] ? $this->get_rand_prefix( $data['prefix']['from'], $data['prefix']['to'], $data['prefix_length'] ) : $data['prefix'] );
		$prefix      = apply_filters( 'alg_wc_ean_product_tools_generate_ean_country_prefix', $prefix, $product_id );

		$seed_prefix = apply_filters( 'alg_wc_ean_product_tools_generate_ean_seed_prefix', $data['seed_prefix'], $product_id );

		// First choice: product ID or counter
		$seed        = $this->get_seed( $data['seed_method'], $data['seed_length'], array( 'product_id' => $product_id ) );
		$ean         = $this->build_ean( $prefix, $seed_prefix, $seed, $product_id );
		if ( ! $this->is_ean_used( $ean, $product_id ) ) {
			return $this->reserve_ean( $ean, $product_id );
		}

		// The code belongs to another product: load all codes once, then look for a free one
		$this->load_used_eans();

		// Counter: next numbers
		if ( 'counter' === $data['seed_method'] ) {
			for ( $i = 0; $i < 100; $i++ ) {
				$seed    = $this->get_seed( 'counter', $data['seed_length'], array( 'product_id' => $product_id ) );
				$new_ean = $this->build_ean( $prefix, $seed_prefix, $seed, $product_id );
				if ( $new_ean === $ean ) {
					return $ean; // the code is set by a filter, i.e., it does not depend on the seed
				}
				if ( ! $this->is_ean_used( $new_ean, $product_id ) ) {
					return $this->reserve_ean( $new_ean, $product_id );
				}
			}
		}

		// From the highest number down: these are the last ones to be needed by new product IDs
		$range     = $prefix . '|' . $seed_prefix . '|' . $data['seed_length'];
		$number    = (
			isset( $this->next_numbers[ $range ] ) ?
			$this->next_numbers[ $range ] :
			(int) pow( 10, min( 9, max( 0, $data['seed_length'] ) ) ) - 1
		);
		$num_same  = 0;
		while ( $number >= 0 ) {
			$new_ean = $this->build_ean( $prefix, $seed_prefix, $this->format_seed( $number, $data['seed_length'] ), $product_id );
			$number--;
			if ( $new_ean === $ean ) {
				$num_same++;
				if ( $num_same > 1 ) {
					return $ean; // the code is set by a filter, i.e., it does not depend on the seed
				}
				continue;
			}
			if ( ! $this->is_ean_used( $new_ean, $product_id ) ) {
				$this->next_numbers[ $range ] = $number;
				return $this->reserve_ean( $new_ean, $product_id );
			}
		}
		$this->next_numbers[ $range ] = -1;

		return '';
	}

	/**
	 * build_ean.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function build_ean( $prefix, $seed_prefix, $seed, $product_id ) {
		$seed = apply_filters( 'alg_wc_ean_product_tools_generate_ean_seed', $seed, $product_id );
		$ean  = $prefix . $seed_prefix . $seed;
		return $ean . $this->get_checksum( $ean );
	}

	/**
	 * load_used_eans.
	 *
	 * Loads all codes at once, so that the tools do not need a database query for each new code.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function load_used_eans() {
		if ( isset( $this->used_eans ) ) {
			return;
		}
		global $wpdb;
		$this->used_eans = array();
		$rows            = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT pm.post_id, pm.meta_value
				FROM {$wpdb->postmeta} AS pm
				INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND pm.meta_value != '' AND p.post_type IN ( 'product', 'product_variation' )",
				wpfactory_wc_ean()->core->ean_key
			)
		);
		foreach ( $rows as $row ) {
			$this->used_eans[ $row->meta_value ] = (int) $row->post_id;
		}
	}

	/**
	 * is_ean_used.
	 *
	 * Checks if another product has the code.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_ean_used( $ean, $product_id ) {
		if ( isset( $this->used_eans ) ) {
			return ( isset( $this->used_eans[ $ean ] ) && (int) $this->used_eans[ $ean ] !== (int) $product_id );
		}
		global $wpdb;
		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT pm.post_id
				FROM {$wpdb->postmeta} AS pm
				INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND pm.meta_value = %s AND pm.post_id != %d AND p.post_type IN ( 'product', 'product_variation' )
				LIMIT 1",
				wpfactory_wc_ean()->core->ean_key,
				$ean,
				$product_id
			)
		);
	}

	/**
	 * reserve_ean.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function reserve_ean( $ean, $product_id ) {
		if ( isset( $this->used_eans ) && ! isset( $this->used_eans[ $ean ] ) ) {
			$this->used_eans[ $ean ] = (int) $product_id;
		}
		return $ean;
	}

	/**
	 * get_no_free_codes_message.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_no_free_codes_message( $count ) {
		return sprintf(
			/* Translators: %s: Number of products. */
			_n(
				'%s product got no code: there are no free codes left for these settings. Use a longer code type or a shorter manufacturer code.',
				'%s products got no code: there are no free codes left for these settings. Use a longer code type or a shorter manufacturer code.',
				$count,
				'ean-for-woocommerce'
			),
			number_format_i18n( $count )
		);
	}

	/**
	 * parse_list.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function parse_list( $list ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $list ) ), 'strlen' ) );
	}

	/**
	 * shift_free_ean.
	 *
	 * Takes the first code that no other product has.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function shift_free_ean( &$list, $product_id ) {
		while ( ! empty( $list ) ) {
			$ean = array_shift( $list );
			if ( ! $this->is_ean_used( $ean, $product_id ) ) {
				return $this->reserve_ean( $ean, $product_id );
			}
		}
		return '';
	}

	/**
	 * take_from_list.
	 *
	 * Takes one code from the "Assign from the list" list. The lock is for two products saved at the same time.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function take_from_list( $product_id ) {
		global $wpdb;
		$option = 'alg_wc_ean_tool_product_assign_list';
		$lock   = substr( $wpdb->prefix . 'wpfactory_wc_ean_list', -64 );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 5 )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Read the list from the database, i.e., not from the cache of this request
		$list = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$list = $this->parse_list( $list );
		$ean  = '';
		if ( ! empty( $list ) ) {
			$ean = $this->shift_free_ean( $list, $product_id );
			wp_cache_delete( $option, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			update_option( $option, implode( PHP_EOL, $list ) );
		}

		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $ean;
	}

	/**
	 * copy_to_sku.
	 *
	 * Skips SKUs that another product has, and updates the WooCommerce product lookup table.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function copy_to_sku( $product_id, $ean ) {
		$ean = (string) $ean;
		if ( ! wc_product_has_unique_sku( $product_id, $ean ) ) {
			return false;
		}
		$result = update_post_meta( $product_id, '_sku', $ean );
		$this->update_sku_lookup_table( $product_id );
		return (bool) $result;
	}

	/**
	 * update_sku_lookup_table.
	 *
	 * WooCommerce searches for the SKU in this table.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function update_sku_lookup_table( $product_id ) {
		global $wpdb;
		if ( ! empty( $wpdb->wc_product_meta_lookup ) ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->wc_product_meta_lookup,
				array( 'sku' => (string) get_post_meta( $product_id, '_sku', true ) ),
				array( 'product_id' => $product_id )
			);
			wp_cache_delete( 'lookup_table', 'object_' . $product_id );
		}
		wc_delete_product_transients( $product_id );
	}

	/**
	 * get_checksum.
	 *
	 * @version 2.2.7
	 * @since   2.2.5
	 *
	 * @see     https://stackoverflow.com/questions/19890144/generate-valid-ean13-in-php
	 */
	function get_checksum( $code ) {
		$flag = true;
		$sum  = 0;
		for ( $i = strlen( $code ) - 1; $i >= 0; $i-- ) {
			$sum += (int) $code[ $i ] * ( $flag ? 3 : 1 );
			$flag = ! $flag;
		}
		return ( 10 - ( $sum % 10 ) ) % 10;
	}

}

endif;

return new WPFactory_WC_EAN_Product_Tools();
